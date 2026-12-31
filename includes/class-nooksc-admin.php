<?php
/**
 * WordPress admin settings page.
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages the plugin settings page under Settings -> Steam Calendar.
 */
class NookSC_Admin {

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

		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_nooksc_clear_cache', array( $this, 'handle_clear_cache' ) );
	}

	/**
	 * Adds the settings submenu page.
	 */
	public function add_menu_page() {
		add_options_page(
			__( 'Steam Calendar', 'steam-calendar' ),
			__( 'Steam Calendar', 'steam-calendar' ),
			'manage_options',
			'steam-calendar',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers plugin settings.
	 */
	public function register_settings() {
		register_setting(
			'nooksc_settings_group',
			NookSC_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'NookSC_Settings', 'sanitize' ),
				'default'           => NookSC_Settings::defaults(),
			)
		);
	}

	/**
	 * Handles the Clear Cache admin POST action.
	 */
	public function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'steam-calendar' ) );
		}

		check_admin_referer( 'nooksc_clear_cache' );

		$this->steam_api->clear_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'steam-calendar',
					'cache_cleared' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = NookSC_Settings::get_all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cache_cleared = isset( $_GET['cache_cleared'] ) && '1' === $_GET['cache_cleared'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Steam Calendar', 'steam-calendar' ); ?></h1>

			<?php if ( $cache_cleared ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Steam API cache cleared.', 'steam-calendar' ); ?></p>
				</div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'Insert the calendar on any page or post using the shortcode:', 'steam-calendar' ); ?>
				<code>[steam_calendar]</code>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'nooksc_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="nooksc_source_mode"><?php esc_html_e( 'Release source', 'steam-calendar' ); ?></label>
						</th>
						<td>
							<select id="nooksc_source_mode" name="<?php echo esc_attr( NookSC_Settings::OPTION_NAME ); ?>[source_mode]">
								<option value="popular" <?php selected( $settings['source_mode'], 'popular' ); ?>>
									<?php esc_html_e( 'Popular releases (recommended)', 'steam-calendar' ); ?>
								</option>
								<option value="all" <?php selected( $settings['source_mode'], 'all' ); ?>>
									<?php esc_html_e( 'All releases chronologically', 'steam-calendar' ); ?>
								</option>
							</select>
							<p class="description">
								<?php esc_html_e( 'Popular mode prioritizes anticipated and trending Steam releases; future months automatically supplement chronologically.', 'steam-calendar' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="nooksc_max_per_day"><?php esc_html_e( 'Visible games per day cell', 'steam-calendar' ); ?></label>
						</th>
						<td>
							<input type="number" id="nooksc_max_per_day" min="1" max="20" class="small-text"
								name="<?php echo esc_attr( NookSC_Settings::OPTION_NAME ); ?>[max_per_day]"
								value="<?php echo esc_attr( (string) $settings['max_per_day'] ); ?>" />
							<p class="description">
								<?php esc_html_e( 'Additional games on the same day are accessible via the "+N more" modal.', 'steam-calendar' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="nooksc_max_games"><?php esc_html_e( 'Max games per month', 'steam-calendar' ); ?></label>
						</th>
						<td>
							<input type="number" id="nooksc_max_games" min="30" max="300" class="small-text"
								name="<?php echo esc_attr( NookSC_Settings::OPTION_NAME ); ?>[max_games_per_month]"
								value="<?php echo esc_attr( (string) $settings['max_games_per_month'] ); ?>" />
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="nooksc_cache_ttl"><?php esc_html_e( 'Cache lifetime (minutes)', 'steam-calendar' ); ?></label>
						</th>
						<td>
							<input type="number" id="nooksc_cache_ttl" min="5" max="1440" class="small-text"
								name="<?php echo esc_attr( NookSC_Settings::OPTION_NAME ); ?>[cache_ttl]"
								value="<?php echo esc_attr( (string) $settings['cache_ttl'] ); ?>" />
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="nooksc_store_language"><?php esc_html_e( 'Steam Store language', 'steam-calendar' ); ?></label>
						</th>
						<td>
							<select id="nooksc_store_language" name="<?php echo esc_attr( NookSC_Settings::OPTION_NAME ); ?>[store_language]">
								<option value="russian" <?php selected( $settings['store_language'], 'russian' ); ?>>Русский (russian)</option>
								<option value="english" <?php selected( $settings['store_language'], 'english' ); ?>>English (english)</option>
								<option value="schinese" <?php selected( $settings['store_language'], 'schinese' ); ?>>简体中文 (schinese)</option>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="nooksc_country_code"><?php esc_html_e( 'Steam Store region', 'steam-calendar' ); ?></label>
						</th>
						<td>
							<select id="nooksc_country_code" name="<?php echo esc_attr( NookSC_Settings::OPTION_NAME ); ?>[country_code]">
								<?php foreach ( array( 'RU', 'US', 'KZ', 'DE', 'GB', 'CN' ) as $cc ) : ?>
									<option value="<?php echo esc_attr( $cc ); ?>" <?php selected( $settings['country_code'], $cc ); ?>>
										<?php echo esc_html( $cc ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'Cache', 'steam-calendar' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nooksc_clear_cache" />
				<?php wp_nonce_field( 'nooksc_clear_cache' ); ?>
				<?php submit_button( __( 'Clear Steam API cache', 'steam-calendar' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'About', 'steam-calendar' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: plugin version, 2: author name, 3: author website URL */
					esc_html__( 'Steam Calendar v%1$s — Author: %2$s (%3$s)', 'steam-calendar' ),
					esc_html( NOOKSC_VERSION ),
					'Горшков Сергей Владимирович',
					'<a href="https://nookbat.ru/" target="_blank" rel="noopener noreferrer">nookbat.ru</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
