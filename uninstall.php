<?php
/**
 * Fired when the plugin is uninstalled.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'acbn_bkash_auto_settings' );
delete_option( 'acbn_bkash_device_heartbeat' );
delete_option( 'acbn_mfs_registered_devices' );
delete_option( 'acbn_mfs_modal_template' );
delete_option( 'acbn_mfs_contact_info' );
delete_option( 'acbn_mfs_db_version' );
delete_option( 'woocommerce_acbn_bkash_auto_settings' );
delete_option( 'woocommerce_acbn_nagad_auto_settings' );

$acbn_table_name = $wpdb->prefix . 'acbn_mfs_auto_logs';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
$wpdb->query( "DROP TABLE IF EXISTS {$acbn_table_name}" );