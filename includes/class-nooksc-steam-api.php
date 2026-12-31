<?php
/**
 * Steam Store API client with transient caching.
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetches Steam game releases by month using Steam Store search and IStoreBrowseService.
 */
class NookSC_Steam_API {

	/**
	 * Steam Store search endpoint.
	 */
	const SEARCH_URL = 'https://store.steampowered.com/search/results/';

	/**
	 * Steam Store browse batch item endpoint.
	 */
	const BROWSE_URL = 'https://api.steampowered.com/IStoreBrowseService/GetItems/v1/';

	/**
	 * Steam CDN base for store item assets.
	 */
	const ASSET_CDN = 'https://shared.fastly.steamstatic.com/store_item_assets/';

	/**
	 * Steam ELanguage ID for Russian.
	 */
	const LANG_RUSSIAN = 8;

	/**
	 * Steam category ID for full controller support.
	 */
	const CAT_CONTROLLER_FULL = 28;

	/**
	 * Steam category ID for partial controller support.
	 */
	const CAT_CONTROLLER_PARTIAL = 18;

	/**
	 * Steam controller device category IDs (Xbox, DualSense, DualShock).
	 *
	 * @var int[]
	 */
	const CAT_CONTROLLER_DEVICES = array( 55, 56, 57, 58, 59, 60 );

