<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACBN_MFS_Core {

	public const MAX_REGISTERED_DEVICES = 2;

	private static $instance = null;
	public $table_name;
	public $option_key    = 'acbn_bkash_auto_settings';
	public $heartbeat_key = 'acbn_bkash_device_heartbeat';
	public $devices_key         = 'acbn_mfs_registered_devices';
	private $devices_lock_key   = 'acbn_mfs_devices_lock';
	public $template_key        = 'acbn_mfs_modal_template';
	public $contact_key   = 'acbn_mfs_contact_info';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'acbn_mfs_auto_logs';

		add_action( 'admin_init', [ $this, 'maybe_create_table' ] );
		add_action( 'rest_api_init', [ $this, 'register_webhook_endpoint' ] );
		add_action( 'woocommerce_cart_calculate_fees', [ $this, 'apply_mfs_gateway_fee' ] );
	}

	/**
	 * Plugin Activation Routine
	 */
	public static function activate() {
		$instance = self::instance();
		$instance->maybe_create_table();
		$instance->get_mfs_settings();
	}

	/**
	 * Create Custom Table for Incoming SMS Logs
	 */
	public function maybe_create_table() {
		if ( get_option( 'acbn_mfs_db_version' ) === '1.2' ) {
			return;
		}

		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$this->table_name} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			provider VARCHAR(20) NOT NULL DEFAULT 'bkash',
			sender_number VARCHAR(20) NULL DEFAULT NULL,
			trx_id VARCHAR(50) NULL DEFAULT NULL,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			raw_message TEXT NOT NULL,
			is_used TINYINT(1) NOT NULL DEFAULT 0,
			order_id BIGINT(20) UNSIGNED NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY trx_id (trx_id),
			KEY provider_trx (provider, trx_id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'acbn_mfs_db_version', '1.2' );
	}

	/**
	 * Get Active Modal Template ID
	 */
	public function get_active_template() {
		$allowed = [ 'template_1', 'template_2', 'template_3', 'template_4', 'template_5' ];
		$tpl     = get_option( $this->template_key, 'template_1' );
		return in_array( $tpl, $allowed, true ) ? $tpl : 'template_1';
	}

	/**
	 * Get Saved Contact Info Settings
	 */
	public function get_contact_info_settings() {
		$defaults = [
			'heading'           => 'Need Help Confirming Your Payment?',
			'subtext'           => 'Please contact our support team with your Order ID & Transaction ID:',
			'phone_enabled'     => 'no',
			'phone_value'       => '',
			'whatsapp_enabled'  => 'no',
			'whatsapp_value'    => '',
			'facebook_enabled'  => 'no',
			'facebook_value'    => '',
			'messenger_enabled' => 'no',
			'messenger_value'   => '',
			'telegram_enabled'  => 'no',
			'telegram_value'    => '',
		];
		$saved = get_option( $this->contact_key, [] );
		return wp_parse_args( is_array( $saved ) ? $saved : [], $defaults );
	}

	/**
	 * Get Global Webhook & Order Status Settings
	 */
	public function get_mfs_settings() {
		$defaults = [
			'secret_key'            => wp_generate_password( 24, false ),
			'order_status_digital'  => 'completed',
			'order_status_physical' => 'processing',
		];
		$saved = get_option( $this->option_key, [] );
		if ( empty( $saved ) || ! is_array( $saved ) ) {
			update_option( $this->option_key, $defaults );
			return $defaults;
		}
		if ( ! isset( $saved['order_status_digital'] ) && isset( $saved['order_status'] ) ) {
			$saved['order_status_digital'] = $saved['order_status'];
		}
		if ( ! isset( $saved['order_status_physical'] ) && isset( $saved['order_status'] ) ) {
			$saved['order_status_physical'] = $saved['order_status'];
		}
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Determine target order status after payment match based on Digital vs Physical items.
	 */
	private function determine_post_match_order_status( WC_Order $order ) {
		$settings        = $this->get_mfs_settings();
		$allowed         = [ 'completed', 'processing' ];
		$digital_status  = in_array( $settings['order_status_digital'], $allowed, true ) ? $settings['order_status_digital'] : 'completed';
		$physical_status = in_array( $settings['order_status_physical'], $allowed, true ) ? $settings['order_status_physical'] : 'processing';

		$items = $order->get_items();
		if ( empty( $items ) ) {
			return $physical_status;
		}

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product || ( ! $product->is_virtual() && ! $product->is_downloadable() ) ) {
				return $physical_status;
			}
		}

		return $digital_status;
	}

	public function get_registered_devices() {
		$devices = get_option( $this->devices_key, [] );
		return is_array( $devices ) ? $devices : [];
	}

	/**
	 * Get Individual Gateway Config from WooCommerce Gateway Options
	 */
	public function get_gateway_config( $provider = 'bkash' ) {
		if ( 'nagad' === $provider ) {
			$wc_opts = get_option( 'woocommerce_acbn_nagad_auto_settings', [] );
			return [
				'number'          => ! empty( $wc_opts['account_number'] ) ? $wc_opts['account_number'] : '018XXXXXXXX',
				'account_type'    => ! empty( $wc_opts['account_type'] ) ? $wc_opts['account_type'] : 'Personal',
				'cashout_enabled' => isset( $wc_opts['cashout_enabled'] ) ? $wc_opts['cashout_enabled'] : 'no',
				'cashout_percent' => isset( $wc_opts['cashout_percent'] ) && '' !== $wc_opts['cashout_percent'] ? (float) $wc_opts['cashout_percent'] : 1.50,
				'bg_color'        => ! empty( $wc_opts['bg_color'] ) ? $wc_opts['bg_color'] : '#F26522',
				'instructions'    => ! empty( $wc_opts['modal_instructions'] ) ? $wc_opts['modal_instructions'] : "1. Open your Nagad App or dial {ussd}.\n2. Choose {action} and enter {number}.\n3. Send the exact amount of Tk {amount}.\n4. Paste your Nagad TxnID below within 10 minutes.",
			];
		}

		$wc_opts = get_option( 'woocommerce_acbn_bkash_auto_settings', [] );
		return [
			'number'          => ! empty( $wc_opts['account_number'] ) ? $wc_opts['account_number'] : '017XXXXXXXX',
			'account_type'    => ! empty( $wc_opts['account_type'] ) ? $wc_opts['account_type'] : 'Personal',
			'cashout_enabled' => isset( $wc_opts['cashout_enabled'] ) ? $wc_opts['cashout_enabled'] : 'no',
			'cashout_percent' => isset( $wc_opts['cashout_percent'] ) && '' !== $wc_opts['cashout_percent'] ? (float) $wc_opts['cashout_percent'] : 1.85,
			'bg_color'        => ! empty( $wc_opts['bg_color'] ) ? $wc_opts['bg_color'] : '#E2136E',
			'instructions'    => ! empty( $wc_opts['modal_instructions'] ) ? $wc_opts['modal_instructions'] : "1. Open your bKash App or dial {ussd}.\n2. Choose {action} and enter {number}.\n3. Send the exact amount of Tk {amount}.\n4. Paste your bKash TrxID below within 10 minutes.",
		];
	}

	/**
	 * Get Gateway Logo HTML (Uses includes/img/bkash.png and nagad.png if uploaded, with SVG fallback)
	 */
	public static function get_provider_logo_html( $provider = 'bkash', $height = 28 ) {
		$filename  = ( 'nagad' === $provider ) ? 'nagad.png' : 'bkash.png';
		$file_path = ACBN_MFS_PLUGIN_DIR . 'includes/img/' . $filename;
		$file_url  = ACBN_MFS_PLUGIN_URL . 'includes/img/' . $filename;

		if ( file_exists( $file_path ) ) {
			return '<img src="' . esc_url( $file_url ) . '" alt="' . esc_attr( ucfirst( $provider ) ) . '" style="height:' . (int) $height . 'px; width:auto; display:inline-block; vertical-align:middle;" />';
		}

		// Clean fallback vector badge until PNG files are uploaded into includes/img/
		if ( 'nagad' === $provider ) {
			return '<svg height="' . (int) $height . '" viewBox="0 0 135 40" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:inline-block;vertical-align:middle;">
				<circle cx="20" cy="20" r="18" fill="#F26522"/>
				<path d="M13 27L19.5 11L24 21.5L28 13L22.5 28L18 18.5L13 27Z" fill="#FFFFFF"/>
				<text x="44" y="26" fill="#ED1C24" font-family="Arial, Helvetica, sans-serif" font-weight="800" font-size="21" letter-spacing="-0.5">Nagad</text>
			</svg>';
		}

		return '<svg height="' . (int) $height . '" viewBox="0 0 132 40" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:inline-block;vertical-align:middle;">
			<path d="M21.5 6L12 17.5L24.5 20L21.5 6Z" fill="#E2136E"/>
			<path d="M21.5 6L29.5 13.5L24.5 20L21.5 6Z" fill="#D11164"/>
			<path d="M12 17.5L24.5 20L17.5 32.5L12 17.5Z" fill="#C10E5D"/>
			<path d="M24.5 20L34 21.5L23.5 30L24.5 20Z" fill="#E2136E"/>
			<path d="M12 17.5L6 15.5L14.5 24.5L12 17.5Z" fill="#F23B8C"/>
			<text x="40" y="27" fill="#E2136E" font-family="Arial, Helvetica, sans-serif" font-weight="800" font-size="22" letter-spacing="-0.5">bKash</text>
		</svg>';
	}

	/**
	 * Allowed HTML tags/attributes for wp_kses() when rendering provider logos.
	 */
	public static function get_allowed_logo_html() {
		return [
			'img'    => [
				'src'   => true,
				'alt'   => true,
				'style' => true,
			],
			'svg'    => [
				'height'  => true,
				'viewbox' => true,
				'fill'    => true,
				'xmlns'   => true,
				'style'   => true,
			],
			'circle' => [
				'cx'   => true,
				'cy'   => true,
				'r'    => true,
				'fill' => true,
			],
			'path'   => [
				'd'    => true,
				'fill' => true,
			],
			'text'   => [
				'x'              => true,
				'y'              => true,
				'fill'           => true,
				'font-family'    => true,
				'font-weight'    => true,
				'font-size'      => true,
				'letter-spacing' => true,
			],
		];
	}

	/**
	 * Apply Cash Out Charge as "Payment Gateway Fee"
	 */
	public function apply_mfs_gateway_fee( $cart ) {
		if ( ( is_admin() && ! defined( 'DOING_AJAX' ) ) || ! WC()->session ) {
			return;
		}

		$chosen_gateway = WC()->session->get( 'chosen_payment_method' );
		if ( ! in_array( $chosen_gateway, [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true ) ) {
			return;
		}

		$provider = ( 'acbn_nagad_auto' === $chosen_gateway ) ? 'nagad' : 'bkash';
		$cfg      = $this->get_gateway_config( $provider );

		if ( 'yes' !== $cfg['cashout_enabled'] || (float) $cfg['cashout_percent'] <= 0 ) {
			return;
		}

		$base_amount = (float) $cart->get_cart_contents_total() + (float) $cart->get_shipping_total();
		if ( $base_amount <= 0 ) {
			return;
		}

		$fee = round( ( $base_amount * (float) $cfg['cashout_percent'] ) / 100, 2 );
		if ( $fee > 0 ) {
			$cart->add_fee( __( 'Payment Gateway Fee', 'automfs-manual-payment-auto-verify-bkash-nagad' ), $fee, false );
		}
	}

	/**
	 * Build Universal Permalink-Independent Webhook URL
	 */
	public function get_universal_webhook_url( $route = '/acbn-mfs/v1/webhook' ) {
		return add_query_arg( 'rest_route', $route, trailingslashit( home_url() ) );
	}

	/**
	 * Normalize Transaction ID (trim, strip non-alphanumeric, uppercase)
	 */
	public static function normalize_trx_id( $trx_id ) {
		$clean = sanitize_text_field( (string) $trx_id );
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $clean ) );
	}

	/**
	 * Expected Transaction ID length per provider (bKash: 10, Nagad: 8)
	 */
	public static function get_trx_id_length( $provider ) {
		return ( 'nagad' === $provider ) ? 8 : 10;
	}

	/**
	 * Validate Transaction ID format for provider
	 */
	public static function is_valid_trx_id( $provider, $trx_id ) {
		$len = self::get_trx_id_length( $provider );
		return (bool) preg_match( '/^[A-Z0-9]{' . $len . '}$/', (string) $trx_id );
	}

	/**
	 * Normalize BD Phone Numbers to 11-digit 01XXXXXXXXX format
	 */
	public static function normalize_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( strlen( $digits ) === 15 && strpos( $digits, '00880' ) === 0 ) {
			return substr( $digits, 4 );
		}
		if ( strlen( $digits ) === 13 && strpos( $digits, '880' ) === 0 ) {
			return substr( $digits, 2 );
		}
		if ( strlen( $digits ) === 10 && strpos( $digits, '1' ) === 0 ) {
			return '0' . $digits;
		}
		return $digits;
	}

	private function get_device_token_from_request( WP_REST_Request $request ) {
		$token = $request->get_header( 'x-acbn-device-token' );
		if ( empty( $token ) ) {
			$body  = $request->get_json_params();
			$token = is_array( $body ) ? ( $body['device_token'] ?? '' ) : '';
		}

		return sanitize_text_field( (string) $token );
	}

	private function find_registered_device_id( $token, $devices ) {
		if ( '' === $token ) {
			return false;
		}

		foreach ( $devices as $device_id => $device ) {
			if ( ! empty( $device['token'] ) && hash_equals( (string) $device['token'], (string) $token ) ) {
				return $device_id;
			}
		}

		return false;
	}

	/**
	 * Build a site-unique MySQL advisory lock name within the 64-character limit.
	 *
	 * @return string
	 */
	private function get_devices_lock_name() {
		global $wpdb;

		$db_name = defined( 'DB_NAME' ) ? DB_NAME : '';
		$prefix  = isset( $wpdb->prefix ) ? $wpdb->prefix : 'wp_';

		return 'acbn_mfs_' . md5( $db_name . '|' . $prefix . '|' . $this->devices_key );
	}

	/**
	 * Acquire a MySQL advisory lock for device list modifications.
	 *
	 * @param int $timeout_seconds Maximum seconds to wait for the lock.
	 * @return string|WP_Error Lock name on success, WP_Error on failure.
	 */
	private function acquire_devices_lock( $timeout_seconds = 5 ) {
		global $wpdb;

		$lock_name = $this->get_devices_lock_name();
		$timeout   = max( 0, (int) $timeout_seconds );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$acquired = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT GET_LOCK( %s, %d )',
				$lock_name,
				$timeout
			)
		);

		if ( '1' === (string) $acquired ) {
			return $lock_name;
		}

		return new WP_Error(
			'acbn_mfs_devices_lock_timeout',
			__( 'Could not acquire device list lock. Please try again.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
			[ 'status' => 503 ]
		);
	}

	/**
	 * Release the MySQL advisory lock for device list modifications.
	 *
	 * @param string $lock_name Lock name returned by acquire_devices_lock().
	 * @return bool True if released, false otherwise.
	 */
	private function release_devices_lock( $lock_name ) {
		global $wpdb;

		if ( ! is_string( $lock_name ) || '' === $lock_name ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$released = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT RELEASE_LOCK( %s )',
				$lock_name
			)
		);

		return '1' === (string) $released;
	}

	/**
	 * Migrate an existing autoloaded option to non-autoloaded without touching global cache unnecessarily.
	 *
	 * @param string $option_name Option name in wp_options.
	 */
	private function ensure_option_non_autoloaded( $option_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$autoload = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_name
			)
		);

		if ( null === $autoload || in_array( $autoload, [ 'no', 'off', 'auto-off' ], true ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$wpdb->options,
			[ 'autoload' => 'no' ],
			[ 'option_name' => $option_name ],
			[ '%s' ],
			[ '%s' ]
		);

		$alloptions = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $alloptions ) && array_key_exists( $option_name, $alloptions ) ) {
			unset( $alloptions[ $option_name ] );
			wp_cache_set( 'alloptions', $alloptions, 'options' );
		}
	}

	/**
	 * Execute a read-modify-write operation on the registered devices list under an atomic lock.
	 *
	 * @param callable      $callback   Receives the latest devices array and returns updated devices array or WP_Error.
	 * @param callable|null $after_save Optional callback executed under the same lock only after devices_key is saved.
	 * @return true|WP_Error
	 */
	public function mutate_registered_devices( callable $callback, $after_save = null ) {
		global $wpdb;

		$lock_name = $this->acquire_devices_lock();
		if ( is_wp_error( $lock_name ) ) {
			return $lock_name;
		}

		try {
			$this->ensure_option_non_autoloaded( $this->devices_key );

			// Read latest committed value directly from wp_options without flushing global alloptions.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$raw_devices = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
					$this->devices_key
				)
			);

			$devices = ( null !== $raw_devices ) ? maybe_unserialize( $raw_devices ) : [];
			if ( ! is_array( $devices ) ) {
				$devices = [];
			}

			$updated = call_user_func( $callback, $devices );

			if ( is_wp_error( $updated ) ) {
				return $updated;
			}

			if ( ! is_array( $updated ) ) {
				return new WP_Error(
					'acbn_mfs_invalid_devices_state',
					__( 'Invalid device list update result.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
					[ 'status' => 500 ]
				);
			}

			$serialized_updated = maybe_serialize( $updated );
			if ( $serialized_updated !== maybe_serialize( $devices ) ) {
				wp_cache_delete( $this->devices_key, 'options' );
				wp_cache_delete( 'notoptions', 'options' );

				$saved = update_option( $this->devices_key, $updated, false );
				if ( ! $saved ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$persisted_raw = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
							$this->devices_key
						)
					);

					if ( null === $persisted_raw || (string) $persisted_raw !== (string) $serialized_updated ) {
						return new WP_Error(
							'acbn_mfs_devices_save_failed',
							__( 'Failed to save registered devices.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
							[ 'status' => 500 ]
						);
					}
				}
			}

			if ( is_callable( $after_save ) ) {
				$after_result = call_user_func( $after_save, $updated );
				if ( is_wp_error( $after_result ) ) {
					return $after_result;
				}
			}

			return true;
		} finally {
			$this->release_devices_lock( $lock_name );
		}
	}

	/**
	 * Record activity for the registered device that sent the request.
	 */
	private function record_device_heartbeat( WP_REST_Request $request, $event_type = 'sms' ) {
		$token     = $this->get_device_token_from_request( $request );
		$timestamp = time();
		$last_seen = current_time( 'mysql' );
		$ip        = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$device    = null;

		$result = $this->mutate_registered_devices(
			function ( $devices ) use ( $token, $timestamp, $last_seen, $event_type, $ip, &$device ) {
				$device_id = $this->find_registered_device_id( $token, $devices );
				if ( false === $device_id ) {
					return new WP_Error(
						'acbn_mfs_invalid_device_token',
						__( 'The device token is missing or invalid. Check the AutoMFS Devices page.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
						[ 'status' => 403 ]
					);
				}

				$device                              = $devices[ $device_id ];
				$devices[ $device_id ]['last_seen']  = $last_seen;
				$devices[ $device_id ]['timestamp']  = $timestamp;
				$devices[ $device_id ]['event_type'] = $event_type;
				$devices[ $device_id ]['ip']         = $ip;

				return $devices;
			},
			function () use ( $last_seen, $timestamp, $event_type, $ip, &$device ) {
				global $wpdb;

				$this->ensure_option_non_autoloaded( $this->heartbeat_key );
				wp_cache_delete( $this->heartbeat_key, 'options' );
				wp_cache_delete( 'notoptions', 'options' );

				$heartbeat_data = [
					'last_seen'  => $last_seen,
					'timestamp'  => $timestamp,
					'device'     => sanitize_text_field( $device['name'] ?? 'Registered Device' ),
					'event_type' => $event_type,
					'ip'         => $ip,
				];

				$saved = update_option( $this->heartbeat_key, $heartbeat_data, false );
				if ( ! $saved ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$persisted_raw = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
							$this->heartbeat_key
						)
					);

					if ( null === $persisted_raw || (string) $persisted_raw !== (string) maybe_serialize( $heartbeat_data ) ) {
						return new WP_Error(
							'acbn_mfs_heartbeat_save_failed',
							__( 'Failed to save device heartbeat.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
							[ 'status' => 500 ]
						);
					}
				}

				return true;
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Register REST API Webhook & Ping Endpoints
	 */
	public function register_webhook_endpoint() {
		register_rest_route(
			'acbn-mfs/v1',
			'/webhook',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'process_incoming_sms' ],
				'permission_callback' => [ $this, 'verify_webhook_secret' ],
			]
		);

		register_rest_route(
			'acbn-mfs/v1',
			'/ping',
			[
				'methods'             => [ 'GET', 'POST' ],
				'callback'            => [ $this, 'process_device_ping' ],
				'permission_callback' => [ $this, 'verify_webhook_secret' ],
			]
		);
	}

	public function verify_webhook_secret( WP_REST_Request $request ) {
		$settings        = $this->get_mfs_settings();
		$provided_secret = $request->get_header( 'x-webhook-secret' );

		if ( empty( $provided_secret ) ) {
			$body            = $request->get_json_params();
			$provided_secret = is_array( $body ) ? ( $body['secret'] ?? '' ) : '';
		}

		if ( empty( $settings['secret_key'] ) || ! hash_equals( $settings['secret_key'], (string) $provided_secret ) ) {
			return new WP_Error(
				'acbn_mfs_unauthorized',
				__( 'Invalid or missing webhook secret.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
				[ 'status' => 401 ]
			);
		}

		$devices = $this->get_registered_devices();
		if ( empty( $devices ) ) {
			return new WP_Error(
				'acbn_mfs_no_registered_devices',
				__( 'Register a device in AutoMFS → Devices before sending webhook requests.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
				[ 'status' => 403 ]
			);
		}

		$device_id = $this->find_registered_device_id( $this->get_device_token_from_request( $request ), $devices );
		if ( false === $device_id ) {
			return new WP_Error(
				'acbn_mfs_invalid_device_token',
				__( 'The device token is missing or invalid. Check the AutoMFS Devices page.', 'automfs-manual-payment-auto-verify-bkash-nagad' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	public function process_device_ping( WP_REST_Request $request ) {
		$heartbeat = $this->record_device_heartbeat( $request, 'ping' );
		if ( is_wp_error( $heartbeat ) ) {
			return $heartbeat;
		}
		return new WP_REST_Response(
			[
				'success' => true,
				'status'  => 'connected',
				'message' => 'Device is connected to AutoMFS!',
				'time'    => current_time( 'mysql' ),
			],
			200
		);
	}

	/**
	 * Parse Both bKash and Nagad Incoming Money SMS
	 */
	private function parse_mfs_sms( $message ) {
		if ( preg_match( '/TxnID\s*:?\s*([A-Z0-9]{8})\b/i', $message, $nagad_trx ) ) {
			preg_match( '/(?:Amount|Tk)\s*:?\s*Tk?\s*([\d,]+\.\d{2}|\d+)/i', $message, $amount_match );
			preg_match( '/(?:Sender|from|Customer)\s*:?\s*(\+?88)?(01[3-9]\d{8})/i', $message, $sender_match );

			if ( ! empty( $amount_match[1] ) ) {
				return [
					'provider'      => 'nagad',
					'amount'        => (float) str_replace( ',', '', $amount_match[1] ),
					'sender_number' => ! empty( $sender_match[2] ) ? self::normalize_phone( $sender_match[2] ) : null,
					'trx_id'        => self::normalize_trx_id( $nagad_trx[1] ),
				];
			}
		}

		if ( preg_match( '/TrxID\s*:?\s*([A-Z0-9]{10})\b/i', $message, $bkash_trx ) ) {
			preg_match( '/received\s+Tk\s*([\d,]+\.\d{2}|\d+)/i', $message, $amount_match );
			preg_match( '/from\s+(\+?88)?(01[3-9]\d{8})/i', $message, $sender_match );

			if ( ! empty( $amount_match[1] ) ) {
				return [
					'provider'      => 'bkash',
					'amount'        => (float) str_replace( ',', '', $amount_match[1] ),
					'sender_number' => ! empty( $sender_match[2] ) ? self::normalize_phone( $sender_match[2] ) : null,
					'trx_id'        => self::normalize_trx_id( $bkash_trx[1] ),
				];
			}
		}

		return null;
	}

	public function process_incoming_sms( WP_REST_Request $request ) {
		global $wpdb;

		$heartbeat = $this->record_device_heartbeat( $request, 'sms_webhook' );
		if ( is_wp_error( $heartbeat ) ) {
			return $heartbeat;
		}

		$body    = $request->get_json_params();
		$raw_msg = $body['message'] ?? $request->get_param( 'message' ) ?? '';

		if ( is_array( $raw_msg ) ) {
			$raw_msg = $raw_msg['Content'] ?? $raw_msg['content'] ?? wp_json_encode( $raw_msg );
		}

		$message = sanitize_textarea_field( (string) $raw_msg );

		if ( empty( $message ) ) {
			return new WP_REST_Response(
				[
					'success' => true,
					'status'  => 'connected_empty_test',
					'note'    => 'Connection verified.',
				],
				200
			);
		}

		$parsed = $this->parse_mfs_sms( $message );

		if ( ! $parsed ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$this->table_name,
				[
					'provider'      => 'unknown',
					'sender_number' => null,
					'trx_id'        => null,
					'amount'        => 0,
					'raw_message'   => $message,
				]
			);

			return new WP_REST_Response(
				[
					'success' => false,
					'error'   => 'SMS did not match bKash or Nagad received format.',
				],
				200
			);
		}

		$trx_id        = self::normalize_trx_id( $parsed['trx_id'] );
		$sender_number = ! empty( $parsed['sender_number'] ) ? self::normalize_phone( $parsed['sender_number'] ) : null;

		if ( null !== $sender_number ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$inserted = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT IGNORE INTO {$this->table_name} (provider, sender_number, trx_id, amount, raw_message) VALUES (%s, %s, %s, %f, %s)",
					$parsed['provider'],
					$sender_number,
					$trx_id,
					$parsed['amount'],
					$message
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$inserted = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT IGNORE INTO {$this->table_name} (provider, sender_number, trx_id, amount, raw_message) VALUES (%s, NULL, %s, %f, %s)",
					$parsed['provider'],
					$trx_id,
					$parsed['amount'],
					$message
				)
			);
		}

		$sms_id = $inserted ? (int) $wpdb->insert_id : 0;
		if ( ! $sms_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT id, is_used FROM {$this->table_name} WHERE trx_id = %s LIMIT 1",
					$trx_id
				)
			);
			if ( $existing && (int) $existing->is_used === 0 ) {
				$sms_id = (int) $existing->id;
			}
		}

		$matched_order_id = null;
		if ( $sms_id > 0 ) {
			$matched_order_id = $this->try_match_pending_order(
				$parsed['provider'],
				$trx_id,
				$parsed['amount'],
				$sender_number,
				$sms_id
			);
		}

		return new WP_REST_Response(
			[
				'success'          => true,
				'logged'           => (bool) $inserted,
				'provider'         => $parsed['provider'],
				'sender_number'    => $sender_number,
				'trx_id'           => $trx_id,
				'amount'           => $parsed['amount'],
				'matched_order_id' => $matched_order_id,
			],
			200
		);
	}

	/**
	 * Verify Pending Order When SMS Arrives After Checkout
	 * Matches strictly on Normalized TrxID, Provider, Exact Amount, and Unclaimed Status.
	 */
	public function try_match_pending_order( $provider, $trx_id, $sms_amount, $sms_sender = null, $sms_id = 0 ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}

		global $wpdb;
		$trx_id = self::normalize_trx_id( $trx_id );
		$sms_id = (int) $sms_id;

		if ( '' === $trx_id ) {
			return null;
		}

		$orders = wc_get_orders(
			[
				'status'     => [ 'on-hold', 'pending' ],
				'limit'      => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query' => [
					[
						'key'   => '_mfs_trx_id',
						'value' => $trx_id,
					],
				],
			]
		);

		if ( empty( $orders ) ) {
			return null;
		}

		$order = $orders[0];
		if ( 'verified' === (string) $order->get_meta( '_mfs_verify_status' ) || ! $order->has_status( [ 'on-hold', 'pending' ] ) ) {
			return null;
		}

		if ( ! in_array( $order->get_payment_method(), [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true ) ) {
			return null;
		}

		if ( 'BDT' !== strtoupper( (string) $order->get_currency() ) ) {
			$msg = sprintf( 'Verification Failed: Currency mismatch for %s. Expected BDT, got %s.', $trx_id, strtoupper( (string) $order->get_currency() ) );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return null;
		}

		$order_provider = (string) $order->get_meta( '_mfs_provider' );
		$expected_total = round( (float) $order->get_total(), 2 );
		$label          = ( 'nagad' === $provider ) ? 'Nagad' : 'bKash';

		if ( $order_provider && $order_provider !== $provider ) {
			$msg = sprintf( 'Verification Failed: Gateway mismatch for %s. Order selected %s, but payment arrived on %s.', $trx_id, strtoupper( $order_provider ), $label );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return null;
		}

		if ( abs( $expected_total - (float) $sms_amount ) >= 0.01 ) {
			$msg = sprintf( 'Verification Failed: Amount mismatch for %s (%s). Order total is Tk %s, but you sent Tk %s.', $trx_id, $label, number_format( $expected_total, 2 ), number_format( (float) $sms_amount, 2 ) );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return null;
		}

		if ( $sms_id <= 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$sms_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT id FROM {$this->table_name} WHERE trx_id = %s AND is_used = 0 LIMIT 1",
					$trx_id
				)
			);
		}

		if ( $sms_id <= 0 ) {
			return null;
		}

		return $this->mark_order_and_sms_complete( $order, $provider, $sms_id, $trx_id, $sms_amount, $sms_sender );
	}

	/**
	 * Verify at Checkout / Polling (If SMS Already Arrived)
	 * Matches strictly on Normalized TrxID, Provider, Exact Amount, and Unclaimed Status.
	 */
	public function try_match_existing_sms( WC_Order $order, $provider, $trx_id ) {
		global $wpdb;
		$label  = ( 'nagad' === $provider ) ? 'Nagad' : 'bKash';
		$trx_id = self::normalize_trx_id( $trx_id );

		if ( ! in_array( $order->get_payment_method(), [ 'acbn_bkash_auto', 'acbn_nagad_auto' ], true ) || ! $order->has_status( [ 'on-hold', 'pending' ] ) ) {
			return false;
		}

		if ( 'BDT' !== strtoupper( (string) $order->get_currency() ) ) {
			$msg = sprintf( 'Verification Failed: Currency mismatch for %s. Expected BDT, got %s.', $trx_id, strtoupper( (string) $order->get_currency() ) );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sms = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$this->table_name} WHERE trx_id = %s LIMIT 1",
				$trx_id
			)
		);

		if ( ! $sms ) {
			$waiting_msg = sprintf( 'We are currently verifying your %s payment (TrxID: %s). Once confirmed, your order will be completed automatically.', $label, $trx_id );
			$order->update_meta_data( '_mfs_verify_status', 'waiting' );
			$order->update_meta_data( '_mfs_verify_note', $waiting_msg );
			$order->save();
			return false;
		}

		if ( (int) $sms->is_used === 1 && (int) $sms->order_id !== $order->get_id() ) {
			$msg = sprintf( 'Verification Failed: Transaction ID %s has already been used for another order.', $trx_id );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return false;
		}

		if ( ! empty( $sms->provider ) && $sms->provider !== $provider ) {
			$msg = sprintf( 'Verification Failed: This Transaction ID belongs to %s, not %s.', strtoupper( $sms->provider ), $label );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return false;
		}

		$expected_total = round( (float) $order->get_total(), 2 );
		if ( abs( $expected_total - (float) $sms->amount ) >= 0.01 ) {
			$msg = sprintf( 'Verification Failed: Amount mismatch for %s. Order total is Tk %s, but received amount is Tk %s.', $trx_id, number_format( $expected_total, 2 ), number_format( (float) $sms->amount, 2 ) );
			$order->update_meta_data( '_mfs_verify_status', 'failed' );
			$order->update_meta_data( '_mfs_verify_note', $msg );
			$order->add_order_note( $msg );
			$order->save();
			return false;
		}

		$matched = $this->mark_order_and_sms_complete(
			$order,
			$provider,
			(int) $sms->id,
			$trx_id,
			(float) $sms->amount,
			! empty( $sms->sender_number ) ? $sms->sender_number : null
		);

		return (bool) $matched;
	}

	/**
	 * Finalize Order Status & Atomically Lock SMS Row
	 */
	private function mark_order_and_sms_complete( WC_Order $order, $provider, $sms_id, $trx_id, $amount, $sender_number = null ) {
		global $wpdb;
		$target_status = $this->determine_post_match_order_status( $order );
		$label         = ( 'nagad' === $provider ) ? 'Nagad' : 'bKash';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->table_name,
			[
				'is_used'  => 1,
				'order_id' => $order->get_id(),
			],
			[
				'id'      => (int) $sms_id,
				'is_used' => 0,
			],
			[ '%d', '%d' ],
			[ '%d', '%d' ]
		);

		if ( ! $updated ) {
			return null;
		}

		$clean_sender = ! empty( $sender_number ) ? self::normalize_phone( $sender_number ) : '';
		if ( '' !== $clean_sender && 'UNPARSED' !== $clean_sender ) {
			$order->update_meta_data( '_mfs_sender_number', $clean_sender );
			$success_msg = sprintf(
				'%s Payment Verified! Transaction ID: %s | Sender: %s | Paid: Tk %s.',
				$label,
				$trx_id,
				$clean_sender,
				number_format( (float) $amount, 2 )
			);
		} else {
			$success_msg = sprintf(
				'%s Payment Verified! Transaction ID: %s | Paid: Tk %s.',
				$label,
				$trx_id,
				number_format( (float) $amount, 2 )
			);
		}

		$order->update_meta_data( '_mfs_verify_status', 'verified' );
		$order->update_meta_data( '_mfs_verify_note', $success_msg );
		$order->payment_complete( $trx_id );
		$order->update_status( $target_status, $success_msg );

		return $order->get_id();
	}

	/**
	 * Shared Checkout Field Validation for Gateways
	 */
	public static function validate_checkout_fields( $provider, $raw_trx ) {
		global $wpdb;

		$label  = ( 'nagad' === $provider ) ? 'Nagad' : 'bKash';
		$trx_id = self::normalize_trx_id( wp_unslash( $raw_trx ) );

		if ( 'BDT' !== strtoupper( (string) get_woocommerce_currency() ) ) {
			wc_add_notice( sprintf( '%s auto-verification only supports BDT currency.', $label ), 'error' );
			return false;
		}

		if ( ! self::is_valid_trx_id( $provider, $trx_id ) ) {
			wc_add_notice(
				sprintf(
					'Please enter a valid %d-character %s Transaction ID (letters & numbers only).',
					self::get_trx_id_length( $provider ),
					$label
				),
				'error'
			);
			return false;
		}

		$table = $wpdb->prefix . 'acbn_mfs_auto_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$sms = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE trx_id = %s LIMIT 1", $trx_id ) );

		if ( $sms ) {
			if ( (int) $sms->is_used === 1 ) {
				wc_add_notice( sprintf( 'This %s Transaction ID has already been used.', $label ), 'error' );
				return false;
			}

			if ( ! empty( $sms->provider ) && $sms->provider !== $provider ) {
				wc_add_notice( sprintf( 'Gateway mismatch: This Transaction ID was received on %s, not %s.', strtoupper( $sms->provider ), $label ), 'error' );
				return false;
			}

			$cart_total = WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0;
			if ( abs( $cart_total - (float) $sms->amount ) >= 0.01 ) {
				wc_add_notice(
					sprintf(
						'Amount mismatch: Your order total is Tk %s, but we received Tk %s for this Transaction ID.',
						number_format( $cart_total, 2 ),
						number_format( (float) $sms->amount, 2 )
					),
					'error'
				);
				return false;
			}
		}

		return true;
	}

	/**
	 * Shared Order Payment Processing for Gateways
	 */
	public static function process_order_payment( $order_id, $provider, $raw_trx, $gateway ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return [ 'result' => 'failure' ];
		}

		$label  = ( 'nagad' === $provider ) ? 'Nagad' : 'bKash';
		$trx_id = self::normalize_trx_id( wp_unslash( $raw_trx ) );

		$order->update_meta_data( '_mfs_provider', $provider );
		$order->update_meta_data( '_mfs_trx_id', $trx_id );
		$order->update_status(
			'on-hold',
			sprintf(
				'Awaiting %s payment verification. TrxID: %s | Amount: Tk %s',
				$label,
				$trx_id,
				number_format( (float) $order->get_total(), 2 )
			)
		);
		$order->save();

		self::instance()->try_match_existing_sms( $order, $provider, $trx_id );

		WC()->cart->empty_cart();

		return [
			'result'    => 'success',
			'redirect'  => $gateway->get_return_url( $order ),
			'order_id'  => $order->get_id(),
			'order_key' => $order->get_order_key(),
		];
	}
}