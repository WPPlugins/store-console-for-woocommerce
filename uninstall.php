<?php
/**
 * Uninstall Store Console for WooCommerce.
 *
 * Remove plugin-owned roles, capabilities, settings, caches, scheduled events,
 * and audit history only. WooCommerce data and user accounts are preserved.
 *
 * @package StoreConsoleForWooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'scfwc_daily_audit_cleanup' );
remove_role( 'scfwc_store_manager' );

$administrator = get_role( 'administrator' );
if ( $administrator ) {
	$custom_caps = array(
		'scfwc_access_dashboard',
		'scfwc_view_analytics',
		'scfwc_view_products',
		'scfwc_create_products',
		'scfwc_edit_products',
		'scfwc_delete_products',
		'scfwc_manage_inventory',
		'scfwc_view_orders',
		'scfwc_manage_orders',
		'scfwc_refund_orders',
		'scfwc_view_customers',
		'scfwc_edit_customers',
		'scfwc_view_logs',
		'scfwc_manage_product_brands',
		'scfwc_manage_product_categories',
	);
	foreach ( $custom_caps as $cap ) {
		$administrator->remove_cap( $cap );
	}
}

foreach ( array( 'scfwc_version', 'scfwc_db_version', 'scfwc_roles_version', 'scfwc_cache_version', 'scfwc_settings' ) as $option ) {
	delete_option( $option );
}

global $wpdb;

$transient_like         = $wpdb->esc_like( '_transient_scfwc_' ) . '%';
$transient_timeout_like = $wpdb->esc_like( '_transient_timeout_scfwc_' ) . '%';

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$transient_like,
		$transient_timeout_like
	)
);

// Audit records are private operational data and should not outlive uninstall.
$table_name = $wpdb->prefix . 'scfwc_activity_log';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );
