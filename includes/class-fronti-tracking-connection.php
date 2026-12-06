<?php
/**
 * The connection to Fronti: the store ID and store key, checking them with Fronti, and what Fronti
 * answers (the public site key and the tracker's address). Tracking only runs while connected.
 *
 * @package Fronti_Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects, checks once a day, and disconnects.
 */
class Fronti_Tracking_Connection {

	const OPTION     = 'fronti_tracking';
	const CRON_HOOK  = 'fronti_tracking_daily_check';
	const SETTINGS   = 'admin.php?page=wc-settings&tab=integration&section=fronti';

	/**
	 * Hooks for the daily check, the plugins list link and the "not connected" notice.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'daily_check' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice_not_connected' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FRONTI_TRACKING_FILE ), array( __CLASS__, 'action_links' ) );
		// Scheduled on activation; this puts it back if something cleared it.
		if ( self::is_connected() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule_check();
		}
	}

	/**
	 * Everything saved, with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'store_id'      => '',
				'store_key'     => '',
				'site_key'      => '',
				'tracker_url'   => '',
				'business_name' => '',
				'site_name'     => '',
				'connected'     => false,
				'connected_at'  => 0,
				'checked_at'    => 0,
				'last_error'    => '',
				'track_staff'   => 'no',
			)
		);
	}

	/**
	 * Saves some settings, keeping the rest.
	 *
	 * @param array $changes What changes.
	 */
	public static function save( array $changes ) {
		update_option( self::OPTION, array_merge( self::settings(), $changes ), true );
	}

