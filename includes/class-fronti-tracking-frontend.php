<?php
/**
 * The storefront: describes each page for the tracker (window.frontiPage) and adds the tracker
 * script, only while connected. Only ids and amounts are sent, never names, emails or addresses.
 * Consent: where the site uses the WP Consent API, the script waits for statistics consent.
 *
 * @package Fronti_Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the tracker to the store's pages.
 */
class Fronti_Tracking_Frontend {

	const SESSION_KEY = 'fronti_added';
	const MAX_QUEUED  = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 20 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'remember_add' ), 10, 4 );
		// Tells consent plugins that use the WP Consent API this plugin follows it.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( FRONTI_TRACKING_FILE ), '__return_true' );
	}

	/**
	 * Whether this page view should be recorded.
	 *
	 * @return bool
	 */
	public static function should_track() {
		if ( ! Fronti_Tracking_Connection::is_connected() ) {
			return false;
		}
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || is_preview() || is_customize_preview() ) {
			return false;
		}
		$s = Fronti_Tracking_Connection::settings();
		if ( 'yes' !== $s['track_staff'] && is_user_logged_in() && current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		return (bool) apply_filters( 'fronti_tracking_should_track', true );
	}

	/**
	 * Something went into the cart. Ajax adds are seen by the script in the browser (WooCommerce's
	 * added_to_cart event), so only the others are kept here: a product page's form (the page
	 * reloads) and the cart and checkout blocks (WooCommerce's Store API). The next page lists them.
	 *
	 * @param string $cart_item_key The cart line.
	 * @param int    $product_id    The product.
	 * @param int    $quantity      How many.
	 * @param int    $variation_id  The variation, if any.
	 */
	public static function remember_add( $cart_item_key, $product_id, $quantity, $variation_id = 0 ) {
		if ( wp_doing_ajax() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		$queue   = WC()->session->get( self::SESSION_KEY, array() );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = array(
			'id'         => wp_generate_uuid4(),
			'product_id' => (string) $product_id,
			'variant_id' => $variation_id ? (string) $variation_id : '',
			'quantity'   => (int) $quantity,
			'value'      => $product ? (string) wc_format_decimal( wc_get_price_to_display( $product ) * (int) $quantity, 2 ) : '',
			'currency'   => get_woocommerce_currency(),
		);
		WC()->session->set( self::SESSION_KEY, array_slice( $queue, -self::MAX_QUEUED ) );
	}

	/**
	 * Adds waiting to be reported, emptied once read.
	 *
	 * @return array
	 */
	private static function take_added() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$queue = WC()->session->get( self::SESSION_KEY, array() );
		if ( ! empty( $queue ) ) {
			WC()->session->set( self::SESSION_KEY, array() );
		}
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * What kind of page this is. Only ids and amounts.
	 *
	 * @return array
	 */
	public static function page() {
		$currency = get_woocommerce_currency();

		$page = array(
			'currency'    => $currency,
			'cart_events' => 'server',
		);

		$cart_total = function () {
			return WC()->cart ? (string) WC()->cart->get_total( 'edit' ) : '';
		};

		if ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$page = array_merge(
					$page,
					array(
						'type'       => 'product',
						'product_id' => (string) $product->get_id(),
						'value'      => (string) wc_get_price_to_display( $product ),
					)
				);
			}
		} elseif ( is_product_category() || is_product_tag() ) {
			$page = array_merge(
				$page,
				array(
					'type'          => 'collection',
					'collection_id' => (string) get_queried_object_id(),
				)
			);
		} elseif ( is_search() ) {
			$page = array_merge(
				$page,
				array(
					'type'   => 'search',
					'search' => get_search_query(),
				)
			);
		} elseif ( is_order_received_page() ) {
			global $wp;
			$order_id = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
			$order    = $order_id ? wc_get_order( $order_id ) : null;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key in the address is the check.
			$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
			// Only for the shopper who placed it: the order key in the address matches.
			if ( $order && $key && hash_equals( $order->get_order_key(), $key ) ) {
				$page = array_merge(
					$page,
					array(
						'type'     => 'order',
						'order_id' => (string) $order->get_id(),
						'value'    => (string) $order->get_total(),
						'currency' => $order->get_currency(),
					)
				);
			}
		} elseif ( is_checkout() ) {
			$page = array_merge(
				$page,
				array(
					'type'  => 'checkout',
					'value' => $cart_total(),
				)
			);
		} elseif ( is_cart() ) {
			$page = array_merge(
				$page,
				array(
					'type'  => 'cart',
					'value' => $cart_total(),
				)
			);
		}

		$added = self::take_added();
		if ( $added ) {
			$page['added'] = $added;
		}
		return apply_filters( 'fronti_tracking_page', $page );
	}

	/**
	 * The page's details and the tracker script, in the page's head.
	 */
	public static function head() {
		if ( ! self::should_track() ) {
			return;
		}
		$s = Fronti_Tracking_Connection::settings();
		echo '<script>window.frontiPage = ' . wp_json_encode( self::page() ) . ";</script>\n";
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the tracker reads its own data-key attribute.
		echo '<script src="' . esc_url( $s['tracker_url'] . '/f.js' ) . '" data-key="' . esc_attr( $s['site_key'] ) . "\" async></script>\n";
	}
}
