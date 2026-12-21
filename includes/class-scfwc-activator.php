<?php
/**
 * Activation and deactivation behavior.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Activator {

	/**
	 * Plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		SCFWC_Roles::install();
		SCFWC_Audit_Service::install_table();
		if ( ! wp_next_scheduled( SCFWC_Audit_Service::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', SCFWC_Audit_Service::CLEANUP_HOOK );
		}
		SCFWC_Router::register_rewrite_rules();
		flush_rewrite_rules();
		update_option( 'scfwc_version', SCFWC_VERSION, false );
		update_option( 'scfwc_db_version', SCFWC_VERSION, false );
		if ( false === get_option( 'scfwc_cache_version', false ) ) {
			add_option( 'scfwc_cache_version', 1, '', false );
		}
	}

	/**
	 * Run versioned database migrations on plugin init if needed.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$db_version = get_option( 'scfwc_db_version', '1.0.0' );
		if ( version_compare( $db_version, SCFWC_VERSION, '<' ) ) {
			SCFWC_Audit_Service::install_table();
			update_option( 'scfwc_db_version', SCFWC_VERSION, false );
			update_option( 'scfwc_version', SCFWC_VERSION, false );
		}
	}

	/**
	 * Plugin deactivation. Store data and user accounts are preserved, while the
	 * role definition is removed so a deactivated plugin cannot expose wp-admin
	 * product capabilities to operational staff. Reactivation restores the role.
	 *
	 * @return void
	 */
	public static function deactivate() {
		remove_role( SCFWC_Roles::ROLE );
		wp_clear_scheduled_hook( SCFWC_Audit_Service::CLEANUP_HOOK );
		flush_rewrite_rules();
	}
}
