<?php
/**
 * Inventory operations.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Inventory_Service {

	/**
	 * Return a paginated inventory view including variation stock.
	 *
	 * @param array $params Parameters.
	 * @return array
	 */
	public static function get_inventory( $params ) {
		$page     = SCFWC_Utils::clamp_int( isset( $params['page'] ) ? $params['page'] : 1, 1, 100000 );
		$per_page = SCFWC_Utils::clamp_int( isset( $params['per_page'] ) ? $params['per_page'] : 20, 1, 100 );
		$filter   = isset( $params['filter'] ) ? sanitize_key( $params['filter'] ) : 'all';
		$search   = isset( $params['search'] ) ? strtolower( sanitize_text_field( wp_unslash( $params['search'] ) ) ) : '';
		$rows     = self::all_rows();

		$rows = array_values(
			array_filter(
				$rows,
				function ( $row ) use ( $filter, $search ) {
					if ( $search ) {
						$haystack = strtolower( $row['name'] . ' ' . $row['sku'] . ' ' . $row['parent_name'] );
						if ( false === strpos( $haystack, $search ) ) {
							return false;
						}
					}
					if ( 'low' === $filter && ! $row['is_low_stock'] ) {
						return false;
					}
					if ( 'outofstock' === $filter && 'outofstock' !== $row['stock_status'] ) {
						return false;
					}
					if ( 'instock' === $filter && 'instock' !== $row['stock_status'] ) {
						return false;
					}
					if ( 'onbackorder' === $filter && 'onbackorder' !== $row['stock_status'] ) {
						return false;
					}
					return true;
				}
			)
		);

		$total       = count( $rows );
		$total_pages = $total ? (int) ceil( $total / $per_page ) : 0;
		$offset      = ( $page - 1 ) * $per_page;
		$items       = array_slice( $rows, $offset, $per_page );

		return array(
			'items'       => $items,
			'total'       => $total,
			'total_pages' => $total_pages,
			'page'        => $page,
			'per_page'    => $per_page,
			'low_stock_threshold' => absint( get_option( 'woocommerce_notify_low_stock_amount', 2 ) ),
		);
	}

	/**
	 * Update stock for a product or variation.
	 *
	 * @param int   $product_id Product/variation ID.
	 * @param array $data       Data.
	 * @return array|WP_Error
	 */
	public static function update_stock( $product_id, $data ) {
		$product = wc_get_product( absint( $product_id ) );
		if ( ! $product || ! $product->is_type( array( 'simple', 'variable', 'variation' ) ) ) {
			return new WP_Error( 'scfwc_inventory_product_not_found', __( 'Product not found or unsupported inventory type.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$manage = isset( $data['manage_stock'] ) ? SCFWC_Utils::to_bool( $data['manage_stock'] ) : $product->get_manage_stock();
		$status = isset( $data['stock_status'] ) ? sanitize_key( $data['stock_status'] ) : $product->get_stock_status();
		if ( ! in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$status = 'instock';
		}

		$product->set_manage_stock( $manage );
		if ( $manage ) {
			$quantity = isset( $data['stock_quantity'] ) && '' !== (string) $data['stock_quantity'] ? wc_stock_amount( $data['stock_quantity'] ) : 0;
			$product->set_stock_quantity( $quantity );
			if ( isset( $data['stock_status'] ) ) {
				$product->set_stock_status( $status );
			} else {
				$product->set_stock_status( $quantity > 0 ? 'instock' : 'outofstock' );
			}
		} else {
			$product->set_stock_quantity( null );
			$product->set_stock_status( $status );
		}

		$product->save();

		SCFWC_Audit_Service::log(
			'inventory_updated',
			'inventory',
			$product->get_id(),
			sprintf(
				/* translators: 1: Product name, 2: Product ID. */
				__( 'Updated stock for "%1$s" (#%2$d)', 'store-console-for-woocommerce' ),
				$product->get_name(),
				$product->get_id()
			),
			array(
				'manage_stock'   => $manage,
				'stock_quantity' => $manage ? $quantity : null,
				'stock_status'   => $product->get_stock_status(),
				'is_variation'   => $product->is_type( 'variation' ),
			),
			null,
			null,
			$product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id()
		);

		wc_delete_product_transients( $product->get_id() );
		SCFWC_Utils::bump_cache_version();
		return self::row( $product );
	}

	/**
	 * Build and cache all inventory rows.
	 *
	 * @return array
	 */
	private static function all_rows() {
		$key    = SCFWC_Utils::cache_key( 'inventory_rows' );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$products = wc_get_products(
			array(
				'limit'   => -1,
				'status'  => array( 'publish', 'draft', 'pending', 'private' ),
				'type'    => array( 'simple', 'variable' ),
				'orderby' => 'name',
				'order'   => 'ASC',
			)
		);

		$rows = array();
		foreach ( $products as $product ) {
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $variation_id ) {
					$variation = wc_get_product( $variation_id );
					if ( $variation instanceof WC_Product_Variation ) {
						$rows[] = self::row( $variation, $product->get_name() );
					}
				}
				if ( $product->get_manage_stock() ) {
					$rows[] = self::row( $product );
				}
			} else {
				$rows[] = self::row( $product );
			}
		}

		usort(
			$rows,
			function ( $a, $b ) {
				if ( $a['is_low_stock'] !== $b['is_low_stock'] ) {
					return $a['is_low_stock'] ? -1 : 1;
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		set_transient( $key, $rows, MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Serialize inventory row.
	 *
	 * @param WC_Product $product     Product.
	 * @param string     $parent_name Parent name.
	 * @return array
	 */
	private static function row( $product, $parent_name = '' ) {
		$threshold = absint( get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
		$quantity  = $product->get_stock_quantity();
		$is_low    = $product->get_manage_stock() && null !== $quantity && $quantity <= $threshold && $quantity > 0;
		$name      = $product->get_name();
		if ( $product instanceof WC_Product_Variation ) {
			$attrs = wc_get_formatted_variation( $product, true, false, true );
			if ( $attrs ) {
				$name = $parent_name . ' — ' . wp_strip_all_tags( $attrs );
			}
		}

		return array(
			'id'              => $product->get_id(),
			'parent_id'       => $product->get_parent_id(),
			'parent_name'     => $parent_name,
			'name'            => $name,
			'type'            => $product->get_type(),
			'sku'             => $product->get_sku(),
			'manage_stock'    => $product->get_manage_stock(),
			'stock_quantity'  => $quantity,
			'stock_status'    => $product->get_stock_status(),
			'is_low_stock'    => $is_low,
			'image'           => SCFWC_Utils::image_data( $product->get_image_id() ),
			'dashboard_url'   => $product->get_parent_id()
				? SCFWC_Utils::dashboard_url( 'products', $product->get_parent_id() )
				: SCFWC_Utils::dashboard_url( 'products', $product->get_id() ),
		);
	}
}
