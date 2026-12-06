<?php
/**
 * Deleting the plugin: forget the store key and settings, and stop the daily check.
 *
 * @package Fronti_Tracking
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'fronti_tracking' );
delete_site_transient( 'fronti_tracking_release' );
wp_clear_scheduled_hook( 'fronti_tracking_daily_check' );
