<?php
/**
 * Registered WooCommerce customer operations.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Customers_Service {

	/**
	 * List registered WooCommerce customers.
	 *
	 * @param array $params Query parameters.
	 * @return array
	 */
	public static function get_customers( $params ) {
		$page     = SCFWC_Utils::clamp_int( isset( $params['page'] ) ? $params['page'] : 1, 1, 100000 );
		$per_page = SCFWC_Utils::clamp_int( isset( $params['per_page'] ) ? $params['per_page'] : 20, 1, 100 );
		$search   = isset( $params['search'] ) ? sanitize_text_field( wp_unslash( $params['search'] ) ) : '';
		$args     = array(
			'role__in' => array( 'customer' ),
			'number'   => $per_page,
			'offset'   => ( $page - 1 ) * $per_page,
			'orderby'  => 'registered',
			'order'    => 'DESC',
			'count_total' => true,
		);

		if ( $search ) {
			$args['search']         = '*' . esc_attr( $search ) . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$query = new WP_User_Query( $args );
		$items = array();
		foreach ( $query->get_results() as $user ) {
			$items[] = self::summary( $user->ID );
		}

		$total = absint( $query->get_total() );
		return array(
			'items'       => $items,
			'total'       => $total,
			'total_pages' => $total ? (int) ceil( $total / $per_page ) : 0,
			'page'        => $page,
			'per_page'    => $per_page,
			'note'        => __( 'This screen lists registered customers. Guest customer details remain available inside their orders.', 'store-console-for-woocommerce' ),
		);
	}

	/**
	 * Compact customer summary.
	 *
	 * @param int $customer_id Customer ID.
	 * @return array
	 */
	public static function summary( $customer_id ) {
		$user     = get_user_by( 'id', absint( $customer_id ) );
		$customer = new WC_Customer( absint( $customer_id ) );
		$name     = trim( $customer->get_first_name() . ' ' . $customer->get_last_name() );
		if ( ! $name && $user ) {
			$name = $user->display_name;
		}

		return array(
			'id'              => absint( $customer_id ),
			'name'            => $name ? $name : __( 'Customer', 'store-console-for-woocommerce' ),
			'email'           => $customer->get_email(),
			'phone'           => $customer->get_billing_phone(),
			'country'         => $customer->get_billing_country(),
			'country_name'    => SCFWC_Utils::country_name( $customer->get_billing_country() ),
			'order_count'     => wc_get_customer_order_count( $customer_id ),
			'total_spent'     => (float) wc_get_customer_total_spent( $customer_id ),
			'total_formatted' => SCFWC_Utils::format_money( wc_get_customer_total_spent( $customer_id ) ),
			'registered'      => $user ? mysql_to_rfc3339( $user->user_registered ) : '',
			'dashboard_url'   => SCFWC_Utils::dashboard_url( 'customers', $customer_id ),
		);
	}

	/**
	 * Full customer details and recent orders.
	 *
	 * @param int $customer_id Customer ID.
	 * @return array|WP_Error
	 */
	public static function get_customer( $customer_id ) {
		$user = get_user_by( 'id', absint( $customer_id ) );
		if ( ! self::is_editable_customer( $user ) ) {
			return new WP_Error( 'scfwc_customer_not_found', __( 'Customer not found.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$customer = new WC_Customer( $user->ID );
		$can_view_orders = current_user_can( 'scfwc_view_orders' ) || current_user_can( 'manage_options' );
		$orders   = $can_view_orders ? wc_get_orders(
			array(
				'customer_id' => $user->ID,
				'limit'       => 20,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'status'      => array_keys( wc_get_order_statuses() ),
			)
		) : array();
		$order_data = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$order_data[] = SCFWC_Orders_Service::summary( $order );
			}
		}

		return array(
			'summary'  => self::summary( $user->ID ),
			'username' => $user->user_login,
			'display_name' => $user->display_name,
			'email'    => $user->user_email,
			'billing'  => self::address_data( $customer, 'billing' ),
			'shipping' => self::address_data( $customer, 'shipping' ),
			'orders'   => $order_data,
		);
	}

	/**
	 * Update registered customer profile and addresses.
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $data        Data.
	 * @return array|WP_Error
	 */
	public static function update_customer( $customer_id, $data ) {
		$user = get_user_by( 'id', absint( $customer_id ) );
		if ( ! self::is_editable_customer( $user ) ) {
			return new WP_Error( 'scfwc_customer_not_found', __( 'Customer not found.', 'store-console-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$display_name = isset( $data['display_name'] ) ? sanitize_text_field( wp_unslash( $data['display_name'] ) ) : $user->display_name;
		// Store staff may not change WordPress account login emails.
		// Email changes must use the account owner's normal WordPress flow.
		$email        = $user->user_email;
		if ( '' === $display_name ) {
			return new WP_Error( 'scfwc_customer_name_required', __( 'Customer display name is required.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'scfwc_invalid_customer_email', __( 'Enter a valid customer email address.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$result = wp_update_user(
			array(
				'ID'           => $user->ID,
				'display_name' => $display_name,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$customer = new WC_Customer( $user->ID );
		if ( isset( $data['billing'] ) && is_array( $data['billing'] ) ) {
			self::set_address( $customer, 'billing', SCFWC_Utils::sanitize_address( $data['billing'] ) );
		}
		if ( isset( $data['shipping'] ) && is_array( $data['shipping'] ) ) {
			self::set_address( $customer, 'shipping', SCFWC_Utils::sanitize_address( $data['shipping'] ) );
		}
		$customer->save();

		SCFWC_Audit_Service::log(
			'customer_updated',
			'customer',
			$user->ID,
			sprintf(
				/* translators: 1: Customer display name, 2: Customer user ID. */
				__( 'Updated customer profile "%1$s" (#%2$d)', 'store-console-for-woocommerce' ),
				$display_name,
				$user->ID
			),
			array(
				'display_name' => $display_name,
				'email'        => $email,
			),
			$user->ID
		);

		SCFWC_Utils::bump_cache_version();
		return self::get_customer( $user->ID );
	}

	/**
	 * Ensure the target is a normal WooCommerce customer account and not a privileged WordPress user.
	 *
	 * @param WP_User|false $user User.
	 * @return bool
	 */
	private static function is_editable_customer( $user ) {
		return $user instanceof WP_User
			// Only accounts whose *sole* role is customer are eligible.
			// A customer role attached to a privileged account must not qualify.
			&& array( 'customer' ) === array_values( (array) $user->roles )
			&& ! user_can( $user, 'manage_options' )
			&& ! user_can( $user, 'edit_users' )
			&& ! user_can( $user, 'promote_users' )
			&& ! user_can( $user, 'edit_others_posts' )
			&& ! user_can( $user, 'manage_woocommerce' )
			&& ! user_can( $user, 'scfwc_access_dashboard' );
	}

	/**
	 * Read address data from WC_Customer.
	 *
	 * @param WC_Customer $customer Customer.
	 * @param string      $type     billing|shipping.
	 * @return array
	 */
	private static function address_data( $customer, $type ) {
		$fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );
		$data   = array();
		foreach ( $fields as $field ) {
			if ( 'shipping' === $type && in_array( $field, array( 'email', 'phone' ), true ) ) {
				$data[ $field ] = '';
				continue;
			}
			$method = 'get_' . $type . '_' . $field;
			$data[ $field ] = is_callable( array( $customer, $method ) ) ? (string) $customer->{$method}() : '';
		}
		$data['country_name'] = SCFWC_Utils::country_name( $data['country'] );
		return $data;
	}

	/**
	 * Apply address setters dynamically.
	 *
	 * @param WC_Customer $customer Customer.
	 * @param string      $type     Type.
	 * @param array       $data     Data.
	 * @return void
	 */
	private static function set_address( $customer, $type, $data ) {
		foreach ( $data as $field => $value ) {
			$method = 'set_' . $type . '_' . $field;
			if ( is_callable( array( $customer, $method ) ) ) {
				$customer->{$method}( $value );
			}
		}
	}
}
