<?php
/**
 * Main plugin bootstrapper.
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates plugin components.
 */
class NookSC_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Steam API client.
	 *
	 * @var NookSC_Steam_API
	 */
	private $steam_api;

	/**
	 * Returns singleton instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initializes hooks and modules.
	 */
	private function __construct() {
		$this->steam_api = new NookSC_Steam_API();

		add_action( 'init', array( $this, 'load_textdomain' ) );

		new NookSC_REST( $this->steam_api );
		new NookSC_Shortcode();

		if ( is_admin() ) {
			new NookSC_Admin( $this->steam_api );
		}
	}

	/**
	 * Loads plugin translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'steam-calendar',
			false,
			dirname( plugin_basename( NOOKSC_FILE ) ) . '/languages'
		);
	}
}
