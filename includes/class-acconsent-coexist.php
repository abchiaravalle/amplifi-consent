<?php
/**
 * Living alongside the amplifi.plugins suite.
 *
 * The suite has a Consent feature built from the same code and using the same
 * stored settings (the acconsent_* options and the acconsent_log table). That
 * makes moving a site from the suite to this plugin a no-op for its config,
 * but it creates one trap this class closes:
 *
 *   Deleting the suite from wp-admin runs the suite's uninstall.php, which
 *   runs the Consent feature's uninstall.php, which deletes the acconsent_*
 *   options and DROPs the acconsent_log table. Those are this plugin's live
 *   settings and consent records.
 *
 * So right before the suite's uninstall runs, the settings are copied to a
 * holding option and the log table is renamed out of the way. Once the suite
 * is gone (same request) both are put back. If the request dies part-way, the
 * next admin page load puts them back.
 *
 * @package amplifi-consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Amplifi_Consent_Coexist {

	const SUITE  = 'amplifi-plugins/amplifi-plugins.php';
	const HOLD   = 'acconsent_suite_uninstall_hold';
	const KEEP   = 'acconsent_log_keep';

	/** Options the suite's Consent uninstall deletes. */
	const OPTIONS = array(
		'acconsent_settings',
		'acconsent_scripts',
		'acconsent_cookies',
		'acconsent_legal',
		'acconsent_db_version',
		'acconsent_token_secret',
	);

	public static function init() {
		add_action( 'pre_uninstall_plugin', array( __CLASS__, 'before_suite_uninstall' ), 10, 1 );
		add_action( 'deleted_plugin', array( __CLASS__, 'restore' ), 10, 0 );
		add_action( 'admin_init', array( __CLASS__, 'heal' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** True when the suite is active with its Consent feature switched on. */
	public static function suite_consent_on() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$enabled = get_option( 'amplifi_plugins_enabled_features', array() );
		return is_plugin_active( self::SUITE ) && is_array( $enabled ) && in_array( 'consent', $enabled, true );
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::suite_consent_on() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids    = array( 'plugins', 'toplevel_page_amplifi-studio', 'amplifi-studio_page_amplifi-ac-consent', 'toplevel_page_amplifi-ac-consent' );
		if ( ! $screen || ! in_array( $screen->id, $ids, true ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'amplifi.consent is installed as its own plugin, so the Consent feature inside amplifi.plugins is idle. You can turn Consent off in amplifi.plugins. Settings are shared, so nothing changes on the site.', 'amplifi-consent' ) . '</p></div>';
	}

	/**
	 * @param string $plugin Basename of the plugin about to be uninstalled.
	 */
	public static function before_suite_uninstall( $plugin ) {
		if ( self::SUITE !== $plugin ) {
			return;
		}
		global $wpdb;

		$options = array();
		foreach ( self::OPTIONS as $name ) {
			$value = get_option( $name, null );
			if ( null !== $value ) {
				$options[ $name ] = $value;
			}
		}

		$log    = $wpdb->prefix . 'acconsent_log';
		$keep   = $wpdb->prefix . self::KEEP;
		$moved  = false;
		if ( self::table_exists( $log ) && ! self::table_exists( $keep ) ) {
			$moved = false !== $wpdb->query( "RENAME TABLE `{$log}` TO `{$keep}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		}

		update_option( self::HOLD, array( 'options' => $options, 'table' => $moved, 'time' => time() ), false );
		register_shutdown_function( array( __CLASS__, 'restore' ) );
	}

	/** Put held settings and the log table back. Safe to call repeatedly. */
	public static function restore() {
		$hold = get_option( self::HOLD );
		if ( ! is_array( $hold ) ) {
			return;
		}
		global $wpdb;

		foreach ( (array) $hold['options'] as $name => $value ) {
			if ( in_array( $name, self::OPTIONS, true ) ) {
				update_option( $name, $value );
			}
		}

		$log  = $wpdb->prefix . 'acconsent_log';
		$keep = $wpdb->prefix . self::KEEP;
		if ( self::table_exists( $keep ) ) {
			if ( self::table_exists( $log ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$log}`" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
				$wpdb->query( "DROP TABLE `{$log}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			}
			if ( ! self::table_exists( $log ) ) {
				$wpdb->query( "RENAME TABLE `{$keep}` TO `{$log}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			} else {
				// A non-empty log table appeared in between. Keep both rather than
				// merge or drop anything; leave the hold so this is visible.
				return;
			}
		}

		delete_option( self::HOLD );
	}

	/** Recover if a request died between the suite's uninstall and restore(). */
	public static function heal() {
		$hold = get_option( self::HOLD );
		if ( is_array( $hold ) && ( time() - (int) $hold['time'] ) > 60 ) {
			self::restore();
		}
	}

	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
