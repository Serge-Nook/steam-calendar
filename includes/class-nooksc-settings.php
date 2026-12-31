<?php
/**
 * Plugin settings storage and defaults.
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages plugin options.
 */
class NookSC_Settings {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'nooksc_settings';

	/**
	 * Returns default option values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'source_mode'         => 'popular',
			'cache_ttl'           => 60,
			'max_per_day'         => 4,
			'max_games_per_month' => 150,
			'country_code'        => 'RU',
			'store_language'      => 'russian',
		);
	}

	/**
	 * Returns merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Returns a single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitizes submitted settings.
	 *
	 * @param mixed $raw Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $raw ) {
		$defaults = self::defaults();
		if ( ! is_array( $raw ) ) {
			return $defaults;
		}

		$source_mode = isset( $raw['source_mode'] ) ? sanitize_key( $raw['source_mode'] ) : $defaults['source_mode'];
		if ( ! in_array( $source_mode, array( 'popular', 'all' ), true ) ) {
			$source_mode = $defaults['source_mode'];
		}

		$cache_ttl = isset( $raw['cache_ttl'] ) ? absint( $raw['cache_ttl'] ) : $defaults['cache_ttl'];
		$cache_ttl = max( 5, min( 1440, $cache_ttl ) );

		$max_per_day = isset( $raw['max_per_day'] ) ? absint( $raw['max_per_day'] ) : $defaults['max_per_day'];
		$max_per_day = max( 1, min( 20, $max_per_day ) );

		$max_games = isset( $raw['max_games_per_month'] ) ? absint( $raw['max_games_per_month'] ) : $defaults['max_games_per_month'];
		$max_games = max( 30, min( 300, $max_games ) );

		$allowed_cc   = array( 'RU', 'US', 'KZ', 'DE', 'GB', 'CN' );
		$country_code = isset( $raw['country_code'] ) ? strtoupper( sanitize_text_field( $raw['country_code'] ) ) : $defaults['country_code'];
		if ( ! in_array( $country_code, $allowed_cc, true ) ) {
			$country_code = $defaults['country_code'];
		}

		$allowed_lang   = array( 'russian', 'english', 'schinese' );
		$store_language = isset( $raw['store_language'] ) ? sanitize_key( $raw['store_language'] ) : $defaults['store_language'];
		if ( ! in_array( $store_language, $allowed_lang, true ) ) {
			$store_language = $defaults['store_language'];
		}

		return array(
			'source_mode'         => $source_mode,
			'cache_ttl'           => $cache_ttl,
			'max_per_day'         => $max_per_day,
			'max_games_per_month' => $max_games,
			'country_code'        => $country_code,
			'store_language'      => $store_language,
		);
	}
}
