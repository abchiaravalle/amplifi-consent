<?php
/**
 * Uninstall amplifi.consent — remove all options + the consent-log table.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The amplifi.plugins suite's Consent feature reads the same settings and
// consent-log table. If it is installed with Consent switched on, leave the
// data for it.
$acconsent_suite_features = get_option( 'amplifi_plugins_enabled_features', array() );
if ( is_array( $acconsent_suite_features ) && in_array( 'consent', $acconsent_suite_features, true )
	&& file_exists( WP_PLUGIN_DIR . '/amplifi-plugins/amplifi-plugins.php' ) ) {
	return;
}

global $wpdb;

delete_option( 'acconsent_settings' );
delete_option( 'acconsent_scripts' );
delete_option( 'acconsent_cookies' );
delete_option( 'acconsent_legal' );
delete_option( 'acconsent_db_version' );
delete_option( 'acconsent_token_secret' );
delete_option( 'acconsent_suite_uninstall_hold' );
delete_site_transient( 'acconsent_update_info' );

// Drop the consent-log table.
$table = $wpdb->prefix . 'acconsent_log';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

// Clean up transients (legal-doc URL cache + rate-limit keys).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_acconsent_%' OR option_name LIKE '_transient_timeout_acconsent_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Clear the scheduled retention-purge cron event.
$ts = wp_next_scheduled( 'acconsent_daily_purge' );
if ( $ts ) {
	wp_unschedule_event( $ts, 'acconsent_daily_purge' );
}
wp_clear_scheduled_hook( 'acconsent_daily_purge' );
