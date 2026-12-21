<?php
/**
 * Standalone frontend dashboard shell.
 *
 * @var string  $section
 * @var int     $item_id
 * @var WP_User $user
 */

defined( 'ABSPATH' ) || exit;

$permissions = array(
	'analytics'                 => current_user_can( 'scfwc_view_analytics' ) || current_user_can( 'manage_options' ),
	'view_products'             => current_user_can( 'scfwc_view_products' ) || current_user_can( 'manage_options' ),
	'create_products'           => current_user_can( 'scfwc_create_products' ) || current_user_can( 'manage_options' ),
	'edit_products'             => current_user_can( 'scfwc_edit_products' ) || current_user_can( 'manage_options' ),
	'manage_product_categories' => current_user_can( 'scfwc_manage_product_categories' ) || current_user_can( 'manage_options' ),
	'manage_product_brands'     => current_user_can( 'scfwc_manage_product_brands' ) || current_user_can( 'manage_options' ),
	'delete_products'           => current_user_can( 'scfwc_delete_products' ) || current_user_can( 'manage_options' ),
	'inventory'                 => current_user_can( 'scfwc_manage_inventory' ) || current_user_can( 'manage_options' ),
	'view_orders'               => current_user_can( 'scfwc_view_orders' ) || current_user_can( 'manage_options' ),
	'manage_orders'             => current_user_can( 'scfwc_manage_orders' ) || current_user_can( 'manage_options' ),
	'refund_orders'             => current_user_can( 'scfwc_refund_orders' ) || current_user_can( 'manage_options' ),
	'view_customers'            => current_user_can( 'scfwc_view_customers' ) || current_user_can( 'manage_options' ),
	'edit_customers'            => current_user_can( 'scfwc_edit_customers' ) || current_user_can( 'manage_options' ),
	'view_logs'                 => current_user_can( 'scfwc_view_logs' ) || current_user_can( 'manage_options' ),
);

$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
$config = array(
	'restRoot'      => esc_url_raw( rest_url( SCFWC_REST::NAMESPACE . '/' ) ),
	'nonce'         => wp_create_nonce( 'wp_rest' ),
	'section'       => $section,
	'itemId'        => $item_id,
	'dashboardUrl'  => SCFWC_Utils::dashboard_url(),
	'loginUrl'      => SCFWC_Utils::login_url(),
	'plainPermalinks' => ! get_option( 'permalink_structure' ),
	'logoutUrl'     => wp_logout_url( SCFWC_Utils::login_url() ),
	'shopUrl'       => wc_get_page_permalink( 'shop' ),
	'currency'      => get_woocommerce_currency(),
	'currencySymbol'=> get_woocommerce_currency_symbol(),
	'weightUnit'    => get_option( 'woocommerce_weight_unit', 'kg' ),
	'dimensionUnit' => get_option( 'woocommerce_dimension_unit', 'cm' ),
	'locale'        => get_locale(),
	'tagLimit'      => SCFWC_Settings::tag_limit(),
	'hasBrands'     => taxonomy_exists( SCFWC_Utils::brand_taxonomy() ),
	'permissions'   => $permissions,
	'countries'     => $countries,
	'user'          => array(
		'id'           => $user->ID,
		'displayName'  => $user->display_name,
		'email'        => $user->user_email,
		'avatar'       => get_avatar_url( $user->ID, array( 'size' => 96 ) ),
	),
	'version'       => SCFWC_VERSION,
);

