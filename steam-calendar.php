<?php
/**
 * Plugin Name:       Steam Calendar
 * Plugin URI:        https://nookbat.ru/
 * Description:       Steam game release calendar for WordPress with Steam Deck compatibility, gamepad support, and Russian language badges.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Горшков Сергей Владимирович
 * Author URI:        https://nookbat.ru/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       steam-calendar
 * Domain Path:       /languages
 *
 * @package NookSteamCalendar
 */

defined( 'ABSPATH' ) || exit;

define( 'NOOKSC_VERSION', '0.1.0' );
define( 'NOOKSC_FILE', __FILE__ );
define( 'NOOKSC_DIR', plugin_dir_path( __FILE__ ) );
define( 'NOOKSC_URL', plugin_dir_url( __FILE__ ) );

require_once NOOKSC_DIR . 'includes/class-nooksc-settings.php';
require_once NOOKSC_DIR . 'includes/class-nooksc-steam-api.php';
require_once NOOKSC_DIR . 'includes/class-nooksc-rest.php';
require_once NOOKSC_DIR . 'includes/class-nooksc-shortcode.php';
require_once NOOKSC_DIR . 'includes/class-nooksc-admin.php';
require_once NOOKSC_DIR . 'includes/class-nooksc-plugin.php';

NookSC_Plugin::instance();
