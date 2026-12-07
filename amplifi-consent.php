<?php
/**
 * Plugin Name:       amplifi.consent
 * Plugin URI:        https://github.com/abchiaravalle/amplifi-consent
 * Description:       First-party cookie consent that hard-withholds tracking scripts until the visitor accepts. GPC, CCPA opt-out, Google Consent Mode v2 and a server-side consent record.
 * Version:           3.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            amplifi.studio
 * Author URI:        https://amplifi.studio
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       amplifi-consent
 * Domain Path:       /languages
 * Update URI:        https://github.com/abchiaravalle/amplifi-consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Another copy of amplifi.consent already loaded (normally the Consent feature
// of the amplifi.plugins suite, e.g. when the suite is network-activated on a
// multisite and so loads before this plugin). Stay idle and say so.
if ( defined( 'ACCONSENT_VERSION' ) ) {
	add_action( 'admin_notices', function () {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'amplifi.consent is idle because another copy of it (the Consent feature of the amplifi.plugins suite) loaded first. Turn off Consent in the suite to use this plugin.', 'amplifi-consent' ) . '</p></div>';
	} );
	return;
}
define( 'ACCONSENT_VERSION', '3.4.0' );
define( 'ACCONSENT_STANDALONE', true );
define( 'ACCONSENT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACCONSENT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ACCONSENT_PLUGIN_FILE', __FILE__ );

// Core classes.
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-store.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-consent-log.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-webhook.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-frontend.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-admin.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-rest.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-updater.php';
require_once ACCONSENT_PLUGIN_DIR . 'includes/class-acconsent-coexist.php';

class Amplifi_Consent {

	/** @var Amplifi_Consent|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Admin page. When the amplifi.plugins suite is also active, sit under its
		// amplifi.studio menu like every other amplifi tool; otherwise add our own
		// top-level menu. Both use the page slug amplifi-ac-consent, so links and
		// bookmarks are the same either way.
		if ( function_exists( 'amplifi_register_plugin' ) ) {
			amplifi_register_plugin(
				'ac-consent',
				'Consent',
				'First-party cookie consent that hard-withholds tracking scripts until the visitor accepts.',
				ACCONSENT_VERSION,
				ACCONSENT_PLUGIN_FILE,
				array( 'Amplifi_Consent_Admin', 'render_main_page' )
			);
		} else {
			add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( ACCONSENT_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );

		// Subsystems.
		Amplifi_Consent_Frontend::init();
		Amplifi_Consent_Admin::init();
		Amplifi_Consent_Rest::init();
		Amplifi_Consent_Updater::init();
		Amplifi_Consent_Coexist::init();

		// Load translations. Required because this plugin ships via GitHub /
		// the amplifi.studio updater, NOT wp.org, so the .org language-pack
		// auto-loader doesn't apply; without this an operator's .mo in
		// wp-content/languages/plugins/ won't load on the 6.0 minimum target.
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );

		// Create/upgrade the consent-log table on a version bump (covers sites
		// that updated the plugin without re-running the activation hook). Runs on
		// `init` (not just admin_init) so front-end-only / headless sites that
		// rarely load wp-admin still get the schema migration — otherwise a
		// post-update /consent write could hit a missing column and silently 404.
		// Cheap: maybe_upgrade short-circuits on a single option compare.
		add_action( 'init', array( 'Amplifi_Consent_Log', 'maybe_upgrade' ) );

		// Daily retention purge (no-op unless retention_days > 0).
		add_action( 'acconsent_daily_purge', array( 'Amplifi_Consent_Log', 'purge_expired' ) );
		if ( ! wp_next_scheduled( 'acconsent_daily_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'acconsent_daily_purge' );
		}
	}

	/** Top-level admin menu, used when the amplifi.plugins suite is not active. */
	public static function register_menu() {
		add_menu_page(
			__( 'amplifi.consent', 'amplifi-consent' ),
			__( 'Consent', 'amplifi-consent' ),
			'manage_options',
			'amplifi-ac-consent',
			array( 'Amplifi_Consent_Admin', 'render_main_page' ),
			'dashicons-shield-alt',
			81
		);
	}

	/** "Settings" link on the Plugins screen. */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=amplifi-ac-consent' ) ) . '">' . esc_html__( 'Settings', 'amplifi-consent' ) . '</a>' );
		return $links;
	}

	/** Load the plugin's translations from /languages. */
	public static function load_textdomain() {
		load_plugin_textdomain( 'amplifi-consent', false, dirname( plugin_basename( ACCONSENT_PLUGIN_FILE ) ) . '/languages' );
	}
}

register_activation_hook( ACCONSENT_PLUGIN_FILE, array( 'Amplifi_Consent_Store', 'activate' ) );

// On deactivation, unschedule the daily purge so no orphan cron event lingers
// for a deactivated-but-not-deleted plugin. (Uninstall also clears it.)
register_deactivation_hook( ACCONSENT_PLUGIN_FILE, function () {
	wp_clear_scheduled_hook( 'acconsent_daily_purge' );
} );

add_action( 'plugins_loaded', array( 'Amplifi_Consent', 'instance' ) );
