<?php
/**
 * WooCommerce order operations.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Orders_Service {

	/**
	 * List orders with HPOS-compatible WooCommerce APIs.
	 *
	 * @param array $params Query parameters.
	 * @return array
	 */
	public static function get_orders( $params ) {
		$page     = SCFWC_Utils::clamp_int( isset( $params['page'] ) ? $params['page'] : 1, 1, 100000 );
		$per_page = SCFWC_Utils::clamp_int( isset( $params['per_page'] ) ? $params['per_page'] : 20, 1, 100 );
		$status   = isset( $params['status'] ) ? sanitize_key( $params['status'] ) : '';
		$search   = isset( $params['search'] ) ? sanitize_text_field( wp_unslash( $params['search'] ) ) : '';

		$args = array(
			'limit'    => $per_page,
			'paged'    => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'status'   => array_keys( wc_get_order_statuses() ),
		);

		if ( $status && 'all' !== $status ) {
			$args['status'] = array( $status );
		}

		if ( $search ) {
			$ids = array_map( 'absint', (array) wc_order_search( $search ) );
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

		$result = wc_get_orders( $args );
		$orders = is_object( $result ) && isset( $result->orders ) ? $result->orders : array();
		$items  = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$items[] = self::summary( $order );
			}
		}

		return array(
			'items'       => $items,
			'total'       => is_object( $result ) && isset( $result->total ) ? absint( $result->total ) : count( $items ),
			'total_pages' => is_object( $result ) && isset( $result->max_num_pages ) ? absint( $result->max_num_pages ) : 1,
			'page'        => $page,
			'per_page'    => $per_page,
			'statuses'    => SCFWC_Utils::allowed_order_statuses(),
		);
	}

	/**
	 * Compact order summary.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function summary( $order ) {
		$customer = trim( $order->get_formatted_billing_full_name() );
		if ( ! $customer ) {
			$customer = $order->get_billing_email() ? $order->get_billing_email() : __( 'Guest', 'store-console-for-woocommerce' );
		}

		return array(
			'id'               => $order->get_id(),
			'number'           => $order->get_order_number(),
			'status'           => $order->get_status(),
			'status_label'     => wc_get_order_status_name( $order->get_status() ),
			'customer'         => $customer,
			'email'            => $order->get_billing_email(),
			'phone'            => $order->get_billing_phone(),
			'total'            => (float) $order->get_total(),
			'total_formatted'  => SCFWC_Utils::format_money( $order->get_total(), $order->get_currency() ),
			'currency'         => $order->get_currency(),
			'payment_method'   => $order->get_payment_method_title(),
			'shipping_method'  => $order->get_shipping_method(),
			'date_created'     => SCFWC_Utils::iso_date( $order->get_date_created() ),
			'date_display'     => SCFWC_Utils::display_date( $order->get_date_created() ),
			'item_count'       => $order->get_item_count(),
			'dashboard_url'    => SCFWC_Utils::dashboard_url( 'orders', $order->get_id() ),
		);
	}

	/**
	 * Full order details.
	 *
	 * @param int $order_id Order ID.
	 * @return array|WP_Error
	 */
	public static function get_order( $order_id ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'scfwc_order_not_found', __( 'Order not found.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$product = $item->get_product();
			$meta    = array();
			foreach ( $item->get_formatted_meta_data( '' ) as $meta_item ) {
				$meta[] = array(
					'key'   => wp_strip_all_tags( $meta_item->display_key ),
					'value' => wp_strip_all_tags( $meta_item->display_value ),
				);
			}
			$items[] = array(
				'id'                 => $item_id,
				'product_id'         => $item->get_product_id(),
				'variation_id'       => $item->get_variation_id(),
				'name'               => $item->get_name(),
				'sku'                => $product ? $product->get_sku() : '',
				'quantity'           => $item->get_quantity(),
				'subtotal'           => (float) $item->get_subtotal(),
				'subtotal_formatted' => SCFWC_Utils::format_money( $item->get_subtotal(), $order->get_currency() ),
				'total'              => (float) $item->get_total(),
				'total_formatted'    => SCFWC_Utils::format_money( $item->get_total(), $order->get_currency() ),
				'image'              => $product ? SCFWC_Utils::image_data( $product->get_image_id() ) : null,
				'meta'               => $meta,
			);
		}

		$totals = array();
		foreach ( $order->get_order_item_totals() as $key => $total ) {
			$totals[] = array(
				'key'   => sanitize_key( $key ),
				'label' => wp_strip_all_tags( $total['label'] ),
				'value' => html_entity_decode( wp_strip_all_tags( $total['value'] ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
			);
		}

		$notes = array();
		$order_notes = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'limit'    => 30,
				'orderby'  => 'date_created',
				'order'    => 'DESC',
			)
		);
		foreach ( $order_notes as $note ) {
			$notes[] = array(
				'id'            => absint( $note->id ),
				'content'       => wp_strip_all_tags( $note->content ),
				'author'        => sanitize_text_field( $note->added_by ),
				'customer_note' => (bool) $note->customer_note,
				'date'          => $note->date_created ? $note->date_created->date( DATE_ATOM ) : '',
				'date_display'  => $note->date_created ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $note->date_created->getTimestamp() ) : '',
			);
		}

		$refunds = array();
		foreach ( $order->get_refunds() as $refund ) {
			$refunds[] = array(
				'id'               => $refund->get_id(),
				'amount'           => (float) $refund->get_amount(),
				'amount_formatted' => SCFWC_Utils::format_money( $refund->get_amount(), $order->get_currency() ),
				'reason'           => $refund->get_reason(),
				'date'             => SCFWC_Utils::iso_date( $refund->get_date_created() ),
				'date_display'     => SCFWC_Utils::display_date( $refund->get_date_created() ),
			);
		}

		$coupons = array();
		foreach ( $order->get_coupons() as $coupon_item ) {
			$coupons[] = array(
				'code'               => $coupon_item->get_code(),
				'discount'           => (float) $coupon_item->get_discount(),
				'discount_formatted' => SCFWC_Utils::format_money( $coupon_item->get_discount(), $order->get_currency() ),
			);
		}

		$fees = array();
		foreach ( $order->get_fees() as $fee_item ) {
			$fees[] = array(
				'name'            => $fee_item->get_name(),
				'total'           => (float) $fee_item->get_total(),
				'total_formatted' => SCFWC_Utils::format_money( $fee_item->get_total(), $order->get_currency() ),
			);
		}

		return array(
			'summary'                 => self::summary( $order ),
			'billing'                 => self::address_data( $order, 'billing' ),
			'shipping'                => self::address_data( $order, 'shipping' ),
			'customer_note'           => $order->get_customer_note(),
			'items'                   => $items,
			'totals'                  => $totals,
			'coupons'                 => $coupons,
			'fees'                    => $fees,
			'notes'                   => $notes,
			'refunds'                 => $refunds,
			'refundable_amount'       => (float) $order->get_remaining_refund_amount(),
			'refundable_formatted'    => SCFWC_Utils::format_money( $order->get_remaining_refund_amount(), $order->get_currency() ),
			'statuses'                => SCFWC_Utils::allowed_order_statuses(),
			'can_refund'              => ( current_user_can( 'scfwc_refund_orders' ) || current_user_can( 'manage_options' ) ) && $order->get_remaining_refund_amount() > 0,
			'can_edit_customer_data'  => current_user_can( 'scfwc_manage_orders' ) || current_user_can( 'manage_options' ),
		);
	}

	/**
	 * Update status, notes and/or addresses.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $data     Data.
	 * @return array|WP_Error
	 */
	public static function update_order( $order_id, $data ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'scfwc_order_not_found', __( 'Order not found.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}

		if ( isset( $data['status'] ) ) {
			$status   = sanitize_key( $data['status'] );
			$statuses = SCFWC_Utils::allowed_order_statuses();
			if ( ! isset( $statuses[ $status ] ) ) {
				return new WP_Error( 'scfwc_invalid_status', __( 'That order status is not allowed here.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
			}
			if ( $status !== $order->get_status() ) {
				$old_status        = $order->get_status();
				$acting_user       = wp_get_current_user();
				$acting_user_id    = get_current_user_id();
				$acting_user_name  = ( $acting_user && $acting_user->exists() ) ? $acting_user->display_name : __( 'Store Manager', 'store-console-for-woocommerce' );
				$acting_user_login = ( $acting_user && $acting_user->exists() ) ? $acting_user->user_login : '';

				$note_text = sprintf(
					/* translators: 1: Previous order status, 2: New order status, 3: Staff display name. */
					__( 'Order status changed from %1$s to %2$s by %3$s via Store Console.', 'store-console-for-woocommerce' ),
					wc_get_order_status_name( $old_status ),
					wc_get_order_status_name( $status ),
					$acting_user_name
				);
				$order->update_status( $status, $note_text, true );

				SCFWC_Audit_Service::log(
					'order_status_changed',
					'order',
					$order->get_id(),
					sprintf(
						/* translators: 1: Order number, 2: Previous status slug, 3: New status slug. */
						__( 'Changed order #%1$s status from %2$s to %3$s', 'store-console-for-woocommerce' ),
						$order->get_order_number(),
						$old_status,
						$status
					),
					array(
						'order_id'             => (int) $order->get_id(),
						'order_number'         => (string) $order->get_order_number(),
						'previous_status'      => $old_status,
						'new_status'           => $status,
						'previous_status_name' => wc_get_order_status_name( $old_status ),
						'new_status_name'      => wc_get_order_status_name( $status ),
						'actor_user_id'        => (int) $acting_user_id,
						'actor_display_name'   => $acting_user_name,
						'actor_login'          => $acting_user_login,
						'order_total'          => (float) $order->get_total(),
						'currency'             => (string) $order->get_currency(),
						'source'               => 'dashboard',
					),
					$order->get_customer_id() ? $order->get_customer_id() : null,
					$order->get_id()
				);
			}
		}

		if ( isset( $data['billing'] ) && is_array( $data['billing'] ) ) {
			$order->set_address( SCFWC_Utils::sanitize_address( $data['billing'] ), 'billing' );
		}
		if ( isset( $data['shipping'] ) && is_array( $data['shipping'] ) ) {
			$order->set_address( SCFWC_Utils::sanitize_address( $data['shipping'] ), 'shipping' );
		}

		$note = isset( $data['note'] ) ? trim( wp_strip_all_tags( wp_unslash( $data['note'] ) ) ) : '';
		if ( $note ) {
			$is_customer_note = ! empty( $data['customer_note'] );
			$order->add_order_note( $note, $is_customer_note, true );
			SCFWC_Audit_Service::log(
				'order_note_added',
				'order',
				$order->get_id(),
				sprintf(
					/* translators: 1: Note type (customer or internal), 2: Order number. */
					__( 'Added %1$s note to order #%2$s', 'store-console-for-woocommerce' ),
					$is_customer_note ? 'customer' : 'internal',
					$order->get_order_number()
				),
				array(
					'is_customer_note' => $is_customer_note,
					'note_preview'     => substr( $note, 0, 100 ),
				),
				$order->get_customer_id() ? $order->get_customer_id() : null,
				$order->get_id()
			);
		}

		$order->save();
		SCFWC_Utils::bump_cache_version();
		return self::get_order( $order->get_id() );
	}

	/**
	 * Create a full or partial order refund.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $data     Data.
	 * @return array|WP_Error
	 */
	public static function create_refund( $order_id, $data ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'scfwc_order_not_found', __( 'Order not found.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$amount = isset( $data['amount'] ) ? (float) wc_format_decimal( $data['amount'] ) : 0;
		$reason = isset( $data['reason'] ) ? sanitize_text_field( wp_unslash( $data['reason'] ) ) : '';
		$max    = (float) $order->get_remaining_refund_amount();
		if ( $amount <= 0 || $amount > $max ) {
			return new WP_Error( 'scfwc_invalid_refund_amount', __( 'Enter a refund amount that does not exceed the remaining refundable amount.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$refund = wc_create_refund(
			array(
				'amount'         => $amount,
				'reason'         => $reason,
				'order_id'       => $order->get_id(),
				'refund_payment' => ! empty( $data['refund_payment'] ),
				'restock_items'  => false,
			)
		);

		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		SCFWC_Audit_Service::log(
			'order_refund_created',
			'order',
			$order->get_id(),
			sprintf(
				/* translators: 1: Formatted refund amount with currency, 2: Order number. */
				__( 'Created refund of %1$s for order #%2$s', 'store-console-for-woocommerce' ),
				SCFWC_Utils::format_money( $amount, $order->get_currency() ),
				$order->get_order_number()
			),
			array(
				'amount'         => $amount,
				'reason'         => $reason,
				'refund_id'      => $refund->get_id(),
				'refund_payment' => ! empty( $data['refund_payment'] ),
			),
			$order->get_customer_id() ? $order->get_customer_id() : null,
			$order->get_id()
		);

		SCFWC_Utils::bump_cache_version();
		return self::get_order( $order->get_id() );
	}

	/**
	 * Return editable address data.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  billing|shipping.
	 * @return array
	 */
	private static function address_data( $order, $type ) {
		$get = function ( $field ) use ( $order, $type ) {
			$method = 'get_' . $type . '_' . $field;
			return is_callable( array( $order, $method ) ) ? (string) $order->{$method}() : '';
		};
		$country = $get( 'country' );
		return array(
			'first_name'   => $get( 'first_name' ),
			'last_name'    => $get( 'last_name' ),
			'company'      => $get( 'company' ),
			'address_1'    => $get( 'address_1' ),
			'address_2'    => $get( 'address_2' ),
			'city'         => $get( 'city' ),
			'state'        => $get( 'state' ),
			'postcode'     => $get( 'postcode' ),
			'country'      => $country,
			'country_name' => SCFWC_Utils::country_name( $country ),
			'email'        => 'billing' === $type ? $get( 'email' ) : '',
			'phone'        => 'billing' === $type ? $get( 'phone' ) : '',
		);
	}
}
