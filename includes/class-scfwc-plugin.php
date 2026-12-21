<?php
/**
 * Main plugin coordinator.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Plugin {

	/** @var SCFWC_Plugin|null */
	private static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return SCFWC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize components.
	 *
	 * @return void
	 */
	public function init() {
		SCFWC_Roles::maybe_upgrade();
		SCFWC_Activator::maybe_upgrade();
		SCFWC_Auth::init();
		SCFWC_Router::init();
		SCFWC_REST::init();

		$cache_events = array(
			'woocommerce_new_order',
			'woocommerce_update_order',
			'woocommerce_order_status_changed',
			'woocommerce_refund_created',
			'woocommerce_new_product',
			'woocommerce_update_product',
			'woocommerce_delete_product',
			'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock',
			'created_product_cat',
			'edited_product_cat',
			'delete_product_cat',
		);

		foreach ( $cache_events as $event ) {
			add_action( $event, array( __CLASS__, 'invalidate_caches' ), 10, 0 );
		}
	}

	/**
	 * Invalidate cached dashboard, analytics and inventory responses after store data changes.
	 *
	 * @return void
	 */
	public static function invalidate_caches() {
		SCFWC_Utils::bump_cache_version();
	}
}
