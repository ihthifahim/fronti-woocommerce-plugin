<?php
/**
 * Updates from the plugin's GitHub releases, through WordPress's own update screens. The plugin's
 * Update URI header points at GitHub, so WordPress asks this class (not WordPress.org) about it.
 *
 * @package Fronti_Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells WordPress about new releases.
 */
class Fronti_Tracking_Updater {

	const REPO      = 'ihthifahim/fronti-woocommerce-plugin';
	const ASSET     = 'fronti-tracking.zip';
	const TRANSIENT = 'fronti_tracking_release';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'forget' ), 10, 0 );
	}

	/**
	 * The latest release (version, zip, notes), asked of GitHub at most twice a day.
	 *
	 * @return array|null
	 */
	public static function latest() {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached['version'] ? $cached : null;
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'accept' => 'application/vnd.github+json' ),
			)
		);

		$release = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$json = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $json ) && ! empty( $json['tag_name'] ) && empty( $json['draft'] ) && empty( $json['prerelease'] ) ) {
				foreach ( (array) ( $json['assets'] ?? array() ) as $asset ) {
					if ( self::ASSET === ( $asset['name'] ?? '' ) ) {
						$release = array(
							'version'   => ltrim( (string) $json['tag_name'], 'v' ),
							'package'   => (string) $asset['browser_download_url'],
							'url'       => (string) $json['html_url'],
							'notes'     => (string) ( $json['body'] ?? '' ),
							'published' => (string) ( $json['published_at'] ?? '' ),
						);
					}
				}
			}
		}
		// Remember a failure too, for an hour, so a slow GitHub doesn't slow every admin page.
		set_site_transient( self::TRANSIENT, $release ? $release : array( 'version' => '' ), $release ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * WordPress asking whether there's an update for this plugin.
	 *
	 * @param array|false $update      An update found so far.
	 * @param array       $plugin_data This plugin's headers.
	 * @param string      $plugin_file This plugin's file.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( FRONTI_TRACKING_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $update;
		}
		return array(
			'slug'         => 'fronti-tracking',
			'version'      => $release['version'],
			'url'          => $release['url'],
			'package'      => version_compare( $release['version'], FRONTI_TRACKING_VERSION, '>' ) ? $release['package'] : '',
			'requires'     => '6.5',
			'requires_php' => '7.4',
		);
	}

	/**
	 * The "View details" window for this plugin.
	 *
	 * @param false|object $result What's been found so far.
	 * @param string       $action The kind of request.
	 * @param object       $args   What's asked for.
	 * @return false|object
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || 'fronti-tracking' !== $args->slug ) {
			return $result;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Fronti for WooCommerce',
			'slug'          => 'fronti-tracking',
			'version'       => $release['version'],
			'author'        => '<a href="https://fronti.io">Fronti</a>',
			'homepage'      => 'https://github.com/' . self::REPO,
			'download_link' => $release['package'],
			'requires'      => '6.5',
			'requires_php'  => '7.4',
			'last_updated'  => $release['published'],
			'sections'      => array(
				'description' => esc_html__( 'Sends your store’s visits, product views, carts and checkouts to Fronti Insights.', 'fronti-tracking' ),
				'changelog'   => wpautop( esc_html( $release['notes'] ) ),
			),
		);
	}

	/**
	 * After an update, ask GitHub again next time.
	 */
	public static function forget() {
		delete_site_transient( self::TRANSIENT );
	}
}
