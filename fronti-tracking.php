<?php
/**
 * Plugin Name:       Fronti for WooCommerce
 * Plugin URI:        https://github.com/ihthifahim/fronti-woocommerce-plugin
 * Description:       Sends your store's visits, product views, carts and checkouts to Fronti Insights. Connect it with the store ID and store key from Fronti. No names, emails or addresses are sent.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Fronti
 * Author URI:        https://fronti.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fronti-tracking
 * Update URI:        https://github.com/ihthifahim/fronti-woocommerce-plugin
 * WC requires at least: 8.0
 * WC tested up to:   10.3
 *
 * @package Fronti_Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FRONTI_TRACKING_VERSION', '1.0.0' );
define( 'FRONTI_TRACKING_FILE', __FILE__ );
define( 'FRONTI_TRACKING_DIR', plugin_dir_path( __FILE__ ) );

// Where the plugin connects. Set FRONTI_API_URL in wp-config.php only to test against another Fronti.
if ( ! defined( 'FRONTI_API_URL' ) ) {
	define( 'FRONTI_API_URL', 'https://admin.fronti.io/api' );
}

require_once FRONTI_TRACKING_DIR . 'includes/class-fronti-tracking-connection.php';
require_once FRONTI_TRACKING_DIR . 'includes/class-fronti-tracking-frontend.php';
require_once FRONTI_TRACKING_DIR . 'includes/class-fronti-tracking-updater.php';

// Works with WooCommerce's order tables (HPOS) and its cart and checkout blocks.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

// The settings page lives in WooCommerce > Settings > Integration > Fronti.
add_filter(
	'woocommerce_integrations',
	function ( $integrations ) {
		require_once FRONTI_TRACKING_DIR . 'includes/class-fronti-tracking-integration.php';
		$integrations[] = 'Fronti_Tracking_Integration';
		return $integrations;
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( 'Fronti_Tracking_Connection', 'notice_needs_woocommerce' ) );
			return;
		}
		Fronti_Tracking_Frontend::init();
		Fronti_Tracking_Connection::init();
	}
);

Fronti_Tracking_Updater::init();

register_activation_hook( __FILE__, array( 'Fronti_Tracking_Connection', 'schedule_check' ) );
register_deactivation_hook( __FILE__, array( 'Fronti_Tracking_Connection', 'unschedule_check' ) );
