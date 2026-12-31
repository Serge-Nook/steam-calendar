<?php
/**
 * Shortcode and Gutenberg block registration for the Steam Calendar.
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Steam game release calendar container and enqueues assets.
 */
class NookSC_Shortcode {

	/**
	 * Tracks whether assets have been registered.
	 *
	 * @var bool
	 */
	private $assets_registered = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcode_and_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Registers shortcodes and dynamic Gutenberg block.
	 */
	public function register_shortcode_and_block() {
		add_shortcode( 'steam_calendar', array( $this, 'render_shortcode' ) );
		add_shortcode( 'nook_steam_calendar', array( $this, 'render_shortcode' ) );

		if ( function_exists( 'register_block_type' ) ) {
			wp_register_script(
				'nooksc-block-editor',
				NOOKSC_URL . 'assets/js/block.js',
				array( 'wp-blocks', 'wp-element', 'wp-block-editor' ),
				NOOKSC_VERSION,
				true
			);
			wp_localize_script(
				'nooksc-block-editor',
				'nookscBlock',
				array(
					'title' => __( 'Steam Calendar', 'steam-calendar' ),
				)
			);

			register_block_type(
				'steam-calendar/calendar',
				array(
					'api_version'     => 2,
					'title'           => __( 'Steam Calendar', 'steam-calendar' ),
					'category'        => 'widgets',
					'icon'            => 'calendar-alt',
					'editor_script'   => 'nooksc-block-editor',
					'render_callback' => array( $this, 'render_block' ),
					'attributes'      => array(
						'month'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'maxPerDay' => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'source'    => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				)
			);
		}
	}

	/**
	 * Registers frontend CSS and JS assets.
	 */
	public function register_assets() {
		if ( $this->assets_registered ) {
			return;
		}
		$this->assets_registered = true;

		wp_register_style(
			'nooksc-calendar',
			NOOKSC_URL . 'assets/css/calendar.css',
			array(),
			NOOKSC_VERSION
		);

		wp_register_script(
			'nooksc-calendar',
			NOOKSC_URL . 'assets/js/calendar.js',
			array(),
			NOOKSC_VERSION,
			true
		);

		wp_localize_script(
			'nooksc-calendar',
			'nookscConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( NookSC_REST::REST_NAMESPACE . '/month' ) ),
				'today'   => wp_date( 'Y-m-d' ),
				'i18n'    => array(
					'months'          => array(
						__( 'January', 'steam-calendar' ),
						__( 'February', 'steam-calendar' ),
						__( 'March', 'steam-calendar' ),
						__( 'April', 'steam-calendar' ),
						__( 'May', 'steam-calendar' ),
						__( 'June', 'steam-calendar' ),
						__( 'July', 'steam-calendar' ),
						__( 'August', 'steam-calendar' ),
						__( 'September', 'steam-calendar' ),
						__( 'October', 'steam-calendar' ),
						__( 'November', 'steam-calendar' ),
						__( 'December', 'steam-calendar' ),
					),
					'weekdays'        => array(
						__( 'Mon', 'steam-calendar' ),
						__( 'Tue', 'steam-calendar' ),
						__( 'Wed', 'steam-calendar' ),
						__( 'Thu', 'steam-calendar' ),
						__( 'Fri', 'steam-calendar' ),
						__( 'Sat', 'steam-calendar' ),
						__( 'Sun', 'steam-calendar' ),
					),
					'prevMonth'       => __( 'Previous month', 'steam-calendar' ),
					'nextMonth'       => __( 'Next month', 'steam-calendar' ),
					'today'           => __( 'Today', 'steam-calendar' ),
					'loading'         => __( 'Loading Steam releases...', 'steam-calendar' ),
					'errorTitle'      => __( 'Could not load Steam data.', 'steam-calendar' ),
					'retry'           => __( 'Retry', 'steam-calendar' ),
					'noGamesMonth'    => __( 'No releases found for this month with the selected filters.', 'steam-calendar' ),
					/* translators: %d: number of additional games on a day */
					'moreGames'       => __( '+%d more', 'steam-calendar' ),
					'openOnSteam'     => __( 'Open on Steam', 'steam-calendar' ),
					'close'           => __( 'Close', 'steam-calendar' ),
					'free'            => __( 'Free', 'steam-calendar' ),
					/* translators: %d: total number of game releases in the month */
					'gamesCount'      => __( 'Releases: %d', 'steam-calendar' ),
					'filterAll'       => __( 'All', 'steam-calendar' ),
					'filterDeck'      => __( 'Steam Deck', 'steam-calendar' ),
					'filterGamepad'   => __( 'Gamepad', 'steam-calendar' ),
					'filterRussian'   => __( 'Russian', 'steam-calendar' ),
					'deckVerified'    => __( 'Steam Deck: Verified', 'steam-calendar' ),
					'deckPlayable'    => __( 'Steam Deck: Playable', 'steam-calendar' ),
					'deckUnsupported' => __( 'Steam Deck: Unsupported', 'steam-calendar' ),
					'deckUnknown'     => __( 'Steam Deck: Unknown', 'steam-calendar' ),
					'gamepadFull'     => __( 'Full controller support', 'steam-calendar' ),
					'gamepadPartial'  => __( 'Partial controller support', 'steam-calendar' ),
					'gamepadNone'     => __( 'No controller support listed', 'steam-calendar' ),
					'ruAudio'         => __( 'Russian: interface, subtitles & full audio', 'steam-calendar' ),
					'ruInterface'     => __( 'Russian: interface / subtitles', 'steam-calendar' ),
					'ruNone'          => __( 'Russian language not listed', 'steam-calendar' ),
					'legendTitle'     => __( 'Legend:', 'steam-calendar' ),
				),
			)
		);
	}

