<?php
/**
 * Dashboard overview data.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Dashboard_Service {

	/**
	 * Build dashboard overview metrics.
	 *
	 * @return array
	 */
	public static function get_overview() {
		// The dashboard shell grants no implicit access to financial, order,
		// customer or inventory information. Each section is separately gated.
		$can_analytics = current_user_can( 'scfwc_view_analytics' ) || current_user_can( 'manage_options' );
		$can_orders    = current_user_can( 'scfwc_view_orders' ) || current_user_can( 'manage_options' );
		$can_inventory = current_user_can( 'scfwc_manage_inventory' ) || current_user_can( 'manage_options' );

		// Cache entries are segregated by capability combination, preventing
		// a restricted manager from receiving another manager's cached data.
		$mask = (int) $can_analytics . (int) $can_orders . (int) $can_inventory;
		$cache_key = SCFWC_Utils::cache_key( 'dashboard_overview_' . $mask );
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$data = array(
			'metrics'       => array(),
			'chart'         => array(),
			'recent_orders' => array(),
			'low_stock'     => array(),
			'currency'      => get_woocommerce_currency(),
		);

		if ( $can_analytics ) {
			$timezone  = wp_timezone();
			$today     = new DateTimeImmutable( 'today', $timezone );
			$start     = $today->sub( new DateInterval( 'P29D' ) );
			$range_end = $today->setTime( 23, 59, 59 );
			$paid      = wc_get_orders(
				array(
					'limit'        => -1,
					'status'       => wc_get_is_paid_statuses(),
					'date_created' => $start->getTimestamp() . '...' . $range_end->getTimestamp(),
					'orderby'      => 'date',
					'order'        => 'ASC',
				)
			);
			$revenue = 0.0;
			$series  = array();
			$cursor  = $start;
			while ( $cursor <= $today ) {
				$series[ $cursor->format( 'Y-m-d' ) ] = 0.0;
				$cursor = $cursor->add( new DateInterval( 'P1D' ) );
			}
			foreach ( $paid as $order ) {
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$total    = (float) $order->get_total();
				$revenue += $total;
				$date = $order->get_date_created();
				if ( $date ) {
					$key_date = wp_date( 'Y-m-d', $date->getTimestamp(), $timezone );
					if ( isset( $series[ $key_date ] ) ) {
						$series[ $key_date ] += $total;
					}
				}
			}
			$order_count = count( $paid );
			$average     = $order_count ? $revenue / $order_count : 0;
			$data['metrics'] = array(
				'revenue'       => array( 'value' => round( $revenue, wc_get_price_decimals() ), 'formatted' => SCFWC_Utils::format_money( $revenue ) ),
				'orders'        => $order_count,
				'processing'    => wc_orders_count( 'processing' ),
				'on_hold'       => wc_orders_count( 'on-hold' ),
				'average_order' => array( 'value' => round( $average, wc_get_price_decimals() ), 'formatted' => SCFWC_Utils::format_money( $average ) ),
			);
			foreach ( $series as $date => $amount ) {
				$data['chart'][] = array(
					'date'      => $date,
					'label'     => wp_date( 'M j', strtotime( $date ) ),
					'amount'    => round( $amount, wc_get_price_decimals() ),
					'formatted' => SCFWC_Utils::format_money( $amount ),
				);
			}
		}

		if ( $can_orders ) {
			$recent = wc_get_orders( array(
				'limit'   => 6,
				'status'  => array_keys( wc_get_order_statuses() ),
				'orderby' => 'date',
				'order'   => 'DESC',
			) );
			foreach ( $recent as $order ) {
				if ( $order instanceof WC_Order ) {
					$data['recent_orders'][] = SCFWC_Orders_Service::summary( $order );
				}
			}
		}

		if ( $can_inventory ) {
			$inventory = SCFWC_Inventory_Service::get_inventory( array(
				'page'     => 1,
				'per_page' => 6,
				'filter'   => 'low',
				'search'   => '',
			) );
			$data['low_stock'] = isset( $inventory['items'] ) ? $inventory['items'] : array();
		}

		set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
		return $data;
	}
}
