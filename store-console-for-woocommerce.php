<?php
/**
 * Plugin Name: Store Console for WooCommerce
 * Description: Give store staff a separate frontend WooCommerce dashboard without full WordPress admin access.
 * Version:     1.0.0
 * Author:      Habib Ullah Noori
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: store-console-for-woocommerce
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 */

defined( 'ABSPATH' ) || exit;

define( 'SCFWC_VERSION', '1.0.0' );
define( 'SCFWC_MIN_WC_VERSION', '8.2' );
define( 'SCFWC_FILE', __FILE__ );
define( 'SCFWC_PATH', plugin_dir_path( __FILE__ ) );
define( 'SCFWC_URL', plugin_dir_url( __FILE__ ) );
define( 'SCFWC_BASENAME', plugin_basename( __FILE__ ) );

require_once SCFWC_PATH . 'includes/class-scfwc-utils.php';
require_once SCFWC_PATH . 'includes/class-scfwc-roles.php';
require_once SCFWC_PATH . 'includes/class-scfwc-audit-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-settings.php';
require_once SCFWC_PATH . 'includes/class-scfwc-activator.php';
require_once SCFWC_PATH . 'includes/class-scfwc-auth.php';
require_once SCFWC_PATH . 'includes/class-scfwc-router.php';
require_once SCFWC_PATH . 'includes/class-scfwc-dashboard-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-orders-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-products-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-inventory-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-customers-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-analytics-service.php';
require_once SCFWC_PATH . 'includes/class-scfwc-rest.php';
require_once SCFWC_PATH . 'includes/class-scfwc-plugin.php';


/**
 * WordPress.org automatically supplies translations for this text domain.
 */
add_filter(
	'plugin_action_links_' . SCFWC_BASENAME,
	function ( $links ) {
		$dashboard = '<a href="' . esc_url( SCFWC_Utils::dashboard_url() ) . '">' . esc_html__( 'Store Dashboard', 'store-console-for-woocommerce' ) . '</a>';
		$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=scfwc-settings' ) ) . '">' . esc_html__( 'Settings', 'store-console-for-woocommerce' ) . '</a>';
		array_unshift( $links, $dashboard, $settings );
		return $links;
	}
);

register_activation_hook( __FILE__, array( 'SCFWC_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SCFWC_Activator', 'deactivate' ) );

/**
 * Declare HPOS compatibility before WooCommerce initializes.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

/**
 * Bootstrap only after plugins are loaded so the WooCommerce dependency can be verified.
 */
add_action(
	'plugins_loaded',
	function () {
		SCFWC_Settings::init();
		SCFWC_Audit_Service::init();
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					?>
					<div class="notice notice-error">
						<p>
							<?php esc_html_e( 'Store Console requires WooCommerce to be installed and active.', 'store-console-for-woocommerce' ); ?>
						</p>
					</div>
					<?php
				}
			);
			return;
		}

		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, SCFWC_MIN_WC_VERSION, '<' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					?>
					<div class="notice notice-error">
						<p>
							<?php
							printf(
								/* translators: %s: Minimum required WooCommerce version. */
								esc_html__( 'Store Console for WooCommerce requires WooCommerce %s or newer.', 'store-console-for-woocommerce' ),
								esc_html( SCFWC_MIN_WC_VERSION )
							);
							?>
						</p>
					</div>
					<?php
				}
			);
			return;
		}

		SCFWC_Plugin::instance()->init();
	}
);
