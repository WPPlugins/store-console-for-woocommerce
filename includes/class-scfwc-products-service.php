<?php
/**
 * WooCommerce product operations.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Products_Service {

	/**
	 * List products using WooCommerce's data-store-aware query APIs.
	 *
	 * @param array $params Parameters.
	 * @return array
	 */
	public static function get_products( $params ) {
		$page     = SCFWC_Utils::clamp_int( isset( $params['page'] ) ? $params['page'] : 1, 1, 100000 );
		$per_page = SCFWC_Utils::clamp_int( isset( $params['per_page'] ) ? $params['per_page'] : 20, 1, 100 );
		$status   = isset( $params['status'] ) ? sanitize_key( $params['status'] ) : '';
		$type     = isset( $params['type'] ) ? sanitize_key( $params['type'] ) : '';
		$search   = isset( $params['search'] ) ? sanitize_text_field( wp_unslash( $params['search'] ) ) : '';

		$args = array(
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			'type'     => array( 'simple', 'variable' ),
		);

		if ( $status && 'all' !== $status ) {
			$args['status'] = array( SCFWC_Utils::product_status( $status ) );
		}
		if ( $type && 'all' !== $type && in_array( $type, array( 'simple', 'variable' ), true ) ) {
			$args['type'] = array( $type );
		}

		if ( $search ) {
			try {
				$data_store = WC_Data_Store::load( 'product' );
				$ids        = $data_store->search_products( $search, '', true, false, 500 );
				$ids        = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
			} catch ( Exception $e ) {
				$ids = array();
			}
			if ( ! $ids ) {
				return array(
					'items'       => array(),
					'total'       => 0,
					'total_pages' => 0,
					'page'        => $page,
					'per_page'    => $per_page,
				);
			}
			$args['include'] = $ids;
		}

		$result   = wc_get_products( $args );
		$products = is_object( $result ) && isset( $result->products ) ? $result->products : array();
		$items    = array();
		foreach ( $products as $product ) {
			if ( $product instanceof WC_Product ) {
				$items[] = self::summary( $product );
			}
		}

		return array(
			'items'       => $items,
			'total'       => is_object( $result ) && isset( $result->total ) ? absint( $result->total ) : count( $items ),
			'total_pages' => is_object( $result ) && isset( $result->max_num_pages ) ? absint( $result->max_num_pages ) : 1,
			'page'        => $page,
			'per_page'    => $per_page,
		);
	}

	/**
	 * Compact product summary.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function summary( $product ) {
		$categories = array();
		foreach ( $product->get_category_ids() as $category_id ) {
			$term = get_term( $category_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$categories[] = $term->name;
			}
		}

		$brand_name = '';
		$brand_tax  = SCFWC_Utils::brand_taxonomy();
		if ( taxonomy_exists( $brand_tax ) ) {
			$brand_terms = get_the_terms( $product->get_id(), $brand_tax );
			if ( is_array( $brand_terms ) && ! empty( $brand_terms ) ) {
				$first_brand = reset( $brand_terms );
				if ( $first_brand instanceof WP_Term ) {
					$brand_name = $first_brand->name;
				}
			}
		}

		$tags = array();
		$tag_terms = get_the_terms( $product->get_id(), 'product_tag' );
		if ( is_array( $tag_terms ) && ! empty( $tag_terms ) ) {
			foreach ( $tag_terms as $t ) {
				if ( $t instanceof WP_Term ) {
					$tags[] = $t->name;
				}
			}
		}

		$price = '';
		if ( $product->is_type( 'variable' ) ) {
			$min = (float) $product->get_variation_price( 'min', false );
			$max = (float) $product->get_variation_price( 'max', false );
			if ( $min || $max ) {
				$price = $min === $max
					? SCFWC_Utils::format_money( $min )
					: SCFWC_Utils::format_money( $min ) . ' – ' . SCFWC_Utils::format_money( $max );
			}
		} elseif ( '' !== $product->get_price( 'edit' ) ) {
			$price = SCFWC_Utils::format_money( $product->get_price( 'edit' ) );
		}

		return array(
			'id'              => $product->get_id(),
			'name'            => $product->get_name(),
			'type'            => $product->get_type(),
			'status'          => $product->get_status(),
			'sku'             => $product->get_sku(),
			'price'           => $price,
			'regular_price'   => $product->get_regular_price( 'edit' ),
			'sale_price'      => $product->get_sale_price( 'edit' ),
			'stock_status'    => $product->get_stock_status(),
			'stock_quantity'  => $product->get_stock_quantity(),
			'manage_stock'    => $product->get_manage_stock(),
			'categories'      => $categories,
			'brand'           => $brand_name,
			'tags'            => $tags,
			'image'           => SCFWC_Utils::image_data( $product->get_image_id() ),
			'variation_count' => $product->is_type( 'variable' ) ? count( $product->get_children() ) : 0,
			'permalink'       => get_permalink( $product->get_id() ),
			'dashboard_url'   => SCFWC_Utils::dashboard_url( 'products', $product->get_id() ),
			'date_modified'   => SCFWC_Utils::iso_date( $product->get_date_modified() ),
		);
	}

	/**
	 * Convert HTML short description into clean, readable text for dashboard display.
	 *
	 * @param string $html Raw excerpt.
	 * @return string
	 */
	public static function readable_short_description( $html ) {
		if ( empty( $html ) ) {
			return '';
		}

		// Replace block tags and br tags with newlines before stripping
		$text = preg_replace( '/<(?:br|br\s*\/|\/p|\/div|\/li)>/i', "\n", (string) $html );
		// Strip remaining HTML tags
		$text = wp_strip_all_tags( $text );
		// Decode HTML entities
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		// Normalize newlines (max 2 consecutive newlines)
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( $text );
	}

	/**
	 * Full product form data.
	 *
	 * @param int $product_id Product ID.
	 * @return array|WP_Error
	 */
	public static function get_product( $product_id ) {
		$product = wc_get_product( absint( $product_id ) );
		if ( ! $product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return new WP_Error( 'scfwc_product_not_found', __( 'Product not found or unsupported product type.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$attributes = array();
		foreach ( $product->get_attributes( 'edit' ) as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute ) {
				continue;
			}
			$options = array();
			if ( $attribute->is_taxonomy() ) {
				$terms = $attribute->get_terms();
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$options[] = array(
							'id'    => $term->term_id,
							'value' => $term->slug,
							'label' => $term->name,
						);
					}
				}
			} else {
				foreach ( $attribute->get_options() as $option ) {
					$options[] = array(
						'id'    => 0,
						'value' => (string) $option,
						'label' => (string) $option,
					);
				}
			}
			$attributes[] = array(
				'id'          => $attribute->get_id(),
				'name'        => $attribute->is_taxonomy() ? wc_attribute_label( $attribute->get_name(), $product ) : $attribute->get_name(),
				'taxonomy'    => $attribute->is_taxonomy() ? $attribute->get_name() : '',
				'is_taxonomy' => $attribute->is_taxonomy(),
				'options'     => $options,
				'visible'     => $attribute->get_visible(),
				'variation'   => $attribute->get_variation(),
				'position'    => $attribute->get_position(),
			);
		}

		$variations = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation instanceof WC_Product_Variation ) {
					continue;
				}
				$variations[] = array(
					'id'             => $variation->get_id(),
					'attributes'     => $variation->get_attributes( 'edit' ),
					'regular_price'  => $variation->get_regular_price( 'edit' ),
					'sale_price'     => $variation->get_sale_price( 'edit' ),
					'sku'            => $variation->get_sku(),
					'manage_stock'   => $variation->get_manage_stock(),
					'stock_quantity' => $variation->get_stock_quantity(),
					'stock_status'   => $variation->get_stock_status(),
					'image'          => SCFWC_Utils::image_data( $variation->get_image_id() ),
					'enabled'        => 'publish' === $variation->get_status(),
					'weight'            => $variation->get_weight( 'edit' ),
					'length'            => $variation->get_length( 'edit' ),
					'width'             => $variation->get_width( 'edit' ),
					'height'            => $variation->get_height( 'edit' ),
					'shipping_class_id' => (int) $variation->get_shipping_class_id( 'edit' ),
				);
			}
		}

		$gallery = array();
		foreach ( $product->get_gallery_image_ids() as $attachment_id ) {
			$image = SCFWC_Utils::image_data( $attachment_id );
			if ( $image ) {
				$gallery[] = $image;
			}
		}

		$brand_id   = 0;
		$brand_name = '';
		$brand_tax  = SCFWC_Utils::brand_taxonomy();
		if ( taxonomy_exists( $brand_tax ) ) {
			$brand_terms = get_the_terms( $product->get_id(), $brand_tax );
			if ( is_array( $brand_terms ) && ! empty( $brand_terms ) ) {
				$first_brand = reset( $brand_terms );
				if ( $first_brand instanceof WP_Term ) {
					$brand_id   = (int) $first_brand->term_id;
					$brand_name = $first_brand->name;
				}
			}
		}

		$tags = array();
		$tag_terms = get_the_terms( $product->get_id(), 'product_tag' );
		if ( is_array( $tag_terms ) && ! empty( $tag_terms ) ) {
			foreach ( $tag_terms as $t ) {
				if ( $t instanceof WP_Term ) {
					$tags[] = array(
						'id'   => (int) $t->term_id,
						'name' => $t->name,
						'slug' => $t->slug,
					);
				}
			}
		}

		return array(
			'id'                 => $product->get_id(),
			'name'               => $product->get_name( 'edit' ),
			'slug'               => $product->get_slug( 'edit' ),
			'type'               => $product->get_type(),
			'status'             => $product->get_status( 'edit' ),
			'description'           => $product->get_description( 'edit' ),
			'short_description'     => self::readable_short_description( $product->get_short_description( 'edit' ) ),
			'raw_short_description' => $product->get_short_description( 'edit' ),
			'sku'                   => $product->get_sku( 'edit' ),
			'regular_price'      => $product->get_regular_price( 'edit' ),
			'sale_price'         => $product->get_sale_price( 'edit' ),
			'catalog_visibility' => $product->get_catalog_visibility( 'edit' ),
			'featured'           => $product->get_featured( 'edit' ),
			'manage_stock'       => $product->get_manage_stock( 'edit' ),
			'stock_quantity'     => $product->get_stock_quantity( 'edit' ),
			'stock_status'       => $product->get_stock_status( 'edit' ),
			'backorders'         => $product->get_backorders( 'edit' ),
			'weight'             => $product->get_weight( 'edit' ),
			'length'             => $product->get_length( 'edit' ),
			'width'              => $product->get_width( 'edit' ),
			'height'             => $product->get_height( 'edit' ),
			'shipping_class_id'  => (int) $product->get_shipping_class_id( 'edit' ),
			'brand_id'           => $brand_id,
			'brand_name'         => $brand_name,
			'tags'               => $tags,
			'weight_unit'        => get_option( 'woocommerce_weight_unit', 'kg' ),
			'dimension_unit'     => get_option( 'woocommerce_dimension_unit', 'cm' ),
			'category_ids'       => $product->get_category_ids( 'edit' ),
			'image'              => SCFWC_Utils::image_data( $product->get_image_id( 'edit' ) ),
			'gallery'            => $gallery,
			'attributes'         => $attributes,
			'default_attributes' => $product->is_type( 'variable' ) ? $product->get_default_attributes( 'edit' ) : array(),
			'variations'         => $variations,
			'permalink'          => get_permalink( $product->get_id() ),
		);
	}

	/**
	 * Product form options.
	 *
	 * @return array
	 */
	public static function get_options() {
		$categories = array();
		$terms      = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$categories[] = array(
					'id'     => $term->term_id,
					'name'   => $term->name,
					'parent' => $term->parent,
				);
			}
		}

		$brands    = array();
		$brand_tax = SCFWC_Utils::brand_taxonomy();
		if ( taxonomy_exists( $brand_tax ) ) {
			$brand_terms = get_terms(
				array(
					'taxonomy'   => $brand_tax,
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			if ( ! is_wp_error( $brand_terms ) && is_array( $brand_terms ) ) {
				foreach ( $brand_terms as $bt ) {
					$brands[] = array(
						'id'   => (int) $bt->term_id,
						'name' => $bt->name,
						'slug' => $bt->slug,
					);
				}
			}
		}

		$available_tags = array();
		$all_tags       = get_terms(
			array(
				'taxonomy'   => 'product_tag',
				'hide_empty' => false,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 100,
			)
		);
		if ( ! is_wp_error( $all_tags ) && is_array( $all_tags ) ) {
			foreach ( $all_tags as $at ) {
				$available_tags[] = array(
					'id'   => (int) $at->term_id,
					'name' => $at->name,
					'slug' => $at->slug,
				);
			}
		}

		return array(
			'categories'          => $categories,
			'brands'              => $brands,
			'available_tags'      => $available_tags,
			'shipping_classes'    => SCFWC_Utils::shipping_classes(),
			'weight_unit'         => get_option( 'woocommerce_weight_unit', 'kg' ),
			'dimension_unit'      => get_option( 'woocommerce_dimension_unit', 'cm' ),
			'has_brand_taxonomy'  => taxonomy_exists( SCFWC_Utils::brand_taxonomy() ),
			'statuses'            => array(
				'publish' => __( 'Published', 'store-console-for-woocommerce' ),
				'draft'   => __( 'Draft', 'store-console-for-woocommerce' ),
				'pending' => __( 'Pending review', 'store-console-for-woocommerce' ),
				'private' => __( 'Private', 'store-console-for-woocommerce' ),
			),
			'types'               => array(
				'simple'   => __( 'Simple product', 'store-console-for-woocommerce' ),
				'variable' => __( 'Variable product', 'store-console-for-woocommerce' ),
			),
			'catalog_visibility'  => wc_get_product_visibility_options(),
			'stock_statuses'      => wc_get_product_stock_status_options(),
			'backorders'          => wc_get_product_backorder_options(),
			'currency'            => get_woocommerce_currency(),
			'currency_symbol'     => get_woocommerce_currency_symbol(),
		);
	}

	/**
	 * Create or update a simple/variable product.
	 *
	 * @param int   $product_id Existing product ID or zero.
	 * @param array $data       Product data.
	 * @return array|WP_Error
	 */
	public static function save_product( $product_id, $data ) {
		try {
			$type = isset( $data['type'] ) ? sanitize_key( $data['type'] ) : 'simple';
			if ( ! in_array( $type, array( 'simple', 'variable' ), true ) ) {
				return new WP_Error( 'scfwc_invalid_product_type', __( 'Only simple and variable products are supported.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
			}

			if ( $product_id ) {
				$product = wc_get_product( absint( $product_id ) );
				if ( ! $product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
					return new WP_Error( 'scfwc_product_not_found', __( 'Product not found or unsupported product type.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
				}
				if ( $product->get_type() !== $type ) {
					return new WP_Error( 'scfwc_product_type_locked', __( 'The product type cannot be changed after creation in this dashboard.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
				}
			} else {
				$product = 'variable' === $type ? new WC_Product_Variable() : new WC_Product_Simple();
			}

			$name = isset( $data['name'] ) ? sanitize_text_field( wp_unslash( $data['name'] ) ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'scfwc_product_name_required', __( 'Product name is required.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
			}

			$sku = isset( $data['sku'] ) ? sanitize_text_field( wp_unslash( $data['sku'] ) ) : '';
			if ( $sku && ! wc_product_has_unique_sku( $product->get_id(), $sku ) ) {
				return new WP_Error( 'scfwc_duplicate_sku', __( 'That SKU is already used by another product.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
			}

			// Respect each store's optional tag limit; default is unlimited.
			$submitted_tags = null;
			if ( isset( $data['tags'] ) ) {
				$raw_tags       = is_array( $data['tags'] ) ? $data['tags'] : explode( ',', (string) $data['tags'] );
				$submitted_tags = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', $raw_tags ) ) ) ) );
				$tag_limit = SCFWC_Settings::tag_limit();
				$existing_count = 0;
				if ( $product_id ) {
					$existing_terms = get_the_terms( $product_id, 'product_tag' );
					$existing_count = is_array( $existing_terms ) ? count( $existing_terms ) : 0;
				}
				if ( $tag_limit && count( $submitted_tags ) > $tag_limit && count( $submitted_tags ) > $existing_count ) {
					return new WP_Error(
						'scfwc_too_many_tags',
						sprintf(
							/* translators: %d: Maximum allowed product tags. */
							__( 'This store allows a maximum of %d product tags.', 'store-console-for-woocommerce' ),
							$tag_limit
						),
						array( 'status' => 400 )
					);
				}
			}

			$product->set_name( $name );
			$product->set_status( SCFWC_Utils::product_status( isset( $data['status'] ) ? $data['status'] : 'draft' ) );
			$product->set_description( isset( $data['description'] ) ? wp_kses_post( wp_unslash( $data['description'] ) ) : '' );

			// Short description preservation and sanitization.
			if ( array_key_exists( 'short_description', $data ) ) {
				$submitted_short = (string) $data['short_description'];
				if ( $product_id ) {
					$existing_raw_short   = (string) $product->get_short_description( 'edit' );
					$existing_clean_short = self::readable_short_description( $existing_raw_short );
					$explicitly_changed   = isset( $data['short_description_changed'] ) ? SCFWC_Utils::to_bool( $data['short_description_changed'] ) : true;

					// If the manager did not explicitly change it or the submitted text matches the stripped existing text,
					// preserve the original stored HTML excerpt completely untouched.
					if ( ( ! $explicitly_changed || trim( $submitted_short ) === trim( $existing_clean_short ) ) && '' !== $existing_raw_short ) {
						$product->set_short_description( $existing_raw_short );
					} else {
						$product->set_short_description( wp_kses_post( wp_unslash( $submitted_short ) ) );
					}
				} else {
					$product->set_short_description( wp_kses_post( wp_unslash( $submitted_short ) ) );
				}
			}
			$product->set_sku( $sku );
			$product->set_catalog_visibility( self::catalog_visibility( isset( $data['catalog_visibility'] ) ? $data['catalog_visibility'] : 'visible' ) );
			$product->set_featured( ! empty( $data['featured'] ) );
			$product->set_category_ids( array_values( array_filter( array_map( 'absint', isset( $data['category_ids'] ) ? (array) $data['category_ids'] : array() ) ) ) );
			$product->set_image_id( isset( $data['image_id'] ) ? absint( $data['image_id'] ) : 0 );
			$product->set_gallery_image_ids( array_values( array_filter( array_map( 'absint', isset( $data['gallery_image_ids'] ) ? (array) $data['gallery_image_ids'] : array() ) ) ) );
			$product->set_weight( isset( $data['weight'] ) ? wc_format_decimal( $data['weight'] ) : '' );
			$product->set_length( isset( $data['length'] ) ? wc_format_decimal( $data['length'] ) : '' );
			$product->set_width( isset( $data['width'] ) ? wc_format_decimal( $data['width'] ) : '' );
			$product->set_height( isset( $data['height'] ) ? wc_format_decimal( $data['height'] ) : '' );
			$product->set_shipping_class_id( isset( $data['shipping_class_id'] ) ? absint( $data['shipping_class_id'] ) : 0 );

			if ( $product->is_type( 'simple' ) ) {
				$product->set_regular_price( self::price( isset( $data['regular_price'] ) ? $data['regular_price'] : '' ) );
				$product->set_sale_price( self::price( isset( $data['sale_price'] ) ? $data['sale_price'] : '' ) );
				self::set_stock_data( $product, $data );
			} else {
				$product->set_regular_price( '' );
				$product->set_sale_price( '' );
				$product->set_manage_stock( false );
				$product->set_attributes( self::build_attributes( isset( $data['attributes'] ) ? (array) $data['attributes'] : array() ) );
				$product->set_default_attributes( self::sanitize_variation_attributes( isset( $data['default_attributes'] ) ? (array) $data['default_attributes'] : array() ) );
			}

			$is_new     = empty( $product_id );
			$product_id = $product->save();

			if ( null !== $submitted_tags ) {
				wp_set_object_terms( $product_id, $submitted_tags, 'product_tag', false );
			}

			if ( array_key_exists( 'brand_id', $data ) ) {
				$brand_id  = absint( $data['brand_id'] );
				$brand_tax = SCFWC_Utils::brand_taxonomy();
				if ( taxonomy_exists( $brand_tax ) ) {
					$brand_terms = $brand_id > 0 ? array( $brand_id ) : array();
					wp_set_object_terms( $product_id, $brand_terms, $brand_tax, false );
				}
			}


			if ( $product->is_type( 'variable' ) && isset( $data['variations'] ) && is_array( $data['variations'] ) ) {
				$result = self::sync_variations( $product, $data['variations'] );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}

			// Log activity.
			$action  = $is_new ? 'product_created' : 'product_updated';
			$summary = $is_new
				? sprintf(
					/* translators: 1: Product type, 2: Product name. */
					__( 'Created %1$s product "%2$s"', 'store-console-for-woocommerce' ),
					$type,
					$name
				)
				: sprintf(
					/* translators: 1: Product type, 2: Product name. */
					__( 'Updated %1$s product "%2$s"', 'store-console-for-woocommerce' ),
					$type,
					$name
				);
			SCFWC_Audit_Service::log(
				$action,
				'product',
				$product_id,
				$summary,
				array(
					'name'   => $name,
					'type'   => $type,
					'status' => $product->get_status(),
					'sku'    => $sku,
				),
				null,
				null,
				$product_id
			);

			wc_delete_product_transients( $product_id );
			SCFWC_Utils::bump_cache_version();
			return self::get_product( $product_id );
		} catch ( WC_Data_Exception $e ) {
			return new WP_Error( 'scfwc_product_validation', $e->getMessage(), array( 'status' => 400 ) );
		} catch ( Exception $e ) {
			return new WP_Error( 'scfwc_product_save_failed', __( 'The product could not be saved.', 'store-console-for-woocommerce' ), array( 'status' => 500 ) );
		}
	}

	/**
	 * Trash a product.
	 *
	 * @param int $product_id Product ID.
	 * @return true|WP_Error
	 */
	public static function delete_product( $product_id ) {
		$product = wc_get_product( absint( $product_id ) );
		if ( ! $product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return new WP_Error( 'scfwc_product_not_found', __( 'Product not found.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$name   = $product->get_name();
		$result = wp_trash_post( $product->get_id() );
		if ( ! $result ) {
			return new WP_Error( 'scfwc_product_delete_failed', __( 'The product could not be moved to Trash.', 'store-console-for-woocommerce' ), array( 'status' => 500 ) );
		}
		SCFWC_Audit_Service::log(
			'product_deleted',
			'product',
			$product->get_id(),
			sprintf(
				/* translators: 1: Product name, 2: Product ID. */
				__( 'Moved product "%1$s" (#%2$d) to Trash', 'store-console-for-woocommerce' ),
				$name,
				$product->get_id()
			),
			array( 'name' => $name ),
			null,
			null,
			$product->get_id()
		);
		SCFWC_Utils::bump_cache_version();
		return true;
	}

	/**
	 * Create a product category.
	 *
	 * @param array $data Category data.
	 * @return array|WP_Error
	 */
	public static function create_category( $data ) {
		if ( ! current_user_can( 'scfwc_manage_product_categories' ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'scfwc_category_forbidden', __( 'You are not authorized to create product categories.', 'store-console-for-woocommerce' ), array( 'status' => 403 ) );
		}

		$name   = isset( $data['name'] ) ? sanitize_text_field( wp_unslash( $data['name'] ) ) : '';
		$parent = isset( $data['parent'] ) ? absint( $data['parent'] ) : 0;
		if ( ! $name ) {
			return new WP_Error( 'scfwc_category_name_required', __( 'Category name is required.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$result = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$term = get_term( $result['term_id'], 'product_cat' );
		return array(
			'id'     => $term->term_id,
			'name'   => $term->name,
			'parent' => $term->parent,
		);
	}

	/**
	 * Create a product brand or return existing if duplicate.
	 *
	 * @param array $data Brand data.
	 * @return array|WP_Error
	 */
	public static function create_brand( $data ) {
		if ( ! current_user_can( 'scfwc_manage_product_brands' ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'scfwc_brand_forbidden', __( 'You are not authorized to create product brands.', 'store-console-for-woocommerce' ), array( 'status' => 403 ) );
		}

		$name = isset( $data['name'] ) ? sanitize_text_field( wp_unslash( $data['name'] ) ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'scfwc_brand_name_required', __( 'Brand name is required.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$brand_tax = SCFWC_Utils::brand_taxonomy();
		if ( ! taxonomy_exists( $brand_tax ) ) {
			return new WP_Error( 'scfwc_brand_tax_missing', __( 'Product brand taxonomy is not registered on this store.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// Check if brand already exists.
		$existing = term_exists( $name, $brand_tax );
		if ( $existing ) {
			$term_id = is_array( $existing ) ? $existing['term_id'] : $existing;
			$term    = get_term( (int) $term_id, $brand_tax );
			if ( $term && ! is_wp_error( $term ) ) {
				return array(
					'id'       => (int) $term->term_id,
					'name'     => $term->name,
					'slug'     => $term->slug,
					'existing' => true,
				);
			}
		}

		$result = wp_insert_term( $name, $brand_tax );
		if ( is_wp_error( $result ) ) {
			if ( 'term_exists' === $result->get_error_code() ) {
				$term_id = $result->get_error_data();
				$term    = get_term( (int) $term_id, $brand_tax );
				if ( $term && ! is_wp_error( $term ) ) {
					return array(
						'id'       => (int) $term->term_id,
						'name'     => $term->name,
						'slug'     => $term->slug,
						'existing' => true,
					);
				}
			}
			return $result;
		}

		$term = get_term( (int) $result['term_id'], $brand_tax );
		SCFWC_Audit_Service::log(
			'brand_created',
			'product_brand',
			(int) $term->term_id,
			sprintf(
				/* translators: %s: Product brand name. */
				__( 'Created product brand "%s"', 'store-console-for-woocommerce' ),
				$term->name
			),
			array(
				'name' => $term->name,
				'slug' => $term->slug,
			)
		);

		return array(
			'id'       => (int) $term->term_id,
			'name'     => $term->name,
			'slug'     => $term->slug,
			'existing' => false,
		);
	}

	/**
	 * Build product attributes from REST payload.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function build_attributes( $rows ) {
		$attributes = array();
		$position   = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$attribute = new WC_Product_Attribute();
			$id        = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$taxonomy  = isset( $row['taxonomy'] ) ? sanitize_key( $row['taxonomy'] ) : '';
			if ( $id && $taxonomy && taxonomy_exists( $taxonomy ) ) {
				$options = array_values( array_filter( array_map( 'absint', isset( $row['option_ids'] ) ? (array) $row['option_ids'] : array() ) ) );
				if ( ! $options ) {
					continue;
				}
				$attribute->set_id( $id );
				$attribute->set_name( $taxonomy );
				$attribute->set_options( $options );
			} else {
				$name = isset( $row['name'] ) ? sanitize_text_field( wp_unslash( $row['name'] ) ) : '';
				if ( ! $name ) {
					continue;
				}
				$options = array();
				foreach ( isset( $row['options'] ) ? (array) $row['options'] : array() as $option ) {
					$option = sanitize_text_field( wp_unslash( $option ) );
					if ( '' !== $option ) {
						$options[] = $option;
					}
				}
				$options = array_values( array_unique( $options ) );
				if ( ! $options ) {
					continue;
				}
				$attribute->set_id( 0 );
				$attribute->set_name( $name );
				$attribute->set_options( $options );
			}
			$attribute->set_position( isset( $row['position'] ) ? absint( $row['position'] ) : $position );
			$attribute->set_visible( ! isset( $row['visible'] ) || SCFWC_Utils::to_bool( $row['visible'] ) );
			$attribute->set_variation( ! empty( $row['variation'] ) );
			$attributes[] = $attribute;
			$position++;
		}
		return $attributes;
	}

	/**
	 * Create/update variations and remove variations omitted from the submitted complete set.
	 *
	 * @param WC_Product_Variable $product    Parent.
	 * @param array               $variations Variations.
	 * @return true|WP_Error
	 */
	private static function sync_variations( $product, $variations ) {
		$existing = array_map( 'absint', $product->get_children() );
		$kept     = array();
		foreach ( $variations as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$variation_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			if ( $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation instanceof WC_Product_Variation || $variation->get_parent_id() !== $product->get_id() ) {
					return new WP_Error( 'scfwc_invalid_variation', __( 'One of the submitted variations does not belong to this product.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
				}
			} else {
				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $product->get_id() );
			}

			$sku = isset( $row['sku'] ) ? sanitize_text_field( wp_unslash( $row['sku'] ) ) : '';
			if ( $sku && ! wc_product_has_unique_sku( $variation->get_id(), $sku ) ) {
				return new WP_Error(
					'scfwc_duplicate_variation_sku',
					sprintf(
						/* translators: %s: Duplicate variation SKU. */
						__( 'Variation SKU "%s" is already in use.', 'store-console-for-woocommerce' ),
						$sku
					),
					array( 'status' => 400 )
				);
			}

			$variation->set_status( ! isset( $row['enabled'] ) || SCFWC_Utils::to_bool( $row['enabled'] ) ? 'publish' : 'private' );
			$variation->set_attributes( self::sanitize_variation_attributes( isset( $row['attributes'] ) ? (array) $row['attributes'] : array() ) );
			$variation->set_regular_price( self::price( isset( $row['regular_price'] ) ? $row['regular_price'] : '' ) );
			$variation->set_sale_price( self::price( isset( $row['sale_price'] ) ? $row['sale_price'] : '' ) );
			$variation->set_sku( $sku );
			$variation->set_image_id( isset( $row['image_id'] ) ? absint( $row['image_id'] ) : 0 );
			$variation->set_weight( isset( $row['weight'] ) ? wc_format_decimal( $row['weight'] ) : '' );
			$variation->set_length( isset( $row['length'] ) ? wc_format_decimal( $row['length'] ) : '' );
			$variation->set_width( isset( $row['width'] ) ? wc_format_decimal( $row['width'] ) : '' );
			$variation->set_height( isset( $row['height'] ) ? wc_format_decimal( $row['height'] ) : '' );
			$variation->set_shipping_class_id( isset( $row['shipping_class_id'] ) ? absint( $row['shipping_class_id'] ) : 0 );
			self::set_stock_data( $variation, $row );
			$is_new_var   = empty( $variation_id );
			$variation_id = $variation->save();
			$kept[]       = absint( $variation_id );


			// Log variation save.
			$var_action = $is_new_var ? 'variation_created' : 'variation_updated';
			SCFWC_Audit_Service::log(
				$var_action,
				'variation',
				$variation_id,
				sprintf(
				/* translators: 1: Action (Created or Updated), 2: Variation ID, 3: Parent product name. */
				__( '%1$s variation #%2$d for product "%3$s"', 'store-console-for-woocommerce' ),
				$is_new_var ? __( 'Created', 'store-console-for-woocommerce' ) : __( 'Updated', 'store-console-for-woocommerce' ),
				$variation_id,
				$product->get_name()
			),
				array(
					'parent_id'  => $product->get_id(),
					'sku'        => $sku,
					'attributes' => isset( $row['attributes'] ) ? (array) $row['attributes'] : array(),
				),
				null,
				null,
				$product->get_id()
			);
		}

		foreach ( array_diff( $existing, $kept ) as $remove_id ) {
			$variation = wc_get_product( $remove_id );
			if ( $variation instanceof WC_Product_Variation ) {
				$variation->delete( true );
				SCFWC_Audit_Service::log(
					'variation_deleted',
					'variation',
					$remove_id,
					sprintf(
					/* translators: 1: Deleted variation ID, 2: Parent product name. */
					__( 'Deleted variation #%1$d of product "%2$s"', 'store-console-for-woocommerce' ),
					$remove_id,
					$product->get_name()
				),
					array( 'parent_id' => $product->get_id() ),
					null,
					null,
					$product->get_id()
				);
			}
		}

		WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );
		return true;
	}

	/**
	 * Sanitize variation attributes while preserving taxonomy slugs and custom labels.
	 *
	 * @param array $attributes Attributes.
	 * @return array
	 */
	private static function sanitize_variation_attributes( $attributes ) {
		$output = array();
		foreach ( $attributes as $key => $value ) {
			$key = sanitize_title( preg_replace( '/^attribute_/', '', (string) $key ) );
			if ( ! $key ) {
				continue;
			}
			$output[ $key ] = sanitize_text_field( wp_unslash( $value ) );
		}
		return $output;
	}

	/**
	 * Set stock values shared by products and variations.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $data    Data.
	 * @return void
	 */
	private static function set_stock_data( $product, $data ) {
		$manage = ! empty( $data['manage_stock'] );
		$product->set_manage_stock( $manage );
		$product->set_backorders( isset( $data['backorders'] ) && in_array( $data['backorders'], array( 'no', 'notify', 'yes' ), true ) ? $data['backorders'] : 'no' );
		if ( $manage ) {
			$quantity = isset( $data['stock_quantity'] ) && '' !== $data['stock_quantity'] ? wc_stock_amount( $data['stock_quantity'] ) : 0;
			$product->set_stock_quantity( $quantity );
			$product->set_stock_status( $quantity > 0 ? 'instock' : ( 'no' === $product->get_backorders() ? 'outofstock' : 'onbackorder' ) );
		} else {
			$status = isset( $data['stock_status'] ) ? sanitize_key( $data['stock_status'] ) : 'instock';
			$product->set_stock_status( in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $status : 'instock' );
			$product->set_stock_quantity( null );
		}
	}

	/**
	 * Sanitize price, preserving an empty value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function price( $value ) {
		return '' === (string) $value ? '' : wc_format_decimal( $value );
	}

	/**
	 * Sanitize catalog visibility.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function catalog_visibility( $value ) {
		$value   = sanitize_key( $value );
		$allowed = array( 'visible', 'catalog', 'search', 'hidden' );
		return in_array( $value, $allowed, true ) ? $value : 'visible';
	}
}