	/**
	 * Connected, with what the tracker needs.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$s = self::settings();
		return $s['connected'] && $s['site_key'] && $s['tracker_url'];
	}

	/**
	 * Calls Fronti's API from this server. Returns the answer's data, or a WP_Error with Fronti's
	 * message and code.
	 *
	 * @param string $path The path under the API, such as woocommerce/connect.
	 * @param array  $body What to send, as JSON.
	 * @return array|WP_Error
	 */
	private static function request( $path, array $body ) {
		$url      = trailingslashit( apply_filters( 'fronti_tracking_api_url', FRONTI_API_URL ) ) . $path;
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'content-type' => 'application/json',
					'accept'       => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'unreachable',
				/* translators: %s: the error from WordPress */
				sprintf( __( 'Couldn’t reach Fronti: %s. Try again in a minute.', 'fronti-tracking' ), $response->get_error_message() )
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 204 === $status ) {
			return array();
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $json ) && isset( $json['data'] ) ) {
			return $json['data'];
		}
		$code    = isset( $json['error']['code'] ) ? (string) $json['error']['code'] : 'http_' . $status;
		$message = isset( $json['error']['message'] ) ? (string) $json['error']['message'] : '';
		if ( 'validation_failed' === $code || 422 === $status ) {
			$message = __( 'The store ID or store key isn’t right. Copy both again from Fronti: Insights, then Storefront tracking.', 'fronti-tracking' );
		} elseif ( 429 === $status ) {
			$message = __( 'Too many tries. Wait a few minutes and try again.', 'fronti-tracking' );
		} elseif ( '' === $message ) {
			/* translators: %d: HTTP status code */
			$message = sprintf( __( 'Fronti couldn’t connect this store (error %d). Try again in a minute.', 'fronti-tracking' ), $status );
		}
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Is this an answer that means the details no longer work (rather than Fronti being unreachable)?
	 *
	 * @param WP_Error $error The error.
	 * @return bool
	 */
	private static function is_refusal( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		return in_array( $status, array( 400, 401, 403, 404, 422 ), true );
	}

	/**
	 * What to send when connecting or checking.
	 *
	 * @param string $store_id  The store ID.
	 * @param string $store_key The store key.
	 * @return array
	 */
	private static function payload( $store_id, $store_key ) {
		return array(
			'store_id'       => $store_id,
			'store_key'      => $store_key,
			'site_url'       => home_url( '/' ),
			'plugin_version' => FRONTI_TRACKING_VERSION,
		);
	}

	/**
	 * Saves what Fronti answered.
	 *
	 * @param array $data Fronti's answer.
	 * @return array
	 */
	private static function connected_with( array $data ) {
		$tracker = isset( $data['tracker_url'] ) ? esc_url_raw( (string) $data['tracker_url'], array( 'https', 'http' ) ) : '';
		return array(
			'site_key'      => isset( $data['site_key'] ) ? sanitize_text_field( $data['site_key'] ) : '',
			'tracker_url'   => untrailingslashit( $tracker ),
			'business_name' => isset( $data['business_name'] ) ? sanitize_text_field( $data['business_name'] ) : '',
			'site_name'     => isset( $data['site_name'] ) ? sanitize_text_field( $data['site_name'] ) : '',
			'connected'     => true,
			'checked_at'    => time(),
			'last_error'    => '',
		);
	}

	/**
	 * Connects with a store ID and key. Only saves them once Fronti says they're right.
	 *
	 * @param string $store_id  The store ID from Fronti.
	 * @param string $store_key The store key from Fronti.
	 * @return true|WP_Error
	 */
	public static function connect( $store_id, $store_key ) {
		$store_id  = preg_replace( '/[^0-9]/', '', (string) $store_id );
		$store_key = trim( (string) $store_key );
		if ( '' === $store_id || '' === $store_key ) {
			return new WP_Error( 'missing', __( 'Paste both the store ID and the store key from Fronti.', 'fronti-tracking' ) );
		}
		$data = self::request( 'woocommerce/connect', self::payload( $store_id, $store_key ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['site_key'] ) || empty( $data['tracker_url'] ) ) {
			return new WP_Error( 'incomplete', __( 'Fronti answered, but storefront tracking isn’t ready on its side yet. Try again later.', 'fronti-tracking' ) );
		}
		self::save(
			array_merge(
				self::connected_with( $data ),
				array(
					'store_id'     => $store_id,
					'store_key'    => $store_key,
					'connected_at' => time(),
				)
			)
		);
		self::schedule_check();
		return true;
	}

	/**
	 * Disconnects: tells Fronti (if it can), then forgets the key.
	 */
	public static function disconnect() {
		$s = self::settings();
		if ( $s['store_id'] && $s['store_key'] ) {
			self::request(
				'woocommerce/disconnect',
				array(
					'store_id'  => $s['store_id'],
					'store_key' => $s['store_key'],
				)
			);
		}
		self::save(
			array(
				'store_key'     => '',
				'site_key'      => '',
				'tracker_url'   => '',
				'business_name' => '',
				'site_name'     => '',
				'connected'     => false,
				'last_error'    => '',
			)
		);
		self::unschedule_check();
	}

	/**
	 * Once a day: checks the details still work, and picks up a new site key or tracker address.
	 * If Fronti refuses them (a new key was made, the site was removed, Insights was switched
	 * off), tracking stops and a notice says why. If Fronti can't be reached, tracking carries on.
	 */
	public static function daily_check() {
		$s = self::settings();
		if ( ! $s['store_id'] || ! $s['store_key'] ) {
			return;
		}
		$data = self::request( 'woocommerce/connect', self::payload( $s['store_id'], $s['store_key'] ) );
		if ( ! is_wp_error( $data ) ) {
			self::save( self::connected_with( $data ) );
			return;
		}
		if ( self::is_refusal( $data ) ) {
			self::save(
				array(
					'connected'  => false,
					'checked_at' => time(),
					'last_error' => $data->get_error_message(),
				)
			);
		} else {
			self::save( array( 'last_error' => $data->get_error_message() ) );
		}
	}

	/**
	 * The daily check.
	 */
	public static function schedule_check() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Stops the daily check.
	 */
	public static function unschedule_check() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * A Settings link beside Deactivate on the Plugins page.
	 *
	 * @param array $links The links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( self::SETTINGS ) ) . '">' . esc_html__( 'Settings', 'fronti-tracking' ) . '</a>' );
		return $links;
	}

	/**
	 * Reminds shop managers to connect, everywhere in the admin except the settings page itself.
	 */
	public static function notice_not_connected() {
		if ( self::is_connected() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which page this is.
		if ( isset( $_GET['section'] ) && 'fronti' === $_GET['section'] ) {
			return;
		}
		$s       = self::settings();
		$message = $s['last_error']
			/* translators: %s: why Fronti stopped */
			? sprintf( __( 'Fronti stopped recording visits: %s', 'fronti-tracking' ), $s['last_error'] )
			: __( 'Connect Fronti to start recording your store’s visits, carts and checkouts.', 'fronti-tracking' );
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( $message ),
			esc_url( admin_url( self::SETTINGS ) ),
			esc_html__( 'Connect Fronti', 'fronti-tracking' )
		);
	}

	/**
	 * Shown when WooCommerce isn't active.
	 */
	public static function notice_needs_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Fronti for WooCommerce needs WooCommerce. Install and activate WooCommerce to use it.', 'fronti-tracking' ) . '</p></div>';
	}
}