$nav_items = array(
	'dashboard' => array(
		'label' => __( 'Dashboard', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url(),
		'cap'   => 'scfwc_access_dashboard',
		'icon'  => '<path d="M4 13h6V4H4z"></path><path d="M14 20h6v-9h-6z"></path><path d="M4 20h6v-3H4z"></path><path d="M14 7h6V4h-6z"></path>',
	),
	'orders' => array(
		'label' => __( 'Orders', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'orders' ),
		'cap'   => 'scfwc_view_orders',
		'icon'  => '<path d="M6 3h12v18H6z"></path><path d="M9 8h6"></path><path d="M9 12h6"></path><path d="M9 16h4"></path>',
	),
	'products' => array(
		'label' => __( 'Products', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'products' ),
		'cap'   => 'scfwc_view_products',
		'icon'  => '<path d="m4 7 8-4 8 4-8 4z"></path><path d="m4 7 8 4 8-4v10l-8 4-8-4z"></path><path d="M12 11v10"></path>',
	),
	'inventory' => array(
		'label' => __( 'Inventory', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'inventory' ),
		'cap'   => 'scfwc_manage_inventory',
		'icon'  => '<path d="M3 7h18"></path><path d="M5 7v13h14V7"></path><path d="M9 11h6"></path><path d="M8 3h8l2 4H6z"></path>',
	),
	'customers' => array(
		'label' => __( 'Customers', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'customers' ),
		'cap'   => 'scfwc_view_customers',
		'icon'  => '<circle cx="9" cy="8" r="4"></circle><path d="M2 21c1-5 3-7 7-7s6 2 7 7"></path><path d="M17 7a3 3 0 1 1 0 6"></path><path d="M17 15c3 0 5 2 5 6"></path>',
	),
	'analytics' => array(
		'label' => __( 'Analytics', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'analytics' ),
		'cap'   => 'scfwc_view_analytics',
		'icon'  => '<path d="M4 20V10"></path><path d="M10 20V4"></path><path d="M16 20v-7"></path><path d="M22 20H2"></path>',
	),
	'logs' => array(
		'label' => __( 'Logs', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'logs' ),
		'cap'   => 'scfwc_view_logs',
		'icon'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line>',
	),
	'profile' => array(
		'label' => __( 'My Profile', 'store-console-for-woocommerce' ),
		'url'   => SCFWC_Utils::dashboard_url( 'profile' ),
		'cap'   => 'scfwc_access_dashboard',
		'icon'  => '<circle cx="12" cy="8" r="4"></circle><path d="M4 21c1-5 4-7 8-7s7 2 8 7"></path>',
	),
);

$active_section = $section;
if ( 'order-detail' === $active_section ) {
	$active_section = 'orders';
} elseif ( 'product-edit' === $active_section ) {
	$active_section = 'products';
} elseif ( 'customer-detail' === $active_section ) {
	$active_section = 'customers';
}

wp_enqueue_style( 'scfwc-dashboard', SCFWC_URL . 'assets/css/dashboard.css', array(), SCFWC_VERSION );
wp_enqueue_script( 'scfwc-dashboard', SCFWC_URL . 'assets/js/dashboard.js', array(), SCFWC_VERSION, true );
wp_add_inline_script(
	'scfwc-dashboard',
	'window.SCFWC_CONFIG = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
	'before'
);
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php echo esc_html( __( 'Store Console', 'store-console-for-woocommerce' ) . ' — ' . SCFWC_Settings::store_name() ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="scfwc-body" data-section="<?php echo esc_attr( $section ); ?>">
	<div class="scfwc-shell" id="scfwc-shell">
		<div class="scfwc-mobile-backdrop" id="scfwc-mobile-backdrop"></div>

		<aside class="scfwc-sidebar" id="scfwc-sidebar">
			<div class="scfwc-sidebar-brand">
				<a href="<?php echo esc_url( SCFWC_Utils::dashboard_url() ); ?>" class="scfwc-brand-link">
					<span class="scfwc-brand-icon" aria-hidden="true">
						<svg viewBox="0 0 64 44" xmlns="http://www.w3.org/2000/svg">
                        <rect x="4" y="5" width="56" height="34" rx="6" fill="#01411c" stroke="#ffffff" stroke-width="2"/>
                        <path d="m17 16 8 6-8 6" fill="none" stroke="#ffffff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M31 29h16" stroke="#f5c95d" stroke-width="3.5" stroke-linecap="round"/>
                    </svg>
					</span>
					<span class="scfwc-brand-copy"><strong>Store</strong><span>Console</span><small><?php esc_html_e( 'for WooCommerce', 'store-console-for-woocommerce' ); ?></small></span>
				</a>
				<button class="scfwc-sidebar-close" id="scfwc-sidebar-close" type="button" aria-label="<?php esc_attr_e( 'Close navigation', 'store-console-for-woocommerce' ); ?>">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12"></path><path d="M18 6 6 18"></path></svg>
				</button>
			</div>

			<nav class="scfwc-nav" aria-label="<?php esc_attr_e( 'Store Manager navigation', 'store-console-for-woocommerce' ); ?>">
				<?php foreach ( $nav_items as $nav_key => $nav_item ) : ?>
					<?php if ( ! current_user_can( $nav_item['cap'] ) && ! current_user_can( 'manage_options' ) ) { continue; } ?>
					<a class="scfwc-nav-link <?php echo $active_section === $nav_key ? 'is-active' : ''; ?>" href="<?php echo esc_url( $nav_item['url'] ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><?php echo $nav_item['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></svg>
						<span><?php echo esc_html( $nav_item['label'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="scfwc-sidebar-foot">
				<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" target="_blank" rel="noopener">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16l-1 14H5z"></path><path d="M9 7a3 3 0 0 1 6 0"></path></svg>
					<span><?php esc_html_e( 'View Store', 'store-console-for-woocommerce' ); ?></span>
				</a>
				<a href="<?php echo esc_url( wp_logout_url( SCFWC_Utils::login_url() ) ); ?>" class="scfwc-logout-link">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5"></path><path d="M15 12H3"></path><path d="M13 3h7v18h-7"></path></svg>
					<span><?php esc_html_e( 'Sign Out', 'store-console-for-woocommerce' ); ?></span>
				</a>
			</div>
		</aside>

		<div class="scfwc-workspace">
			<header class="scfwc-topbar">
				<div class="scfwc-topbar-left">
					<button class="scfwc-menu-toggle" id="scfwc-menu-toggle" type="button" aria-label="<?php esc_attr_e( 'Open navigation', 'store-console-for-woocommerce' ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16"></path><path d="M4 12h16"></path><path d="M4 17h16"></path></svg>
					</button>
					<div>
						<span class="scfwc-topbar-kicker"><?php echo esc_html( SCFWC_Settings::store_name() ); ?></span>
						<h1 id="scfwc-page-title"><?php esc_html_e( 'Dashboard', 'store-console-for-woocommerce' ); ?></h1>
					</div>
				</div>

				<div class="scfwc-topbar-actions">
					<?php if ( $permissions['create_products'] ) : ?>
						<a class="scfwc-topbar-add" href="<?php echo esc_url( SCFWC_Utils::dashboard_url( 'product-new' ) ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14"></path><path d="M5 12h14"></path></svg>
							<span><?php esc_html_e( 'Add Product', 'store-console-for-woocommerce' ); ?></span>
						</a>
					<?php endif; ?>
					<a class="scfwc-user-chip" href="<?php echo esc_url( SCFWC_Utils::dashboard_url( 'profile' ) ); ?>">
						<img src="<?php echo esc_url( get_avatar_url( $user->ID, array( 'size' => 80 ) ) ); ?>" alt="">
						<span><strong><?php echo esc_html( $user->display_name ); ?></strong><small><?php esc_html_e( 'Store Manager', 'store-console-for-woocommerce' ); ?></small></span>
					</a>
				</div>
			</header>

			<main class="scfwc-main" id="scfwc-main">
				<div id="scfwc-app" class="scfwc-app" aria-live="polite">
					<div class="scfwc-page-loading"><span></span><p><?php esc_html_e( 'Loading store data…', 'store-console-for-woocommerce' ); ?></p></div>
				</div>
			</main>
		</div>
	</div>

	<div class="scfwc-toast-region" id="scfwc-toast-region" aria-live="polite" aria-atomic="false"></div>
	<div class="scfwc-modal-backdrop" id="scfwc-modal-backdrop" hidden>
		<div class="scfwc-modal" role="dialog" aria-modal="true" aria-labelledby="scfwc-modal-title">
			<button class="scfwc-modal-close" id="scfwc-modal-close" type="button" aria-label="<?php esc_attr_e( 'Close dialog', 'store-console-for-woocommerce' ); ?>">
				<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12"></path><path d="M18 6 6 18"></path></svg>
			</button>
			<div id="scfwc-modal-content"></div>
		</div>
	</div>

	<?php wp_footer(); ?>
</body>
</html>
