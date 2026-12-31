<?php
/**
 * Plugin uninstall handler.
 *
 * @package NookSteamCalendar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'nooksc_settings' );
delete_option( 'nooksc_cache_version' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_nooksc_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_nooksc_' ) . '%'
	)
);
