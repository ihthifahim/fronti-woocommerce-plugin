<?php
/**
 * For the end-to-end test only: stands in for Fronti's API (https://fronti.test/api), answering
 * like the real one. Store ID 1001 with key frsk_good... connects; anything else is refused.
 * Set the option fronti_e2e_refuse to make the daily check fail as if a new key had been made.
 *
 * @package Fronti_Tracking
 */

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( 0 !== strpos( $url, 'https://fronti.test/api/' ) ) {
			return $pre;
		}
		$body  = json_decode( $args['body'], true );
		$reply = function ( $status, $data ) {
			return array(
				'headers'  => array( 'content-type' => 'application/json' ),
				'body'     => null === $data ? '' : wp_json_encode( $data ),
				'response' => array(
					'code'    => $status,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		$good = '1001' === ( $body['store_id'] ?? '' )
			&& 'frsk_good' . str_repeat( 'k', 40 ) === ( $body['store_key'] ?? '' )
			&& ! get_option( 'fronti_e2e_refuse' );
		update_option( 'fronti_e2e_last_request', array( 'url' => $url, 'body' => $body ) );
		if ( ! $good ) {
			return $reply(
				401,
				array(
					'error' => array(
						'code'    => 'invalid_store_key',
						'message' => 'The store ID or store key isn’t right.',
					),
				)
			);
		}
		if ( str_ends_with( $url, '/woocommerce/disconnect' ) ) {
			return $reply( 204, null );
		}
		return $reply(
			200,
			array(
				'data' => array(
					'store_id'      => '1001',
					'site_key'      => 'fr_e2etestsitekey123456',
					'tracker_url'   => 'https://collect.fronti.test',
					'business_name' => 'E2E Shop',
					'site_name'     => 'E2E Woo',
				),
			)
		);
	},
	10,
	3
);
