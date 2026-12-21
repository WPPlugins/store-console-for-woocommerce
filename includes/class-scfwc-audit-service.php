<?php
/**
 * Centralized audit and activity logging for Store Manager operations.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Audit_Service {

	const TABLE_NAME = 'scfwc_activity_log';

	const CLEANUP_HOOK = 'scfwc_daily_audit_cleanup';

	/** Schedule a daily privacy-minded log cleanup. */
	public static function init() {
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'prune_old_logs' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_privacy_content' ) );
	}

	/** Inform site owners about operational audit records. */
	public static function register_privacy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Store Console for WooCommerce', 'store-console-for-woocommerce' ),
			__( 'Store Console records staff actions on products, orders, refunds, customers, and inventory. Entries may contain staff names and operational summaries. These records remain on your WordPress server, are visible only to authorized staff, and are retained for the period set in Store Console settings (90 days by default). You can disable automatic cleanup by setting retention to 0. The audit log is deleted when the plugin is uninstalled.', 'store-console-for-woocommerce' )
		);
	}

	/** Remove records older than the configured retention period. */
	public static function prune_old_logs() {
		$days = SCFWC_Settings::retention_days();
		if ( ! $days ) {
			return;
		}
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at_gmt < %s', self::table_name(), $cutoff )
		);
	}

	/**
	 * Return the full prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	/**
	 * Create or upgrade the activity log table using dbDelta.
	 *
	 * @return void
	 */
	public static function install_table() {
		global $wpdb;

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_name varchar(100) NOT NULL DEFAULT '',
			action varchar(50) NOT NULL,
			entity_type varchar(30) NOT NULL,
			entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned DEFAULT NULL,
			order_id bigint(20) unsigned DEFAULT NULL,
			product_id bigint(20) unsigned DEFAULT NULL,
			summary varchar(255) NOT NULL,
			context longtext NULL,
			created_at_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY actor_user_id (actor_user_id),
			KEY action (action),
			KEY entity_type (entity_type),
			KEY entity_id (entity_id),
			KEY customer_id (customer_id),
			KEY order_id (order_id),
			KEY product_id (product_id),
			KEY created_at_gmt (created_at_gmt)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Record an operational event in the audit log.
	 *
	 * @param string      $action      Action identifier (e.g. product_created, order_status_changed).
	 * @param string      $entity_type Entity type (product, variation, order, customer, inventory).
	 * @param int         $entity_id   Primary entity ID.
	 * @param string      $summary     Human-readable summary.
	 * @param array       $context     Additional safe contextual data.
	 * @param int|null    $customer_id Related customer ID if applicable.
	 * @param int|null    $order_id    Related order ID if applicable.
	 * @param int|null    $product_id  Related product ID if applicable.
	 * @return int|false Inserted log ID or false.
	 */
	public static function log( $action, $entity_type, $entity_id, $summary, $context = array(), $customer_id = null, $order_id = null, $product_id = null ) {
		global $wpdb;

		$actor_id   = get_current_user_id();
		$actor_name = '';

		if ( ! $actor_id && ! empty( $context['actor_user_id'] ) ) {
			$actor_id = absint( $context['actor_user_id'] );
		}

		if ( $actor_id ) {
			$user       = get_user_by( 'id', $actor_id );
			$actor_name = $user ? $user->display_name : '';
		}

		if ( ! $actor_name && ! empty( $context['actor_display_name'] ) ) {
			$actor_name = sanitize_text_field( $context['actor_display_name'] );
		}

		if ( ! $actor_name ) {
			$actor_name = __( 'System / Automated', 'store-console-for-woocommerce' );
		}

		$sanitized_context = self::sanitize_context( $context );
		$context_json      = ! empty( $sanitized_context ) ? wp_json_encode( $sanitized_context ) : null;

		$table = self::table_name();
		$data  = array(
			'actor_user_id'  => absint( $actor_id ),
			'actor_name'     => sanitize_text_field( $actor_name ),
			'action'         => sanitize_key( $action ),
			'entity_type'    => sanitize_key( $entity_type ),
			'entity_id'      => absint( $entity_id ),
			'customer_id'    => $customer_id ? absint( $customer_id ) : null,
			'order_id'       => $order_id ? absint( $order_id ) : null,
			'product_id'     => $product_id ? absint( $product_id ) : null,
			'summary'        => sanitize_text_field( $summary ),
			'context'        => $context_json,
			'created_at_gmt' => current_time( 'mysql', true ),
		);

		// Keep formats aligned with every field. WordPress handles null values
		// directly, so nullable IDs still need their corresponding format slots.
		$format = array(
			'%d',
			'%s',
			'%s',
			'%s',
			'%d',
			'%d',
			'%d',
			'%d',
			'%s',
			'%s',
			'%s',
		);

		$inserted = $wpdb->insert( $table, $data, $format );
		return $inserted ? $wpdb->insert_id : false;
	}

	/**
	 * Sanitize contextual data to ensure sensitive information is never logged.
	 *
	 * @param array $context Raw context array.
	 * @return array Sanitized context array.
	 */
	public static function sanitize_context( $context ) {
		if ( ! is_array( $context ) ) {
			return array();
		}

		$sensitive_keys = array(
			'password',
			'user_pass',
			'pwd',
			'pass',
			'current_password',
			'new_password',
			'secret',
			'token',
			'nonce',
			'card',
			'cvv',
			'cvc',
			'cc',
			'pan',
			'auth',
			'cookie',
			'api_key',
		);

		$sanitized = array();
		foreach ( $context as $key => $val ) {
			$lower_key = strtolower( (string) $key );
			$is_sensitive = false;
			foreach ( $sensitive_keys as $pattern ) {
				if ( strpos( $lower_key, $pattern ) !== false ) {
					$is_sensitive = true;
					break;
				}
			}

			if ( $is_sensitive ) {
				continue;
			}

			if ( is_array( $val ) ) {
				$sanitized[ $key ] = self::sanitize_context( $val );
			} elseif ( is_scalar( $val ) ) {
				$sanitized[ $key ] = is_string( $val ) ? sanitize_text_field( $val ) : $val;
			}
		}

		return $sanitized;
	}

	/**
	 * Retrieve paginated activity logs with optional filters.
	 *
	 * @param array $params Filter parameters.
	 * @return array
	 */
	public static function get_logs( $params = array() ) {
		global $wpdb;

		$table    = self::table_name();
		$page     = SCFWC_Utils::clamp_int( isset( $params['page'] ) ? $params['page'] : 1, 1, 100000 );
		$per_page = SCFWC_Utils::clamp_int( isset( $params['per_page'] ) ? $params['per_page'] : 25, 1, 100 );
		$offset   = ( $page - 1 ) * $per_page;

		// Keep the SQL statement static and use placeholders for every filter value.
		// This avoids interpolating a dynamic WHERE fragment into an executed query.
		$action      = ! empty( $params['action'] ) && 'all' !== $params['action'] ? sanitize_key( $params['action'] ) : '';
		$entity_type = ! empty( $params['entity_type'] ) && 'all' !== $params['entity_type'] ? sanitize_key( $params['entity_type'] ) : '';
		$actor_id    = ! empty( $params['actor_id'] ) ? absint( $params['actor_id'] ) : 0;
		$entity_id   = ! empty( $params['entity_id'] ) ? absint( $params['entity_id'] ) : 0;

		$search         = ! empty( $params['search'] ) ? sanitize_text_field( wp_unslash( $params['search'] ) ) : '';
		$numeric_search = '' !== $search && is_numeric( $search );
		$search_id      = $numeric_search ? absint( $search ) : 0;
		$text_search    = '' !== $search && ! $numeric_search;
		$search_like    = $text_search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		$start_date = ! empty( $params['start_date'] ) ? sanitize_text_field( $params['start_date'] ) : '';
		$end_date   = ! empty( $params['end_date'] ) ? sanitize_text_field( $params['end_date'] ) : '';
		$start_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ? $start_date . ' 00:00:00' : '';
		$end_date   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ? $end_date . ' 23:59:59' : '';

		$filter_values = array(
			$table,
			$action,
			$action,
			$entity_type,
			$entity_type,
			$actor_id,
			$actor_id,
			$entity_id,
			$entity_id,
			$numeric_search ? 1 : 0,
			$search_id,
			$search_id,
			$search_id,
			$search_id,
			$text_search ? 1 : 0,
			$search_like,
			$search_like,
			$start_date,
			$start_date,
			$end_date,
			$end_date,
		);

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
				 WHERE ( %s = \'\' OR action = %s )
				   AND ( %s = \'\' OR entity_type = %s )
				   AND ( %d = 0 OR actor_user_id = %d )
				   AND ( %d = 0 OR entity_id = %d )
				   AND ( %d = 0 OR entity_id = %d OR order_id = %d OR product_id = %d OR customer_id = %d )
				   AND ( %d = 0 OR summary LIKE %s OR actor_name LIKE %s )
				   AND ( %s = \'\' OR created_at_gmt >= %s )
				   AND ( %s = \'\' OR created_at_gmt <= %s )',
				$filter_values
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i
				 WHERE ( %s = \'\' OR action = %s )
				   AND ( %s = \'\' OR entity_type = %s )
				   AND ( %d = 0 OR actor_user_id = %d )
				   AND ( %d = 0 OR entity_id = %d )
				   AND ( %d = 0 OR entity_id = %d OR order_id = %d OR product_id = %d OR customer_id = %d )
				   AND ( %d = 0 OR summary LIKE %s OR actor_name LIKE %s )
				   AND ( %s = \'\' OR created_at_gmt >= %s )
				   AND ( %s = \'\' OR created_at_gmt <= %s )
				 ORDER BY id DESC LIMIT %d OFFSET %d',
				array_merge( $filter_values, array( $per_page, $offset ) )
			),
			ARRAY_A
		);

		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$context_parsed = null;
				if ( ! empty( $row['context'] ) ) {
					$context_parsed = json_decode( $row['context'], true );
				}
				$items[] = array(
					'id'             => (int) $row['id'],
					'actor_user_id'  => (int) $row['actor_user_id'],
					'actor_name'     => $row['actor_name'],
					'user_id'        => (int) $row['actor_user_id'],
					'user_login'     => $row['actor_name'],
					'action'         => $row['action'],
					'entity_type'    => $row['entity_type'],
					'entity_id'      => (int) $row['entity_id'],
					'customer_id'    => $row['customer_id'] ? (int) $row['customer_id'] : null,
					'order_id'       => $row['order_id'] ? (int) $row['order_id'] : null,
					'product_id'     => $row['product_id'] ? (int) $row['product_id'] : null,
					'summary'        => $row['summary'],
					'context'        => $context_parsed,
					'created_at_gmt' => $row['created_at_gmt'],
					'date_display'   => wp_date(
						get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
						strtotime( $row['created_at_gmt'] . ' UTC' )
					),
				);
			}
		}

		return array(
			'items'       => $items,
			'total'       => $total,
			'total_pages' => $total ? (int) ceil( $total / $per_page ) : 0,
			'page'        => $page,
			'per_page'    => $per_page,
		);
	}

	/**
	 * Retrieve recent activity related to a specific customer or their orders.
	 *
	 * @param int $customer_id Customer ID.
	 * @param int $limit       Maximum rows.
	 * @return array
	 */
	public static function get_customer_logs( $customer_id, $limit = 20 ) {
		global $wpdb;

		$table       = self::table_name();
		$customer_id = absint( $customer_id );
		$limit       = SCFWC_Utils::clamp_int( $limit, 1, 50 );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE customer_id = %d OR (entity_type = 'customer' AND entity_id = %d) ORDER BY id DESC LIMIT %d",
				$table,
				$customer_id,
				$customer_id,
				$limit
			),
			ARRAY_A
		);
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$context_parsed = null;
				if ( ! empty( $row['context'] ) ) {
					$context_parsed = json_decode( $row['context'], true );
				}
				$items[] = array(
					'id'             => (int) $row['id'],
					'actor_user_id'  => (int) $row['actor_user_id'],
					'actor_name'     => $row['actor_name'],
					'user_id'        => (int) $row['actor_user_id'],
					'user_login'     => $row['actor_name'],
					'action'         => $row['action'],
					'entity_type'    => $row['entity_type'],
					'entity_id'      => (int) $row['entity_id'],
					'summary'        => $row['summary'],
					'context'        => $context_parsed,
					'created_at_gmt' => $row['created_at_gmt'],
					'date_display'   => wp_date(
						get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
						strtotime( $row['created_at_gmt'] . ' UTC' )
					),
				);
			}
		}

		return $items;
	}
}
