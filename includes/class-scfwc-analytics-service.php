<?php
/**
 * WooCommerce analytics calculations.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Analytics_Service {

	/**
	 * Return date-range analytics using WooCommerce order CRUD/query APIs.
	 *
	 * @param array $params Query params.
	 * @return array
	 */
	public static function get_analytics( $params ) {
		$range = SCFWC_Utils::date_range(
			isset( $params['start'] ) ? $params['start'] : '',
			isset( $params['end'] ) ? $params['end'] : '',
			30
		);
		$cache_key = SCFWC_Utils::cache_key( 'analytics_' . $range['start'] . '_' . $range['end'] );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$timezone  = wp_timezone();
		$start     = new DateTimeImmutable( $range['start'] . ' 00:00:00', $timezone );
		$end       = new DateTimeImmutable( $range['end'] . ' 23:59:59', $timezone );
		$all_orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => array_keys( wc_get_order_statuses() ),
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);
		$paid_orders = array_filter(
			$all_orders,
			function ( $order ) {
				return $order instanceof WC_Order
					&& ( $order->get_date_paid() || $order->is_paid() || (float) $order->get_total_refunded() > 0 );
			}
		);
		$series   = array();
		$cursor   = $start;
		while ( $cursor <= $end ) {
			$series[ $cursor->format( 'Y-m-d' ) ] = array( 'revenue' => 0.0, 'orders' => 0 );
			$cursor = $cursor->add( new DateInterval( 'P1D' ) );
		}

		$gross_revenue = 0.0;
		$refund_total  = 0.0;
		$status_counts = array();
		foreach ( wc_get_order_statuses() as $status_key => $label ) {
			$status_counts[ str_replace( 'wc-', '', $status_key ) ] = array(
				'label' => $label,
				'count' => 0,
			);
		}

		foreach ( $all_orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$status = $order->get_status();
			if ( isset( $status_counts[ $status ] ) ) {
				$status_counts[ $status ]['count']++;
			}
		}

		$product_stats  = array();
		$category_stats = array();
		foreach ( $paid_orders as $order ) {
			$gross_revenue += (float) $order->get_total();
			$refund_total  += (float) $order->get_total_refunded();
			$date = $order->get_date_created();
			if ( $date ) {
				$key = wp_date( 'Y-m-d', $date->getTimestamp(), $timezone );
				if ( isset( $series[ $key ] ) ) {
					$series[ $key ]['revenue'] += (float) $order->get_total();
					$series[ $key ]['orders']++;
				}
			}

			foreach ( $order->get_items( 'line_item' ) as $item ) {
				$product_id = $item->get_product_id();
				if ( ! $product_id ) {
					continue;
				}
				if ( ! isset( $product_stats[ $product_id ] ) ) {
					$product_stats[ $product_id ] = array(
						'id'      => $product_id,
						'name'    => $item->get_name(),
						'quantity'=> 0,
						'revenue' => 0.0,
					);
				}
				$product_stats[ $product_id ]['quantity'] += (int) $item->get_quantity();
				$product_stats[ $product_id ]['revenue']  += (float) $item->get_total();

				$product = wc_get_product( $product_id );
				if ( $product ) {
					foreach ( $product->get_category_ids() as $category_id ) {
						$term = get_term( $category_id, 'product_cat' );
						if ( ! $term || is_wp_error( $term ) ) {
							continue;
						}
						if ( ! isset( $category_stats[ $category_id ] ) ) {
							$category_stats[ $category_id ] = array(
								'id'      => $category_id,
								'name'    => $term->name,
								'quantity'=> 0,
								'revenue' => 0.0,
							);
						}
						$category_stats[ $category_id ]['quantity'] += (int) $item->get_quantity();
						$category_stats[ $category_id ]['revenue']  += (float) $item->get_total();
					}
				}
			}
		}

		usort(
			$product_stats,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		usort(
			$category_stats,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);

		$chart = array();
		foreach ( $series as $date => $values ) {
			$chart[] = array(
				'date'              => $date,
				'label'             => wp_date( 'M j', strtotime( $date ) ),
				'revenue'           => round( $values['revenue'], wc_get_price_decimals() ),
				'revenue_formatted' => SCFWC_Utils::format_money( $values['revenue'] ),
				'orders'            => $values['orders'],
			);
		}

		$top_products = array();
		foreach ( array_slice( $product_stats, 0, 8 ) as $row ) {
			$row['revenue']           = round( $row['revenue'], wc_get_price_decimals() );
			$row['revenue_formatted'] = SCFWC_Utils::format_money( $row['revenue'] );
			$row['dashboard_url']     = SCFWC_Utils::dashboard_url( 'products', $row['id'] );
			$top_products[]           = $row;
		}
		$top_categories = array();
		foreach ( array_slice( $category_stats, 0, 8 ) as $row ) {
			$row['revenue']           = round( $row['revenue'], wc_get_price_decimals() );
			$row['revenue_formatted'] = SCFWC_Utils::format_money( $row['revenue'] );
			$top_categories[]         = $row;
		}

		$order_count = count( $paid_orders );
		$net_revenue = max( 0, $gross_revenue - $refund_total );
		$data = array(
			'range' => $range,
			'metrics' => array(
				'gross_revenue' => array(
					'value'     => round( $gross_revenue, wc_get_price_decimals() ),
					'formatted' => SCFWC_Utils::format_money( $gross_revenue ),
				),
				'net_revenue' => array(
					'value'     => round( $net_revenue, wc_get_price_decimals() ),
					'formatted' => SCFWC_Utils::format_money( $net_revenue ),
				),
				'refunds' => array(
					'value'     => round( $refund_total, wc_get_price_decimals() ),
					'formatted' => SCFWC_Utils::format_money( $refund_total ),
				),
				'orders' => $order_count,
				'average_order' => array(
					'value'     => $order_count ? round( $gross_revenue / $order_count, wc_get_price_decimals() ) : 0,
					'formatted' => SCFWC_Utils::format_money( $order_count ? $gross_revenue / $order_count : 0 ),
				),
			),
			'chart'          => $chart,
			'status_counts'  => array_values( $status_counts ),
			'top_products'   => $top_products,
			'top_categories' => $top_categories,
			'currency'       => get_woocommerce_currency(),
		);

		set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
		return $data;
	}
}
