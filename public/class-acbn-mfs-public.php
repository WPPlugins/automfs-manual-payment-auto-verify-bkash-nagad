<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACBN_MFS_Public {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_acbn_check_order_verify', [ $this, 'ajax_check_order_verification' ] );
		add_action( 'wp_ajax_nopriv_acbn_check_order_verify', [ $this, 'ajax_check_order_verification' ] );

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_styles' ] );
		add_action( 'woocommerce_order_details_after_order_table', [ $this, 'display_order_verification_status' ] );
		add_action( 'woocommerce_email_after_order_table', [ $this, 'display_email_verification_details' ], 10, 4 );
		add_action( 'wp_footer', [ $this, 'render_checkout_mfs_modal' ] );
	}

	public function enqueue_styles() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}

		wp_enqueue_script(
			'acbn-mfs-public',
			ACBN_MFS_PLUGIN_URL . 'public/js/public.js',
			[ 'jquery' ],
			ACBN_MFS_VERSION . '.' . filemtime( ACBN_MFS_PLUGIN_DIR . 'public/js/public.js' ),
			true
		);

		wp_enqueue_style(
			'acbn-mfs-public',
			ACBN_MFS_PLUGIN_URL . 'public/css/public.css',
			[],
			ACBN_MFS_VERSION . '.' . filemtime( ACBN_MFS_PLUGIN_DIR . 'public/css/public.css' )
		);
	}

	/**
	 * AJAX Live Verification Polling (30s Window)
	 */
	public function ajax_check_order_verification() {
		if ( ! check_ajax_referer( 'acbn_check_order_verify', 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
		}

		$order_id  = absint( $_POST['order_id'] ?? 0 );
		$order_key = sanitize_text_field( wp_unslash( $_POST['order_key'] ?? '' ) );

		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			wp_send_json_error( [ 'message' => 'Invalid order.' ] );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! hash_equals( (string) $order->get_order_key(), $order_key ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized order check.' ], 403 );
		}

		if ( $order->get_user_id() > 0 && is_user_logged_in() && (int) $order->get_user_id() !== get_current_user_id() && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized order access.' ], 403 );
		}

		$ip        = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$rate_key  = 'acbn_poll_' . md5( $order_id . '|' . $ip );
		$attempts  = (int) get_transient( $rate_key );
		if ( $attempts >= 30 ) {
			wp_send_json_error( [ 'message' => 'Too many verification requests. Please wait a moment.' ], 429 );
		}
		set_transient( $rate_key, $attempts + 1, MINUTE_IN_SECONDS );

		$provider = (string) $order->get_meta( '_mfs_provider' );
		$trx_id   = (string) $order->get_meta( '_mfs_trx_id' );

		if (
			in_array( $order->get_payment_method(), [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true )
			&& $order->has_status( [ 'on-hold', 'pending' ] )
			&& 'verified' !== $order->get_meta( '_mfs_verify_status' )
			&& $provider
			&& $trx_id
		) {
			ACBN_MFS_Core::instance()->try_match_existing_sms( $order, $provider, $trx_id );
			$order = wc_get_order( $order_id );
		}

		wp_send_json_success(
			[
				'order_number'  => $order->get_order_number(),
				'trx_id'        => $trx_id,
				'verify_status' => (string) ( $order->get_meta( '_mfs_verify_status' ) ?: 'waiting' ),
				'order_status'  => $order->get_status(),
				'note'          => (string) $order->get_meta( '_mfs_verify_note' ),
				'redirect_url'  => $order->get_checkout_order_received_url(),
			]
		);
	}

	/**
	 * Build Social Button URLs
	 */
	private function build_social_url( $platform, $raw ) {
		$val = trim( (string) $raw );
		if ( empty( $val ) ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $val ) ) {
			return $val;
		}
		switch ( $platform ) {
			case 'whatsapp':
				return 'https://wa.me/' . preg_replace( '/\D+/', '', $val );
			case 'facebook':
				return 'https://facebook.com/' . ltrim( $val, '@/' );
			case 'messenger':
				return 'https://m.me/' . ltrim( $val, '@/' );
			case 'telegram':
				return 'https://t.me/' . ltrim( $val, '@/' );
		}
		return $val;
	}

	/**
	 * Show Clean Verification Status on Order Confirmation Page
	 */
	public function display_order_verification_status( WC_Order $order ) {
		$method = $order->get_payment_method();
		if ( ! in_array( $method, [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true ) ) {
			return;
		}

		$label  = ( 'acbn_nagad_auto' === $method ) ? 'Nagad' : 'bKash';
		$status = $order->get_meta( '_mfs_verify_status' );
		$note   = $order->get_meta( '_mfs_verify_note' );
		$sender = $order->get_meta( '_mfs_sender_number' );
		$trx_id = $order->get_meta( '_mfs_trx_id' );

		if ( 'verified' === $status ) {
			$bg     = '#edfaef';
			$border = '#00a32a';
			$color  = '#005c16';
			$title  = '&#10003; ' . $label . ' Payment Verified — Order Complete';
		} elseif ( 'failed' === $status ) {
			$bg     = '#fcf0f1';
			$border = '#d63638';
			$color  = '#8a1c1e';
			$title  = $label . ' Payment Verification Failed (Order On-Hold)';
		} else {
			$bg     = '#fcf9e8';
			$border = '#dba617';
			$color  = '#6e5200';
			$title  = $label . ' Payment Verification Pending';
		}

		$clean_note = $note ?: sprintf( 'We are currently verifying your %s payment. Once confirmed, your order will be completed automatically.', $label );

		echo '<div style="background:' . esc_attr( $bg ) . '; border-left:4px solid ' . esc_attr( $border ) . '; color:' . esc_attr( $color ) . '; padding:16px 18px; margin:20px 0; border-radius:8px;">';
		echo '<h3 style="margin:0 0 8px 0; color:' . esc_attr( $color ) . '; font-size:17px;">' . wp_kses_post( $title ) . '</h3>';
		echo '<p style="margin:0 0 6px 0;"><strong>Submitted ID:</strong> <code>' . esc_html( $trx_id ) . '</code>';
		if ( ! empty( $sender ) ) {
			echo ' &nbsp;|&nbsp; <strong>Sender Number:</strong> ' . esc_html( $sender );
		}
		echo '</p>';
		echo '<p style="margin:0;">' . esc_html( $clean_note ) . '</p>';
		echo '</div>';
	}

	/**
	 * Show Payment Details in WooCommerce Emails
	 */
	public function display_email_verification_details( $order, $sent_to_admin, $plain_text, $email ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$method = $order->get_payment_method();
		if ( ! in_array( $method, [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true ) ) {
			return;
		}

		$label  = ( 'acbn_nagad_auto' === $method ) ? 'Nagad' : 'bKash';
		$sender = $order->get_meta( '_mfs_sender_number' );
		$trx_id = $order->get_meta( '_mfs_trx_id' );
		$status = strtoupper( (string) ( $order->get_meta( '_mfs_verify_status' ) ?: 'WAITING' ) );
		$note   = $order->get_meta( '_mfs_verify_note' );

		if ( $plain_text ) {
			echo "\n" . esc_html( $label ) . " Payment Details\n";
			echo 'Transaction ID: ' . esc_html( $trx_id ) . "\n";
			if ( ! empty( $sender ) ) {
				echo 'Sender Number: ' . esc_html( $sender ) . "\n";
			}
			echo 'Verification Status: ' . esc_html( $status ) . "\n";
			if ( $note ) {
				echo 'Note: ' . esc_html( $note ) . "\n";
			}
			return;
		}

		$provider = ( 'acbn_nagad_auto' === $method ) ? 'nagad' : 'bkash';
		$cfg      = ACBN_MFS_Core::instance()->get_gateway_config( $provider );
		$accent   = $cfg['bg_color'];
		?>
		<div style="margin:20px 0; padding:14px 16px; border:1px solid #e2e8f0; border-left:4px solid <?php echo esc_attr( $accent ); ?>; background:#f8fafc; font-family:Arial, sans-serif;">
			<h3 style="margin:0 0 10px 0; font-size:15px; color:<?php echo esc_attr( $accent ); ?>;"><?php echo esc_html( $label ); ?> Payment Information</h3>
			<table cellspacing="0" cellpadding="4" style="width:100%; font-size:13px; color:#1e293b;">
				<tr><td style="width:160px;"><strong>Transaction ID:</strong></td><td><strong><?php echo esc_html( $trx_id ); ?></strong></td></tr>
				<?php if ( ! empty( $sender ) ) : ?>
					<tr><td><strong>Sender Number:</strong></td><td><?php echo esc_html( $sender ); ?></td></tr>
				<?php endif; ?>
				<tr><td><strong>Status:</strong></td><td><?php echo esc_html( $status ); ?></td></tr>
				<?php if ( $note ) : ?>
					<tr><td><strong>Details:</strong></td><td><?php echo esc_html( $note ); ?></td></tr>
				<?php endif; ?>
			</table>
		</div>
		<?php
	}

	/**
	 * Render Frontend Payment Modal, 30s Verifier & Support Contact Screen
	 */
	public function render_checkout_mfs_modal() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}

		$core       = ACBN_MFS_Core::instance();
		$active_tpl = $core->get_active_template();
		$bkash_cfg  = $core->get_gateway_config( 'bkash' );
		$nagad_cfg  = $core->get_gateway_config( 'nagad' );
		$c          = $core->get_contact_info_settings();

		$has_phone       = ( 'yes' === $c['phone_enabled'] && ! empty( $c['phone_value'] ) );
		$has_whatsapp    = ( 'yes' === $c['whatsapp_enabled'] && ! empty( $c['whatsapp_value'] ) );
		$has_facebook    = ( 'yes' === $c['facebook_enabled'] && ! empty( $c['facebook_value'] ) );
		$has_messenger   = ( 'yes' === $c['messenger_enabled'] && ! empty( $c['messenger_value'] ) );
		$has_telegram    = ( 'yes' === $c['telegram_enabled'] && ! empty( $c['telegram_value'] ) );
		$has_any_contact = ( $has_phone || $has_whatsapp || $has_facebook || $has_messenger || $has_telegram );

		$total_raw = WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0;
		$total_fmt = number_format( $total_raw, 2 );
		$site_name = get_bloginfo( 'name' );

		$bkash_action = ( 'Agent' === $bkash_cfg['account_type'] ) ? 'Cash Out' : ( ( 'Merchant' === $bkash_cfg['account_type'] ) ? 'Payment' : 'Send Money' );
		$nagad_action = ( 'Agent' === $nagad_cfg['account_type'] ) ? 'Cash Out' : ( ( 'Merchant' === $nagad_cfg['account_type'] ) ? 'Payment' : 'Send Money' );

		$gateways_config = [
			'bkash' => [
				'name'               => 'bKash',
				'logo_html'          => ACBN_MFS_Core::get_provider_logo_html( 'bkash', 30 ),
				'primary'            => $bkash_cfg['bg_color'],
				'badge_bg'           => '#F8FAFC',
				'badge_border'       => '#E2E8F0',
				'number'             => $bkash_cfg['number'],
				'acct_type'          => $bkash_cfg['account_type'],
				'action_type'        => $bkash_action,
				'ussd'               => '*247#',
				'modal_instructions' => wp_kses_post( $bkash_cfg['instructions'] ),
				'trx_label'          => 'bKash Transaction ID (TrxID) *',
				'trx_ph'             => 'e.g. DKG1J5FVY7',
				'trx_len'            => 10,
			],
			'nagad' => [
				'name'               => 'Nagad',
				'logo_html'          => ACBN_MFS_Core::get_provider_logo_html( 'nagad', 30 ),
				'primary'            => $nagad_cfg['bg_color'],
				'badge_bg'           => '#F8FAFC',
				'badge_border'       => '#E2E8F0',
				'number'             => $nagad_cfg['number'],
				'acct_type'          => $nagad_cfg['account_type'],
				'action_type'        => $nagad_action,
				'ussd'               => '*167#',
				'modal_instructions' => wp_kses_post( $nagad_cfg['instructions'] ),
				'trx_label'          => 'Nagad Transaction ID (TxnID) *',
				'trx_ph'             => 'e.g. 72K9M4P1',
				'trx_len'            => 8,
			],
		];
		?>
		<?php
		wp_add_inline_script(
			'acbn-mfs-public',
			'window.ACBN_MFS_CONFIG = ' . wp_json_encode(
				[
					'gateways'    => $gateways_config,
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'verifyNonce' => wp_create_nonce( 'acbn_check_order_verify' ),
					'checkoutUrl' => WC_AJAX::get_endpoint( 'checkout' ),
				],
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
		?>

		<?php require ACBN_MFS_PLUGIN_DIR . 'templates/public/checkout-modal.php'; ?>

		<?php
	}
}