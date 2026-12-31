<?php
/**
 * REST API endpoint for monthly Steam releases.
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers REST routes for the Steam calendar.
 */
class NookSC_REST {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'steam-calendar/v1';

	/**
	 * Steam API client.
	 *
	 * @var NookSC_Steam_API
	 */
	private $steam_api;

	/**
	 * Constructor.
	 *
	 * @param NookSC_Steam_API $steam_api Steam API client.
	 */
	public function __construct( NookSC_Steam_API $steam_api ) {
		$this->steam_api = $steam_api;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers REST API endpoints.
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/month',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_month' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'year'          => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => (int) wp_date( 'Y' ),
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ) {
							$v = (int) $value;
							return $v >= 2003 && $v <= 2035;
						},
					),
					'month'         => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => (int) wp_date( 'n' ),
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ) {
							$v = (int) $value;
							return $v >= 1 && $v <= 12;
						},
					),
					'source'        => array(
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'force_refresh' => array(
						'type'     => 'boolean',
						'required' => false,
						'default'  => false,
					),
				),
			)
		);
	}

	/**
	 * Handles GET /steam-calendar/v1/month.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_get_month( WP_REST_Request $request ) {
		$year   = (int) $request->get_param( 'year' );
		$month  = (int) $request->get_param( 'month' );
		$source = (string) $request->get_param( 'source' );
		$force  = (bool) $request->get_param( 'force_refresh' ) && current_user_can( 'manage_options' );

		$data = $this->steam_api->get_month_games(
			$year,
			$month,
			array(
				'source_mode'   => $source,
				'force_refresh' => $force,
			)
		);

		if ( is_wp_error( $data ) ) {
			return new WP_Error(
				$data->get_error_code(),
				$data->get_error_message(),
				array( 'status' => 502 )
			);
		}

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}
}
