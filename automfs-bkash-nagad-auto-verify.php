<?php
/**
 * Plugin Name:       AutoMFS – Manual Payment Auto-Verify for bKash & Nagad
 * Plugin URI:        https://automfs.connectivo.net/
 * Description:       Automate manual bKash and Nagad Send Money/Cash Out/Payment verification in WooCommerce via real-time SMS webhooks, mobile-friendly checkout modals, and automated Transaction ID (TrxID/TxnID) & exact amount matching.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Akmal H. Abir
 * Author URI:        https://profiles.wordpress.org/wpabir/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       automfs-manual-payment-auto-verify-bkash-nagad
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ACBN_MFS_VERSION', '1.0.1' );
define( 'ACBN_MFS_PLUGIN_FILE', __FILE__ );
define( 'ACBN_MFS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACBN_MFS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ACBN_MFS_PLUGIN_DIR . 'includes/class-acbn-mfs-core.php';
require_once ACBN_MFS_PLUGIN_DIR . 'admin/class-acbn-mfs-admin.php';
require_once ACBN_MFS_PLUGIN_DIR . 'public/class-acbn-mfs-public.php';

/**
 * Activation Hook: Create Custom SMS Logs Table & Default Settings
 */
register_activation_hook( __FILE__, [ 'ACBN_MFS_Core', 'activate' ] );

/**
 * Initialize Plugin
 */
function acbn_mfs_init_plugin() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p><strong>AutoMFS</strong> requires <strong>WooCommerce</strong> to be installed and active.</p></div>';
			}
		);
		return;
	}

	ACBN_MFS_Core::instance();

	if ( is_admin() ) {
		ACBN_MFS_Admin::instance();
	}

	ACBN_MFS_Public::instance();
}
add_action( 'plugins_loaded', 'acbn_mfs_init_plugin', 15 );

/**
 * Register WooCommerce Payment Gateways
 */
function acbn_mfs_register_gateways( $gateways ) {
	if ( class_exists( 'WC_Payment_Gateway' ) ) {
		require_once ACBN_MFS_PLUGIN_DIR . 'includes/class-acbn-gateway-bkash.php';
		require_once ACBN_MFS_PLUGIN_DIR . 'includes/class-acbn-gateway-nagad.php';
		$gateways[] = 'WC_Gateway_ACBN_Bkash_Auto';
		$gateways[] = 'WC_Gateway_ACBN_Nagad_Auto';
	}
	return $gateways;
}
add_filter( 'woocommerce_payment_gateways', 'acbn_mfs_register_gateways' );