<?php
/**
 * WooCommerce > Settings > Integration > Fronti: paste the store ID and store key, then Connect.
 * The details are only kept once Fronti says they're right.
 *
 * @package Fronti_Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings page.
 */
class Fronti_Tracking_Integration extends WC_Integration {

	/**
	 * Sets up the page.
	 */
	public function __construct() {
		$this->id                 = 'fronti';
		$this->method_title       = __( 'Fronti', 'fronti-tracking' );
		$this->method_description = __( 'Send your store’s visits, product views, carts and checkouts to Fronti Insights. Find the store ID and store key in Fronti under Insights, then Storefront tracking. No names, emails or addresses are sent.', 'fronti-tracking' );

		$this->init_form_fields();
		// These settings live in the plugin's own option, not WooCommerce's usual place.
		$s              = Fronti_Tracking_Connection::settings();
		$this->settings = array(
			'store_id'    => $s['store_id'],
			'store_key'   => '',
			'track_staff' => $s['track_staff'],
		);

		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * The fields.
	 */
	public function init_form_fields() {
		$connected = Fronti_Tracking_Connection::is_connected();

		$this->form_fields = array(
			'status'      => array(
				'title' => __( 'Status', 'fronti-tracking' ),
				'type'  => 'fronti_status',
			),
			'store_id'    => array(
				'title'             => __( 'Store ID', 'fronti-tracking' ),
				'type'              => 'text',
				'custom_attributes' => array(
					'inputmode'    => 'numeric',
					'autocomplete' => 'off',
				),
			),
			'store_key'   => array(
				'title'             => __( 'Store key', 'fronti-tracking' ),
				'type'              => 'password',
				'placeholder'       => $connected ? __( 'Saved. Paste a new key to replace it.', 'fronti-tracking' ) : 'frsk_…',
				'description'       => __( 'Starts with frsk_. Fronti shows it once, when it’s made.', 'fronti-tracking' ),
				'custom_attributes' => array( 'autocomplete' => 'off' ),
			),
			'track_staff' => array(
				'title'       => __( 'Shop staff', 'fronti-tracking' ),
				'type'        => 'checkbox',
				'label'       => __( 'Record visits from logged-in shop managers and admins too', 'fronti-tracking' ),
				'description' => __( 'Off by default, so your own testing doesn’t show up in your reports.', 'fronti-tracking' ),
				'default'     => 'no',
			),
		);
	}

	/**
	 * The connection, as a row of the settings table.
	 *
	 * @param string $key  The field's key.
	 * @param array  $data The field.
	 * @return string
	 */
	public function generate_fronti_status_html( $key, $data ) {
		$s = Fronti_Tracking_Connection::settings();
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
			<td class="forminp">
				<?php if ( Fronti_Tracking_Connection::is_connected() ) : ?>
					<p>
						<mark class="yes" style="background:none;color:#008a20;font-weight:600">&#10003; <?php esc_html_e( 'Connected', 'fronti-tracking' ); ?></mark>
						<?php
						if ( $s['business_name'] ) {
							/* translators: %s: the business's name in Fronti */
							echo ' ' . esc_html( sprintf( __( 'to %s', 'fronti-tracking' ), $s['business_name'] ) );
						}
						?>
					</p>
					<p class="description">
						<?php
						if ( $s['checked_at'] ) {
							/* translators: %s: how long ago */
							echo esc_html( sprintf( __( 'Last checked with Fronti %s ago. Visits are being recorded.', 'fronti-tracking' ), human_time_diff( $s['checked_at'] ) ) );
						}
						?>
					</p>
				<?php else : ?>
					<p><mark class="no" style="background:none;color:#b32d2e;font-weight:600"><?php esc_html_e( 'Not connected', 'fronti-tracking' ); ?></mark></p>
					<p class="description">
						<?php
						echo $s['last_error']
							? esc_html( $s['last_error'] )
							: esc_html__( 'Paste the store ID and store key from Fronti, then choose Connect. Nothing is recorded until then.', 'fronti-tracking' );
						?>
					</p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * The page, with Connect (or Save and Disconnect) in place of WooCommerce's Save button.
	 */
	public function admin_options() {
		// WooCommerce's own switch for its Save button; this page has Connect and Disconnect instead.
		$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

		$connected = Fronti_Tracking_Connection::is_connected();
		parent::admin_options();
		?>
		<p class="submit">
			<?php if ( $connected ) : ?>
				<button type="submit" name="save" value="save" class="button-primary woocommerce-save-button"><?php esc_html_e( 'Save changes', 'fronti-tracking' ); ?></button>
				<button type="submit" name="save" value="disconnect" class="button" onclick="return confirm('<?php echo esc_js( __( 'Disconnect Fronti? Visits stop being recorded until you connect again.', 'fronti-tracking' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'fronti-tracking' ); ?></button>
			<?php else : ?>
				<button type="submit" name="save" value="connect" class="button-primary woocommerce-save-button"><?php esc_html_e( 'Connect', 'fronti-tracking' ); ?></button>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Saving: Disconnect, or connect with the details pasted (checked with Fronti first).
	 * WooCommerce has checked the form's nonce before calling this.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its settings nonce before this runs.
		$action = isset( $_POST['save'] ) ? sanitize_key( wp_unslash( $_POST['save'] ) ) : 'save';

		$field = function ( $name ) {
			$key = $this->get_field_key( $name );
			return isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : '';
		};

		$track_staff = isset( $_POST[ $this->get_field_key( 'track_staff' ) ] ) ? 'yes' : 'no';
		// phpcs:enable

		if ( 'disconnect' === $action ) {
			Fronti_Tracking_Connection::disconnect();
			WC_Admin_Settings::add_message( __( 'Disconnected from Fronti. Visits are no longer recorded.', 'fronti-tracking' ) );
			return true;
		}

		Fronti_Tracking_Connection::save( array( 'track_staff' => $track_staff ) );
		$s         = Fronti_Tracking_Connection::settings();
		$store_id  = $field( 'store_id' );
		$store_key = $field( 'store_key' );

		// Connected and nothing new pasted: only the other settings changed.
		if ( Fronti_Tracking_Connection::is_connected() && '' === $store_key && $store_id === $s['store_id'] ) {
			return true;
		}
		// A new store ID without a key: the saved key belongs to the old ID.
		if ( '' === $store_key && $store_id === $s['store_id'] ) {
			$store_key = $s['store_key'];
		}

		$result = Fronti_Tracking_Connection::connect( $store_id, $store_key );
		if ( is_wp_error( $result ) ) {
			WC_Admin_Settings::add_error( $result->get_error_message() );
			$this->settings['store_id'] = $store_id;
			return false;
		}
		$s = Fronti_Tracking_Connection::settings();
		WC_Admin_Settings::add_message(
			$s['business_name']
				/* translators: %s: the business's name in Fronti */
				? sprintf( __( 'Connected to %s. Visits are now recorded in Fronti.', 'fronti-tracking' ), $s['business_name'] )
				: __( 'Connected. Visits are now recorded in Fronti.', 'fronti-tracking' )
		);
		$this->settings['store_id'] = $store_id;
		$this->init_form_fields();
		return true;
	}
}
