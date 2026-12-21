<?php
/**
 * Role and capability management.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Roles {

	const ROLE = 'scfwc_store_manager';

	/**
	 * Custom capabilities grouped by module.
	 *
	 * @return array<int,string>
	 */
	public static function custom_caps() {
		return array(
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
	}

	/**
	 * Native capabilities required by media handling and product CRUD helpers.
	 * wp-admin remains blocked for this role.
	 *
	 * @return array<int,string>
	 */
	public static function native_caps() {
		return array(
			'read',
			'upload_files',
			'edit_products',
			'edit_others_products',
			'publish_products',
			'read_private_products',
			'delete_products',
			'delete_others_products',
		);
	}

	/**
	 * Install or synchronize the Store Manager role and administrator capabilities.
	 *
	 * @return void
	 */
	public static function install() {
		$caps = array_fill_keys( array_merge( self::native_caps(), self::custom_caps() ), true );

		$role = get_role( self::ROLE );
		if ( ! $role ) {
			$role = add_role(
				self::ROLE,
				__( 'Store Console Manager', 'store-console-for-woocommerce' ),
				$caps
			);
		}

		if ( $role ) {
			foreach ( $caps as $cap => $grant ) {
				$role->add_cap( $cap, $grant );
			}
		}

		$administrator = get_role( 'administrator' );
		if ( $administrator ) {
			foreach ( self::custom_caps() as $cap ) {
				$administrator->add_cap( $cap, true );
			}
		}

		update_option( 'scfwc_roles_version', SCFWC_VERSION, false );
	}

	/**
	 * Reapply capabilities after plugin upgrades.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$role = get_role( self::ROLE );
		if ( SCFWC_VERSION !== get_option( 'scfwc_roles_version' ) || ( $role && ( ! $role->has_cap( 'scfwc_manage_product_brands' ) || ! $role->has_cap( 'scfwc_manage_product_categories' ) ) ) ) {
			self::install();
		}
	}

	/**
	 * Whether a user is an operational Store Manager rather than a WordPress administrator.
	 *
	 * @param WP_User|int|null $user User.
	 * @return bool
	 */
	public static function is_store_manager( $user = null ) {
		if ( null === $user ) {
			$user = wp_get_current_user();
		} elseif ( is_numeric( $user ) ) {
			$user = get_user_by( 'id', absint( $user ) );
		}

		return $user instanceof WP_User
			&& user_can( $user, 'scfwc_access_dashboard' )
			&& ! user_can( $user, 'manage_options' );
	}

	/**
	 * Whether the current user may access the frontend dashboard.
	 *
	 * @return bool
	 */
	public static function can_access() {
		return current_user_can( 'scfwc_access_dashboard' ) || current_user_can( 'manage_options' );
	}
}