	/**
	 * Renders the shortcode output.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$settings = NookSC_Settings::get_all();
		$atts     = shortcode_atts(
			array(
				'month'       => '',
				'max_per_day' => $settings['max_per_day'],
				'source'      => $settings['source_mode'],
			),
			$atts,
			'steam_calendar'
		);

		return $this->render_calendar_html(
			(string) $atts['month'],
			(int) $atts['max_per_day'],
			(string) $atts['source']
		);
	}

	/**
	 * Renders the dynamic Gutenberg block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$settings    = NookSC_Settings::get_all();
		$month       = isset( $attributes['month'] ) ? (string) $attributes['month'] : '';
		$max_per_day = ! empty( $attributes['maxPerDay'] ) ? (int) $attributes['maxPerDay'] : (int) $settings['max_per_day'];
		$source      = ! empty( $attributes['source'] ) ? (string) $attributes['source'] : (string) $settings['source_mode'];

		return $this->render_calendar_html( $month, $max_per_day, $source );
	}

	/**
	 * Outputs the calendar root markup and enqueues frontend assets.
	 *
	 * @param string $month_attr  Optional YYYY-MM string.
	 * @param int    $max_per_day Max visible games per day cell.
	 * @param string $source      Data source mode ('popular' or 'all').
	 * @return string
	 */
	private function render_calendar_html( $month_attr, $max_per_day, $source ) {
		if ( ! $this->assets_registered ) {
			$this->register_assets();
		}

		wp_enqueue_style( 'nooksc-calendar' );
		wp_enqueue_script( 'nooksc-calendar' );

		$year  = (int) wp_date( 'Y' );
		$month = (int) wp_date( 'n' );

		if ( preg_match( '/^(\d{4})-(\d{1,2})$/', trim( $month_attr ), $m ) ) {
			$parsed_y = (int) $m[1];
			$parsed_m = (int) $m[2];
			if ( $parsed_y >= 2003 && $parsed_y <= 2035 && $parsed_m >= 1 && $parsed_m <= 12 ) {
				$year  = $parsed_y;
				$month = $parsed_m;
			}
		}

		$max_per_day = max( 1, min( 20, $max_per_day ) );
		$source      = in_array( $source, array( 'popular', 'all' ), true ) ? $source : 'popular';

		return sprintf(
			'<div class="nooksc-calendar" data-year="%1$d" data-month="%2$d" data-max-per-day="%3$d" data-source="%4$s"><noscript>%5$s</noscript></div>',
			$year,
			$month,
			$max_per_day,
			esc_attr( $source ),
			esc_html__( 'Please enable JavaScript to view the Steam release calendar.', 'steam-calendar' )
		);
	}
}
