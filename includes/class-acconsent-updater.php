<?php
/**
 * Updates from this plugin's own GitHub releases.
 *
 * The plugin header carries `Update URI: https://github.com/abchiaravalle/amplifi-consent`,
 * which does two things in WordPress 5.8+:
 *
 *  1. WordPress stops asking WordPress.org about this slug, so a same-named
 *     .org plugin can never be offered as an "update" to these sites.
 *  2. Core calls the `update_plugins_github.com` filter for us and files the
 *     answer under `response` (update available) or `no_update` (current).
 *     Filling `no_update` is what makes the "Enable auto-updates" link show
 *     on the Plugins screen at all times, not only while an update is pending.
 *
 * Version info comes from `update.json`, attached to every release and read
 * through GitHub's `releases/latest/download/` redirect. That path is not the
 * REST API, so it is not subject to the 60-requests-per-hour unauthenticated
 * API limit that shared-IP hosts run into. Drafts and prereleases are skipped
 * by GitHub's "latest" redirect, so marking a bad release as a prerelease
 * rolls every site back to the previous stable release.
 *
 * @package amplifi-consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Amplifi_Consent_Updater {

	const REPO      = 'abchiaravalle/amplifi-consent';
	const SLUG      = 'amplifi-consent';
	const CACHE_KEY = 'acconsent_update_info';
	const CACHE_OK  = 6 * HOUR_IN_SECONDS;
	const CACHE_ERR = HOUR_IN_SECONDS;

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		// Runs after any other updater (e.g. the amplifi.plugins suite's own,
		// which matches release assets by substring) so only our own package
		// can ever be offered for this plugin.
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'guard' ), 99 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
	}

	public static function basename() {
		return plugin_basename( ACCONSENT_PLUGIN_FILE );
	}

	public static function feed_url() {
		return 'https://github.com/' . self::REPO . '/releases/latest/download/update.json';
	}

	public static function package_prefix() {
		return 'https://github.com/' . self::REPO . '/releases/download/';
	}

	/**
	 * `update_plugins_{hostname}` handler.
	 *
	 * @param array|false $update      Update data from earlier filters, or false.
	 * @param array       $plugin_data Plugin header data.
	 * @param string      $plugin_file Plugin basename.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$info = self::fetch();
		if ( ! $info ) {
			return $update;
		}
		return array(
			'slug'         => self::SLUG,
			'version'      => $info['version'],
			'url'          => 'https://github.com/' . self::REPO,
			'package'      => $info['package'],
			'requires'     => $info['requires'],
			'requires_php' => $info['requires_php'],
			'tested'       => $info['tested'],
		);
	}

	/**
	 * "View details" popup on the Plugins / Updates screens.
	 */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$info = self::fetch();
		if ( ! $info ) {
			return $result;
		}
		return (object) array(
			'name'          => 'amplifi.consent',
			'slug'          => self::SLUG,
			'version'       => $info['version'],
			'author'        => '<a href="https://amplifi.studio">amplifi.studio</a>',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => $info['requires'],
			'requires_php'  => $info['requires_php'],
			'tested'        => $info['tested'],
			'last_updated'  => $info['published'],
			'download_link' => $info['package'],
			'sections'      => array(
				'description' => '<p>' . esc_html__( 'First-party cookie consent that hard-withholds tracking scripts until the visitor accepts. GPC, CCPA opt-out, Google Consent Mode v2 and a server-side consent record.', 'amplifi-consent' ) . '</p>',
				'changelog'   => $info['changelog'] ? wp_kses_post( $info['changelog'] ) : '<p><a href="https://github.com/' . esc_attr( self::REPO ) . '/releases">' . esc_html__( 'Release notes on GitHub', 'amplifi-consent' ) . '</a></p>',
			),
		);
	}

	/**
	 * Drop any update offer for this plugin that does not point at our own
	 * release downloads.
	 */
	public static function guard( $transient ) {
		if ( is_object( $transient ) && isset( $transient->response[ self::basename() ] ) ) {
			$offer   = $transient->response[ self::basename() ];
			$package = is_object( $offer ) && isset( $offer->package ) ? (string) $offer->package : '';
			if ( 0 !== strpos( $package, self::package_prefix() ) ) {
				unset( $transient->response[ self::basename() ] );
			}
		}
		return $transient;
	}

	public static function flush() {
		delete_site_transient( self::CACHE_KEY );
	}

	/**
	 * Latest stable release info, cached. Returns false when unknown.
	 *
	 * @return array|false
	 */
	public static function fetch() {
		$force = is_admin() && isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $force ) {
			$cached = get_site_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return empty( $cached['version'] ) ? false : $cached;
			}
		}

		$info = self::parse( wp_remote_get(
			self::feed_url(),
			array(
				'timeout'    => 10,
				'user-agent' => 'amplifi.consent/' . ACCONSENT_VERSION,
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		) );

		set_site_transient( self::CACHE_KEY, $info ? $info : array( 'version' => '' ), $info ? self::CACHE_OK : self::CACHE_ERR );
		return $info;
	}

	/**
	 * Validate an update.json HTTP response. Public for tests.
	 *
	 * @param array|WP_Error $res wp_remote_get() result.
	 * @return array|false
	 */
	public static function parse( $res ) {
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || empty( $data['version'] ) || empty( $data['package'] ) ) {
			return false;
		}
		$version = (string) $data['version'];
		$package = (string) $data['package'];
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			return false;
		}
		if ( 0 !== strpos( $package, self::package_prefix() ) || '.zip' !== substr( $package, -4 ) ) {
			return false;
		}
		return array(
			'version'      => $version,
			'package'      => $package,
			'requires'     => isset( $data['requires'] ) ? (string) $data['requires'] : '',
			'requires_php' => isset( $data['requires_php'] ) ? (string) $data['requires_php'] : '',
			'tested'       => isset( $data['tested'] ) ? (string) $data['tested'] : '',
			'published'    => isset( $data['published'] ) ? (string) $data['published'] : '',
			'changelog'    => isset( $data['changelog'] ) ? (string) $data['changelog'] : '',
		);
	}
}
