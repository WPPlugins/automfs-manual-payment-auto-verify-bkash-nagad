<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACBN_MFS_Admin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', [ $this, 'register_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_styles' ] );
		add_action( 'admin_post_acbn_bkash_save_settings', [ $this, 'handle_save_settings' ] );
		add_action( 'admin_post_acbn_mfs_regenerate_secret', [ $this, 'handle_regenerate_secret_key' ] );
		add_action( 'admin_post_acbn_mfs_save_template', [ $this, 'handle_save_template' ] );
		add_action( 'admin_post_acbn_mfs_save_contact', [ $this, 'handle_save_contact_info' ] );
		add_action( 'admin_post_acbn_mfs_add_device', [ $this, 'handle_add_device' ] );
		add_action( 'admin_post_acbn_mfs_remove_device', [ $this, 'handle_remove_device' ] );
		add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'display_admin_order_meta_details' ] );
	}

	public function enqueue_styles( $hook_suffix ) {
		$screen         = get_current_screen();
		$is_plugin_page  = false !== strpos( $hook_suffix, 'acbn-mfs' );
		$is_order_screen = $screen && in_array( $screen->id, [ 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ], true );

		if ( ! $is_plugin_page && ! $is_order_screen ) {
			return;
		}

		if ( $is_plugin_page ) {
			wp_enqueue_script(
				'acbn-mfs-admin',
				ACBN_MFS_PLUGIN_URL . 'admin/js/admin.js',
				[],
				ACBN_MFS_VERSION . '.' . filemtime( ACBN_MFS_PLUGIN_DIR . 'admin/js/admin.js' ),
				true
			);
		}

		wp_enqueue_style(
			'acbn-mfs-admin',
			ACBN_MFS_PLUGIN_URL . 'admin/css/admin.css',
			[],
			ACBN_MFS_VERSION . '.' . filemtime( ACBN_MFS_PLUGIN_DIR . 'admin/css/admin.css' )
		);
	}

	public function register_admin_menu() {
		add_menu_page(
			'AutoMFS – Manual Payment Auto-Verify for bKash & Nagad',
			'AutoMFS',
			'manage_options',
			'acbn-mfs-auto',
			[ $this, 'render_admin_page' ],
			'dashicons-smartphone',
			56
		);

		add_submenu_page(
			'acbn-mfs-auto',
			'Webhook Settings',
			'Webhook Settings',
			'manage_options',
			'acbn-mfs-auto',
			[ $this, 'render_admin_page' ]
		);

		add_submenu_page(
			'acbn-mfs-auto',
			'Transaction Logs',
			'Transaction Logs',
			'manage_options',
			'acbn-mfs-transactions',
			[ $this, 'render_transaction_logs_page' ]
		);

		add_submenu_page(
			'acbn-mfs-auto',
			'Checkout Modal Templates',
			'Templates',
			'manage_options',
			'acbn-mfs-tampalete',
			[ $this, 'render_templates_page' ]
		);

		add_submenu_page(
			'acbn-mfs-auto',
			'Support Contact Info',
			'Contact Info',
			'manage_options',
			'acbn-mfs-contact',
			[ $this, 'render_contact_info_page' ]
		);

		add_submenu_page(
			'acbn-mfs-auto',
			'Connected Devices',
			'Devices',
			'manage_options',
			'acbn-mfs-devices',
			[ $this, 'render_devices_page' ]
		);

		add_submenu_page(
			'acbn-mfs-auto',
			'AutoMFS Documentation',
			'Documentation',
			'manage_options',
			'acbn-mfs-docs',
			[ $this, 'render_documentation_page' ]
		);
	}

	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'acbn_bkash_settings_nonce' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$core            = ACBN_MFS_Core::instance();
		$existing        = get_option( $core->option_key, [] );
		$allowed         = [ 'completed', 'processing' ];
		$digital_status  = sanitize_key( wp_unslash( $_POST['order_status_digital'] ?? '' ) );
		$physical_status = sanitize_key( wp_unslash( $_POST['order_status_physical'] ?? '' ) );

		$settings = array_merge(
			is_array( $existing ) ? $existing : [],
			[
				'order_status_digital'  => in_array( $digital_status, $allowed, true ) ? $digital_status : 'completed',
				'order_status_physical' => in_array( $physical_status, $allowed, true ) ? $physical_status : 'processing',
			]
		);

		update_option( $core->option_key, $settings );
		wp_safe_redirect( admin_url( 'admin.php?page=acbn-mfs-auto&updated=1' ) );
		exit;
	}

	public function handle_regenerate_secret_key() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'acbn_mfs_regenerate_secret_nonce' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$core                  = ACBN_MFS_Core::instance();
		$settings              = $core->get_mfs_settings();
		$settings['secret_key'] = wp_generate_password( 32, false );
		update_option( $core->option_key, $settings );

		wp_safe_redirect( admin_url( 'admin.php?page=acbn-mfs-auto&secret_regenerated=1' ) );
		exit;
	}

	public function handle_save_template() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'acbn_mfs_template_nonce' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$core    = ACBN_MFS_Core::instance();
		$allowed = [ 'template_1', 'template_2', 'template_3', 'template_4', 'template_5' ];
		$chosen  = sanitize_text_field( wp_unslash( $_POST['selected_template'] ?? 'template_1' ) );
		if ( ! in_array( $chosen, $allowed, true ) ) {
			$chosen = 'template_1';
		}

		update_option( $core->template_key, $chosen );
		wp_safe_redirect( admin_url( 'admin.php?page=acbn-mfs-tampalete&updated=1' ) );
		exit;
	}

	public function handle_save_contact_info() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'acbn_mfs_contact_nonce' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$core = ACBN_MFS_Core::instance();
		$data = [
			'heading'           => sanitize_text_field( wp_unslash( $_POST['heading'] ?? '' ) ),
			'subtext'           => sanitize_textarea_field( wp_unslash( $_POST['subtext'] ?? '' ) ),
			'phone_enabled'     => isset( $_POST['phone_enabled'] ) ? 'yes' : 'no',
			'phone_value'       => sanitize_text_field( wp_unslash( $_POST['phone_value'] ?? '' ) ),
			'whatsapp_enabled'  => isset( $_POST['whatsapp_enabled'] ) ? 'yes' : 'no',
			'whatsapp_value'    => sanitize_text_field( wp_unslash( $_POST['whatsapp_value'] ?? '' ) ),
			'facebook_enabled'  => isset( $_POST['facebook_enabled'] ) ? 'yes' : 'no',
			'facebook_value'    => sanitize_text_field( wp_unslash( $_POST['facebook_value'] ?? '' ) ),
			'messenger_enabled' => isset( $_POST['messenger_enabled'] ) ? 'yes' : 'no',
			'messenger_value'   => sanitize_text_field( wp_unslash( $_POST['messenger_value'] ?? '' ) ),
			'telegram_enabled'  => isset( $_POST['telegram_enabled'] ) ? 'yes' : 'no',
			'telegram_value'    => sanitize_text_field( wp_unslash( $_POST['telegram_value'] ?? '' ) ),
		];

		update_option( $core->contact_key, $data );
		wp_safe_redirect( admin_url( 'admin.php?page=acbn-mfs-contact&updated=1' ) );
		exit;
	}

	public function handle_add_device() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'acbn_mfs_add_device_nonce' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$name = sanitize_text_field( wp_unslash( $_POST['device_name'] ?? '' ) );
		if ( '' === trim( $name ) ) {
			wp_die( 'Please enter a device name.' );
		}

		$core   = ACBN_MFS_Core::instance();
		$result = $core->mutate_registered_devices(
			function ( $devices ) use ( $name ) {
				if ( count( $devices ) >= ACBN_MFS_Core::MAX_REGISTERED_DEVICES ) {
					return new WP_Error(
						'acbn_mfs_max_devices',
						'The maximum of two devices is already registered. Remove a device before adding another.'
					);
				}

				$device_id             = wp_generate_uuid4();
				$devices[ $device_id ] = [
					'id'            => $device_id,
					'name'          => $name,
					'token'         => wp_generate_password( 32, false ),
					'registered_at' => current_time( 'mysql' ),
					'last_seen'     => '',
					'timestamp'     => 0,
					'event_type'    => '',
					'ip'            => '',
				];

				return $devices;
			}
		);

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=acbn-mfs-devices&device_added=1' ) );
		exit;
	}

	public function handle_remove_device() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'acbn_mfs_remove_device_nonce' ) ) {
			wp_die( 'Unauthorized request.' );
		}

		$device_id = sanitize_text_field( wp_unslash( $_POST['device_id'] ?? '' ) );
		if ( '' === $device_id ) {
			wp_die( 'The selected device was not found.' );
		}

		$core   = ACBN_MFS_Core::instance();
		$result = $core->mutate_registered_devices(
			function ( $devices ) use ( $device_id ) {
				if ( ! isset( $devices[ $device_id ] ) ) {
					return new WP_Error(
						'acbn_mfs_device_not_found',
						'The selected device was not found.'
					);
				}

				unset( $devices[ $device_id ] );
				return $devices;
			}
		);

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=acbn-mfs-devices&device_removed=1' ) );
		exit;
	}

	public function display_admin_order_meta_details( WC_Order $order ) {
		$method = $order->get_payment_method();
		if ( ! in_array( $method, [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true ) ) {
			return;
		}

		$provider = ( 'acbn_nagad_auto' === $method ) ? 'nagad' : 'bkash';
		$label    = ( 'nagad' === $provider ) ? 'Nagad' : 'bKash';
		$cfg      = ACBN_MFS_Core::instance()->get_gateway_config( $provider );
		$sender   = $order->get_meta( '_mfs_sender_number' );
		$trx_id   = $order->get_meta( '_mfs_trx_id' );
		$status   = strtoupper( (string) ( $order->get_meta( '_mfs_verify_status' ) ?: 'WAITING' ) );
		$accent   = $cfg['bg_color'];
		?>
		<div class="acbn-admin-payment-info" style="border-left-color:<?php echo esc_attr( $accent ); ?>;">
			<p style="margin:0 0 4px 0;"><strong><?php echo esc_html( $label ); ?> Payment Info</strong></p>
			<p style="margin:0 0 3px 0;"><strong>TrxID / TxnID:</strong> <code><?php echo esc_html( $trx_id ); ?></code></p>
			<p style="margin:0 0 3px 0;"><strong>Order Amount:</strong> Tk <?php echo esc_html( number_format( (float) $order->get_total(), 2 ) ); ?></p>
			<?php if ( ! empty( $sender ) ) : ?>
				<p style="margin:0 0 3px 0;"><strong>Matched Sender:</strong> <?php echo esc_html( $sender ); ?></p>
			<?php endif; ?>
			<p style="margin:0;"><strong>Verify Status:</strong> <?php echo esc_html( $status ); ?></p>
		</div>
		<?php
	}

	public function render_contact_info_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}
		$c = ACBN_MFS_Core::instance()->get_contact_info_settings();
		?>
		<div class="wrap acbn-mfs-admin-page">
			<div class="acbn-apple-header">
				<div>
					<h1>Support Contact Info</h1>
					<p class="acbn-apple-subtitle">Configure the support channels displayed in the checkout modal if payment verification takes longer than 30 seconds.</p>
				</div>
			</div>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="acbn-apple-notice acbn-apple-notice-success"><span>Contact Info settings saved successfully.</span></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="acbn_mfs_save_contact" />
				<?php wp_nonce_field( 'acbn_mfs_contact_nonce' ); ?>

				<div class="acbn-apple-card">
					<h2>Fallback Screen Copy</h2>
					<p class="acbn-apple-card-desc">Shown to customers on the timeout screen along with their Order ID and Transaction ID.</p>

					<div class="acbn-apple-field-row">
						<label class="acbn-apple-label" for="acbn_contact_heading">Support Heading</label>
						<div><input type="text" name="heading" id="acbn_contact_heading" value="<?php echo esc_attr( $c['heading'] ); ?>" class="acbn-apple-input" /></div>
					</div>
					<div class="acbn-apple-field-row">
						<label class="acbn-apple-label" for="acbn_contact_subtext">Description Text</label>
						<div><textarea name="subtext" id="acbn_contact_subtext" rows="2" class="acbn-apple-textarea"><?php echo esc_textarea( $c['subtext'] ); ?></textarea></div>
					</div>
				</div>

				<div class="acbn-apple-card">
					<h2>Contact Channels</h2>
					<p class="acbn-apple-card-desc">Enable Phone Number for a clickable call pill, or enable WhatsApp, Facebook, Messenger, and Telegram for action buttons.</p>

					<div class="acbn-apple-field-row">
						<span class="acbn-apple-label">Phone Number</span>
						<div>
							<label class="acbn-apple-toggle">
								<input type="checkbox" name="phone_enabled" value="yes" <?php checked( $c['phone_enabled'], 'yes' ); ?> />
								Show Phone Number
							</label>
							<input type="text" name="phone_value" value="<?php echo esc_attr( $c['phone_value'] ); ?>" placeholder="e.g. +880 17XX-XXXXXX" class="acbn-apple-input" />
						</div>
					</div>

					<div class="acbn-apple-field-row">
						<span class="acbn-apple-label">WhatsApp</span>
						<div>
							<label class="acbn-apple-toggle">
								<input type="checkbox" name="whatsapp_enabled" value="yes" <?php checked( $c['whatsapp_enabled'], 'yes' ); ?> />
								Show WhatsApp Button
							</label>
							<input type="text" name="whatsapp_value" value="<?php echo esc_attr( $c['whatsapp_value'] ); ?>" placeholder="e.g. 88017XXXXXXXX or https://wa.me/88017XXXXXXXX" class="acbn-apple-input" />
						</div>
					</div>

					<div class="acbn-apple-field-row">
						<span class="acbn-apple-label">Facebook</span>
						<div>
							<label class="acbn-apple-toggle">
								<input type="checkbox" name="facebook_enabled" value="yes" <?php checked( $c['facebook_enabled'], 'yes' ); ?> />
								Show Facebook Button
							</label>
							<input type="text" name="facebook_value" value="<?php echo esc_attr( $c['facebook_value'] ); ?>" placeholder="e.g. https://facebook.com/yourpage or username" class="acbn-apple-input" />
						</div>
					</div>

					<div class="acbn-apple-field-row">
						<span class="acbn-apple-label">Messenger</span>
						<div>
							<label class="acbn-apple-toggle">
								<input type="checkbox" name="messenger_enabled" value="yes" <?php checked( $c['messenger_enabled'], 'yes' ); ?> />
								Show Messenger Button
							</label>
							<input type="text" name="messenger_value" value="<?php echo esc_attr( $c['messenger_value'] ); ?>" placeholder="e.g. https://m.me/yourpage or page username" class="acbn-apple-input" />
						</div>
					</div>

					<div class="acbn-apple-field-row">
						<span class="acbn-apple-label">Telegram</span>
						<div>
							<label class="acbn-apple-toggle">
								<input type="checkbox" name="telegram_enabled" value="yes" <?php checked( $c['telegram_enabled'], 'yes' ); ?> />
								Show Telegram Button
							</label>
							<input type="text" name="telegram_value" value="<?php echo esc_attr( $c['telegram_value'] ); ?>" placeholder="e.g. @yourusername or https://t.me/yourusername" class="acbn-apple-input" />
						</div>
					</div>

					<div style="margin-top:20px;">
						<button type="submit" class="acbn-apple-btn acbn-apple-btn-primary">Save Contact Info</button>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	public function render_documentation_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}
		$webhook_page_url = admin_url( 'admin.php?page=acbn-mfs-auto' );
		require ACBN_MFS_PLUGIN_DIR . 'templates/admin/documentation.php';
	}

	public function render_devices_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}
		$core    = ACBN_MFS_Core::instance();
		$devices = $core->get_registered_devices();
		require ACBN_MFS_PLUGIN_DIR . 'templates/admin/devices.php';
	}

	public function render_templates_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}
		$active_tpl = ACBN_MFS_Core::instance()->get_active_template();

		$templates = [
			'template_1' => [
				'name'    => 'Template 1: Classic Brand Solid',
				'desc'    => 'White logo header, merchant summary bar, and vibrant brand-colored body (bKash Pink / Nagad Orange).',
				'preview' => '<div style="border-radius:10px;overflow:hidden;border:1px solid #cbd5e1;background:#fff;"><div style="padding:8px 10px;border-bottom:2px solid #E2136E;display:flex;justify-content:space-between;"><strong style="color:#E2136E;font-size:12px;">bKash</strong><span style="font-size:10px;">10:00 ✕</span></div><div style="background:#E2136E;padding:12px;color:#fff;font-size:10px;">Brand Solid Body</div><div style="background:#0F172A;color:#fff;text-align:center;padding:7px;font-size:10px;font-weight:700;">CONFIRM PAYMENT</div></div>',
			],
			'template_2' => [
				'name'    => 'Template 2: Modern Clean Light',
				'desc'    => 'Minimalist bright white card body with soft tinted payment box, clean borders, and high-contrast inputs.',
				'preview' => '<div style="border-radius:10px;overflow:hidden;border:1px solid #cbd5e1;background:#fff;"><div style="padding:8px 10px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;"><strong style="color:#E2136E;font-size:12px;">bKash</strong><span style="font-size:10px;">10:00 ✕</span></div><div style="background:#fff;padding:12px;color:#0f172a;font-size:10px;">Clean Light Body</div><div style="background:#0F172A;color:#fff;text-align:center;padding:7px;font-size:10px;font-weight:700;">CONFIRM PAYMENT</div></div>',
			],
			'template_3' => [
				'name'    => 'Template 3: Dark Mode Fintech Pro',
				'desc'    => 'Sleek dark slate modal (#0F172A) with glowing brand accent borders and modern night-mode aesthetics.',
				'preview' => '<div style="border-radius:10px;overflow:hidden;border:1px solid #334155;background:#0F172A;"><div style="padding:8px 10px;border-bottom:2px solid #E2136E;background:#1E293B;display:flex;justify-content:space-between;color:#fff;"><strong style="font-size:12px;">bKash</strong><span style="font-size:10px;">10:00 ✕</span></div><div style="padding:12px;color:#f8fafc;font-size:10px;">Dark Fintech Body</div><div style="background:#E2136E;color:#fff;text-align:center;padding:7px;font-size:10px;font-weight:700;">CONFIRM PAYMENT</div></div>',
			],
			'template_4' => [
				'name'    => 'Template 4: Gradient Hero Banner',
				'desc'    => 'Bold brand-colored top banner with centered amount badge and clean white verification form below.',
				'preview' => '<div style="border-radius:10px;overflow:hidden;border:1px solid #cbd5e1;background:#fff;"><div style="background:linear-gradient(135deg,#E2136E,#9E0A4B);padding:10px;color:#fff;font-size:11px;font-weight:700;">bKash &nbsp;—&nbsp; ৳ 500.00</div><div style="padding:12px;background:#fff;font-size:10px;">Clean White Form</div><div style="background:#0F172A;color:#fff;text-align:center;padding:7px;font-size:10px;font-weight:700;">CONFIRM PAYMENT</div></div>',
			],
			'template_5' => [
				'name'    => 'Template 5: Compact Split Receipt',
				'desc'    => 'Ticket-style receipt layout with side-by-side Number & Amount cards, dashed divider, and compact mobile spacing.',
				'preview' => '<div style="border-radius:10px;overflow:hidden;border:1px solid #cbd5e1;background:#fff;"><div style="padding:8px 10px;background:#f8fafc;border-bottom:2px dashed #cbd5e1;display:flex;justify-content:space-between;"><strong style="color:#E2136E;font-size:12px;">bKash</strong><span style="font-size:10px;">10:00 ✕</span></div><div style="padding:12px;background:#f8fafc;font-size:10px;">Split Receipt Grid</div><div style="background:#0F172A;color:#fff;text-align:center;padding:7px;font-size:10px;font-weight:700;">CONFIRM PAYMENT</div></div>',
			],
		];
		?>
		<?php require ACBN_MFS_PLUGIN_DIR . 'templates/admin/modal-templates.php'; ?>
		<?php
	}

	private function sanitize_log_date( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$date = sanitize_text_field( $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
			return '';
		}

		return $date;
	}

	public function render_transaction_logs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}
		global $wpdb;

		$core = ACBN_MFS_Core::instance();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$selected_provider = sanitize_key( wp_unslash( $_GET['provider'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$selected_status = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_date_from = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_date_to       = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );
		$date_from         = '' !== $raw_date_from ? $this->sanitize_log_date( $raw_date_from ) : '';
		$date_to           = '' !== $raw_date_to ? $this->sanitize_log_date( $raw_date_to ) : '';
		$date_filter_error = ( '' !== $raw_date_from && '' === $date_from ) || ( '' !== $raw_date_to && '' === $date_to );
		if ( '' !== $date_from && '' !== $date_to && $date_from > $date_to ) {
			$date_filter_error = true;
			$date_from          = '';
			$date_to            = '';
		}

		if ( ! in_array( $selected_provider, [ '', 'bkash', 'nagad', 'unknown' ], true ) ) {
			$selected_provider = '';
		}
		if ( ! in_array( $selected_status, [ '', 'matched', 'unused' ], true ) ) {
			$selected_status = '';
		}

		$where  = [];
		$params = [];
		if ( '' !== $selected_provider ) {
			$where[]  = 'provider = %s';
			$params[] = $selected_provider;
		}
		if ( 'matched' === $selected_status ) {
			$where[] = 'is_used = 1';
		} elseif ( 'unused' === $selected_status ) {
			$where[] = 'is_used = 0';
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(trx_id LIKE %s OR sender_number LIKE %s OR CAST(order_id AS CHAR) LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( '' !== $date_from ) {
			$where[]  = 'DATE(created_at) >= %s';
			$params[] = $date_from;
		}
		if ( '' !== $date_to ) {
			$where[]  = 'DATE(created_at) <= %s';
			$params[] = $date_to;
		}

		$where_sql = $where ? ' WHERE ' . implode( ' AND ', $where ) : '';
		$count_sql = "SELECT COUNT(*) FROM {$core->table_name}{$where_sql}";
		if ( $params ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$count_sql = $wpdb->prepare( $count_sql, $params );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total_records = (int) $wpdb->get_var( $count_sql );
		if ( '' !== $wpdb->last_error ) {
			wp_die( 'Unable to load transaction logs. Check the WordPress database logs for details.' );
		}

		$per_page    = 50;
		$total_pages = max( 1, (int) ceil( $total_records / $per_page ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page        = min( max( 1, absint( $_GET['paged'] ?? 1 ) ), $total_pages );
		$offset      = ( $page - 1 ) * $per_page;
		$logs_sql    = "SELECT * FROM {$core->table_name}{$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$logs_params = array_merge( $params, [ $per_page, $offset ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$logs = $wpdb->get_results( $wpdb->prepare( $logs_sql, $logs_params ) );
		if ( '' !== $wpdb->last_error ) {
			wp_die( 'Unable to load transaction logs. Check the WordPress database logs for details.' );
		}

		$filter_args = [
			'page' => 'acbn-mfs-transactions',
		];
		foreach (
			[
				'provider'  => $selected_provider,
				'status'    => $selected_status,
				'search'    => $search,
				'date_from' => $date_from,
				'date_to'   => $date_to,
			] as $filter_name => $filter_value
		) {
			if ( '' !== $filter_value ) {
				$filter_args[ $filter_name ] = $filter_value;
			}
		}

		$pagination = paginate_links(
			[
				'base'      => add_query_arg( 'paged', '%#%', add_query_arg( $filter_args, admin_url( 'admin.php' ) ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $total_pages,
				'prev_text' => '&laquo; Previous',
				'next_text' => 'Next &raquo;',
			]
		);
		$first_record = $total_records ? $offset + 1 : 0;
		$last_record  = min( $offset + $per_page, $total_records );

		require ACBN_MFS_PLUGIN_DIR . 'templates/admin/transaction-logs.php';
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized request.' );
		}
		$core        = ACBN_MFS_Core::instance();
		$settings    = $core->get_mfs_settings();
		$webhook_url = $core->get_universal_webhook_url( '/acbn-mfs/v1/webhook' );
		$ping_url    = $core->get_universal_webhook_url( '/acbn-mfs/v1/ping' );
		$heartbeat   = [];
		foreach ( $core->get_registered_devices() as $device ) {
			if ( ! empty( $device['timestamp'] ) && ( empty( $heartbeat['timestamp'] ) || $device['timestamp'] > $heartbeat['timestamp'] ) ) {
				$heartbeat = [
					'timestamp'  => (int) $device['timestamp'],
					'device'     => $device['name'] ?? 'Registered Device',
					'last_seen'  => $device['last_seen'] ?? '',
					'event_type' => $device['event_type'] ?? '',
				];
			}
		}

		$bkash_manage_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=acbn_bkash_auto' );
		$nagad_manage_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=acbn_nagad_auto' );
		$tpl_page_url     = admin_url( 'admin.php?page=acbn-mfs-tampalete' );
		$contact_page_url = admin_url( 'admin.php?page=acbn-mfs-contact' );
		$devices_page_url = admin_url( 'admin.php?page=acbn-mfs-devices' );
		$transactions_page_url = admin_url( 'admin.php?page=acbn-mfs-transactions' );
		?>
		<div class="wrap acbn-mfs-admin-page">
			<div class="acbn-apple-header">
				<div>
					<h1>AutoMFS Settings</h1>
					<p class="acbn-apple-subtitle">bKash &amp; Nagad real-time SMS webhook, device monitoring, and post-verification order status rules.</p>
				</div>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=acbn-mfs-auto' ) ); ?>" class="acbn-apple-btn acbn-apple-btn-secondary">Refresh Status</a>
			</div>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="acbn-apple-notice acbn-apple-notice-success"><span>Settings saved successfully.</span></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( isset( $_GET['secret_regenerated'] ) ) : ?>
				<div class="acbn-apple-notice acbn-apple-notice-success"><span>Webhook Secret Key regenerated. Update the key in every connected device or automation.</span></div>
			<?php endif; ?>

			<!-- DEVICE CONNECTION STATUS -->
			<div class="acbn-apple-card acbn-apple-card-compact">
				<div class="acbn-apple-status-bar">
					<div>
						<?php if ( ! empty( $heartbeat['timestamp'] ) ) : ?>
							<?php $ago = human_time_diff( (int) $heartbeat['timestamp'], time() ) . ' ago'; ?>
							<span class="acbn-apple-pill acbn-apple-pill-success">&#9679; Device Connected</span>
							<p class="acbn-apple-status-meta">
								<strong>Device:</strong> <?php echo esc_html( $heartbeat['device'] ); ?> &nbsp;&middot;&nbsp;
								<strong>Last Activity:</strong> <?php echo esc_html( $heartbeat['last_seen'] ); ?> (<?php echo esc_html( $ago ); ?>) &nbsp;&middot;&nbsp;
								<strong>Signal:</strong> <?php echo esc_html( strtoupper( $heartbeat['event_type'] ) ); ?>
							</p>
						<?php else : ?>
							<span class="acbn-apple-pill acbn-apple-pill-danger">&#9679; No Device Connected Yet</span>
							<p class="acbn-apple-status-meta">No SMS or test ping has reached this site yet. Register a device and configure your Webhook URL below.</p>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<!-- QUICK LINKS -->
			<div class="acbn-apple-card acbn-apple-card-compact">
				<div class="acbn-apple-quick-links">
					<div>
						<strong style="font-size:14px; color:#1d1d1f;">Quick Navigation</strong>
						<p class="acbn-apple-help" style="margin-top:2px;">Manage payment accounts, modal appearance, support channels, devices, and SMS logs.</p>
					</div>
					<div class="acbn-apple-btn-row">
						<a href="<?php echo esc_url( $bkash_manage_url ); ?>" class="acbn-apple-btn acbn-apple-btn-bkash">bKash Settings</a>
						<a href="<?php echo esc_url( $nagad_manage_url ); ?>" class="acbn-apple-btn acbn-apple-btn-nagad">Nagad Settings</a>
						<a href="<?php echo esc_url( $tpl_page_url ); ?>" class="acbn-apple-btn acbn-apple-btn-secondary">Templates</a>
						<a href="<?php echo esc_url( $contact_page_url ); ?>" class="acbn-apple-btn acbn-apple-btn-secondary">Contact Info</a>
						<a href="<?php echo esc_url( $devices_page_url ); ?>" class="acbn-apple-btn acbn-apple-btn-secondary">Devices</a>
						<a href="<?php echo esc_url( $transactions_page_url ); ?>" class="acbn-apple-btn acbn-apple-btn-secondary">Transaction Logs</a>
					</div>
				</div>
			</div>

			<!-- WEBHOOK CONFIGURATION -->
			<div class="acbn-apple-card">
				<h2>1. Webhook Configuration</h2>
				<p class="acbn-apple-card-desc">Single REST endpoint for both bKash (<code>TrxID</code>) and Nagad (<code>TxnID</code>) SMS forwarding.</p>

				<div class="acbn-apple-field-row">
					<label class="acbn-apple-label" for="acbn_webhook_url">SMS Webhook URL</label>
					<div>
						<div class="acbn-apple-input-group">
							<input type="text" id="acbn_webhook_url" readonly value="<?php echo esc_attr( $webhook_url ); ?>" class="acbn-apple-input acbn-apple-input-code" data-acbn-select="1" />
							<button type="button" class="acbn-apple-btn acbn-apple-btn-secondary" data-acbn-copy="acbn_webhook_url">Copy URL</button>
						</div>
					</div>
				</div>

				<div class="acbn-apple-field-row">
					<label class="acbn-apple-label" for="acbn_secret_display">Webhook Secret Key</label>
					<div>
						<form id="acbn_regenerate_secret_form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-acbn-confirm="Regenerating this key will disconnect current devices until you update their key. Continue?">
							<input type="hidden" name="action" value="acbn_mfs_regenerate_secret" />
							<?php wp_nonce_field( 'acbn_mfs_regenerate_secret_nonce' ); ?>
						</form>
						<div class="acbn-apple-input-group">
							<div class="acbn-apple-input-with-icons">
								<input type="password" id="acbn_secret_display" readonly value="<?php echo esc_attr( $settings['secret_key'] ); ?>" class="acbn-apple-input acbn-apple-input-code" autocomplete="off" />
								<div class="acbn-apple-field-icons">
									<button type="button" id="acbn_secret_toggle" class="acbn-apple-icon-btn" title="Show Secret Key" aria-label="Show Secret Key" data-acbn-toggle-secret="1">
										<svg id="acbn_eye_show" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
										<svg id="acbn_eye_hide" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
									</button>
									<button type="submit" form="acbn_regenerate_secret_form" class="acbn-apple-icon-btn acbn-apple-icon-btn-danger" title="Regenerate Secret Key" aria-label="Regenerate Secret Key">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
									</button>
								</div>
							</div>
							<button type="button" class="acbn-apple-btn acbn-apple-btn-secondary" data-acbn-copy="acbn_secret_display">Copy Key</button>
						</div>
						<p class="acbn-apple-help">Send in the <code>X-Webhook-Secret</code> header or inside the JSON body as <code>secret</code>. Click the eye icon to reveal or the refresh icon to regenerate.</p>
					</div>
				</div>

				<div class="acbn-apple-field-row">
					<label class="acbn-apple-label" for="acbn_ping_url">Connection Test (Ping) URL</label>
					<div>
						<div class="acbn-apple-input-group">
							<input type="text" id="acbn_ping_url" readonly value="<?php echo esc_attr( $ping_url ); ?>" class="acbn-apple-input acbn-apple-input-code" data-acbn-select="1" />
							<button type="button" class="acbn-apple-btn acbn-apple-btn-secondary" data-acbn-copy="acbn_ping_url">Copy Ping URL</button>
						</div>
					</div>
				</div>
			</div>

			<!-- ORDER STATUS AFTER MATCH -->
			<div class="acbn-apple-card">
				<h2>2. Order Status After Match</h2>
				<p class="acbn-apple-card-desc">Choose the WooCommerce order status applied automatically once a payment Transaction ID and amount are verified.</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="acbn_bkash_save_settings" />
					<?php wp_nonce_field( 'acbn_bkash_settings_nonce' ); ?>

					<div class="acbn-apple-field-grid">
						<div class="acbn-apple-field">
							<label class="acbn-apple-label" for="order_status_digital">Digital Products (Virtual / Downloadable)</label>
							<select name="order_status_digital" id="order_status_digital" class="acbn-apple-select">
								<option value="completed" <?php selected( $settings['order_status_digital'], 'completed' ); ?>>Completed (Recommended for Digital / Top-up)</option>
								<option value="processing" <?php selected( $settings['order_status_digital'], 'processing' ); ?>>Processing</option>
							</select>
							<p class="acbn-apple-help">Applied when all items in the order are virtual or downloadable.</p>
						</div>

						<div class="acbn-apple-field">
							<label class="acbn-apple-label" for="order_status_physical">Physical Products (Shippable)</label>
							<select name="order_status_physical" id="order_status_physical" class="acbn-apple-select">
								<option value="processing" <?php selected( $settings['order_status_physical'], 'processing' ); ?>>Processing (Recommended for Physical Shipping)</option>
								<option value="completed" <?php selected( $settings['order_status_physical'], 'completed' ); ?>>Completed</option>
							</select>
							<p class="acbn-apple-help">Applied when the order contains one or more physical products.</p>
						</div>
					</div>

					<div style="margin-top:20px;">
						<button type="submit" class="acbn-apple-btn acbn-apple-btn-primary">Save Order Status Rules</button>
					</div>
				</form>
			</div>

		</div>
		<?php
	}
}