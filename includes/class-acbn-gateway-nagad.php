<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
class WC_Gateway_ACBN_Nagad_Auto extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'acbn_nagad_auto';
		$this->method_title       = 'Nagad Auto Verify';
		$this->method_description = 'Accept Nagad Send Money/Cash Out/Payment and auto-verify Transaction ID (TxnID) and Exact Amount via SMS webhook.';
		$this->has_fields         = true;

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title', 'Nagad (Instant Auto Verify)' );
		$this->description = $this->get_option( 'description', 'Click Place Order to open the Nagad payment popup and complete your payment within 10 minutes.' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );
	}

	public function get_icon() {
		return ACBN_MFS_Core::get_provider_logo_html( 'nagad', 24 );
	}

	public function init_form_fields() {
		$this->form_fields = [
			'enabled'            => [
				'title'   => 'Enable/Disable',
				'type'    => 'checkbox',
				'label'   => 'Enable Nagad Auto Verify Payment',
				'default' => 'yes',
			],
			'title'              => [
				'title'   => 'Checkout Title',
				'type'    => 'text',
				'default' => 'Nagad (Instant Auto Verify)',
			],
			'account_number'     => [
				'title'       => 'Your Nagad Account Number',
				'type'        => 'text',
				'description' => 'Customers will send money to this Nagad number.',
				'default'     => '018XXXXXXXX',
			],
			'account_type'       => [
				'title'   => 'Nagad Account Type',
				'type'    => 'select',
				'options' => [
					'Personal' => 'Personal (Send Money)',
					'Agent'    => 'Agent (Cash Out)',
					'Merchant' => 'Merchant (Payment)',
				],
				'default' => 'Personal',
			],
			'cashout_enabled'    => [
				'title'       => 'Nagad Cash Out Charge',
				'type'        => 'checkbox',
				'label'       => 'Apply Cash Out Charge as "Payment Gateway Fee"',
				'description' => 'If checked, adds the percentage fee below to the customer order total as "Payment Gateway Fee".',
				'default'     => 'no',
			],
			'cashout_percent'    => [
				'title'             => 'Cash Out Charge Percentage (%)',
				'type'              => 'number',
				'custom_attributes' => [
					'step' => '0.01',
					'min'  => '0',
					'max'  => '50',
				],
				'description'       => 'Default: 1.50% (Tk 15.00 per 1,000 Tk).',
				'default'           => '1.50',
			],
			'bg_color'           => [
				'title'       => 'Payment Modal Background Color',
				'type'        => 'color',
				'description' => 'Default Nagad orange: #F26522',
				'default'     => '#F26522',
			],
			'description'        => [
				'title'       => 'Checkout Box Description',
				'type'        => 'textarea',
				'description' => 'Shown under the Nagad radio button on the checkout page before clicking Place Order.',
				'default'     => 'Click Place Order to open the Nagad payment popup. Complete your payment within 10 minutes for instant verification.',
			],
			'modal_instructions' => [
				'title'       => 'Payment Popup Instructions',
				'type'        => 'textarea',
				'css'         => 'min-height: 110px;',
				'description' => 'Step-by-step instructions shown inside the Nagad payment popup. Placeholders: {number}, {amount}, {action}, {ussd}',
				'default'     => "1. Open your Nagad App or dial {ussd}.\n2. Choose {action} and enter {number}.\n3. Send the exact amount of Tk {amount}.\n4. Paste your Nagad TxnID below within 10 minutes.",
			],
		];
	}

	public function payment_fields() {
		$cfg = ACBN_MFS_Core::instance()->get_gateway_config( 'nagad' );
		$bg  = $cfg['bg_color'];
		echo '<div style="background:#F8FAFC; border-left:4px solid ' . esc_attr( $bg ) . '; color:#1E293B; padding:12px 14px; border-radius:6px; font-size:13.5px; line-height:1.5;">';
		echo wp_kses_post( wpautop( $this->description ) );
		echo '</div>';
		echo '<input type="hidden" name="nagad_trx_id" id="nagad_trx_id" value="" />';
	}

	public function validate_fields() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce checkout handler.
		$trx_id = sanitize_text_field( wp_unslash( $_POST['nagad_trx_id'] ?? '' ) );
		return ACBN_MFS_Core::validate_checkout_fields( 'nagad', $trx_id );
	}

	public function process_payment( $order_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce checkout handler.
		$trx_id = sanitize_text_field( wp_unslash( $_POST['nagad_trx_id'] ?? '' ) );
		return ACBN_MFS_Core::process_order_payment( $order_id, 'nagad', $trx_id, $this );
	}
}