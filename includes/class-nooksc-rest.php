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
		if ( ! current_user_can( 'manage_options' ) ) {
			$limited = $this->check_rate_limit();
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
		}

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
			$err_data = $data->get_error_data();
			$status   = ( is_array( $err_data ) && ! empty( $err_data['status'] ) ) ? (int) $err_data['status'] : 502;
			return new WP_Error(
				$data->get_error_code(),
				$data->get_error_message(),
				array( 'status' => $status )
			);
		}

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * Applies a lightweight per-IP fixed-window rate limit (20 requests / minute) for anonymous callers.
	 *
	 * @return true|WP_Error
	 */
	private function check_rate_limit() {
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$bucket = (int) floor( time() / MINUTE_IN_SECONDS );
		$key    = 'nooksc_rl_' . md5( $ip ) . '_' . $bucket;
		$count  = (int) get_transient( $key );

		if ( $count >= 20 ) {
			return new WP_Error(
				'nooksc_rate_limited',
				__( 'Too many requests. Please try again in a minute.', 'steam-calendar' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS + 5 );
		return true;
	}
}