	/**
	 * Returns games releasing in the given year and month.
	 *
	 * @param int                  $year    Four-digit year.
	 * @param int                  $month   Month 1-12.
	 * @param array<string, mixed> $options Optional overrides: source_mode, force_refresh.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_month_games( $year, $month, $options = array() ) {
		$year  = max( 2003, min( 2035, (int) $year ) );
		$month = max( 1, min( 12, (int) $month ) );

		$settings      = NookSC_Settings::get_all();
		$source_mode   = ! empty( $options['source_mode'] ) && in_array( $options['source_mode'], array( 'popular', 'all' ), true )
			? $options['source_mode']
			: $settings['source_mode'];
		$force_refresh = ! empty( $options['force_refresh'] );
		$country_code  = $settings['country_code'];
		$store_lang    = $settings['store_language'];
		$max_games     = (int) $settings['max_games_per_month'];
		$cache_ttl     = (int) $settings['cache_ttl'];

		$cache_ver = (int) get_option( 'nooksc_cache_version', 1 );
		$cache_key = sprintf(
			'nooksc_m_v%d_%04d_%02d_%s_%s_%s_%d',
			$cache_ver,
			$year,
			$month,
			$source_mode,
			$store_lang,
			$country_code,
			$max_games
		);

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$lock_key = 'nooksc_lock_' . md5( $cache_key );
		if ( ! $force_refresh && get_transient( $lock_key ) ) {
			return new WP_Error(
				'nooksc_busy',
				__( 'Steam calendar data is currently refreshing. Please retry in a few seconds.', 'steam-calendar' ),
				array( 'status' => 503 )
			);
		}

		set_transient( $lock_key, 1, 30 );

		try {
			$month_start = gmmktime( 0, 0, 0, $month, 1, $year );
			$days_in_mon = (int) gmdate( 't', $month_start );
			$month_end   = gmmktime( 23, 59, 59, $month, $days_in_mon, $year );

			$now_year  = (int) gmdate( 'Y' );
			$now_month = (int) gmdate( 'n' );
			$now_ym    = ( $now_year * 12 ) + $now_month;
			$target_ym = ( $year * 12 ) + $month;

			$appids = $this->collect_candidate_appids(
				$month_start,
				$month_end,
				$target_ym,
				$now_ym,
				$source_mode,
				$max_games
			);

			if ( is_wp_error( $appids ) ) {
				return $appids;
			}

			$games = array();
			if ( ! empty( $appids ) ) {
				$raw_items = $this->fetch_browse_items( $appids, $store_lang, $country_code );
				if ( is_wp_error( $raw_items ) ) {
					return $raw_items;
				}

				foreach ( $raw_items as $item ) {
					$normalized = $this->normalize_item( $item, $month_start, $month_end );
					if ( null !== $normalized ) {
						$games[ $normalized['appid'] ] = $normalized;
					}
				}
			}

			// Fallback: if popular mode yielded very few games for this month, supplement chronologically.
			if ( 'popular' === $source_mode && count( $games ) < 12 ) {
				$extra_ids = $this->collect_chronological_appids(
					$month_start,
					$month_end,
					$target_ym >= $now_ym ? 'comingsoon' : 'released',
					150
				);
				if ( ! is_wp_error( $extra_ids ) && ! empty( $extra_ids ) ) {
					$missing = array_values( array_diff( $extra_ids, $appids ) );
					if ( ! empty( $missing ) ) {
						$extra_items = $this->fetch_browse_items( array_slice( $missing, 0, 150 ), $store_lang, $country_code );
						if ( ! is_wp_error( $extra_items ) ) {
							foreach ( $extra_items as $item ) {
								$normalized = $this->normalize_item( $item, $month_start, $month_end );
								if ( null !== $normalized && ! isset( $games[ $normalized['appid'] ] ) ) {
									$games[ $normalized['appid'] ] = $normalized;
								}
							}
						}
					}
				}
			}

			$games_list = array_slice( array_values( $games ), 0, $max_games );

			$by_day  = array();
			$summary = array(
				'total_games'       => count( $games_list ),
				'deck_verified'     => 0,
				'deck_playable'     => 0,
				'deck_unsupported'  => 0,
				'deck_unknown'      => 0,
				'gamepad_supported' => 0,
				'russian_supported' => 0,
			);

			foreach ( $games_list as $game ) {
				$day = $game['release_date'];
				if ( ! isset( $by_day[ $day ] ) ) {
					$by_day[ $day ] = array();
				}
				$by_day[ $day ][] = $game;

				if ( 'verified' === $game['steam_deck'] ) {
					++$summary['deck_verified'];
				} elseif ( 'playable' === $game['steam_deck'] ) {
					++$summary['deck_playable'];
				} elseif ( 'unsupported' === $game['steam_deck'] ) {
					++$summary['deck_unsupported'];
				} else {
					++$summary['deck_unknown'];
				}

				if ( 'none' !== $game['gamepad'] ) {
					++$summary['gamepad_supported'];
				}

				if ( 'none' !== $game['russian'] ) {
					++$summary['russian_supported'];
				}
			}

			ksort( $by_day );

			$result = array(
				'year'         => $year,
				'month'        => $month,
				'days_in_mon'  => $days_in_mon,
				'source_mode'  => $source_mode,
				'generated_at' => gmdate( 'c' ),
				'cached'       => false,
				'summary'      => $summary,
				'days'         => (object) $by_day,
			);

			set_transient( $cache_key, $result, $cache_ttl * MINUTE_IN_SECONDS );

			return $result;
		} finally {
			delete_transient( $lock_key );
		}
	}

	/**
	 * Clears all cached Steam calendar transients (DB and persistent object caches).
	 *
	 * @return int Number of deleted DB option rows.
	 */
	public function clear_cache() {
		$next_ver = (int) get_option( 'nooksc_cache_version', 1 ) + 1;
		update_option( 'nooksc_cache_version', $next_ver, false );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_nooksc_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_nooksc_' ) . '%'
			)
		);

		return (int) $deleted;
	}

	/**
	 * Collects candidate Steam AppIDs for a month.
	 *
	 * @param int    $month_start UTC start timestamp.
	 * @param int    $month_end   UTC end timestamp.
	 * @param int    $target_ym   Year*12 + month for target.
	 * @param int    $now_ym      Year*12 + month for current UTC date.
	 * @param string $source_mode 'popular' or 'all'.
	 * @param int    $max_games   Maximum games to collect.
	 * @return int[]|WP_Error
	 */
	private function collect_candidate_appids( $month_start, $month_end, $target_ym, $now_ym, $source_mode, $max_games ) {
		$appids = array();
		$limit  = max( 100, min( 300, $max_games * 2 ) );

		if ( 'popular' === $source_mode ) {
			if ( $target_ym >= $now_ym && ( $target_ym - $now_ym ) <= 1 ) {
				$upcoming_pages = ( $target_ym === $now_ym ) ? 2 : 3;
				$pop_upcoming   = $this->fetch_search_appids( 'popularcomingsoon', '', $upcoming_pages, 100 );
				if ( is_wp_error( $pop_upcoming ) ) {
					return $pop_upcoming;
				}
				$appids = array_merge( $appids, $pop_upcoming );
			}

			if ( $target_ym <= $now_ym ) {
				$rel_limit  = ( $target_ym === $now_ym ) ? 100 : $limit;
				$chrono_rel = $this->collect_chronological_appids( $month_start, $month_end, 'released', $rel_limit );
				if ( ! is_wp_error( $chrono_rel ) ) {
					$appids = array_merge( $appids, $chrono_rel );
				}
			}

			if ( empty( $appids ) ) {
				$mode   = $target_ym >= $now_ym ? 'comingsoon' : 'released';
				$chrono = $this->collect_chronological_appids( $month_start, $month_end, $mode, $limit );
				if ( is_wp_error( $chrono ) ) {
					return $chrono;
				}
				$appids = array_merge( $appids, $chrono );
			}
		} else {
			$split_limit = ( $target_ym === $now_ym ) ? max( 100, (int) floor( $limit / 2 ) ) : $limit;

			if ( $target_ym >= $now_ym ) {
				$chrono = $this->collect_chronological_appids( $month_start, $month_end, 'comingsoon', $split_limit );
				if ( is_wp_error( $chrono ) ) {
					return $chrono;
				}
				$appids = array_merge( $appids, $chrono );
			}

			if ( $target_ym <= $now_ym ) {
				$chrono_rel = $this->collect_chronological_appids( $month_start, $month_end, 'released', $split_limit );
				if ( ! is_wp_error( $chrono_rel ) ) {
					$appids = array_merge( $appids, $chrono_rel );
				}
			}
		}

		$unique = array_values( array_unique( array_map( 'intval', $appids ) ) );
		return array_slice( $unique, 0, 300 );
	}

	/**
	 * Fetches multiple pages from Steam store search.
	 *
	 * @param string $filter   Steam search filter (e.g. popularcomingsoon, popularnew, comingsoon).
	 * @param string $sort_by  Steam sort_by parameter (e.g. Released_ASC, Released_DESC).
	 * @param int    $pages    Number of pages to fetch.
	 * @param int    $per_page Items per page.
	 * @return int[]|WP_Error
	 */
	private function fetch_search_appids( $filter, $sort_by, $pages, $per_page ) {
		$ids = array();
		for ( $page = 0; $page < $pages; $page++ ) {
			$res = $this->fetch_search_page( $filter, $sort_by, $page * $per_page, $per_page );
			if ( is_wp_error( $res ) ) {
				if ( empty( $ids ) ) {
					return $res;
				}
				break;
			}
			if ( empty( $res['appids'] ) ) {
				break;
			}
			$ids = array_merge( $ids, $res['appids'] );
			if ( count( $res['appids'] ) < $per_page ) {
				break;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Binary-searches chronological Steam search results to jump directly to a target month.
	 *
	 * @param int    $month_start UTC start timestamp.
	 * @param int    $month_end   UTC end timestamp.
	 * @param string $mode        'comingsoon' (Released_ASC) or 'released' (Released_DESC).
	 * @param int    $limit       Max AppIDs to collect.
	 * @return int[]|WP_Error
	 */
	private function collect_chronological_appids( $month_start, $month_end, $mode, $limit ) {
		$is_asc  = ( 'comingsoon' === $mode );
		$filter  = $is_asc ? 'comingsoon' : '';
		$sort_by = $is_asc ? 'Released_ASC' : 'Released_DESC';

		$probe = $this->fetch_search_page( $filter, $sort_by, 0, 50 );
		if ( is_wp_error( $probe ) ) {
			return $probe;
		}

		$total = isset( $probe['total_count'] ) ? (int) $probe['total_count'] : 0;
		if ( $total <= 0 ) {
			return array();
		}

		// Pad search boundaries by 1 day to account for Steam Search's Pacific timezone labels vs UTC timestamps.
		$search_start = $month_start - DAY_IN_SECONDS;
		$search_end   = $month_end + DAY_IN_SECONDS;

		$start_offset = 0;
		$last_ts      = $probe['last_ts'];

		// Determine if we need to binary-search past offset 0.
		$need_search = $is_asc
			? ( $last_ts > 0 && $last_ts < $search_start )
			: ( $last_ts > 0 && $last_ts > $search_end );

		if ( $need_search ) {
			$lo   = 0;
			$hi   = $total;
			$best = 0;

			for ( $step = 0; $step < 12 && $lo <= $hi; $step++ ) {
				$mid = (int) floor( ( $lo + $hi ) / 2 );
				$mid = (int) ( floor( $mid / 50 ) * 50 );

				$page = $this->fetch_search_page( $filter, $sort_by, $mid, 50 );
				if ( is_wp_error( $page ) || empty( $page['appids'] ) ) {
					$hi = max( 0, $mid - 50 );
					continue;
				}

				$p_first = $page['first_ts'];
				$p_last  = $page['last_ts'];

				if ( $is_asc ) {
					if ( 0 === $p_first || $p_first > $search_end ) {
						$hi = max( 0, $mid - 50 );
					} elseif ( $p_last > 0 && $p_last < $search_start ) {
						$lo   = $mid + 50;
						$best = $lo;
					} else {
						$best = $mid;
						$hi   = max( 0, $mid - 50 );
					}
				} elseif ( 0 === $p_first || $p_first < $search_start ) {
					$hi = max( 0, $mid - 50 );
				} elseif ( $p_last > 0 && $p_last > $search_end ) {
					$lo   = $mid + 50;
					$best = $lo;
				} else {
					$best = $mid;
					$hi   = max( 0, $mid - 50 );
				}
			}

			$start_offset = max( 0, $best );
		}

		$collected = array();
		$max_pages = max( 3, min( 6, (int) ceil( $limit / 50 ) ) );

		for ( $p = 0; $p < $max_pages; $p++ ) {
			$offset = $start_offset + ( $p * 50 );
			if ( 0 === $offset && 0 === $p && ! $need_search ) {
				$page = $probe;
			} else {
				$page = $this->fetch_search_page( $filter, $sort_by, $offset, 50 );
				if ( is_wp_error( $page ) ) {
					break;
				}
			}

			if ( empty( $page['appids'] ) ) {
				break;
			}

			$collected = array_merge( $collected, $page['appids'] );
			if ( count( $collected ) >= $limit ) {
				break;
			}

			if ( $is_asc && $page['last_ts'] > $search_end ) {
				break;
			}
			if ( ! $is_asc && $page['last_ts'] > 0 && $page['last_ts'] < $search_start ) {
				break;
			}
		}

		return array_slice( array_values( array_unique( $collected ) ), 0, $limit );
	}

	/**
	 * Fetches a single Steam store search results page.
	 *
	 * @param string $filter  Steam search filter.
	 * @param string $sort_by Steam sort_by.
	 * @param int    $start   Offset.
	 * @param int    $count   Number of items.
	 * @return array<string, mixed>|WP_Error
	 */
	private function fetch_search_page( $filter, $sort_by, $start, $count ) {
		$query_args = array(
			'query'        => '',
			'start'        => (int) $start,
			'count'        => (int) $count,
			'dynamic_data' => '',
			'category1'    => 998,
			'infinite'     => 1,
			'l'            => 'english',
		);

		if ( '' !== $filter ) {
			$query_args['filter'] = $filter;
		}
		if ( '' !== $sort_by ) {
			$query_args['sort_by'] = $sort_by;
		}

		$url  = add_query_arg( $query_args, self::SEARCH_URL );
		$data = $this->http_get_json( $url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$html   = isset( $data['results_html'] ) ? (string) $data['results_html'] : '';
		$appids = array();
		if ( preg_match_all( '/data-ds-appid="(\d+)"/', $html, $matches ) ) {
			$appids = array_map( 'intval', $matches[1] );
		}

		$first_ts = 0;
		$last_ts  = 0;
		if ( preg_match_all( '/search_released[^>]*>\s*([^<]*)/', $html, $dmatches ) ) {
			foreach ( $dmatches[1] as $raw_date ) {
				$ts = $this->parse_english_steam_date( trim( $raw_date ) );
				if ( $ts > 0 ) {
					if ( 0 === $first_ts ) {
						$first_ts = $ts;
					}
					$last_ts = $ts;
				}
			}
		}

		return array(
			'total_count' => isset( $data['total_count'] ) ? (int) $data['total_count'] : 0,
			'appids'      => $appids,
			'first_ts'    => $first_ts,
			'last_ts'     => $last_ts,
		);
	}

	/**
	 * Parses an English Steam release date string for chronological binary search.
	 *
	 * Supports exact dates ("Jan 12, 2027"), month+year ("January 2027"),
	 * quarter+year ("Q1 2027"), and year-only ("2027").
	 *
	 * @param string $raw Raw date text.
	 * @return int UTC timestamp or 0 if unparseable (e.g. "Coming soon", "To be announced").
	 */
	private function parse_english_steam_date( $raw ) {
		if ( '' === $raw ) {
			return 0;
		}

		// Exact date containing day and 4-digit year.
		if ( preg_match( '/\b\d{1,2}\b.*\b\d{4}\b/', $raw ) ) {
			$ts = strtotime( $raw . ' UTC' );
			return false !== $ts ? (int) $ts : 0;
		}

		// Quarter + year: "Q1 2027" -> end of that quarter.
		if ( preg_match( '/^Q([1-4])\s+(\d{4})$/i', $raw, $m ) ) {
			$end_month = (int) $m[1] * 3;
			$yr        = (int) $m[2];
			$last_day  = (int) gmdate( 't', gmmktime( 0, 0, 0, $end_month, 1, $yr ) );
			return (int) gmmktime( 23, 59, 59, $end_month, $last_day, $yr );
		}

		// Month + year: "January 2027" -> end of that month.
		if ( preg_match( '/^([A-Za-z]+)\s+(\d{4})$/', $raw, $m ) ) {
			$first = strtotime( '1 ' . $m[1] . ' ' . $m[2] . ' UTC' );
			if ( false !== $first ) {
				$yr       = (int) gmdate( 'Y', $first );
				$mo       = (int) gmdate( 'n', $first );
				$last_day = (int) gmdate( 't', $first );
				return (int) gmmktime( 23, 59, 59, $mo, $last_day, $yr );
			}
		}

		// Year only: "2027" -> end of that year.
		if ( preg_match( '/^(\d{4})$/', $raw, $m ) ) {
			return (int) gmmktime( 23, 59, 59, 12, 31, (int) $m[1] );
		}

		return 0;
	}

	/**
	 * Batch-fetches detailed game metadata from Steam IStoreBrowseService/GetItems/v1.
	 *
	 * @param int[]  $appids       List of Steam AppIDs.
	 * @param string $store_lang   Store language (russian, english, schinese).
	 * @param string $country_code Two-letter country code.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function fetch_browse_items( $appids, $store_lang, $country_code ) {
		$items  = array();
		$chunks = array_chunk( array_values( array_unique( array_map( 'intval', $appids ) ) ), 100 );

		foreach ( $chunks as $chunk ) {
			$ids = array();
			foreach ( $chunk as $aid ) {
				if ( $aid > 0 ) {
					$ids[] = array( 'appid' => $aid );
				}
			}
			if ( empty( $ids ) ) {
				continue;
			}

			$payload = array(
				'ids'          => $ids,
				'context'      => array(
					'language'     => $store_lang,
					'country_code' => $country_code,
				),
				'data_request' => array(
					'include_assets'              => true,
					'include_release'             => true,
					'include_platforms'           => true,
					'include_basic_info'          => true,
					'include_supported_languages' => true,
				),
			);

			$url  = self::BROWSE_URL . '?input_json=' . rawurlencode( wp_json_encode( $payload ) );
			$data = $this->http_get_json( $url );
			if ( is_wp_error( $data ) ) {
				if ( empty( $items ) ) {
					return $data;
				}
				continue;
			}

			if ( ! empty( $data['response']['store_items'] ) && is_array( $data['response']['store_items'] ) ) {
				$items = array_merge( $items, $data['response']['store_items'] );
			}
		}

		return $items;
	}

	/**
	 * Normalizes a single IStoreBrowseService store item into a calendar entry.
	 *
	 * @param array<string, mixed> $item        Raw store item.
	 * @param int                  $month_start UTC month start timestamp.
	 * @param int                  $month_end   UTC month end timestamp.
	 * @return array<string, mixed>|null
	 */
	private function normalize_item( $item, $month_start, $month_end ) {
		if ( empty( $item['appid'] ) || empty( $item['name'] ) ) {
			return null;
		}

		$release = isset( $item['release'] ) && is_array( $item['release'] ) ? $item['release'] : array();
		$ts      = isset( $release['steam_release_date'] ) ? (int) $release['steam_release_date'] : 0;

		if ( $ts < $month_start || $ts > $month_end ) {
			return null;
		}

		$is_coming_soon = ! empty( $release['is_coming_soon'] ) || ! empty( $item['is_coming_soon'] );
		$display_mode   = isset( $release['coming_soon_display'] ) ? (string) $release['coming_soon_display'] : '';

		// Skip vague coming-soon dates (quarter/year/TBA) that don't belong to a specific day.
		if ( $is_coming_soon && '' !== $display_mode && 'date_full' !== $display_mode ) {
			return null;
		}

		$appid = (int) $item['appid'];

		// Steam Deck compatibility.
		$deck_code = isset( $item['platforms']['steam_deck_compat_category'] )
			? (int) $item['platforms']['steam_deck_compat_category']
			: 0;
		$deck_map  = array(
			3 => 'verified',
			2 => 'playable',
			1 => 'unsupported',
			0 => 'unknown',
		);
		$deck      = isset( $deck_map[ $deck_code ] ) ? $deck_map[ $deck_code ] : 'unknown';

		// Gamepad / controller support.
		$ctrl_ids = isset( $item['categories']['controller_categoryids'] ) && is_array( $item['categories']['controller_categoryids'] )
			? array_map( 'intval', $item['categories']['controller_categoryids'] )
			: array();

		$gamepad = 'none';
		if ( in_array( self::CAT_CONTROLLER_FULL, $ctrl_ids, true ) ) {
			$gamepad = 'full';
		} elseif ( in_array( self::CAT_CONTROLLER_PARTIAL, $ctrl_ids, true ) || ! empty( array_intersect( self::CAT_CONTROLLER_DEVICES, $ctrl_ids ) ) ) {
			$gamepad = 'partial';
		}

		// Russian language support (ELanguage = 8): interface, subtitles, or full audio.
		$russian = 'none';
		if ( ! empty( $item['supported_languages'] ) && is_array( $item['supported_languages'] ) ) {
			foreach ( $item['supported_languages'] as $lang ) {
				$has_ru = ! empty( $lang['supported'] ) || ! empty( $lang['subtitles'] ) || ! empty( $lang['full_audio'] );
				if ( isset( $lang['elanguage'] ) && self::LANG_RUSSIAN === (int) $lang['elanguage'] && $has_ru ) {
					$russian = ! empty( $lang['full_audio'] ) ? 'full_audio' : 'interface';
					break;
				}
			}
		}

		// Capsule & header images.
		$assets       = isset( $item['assets'] ) && is_array( $item['assets'] ) ? $item['assets'] : array();
		$small_image  = $this->build_asset_url( $assets, 'small_capsule' );
		$header_image = $this->build_asset_url( $assets, 'header' );
		if ( '' === $small_image ) {
			$small_image = $header_image;
		}

		// Developers.
		$developers = array();
		if ( ! empty( $item['basic_info']['developers'] ) && is_array( $item['basic_info']['developers'] ) ) {
			foreach ( $item['basic_info']['developers'] as $dev ) {
				if ( ! empty( $dev['name'] ) ) {
					$developers[] = sanitize_text_field( (string) $dev['name'] );
				}
			}
		}

		$short_desc = isset( $item['basic_info']['short_description'] )
			? wp_strip_all_tags( (string) $item['basic_info']['short_description'] )
			: '';

		return array(
			'appid'             => $appid,
			'name'              => sanitize_text_field( (string) $item['name'] ),
			'url'               => sprintf( 'https://store.steampowered.com/app/%d/', $appid ),
			'release_date'      => gmdate( 'Y-m-d', $ts ),
			'release_timestamp' => $ts,
			'is_coming_soon'    => $is_coming_soon,
			'is_free'           => ! empty( $item['is_free'] ),
			'image'             => $small_image,
			'header_image'      => $header_image,
			'short_description' => $short_desc,
			'developers'        => $developers,
			'steam_deck'        => $deck,
			'steam_deck_code'   => $deck_code,
			'gamepad'           => $gamepad,
			'russian'           => $russian,
		);
	}

	/**
	 * Builds a full Steam CDN asset URL from IStoreBrowseService assets metadata.
	 *
	 * @param array<string, mixed> $assets Assets object.
	 * @param string               $key    Asset filename key (e.g. small_capsule, header).
	 * @return string
	 */
	private function build_asset_url( $assets, $key ) {
		if ( empty( $assets['asset_url_format'] ) || empty( $assets[ $key ] ) ) {
			return '';
		}
		$path = str_replace( '${FILENAME}', ltrim( (string) $assets[ $key ], '/' ), (string) $assets['asset_url_format'] );
		return self::ASSET_CDN . ltrim( $path, '/' );
	}

	/**
	 * Executes an HTTP GET request and decodes JSON.
	 *
	 * @param string $url Request URL.
	 * @return array<string, mixed>|WP_Error
	 */
	private function http_get_json( $url ) {
		$args = array(
			'timeout'    => 15,
			'user-agent' => 'WordPress/SteamCalendar ' . NOOKSC_VERSION,
			'headers'    => array(
				'Accept' => 'application/json',
			),
		);

		/**
		 * Allows intercepting Steam API HTTP GET requests (useful for testing/proxying).
		 *
		 * @param array|WP_Error|null $preempt Preemptive response or null.
		 * @param string              $url     Target URL.
		 * @param array               $args    wp_remote_get arguments.
		 */
		$response = apply_filters( 'nooksc_http_get', null, $url, $args );
		if ( null === $response ) {
			$response = wp_remote_get( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'nooksc_http_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Steam API returned HTTP %d.', 'steam-calendar' ),
					$code
				)
			);
		}

		$body = wp_remote_retrieve_body( $response );
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return new WP_Error(
				'nooksc_json_error',
				__( 'Failed to parse response from Steam API.', 'steam-calendar' )
			);
		}

		return $json;
	}
}
