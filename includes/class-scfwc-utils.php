<?php
/**
 * Shared utility helpers.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Utils {

	/**
	 * Return a text-only, currency-aware formatted amount for JSON/UI output.
	 *
	 * @param float|string $amount   Amount.
	 * @param string       $currency Currency code.
	 * @return string
	 */
	public static function format_money( $amount, $currency = '' ) {
		$currency = $currency ? $currency : get_woocommerce_currency();
		$html     = wc_price( (float) $amount, array( 'currency' => $currency ) );
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, get_bloginfo( 'charset' ) );
	}

	/**
	 * Return an ISO date or an empty string.
	 *
	 * @param WC_DateTime|DateTimeInterface|null $date Date object.
	 * @return string
	 */
	public static function iso_date( $date ) {
		if ( ! $date || ! is_a( $date, 'DateTimeInterface' ) ) {
			return '';
		}
		return $date->date( DATE_ATOM );
	}

	/**
	 * Return a localized display date.
	 *
	 * @param WC_DateTime|DateTimeInterface|null $date Date object.
	 * @param string                             $format Optional format.
	 * @return string
	 */
	public static function display_date( $date, $format = '' ) {
		if ( ! $date || ! is_a( $date, 'DateTimeInterface' ) ) {
			return '';
		}
		$format = $format ? $format : get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		return wp_date( $format, $date->getTimestamp() );
	}

	/**
	 * Convert common truthy values to boolean.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function to_bool( $value ) {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Clamp an integer.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @return int
	 */
	public static function clamp_int( $value, $min, $max ) {
		$value = absint( $value );
		return max( $min, min( $max, $value ) );
	}

	/**
	 * Return the current cache version.
	 *
	 * @return int
	 */
	public static function cache_version() {
		return max( 1, absint( get_option( 'scfwc_cache_version', 1 ) ) );
	}

	/**
	 * Invalidate plugin caches without needing wildcard transient deletion.
	 *
	 * @return void
	 */
	public static function bump_cache_version() {
		update_option( 'scfwc_cache_version', self::cache_version() + 1, false );
	}

	/**
	 * Build a versioned transient key.
	 *
	 * @param string $suffix Suffix.
	 * @return string
	 */
	public static function cache_key( $suffix ) {
		return 'scfwc_' . self::cache_version() . '_' . md5( (string) $suffix );
	}

	/**
	 * Return a country name from a two-letter code.
	 *
	 * @param string $code Country code.
	 * @return string
	 */
	public static function country_name( $code ) {
		$code = strtoupper( (string) $code );
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$countries = WC()->countries->get_countries();
			if ( isset( $countries[ $code ] ) ) {
				return $countries[ $code ];
			}
		}
		return $code;
	}

	/**
	 * Return the public login URL.
	 *
	 * @param string $redirect Optional redirect.
	 * @return string
	 */
	public static function login_url( $redirect = '' ) {
		$slug = SCFWC_Settings::slug( 'login_slug' );
		$url  = get_option( 'permalink_structure' )
			? home_url( '/' . $slug . '/' )
			: add_query_arg( 'scfwc_route', 'login', home_url( '/' ) );
		if ( $redirect ) {
			$url = add_query_arg( 'redirect_to', $redirect, $url );
		}
		return $url;
	}

	/**
	 * Return the dashboard URL.
	 *
	 * @param string $section Optional section.
	 * @param int    $item_id Optional item ID.
	 * @return string
	 */
	public static function dashboard_url( $section = '', $item_id = 0 ) {
		$section = sanitize_title( $section );
		$slug    = SCFWC_Settings::slug( 'dashboard_slug' );
		if ( ! get_option( 'permalink_structure' ) ) {
			$area = 'dashboard';
			if ( 'product-new' === $section || ( 'products' === $section && $item_id ) ) {
				$area = 'product-edit';
			} elseif ( 'orders' === $section && $item_id ) {
				$area = 'order-detail';
			} elseif ( 'customers' === $section && $item_id ) {
				$area = 'customer-detail';
			} elseif ( $section ) {
				$area = $section;
			}
			$args = array( 'scfwc_route' => 'dashboard', 'scfwc_section' => $area );
			if ( $item_id ) {
				$args['scfwc_item_id'] = absint( $item_id );
			}
			return add_query_arg( $args, home_url( '/' ) );
		}
		$base = trailingslashit( home_url( '/' . $slug . '/' ) );
		if ( ! $section || 'dashboard' === $section ) {
			return $base;
		}
		if ( 'product-new' === $section ) {
			return $base . 'products/new/';
		}
		$url = $base . $section . '/';
		if ( $item_id ) {
			$url .= absint( $item_id ) . '/';
		}
		return $url;
	}

	/**
	 * Return allowed operational order statuses.
	 * Refunds are handled through the dedicated refund endpoint, not a manual status switch.
	 *
	 * @return array<string,string>
	 */
	public static function allowed_order_statuses() {
		$all      = wc_get_order_statuses();
		$excluded = apply_filters(
			'scfwc_excluded_manual_order_statuses',
			array( 'wc-checkout-draft' )
		);
		$output = array();

		foreach ( $all as $status => $label ) {
			if ( in_array( $status, $excluded, true ) ) {
				continue;
			}
			$output[ str_replace( 'wc-', '', $status ) ] = $label;
		}

		return $output;
	}

	/**
	 * Detect canonical product brand taxonomy.
	 *
	 * @return string
	 */
	public static function brand_taxonomy() {
		if ( taxonomy_exists( 'product_brand' ) ) {
			return 'product_brand';
		}
		if ( taxonomy_exists( 'brand' ) ) {
			return 'brand';
		}
		return 'product_brand';
	}

	/**
	 * Retrieve all currently registered WooCommerce shipping classes.
	 *
	 * @return array
	 */
	public static function shipping_classes() {
		$classes = array();
		$terms   = get_terms(
			array(
				'taxonomy'   => 'product_shipping_class',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$classes[] = array(
					'id'   => (int) $term->term_id,
					'slug' => $term->slug,
					'name' => $term->name,
				);
			}
		}
		return $classes;
	}

	/**
	 * Sanitize an address payload.
	 *
	 * @param array $data Raw data.
	 * @return array
	 */
	public static function sanitize_address( $data ) {
		$allowed = array(
			'first_name',
			'last_name',
			'company',
			'address_1',
			'address_2',
			'city',
			'state',
			'postcode',
			'country',
			'email',
			'phone',
		);
		$output = array();
		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$value = wp_unslash( $data[ $key ] );
			if ( 'email' === $key ) {
				$output[ $key ] = sanitize_email( $value );
			} elseif ( 'country' === $key ) {
				$output[ $key ] = strtoupper( sanitize_text_field( $value ) );
			} else {
				$output[ $key ] = sanitize_text_field( $value );
			}
		}
		return $output;
	}

	/**
	 * Normalize a product status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function product_status( $status ) {
		$status  = sanitize_key( $status );
		$allowed = array( 'publish', 'draft', 'pending', 'private' );
		return in_array( $status, $allowed, true ) ? $status : 'draft';
	}

	/**
	 * Convert a WC product image ID into a compact response object.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null
	 */
	public static function image_data( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return null;
		}
		$full  = wp_get_attachment_image_url( $attachment_id, 'full' );
		$thumb = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
		if ( ! $full ) {
			return null;
		}
		return array(
			'id'        => $attachment_id,
			'url'       => esc_url_raw( $full ),
			'thumbnail' => esc_url_raw( $thumb ? $thumb : $full ),
			'alt'       => sanitize_text_field( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ),
		);
	}

	/**
	 * Return a safe date-range array. Maximum range is one year.
	 *
	 * @param string $start Start Y-m-d.
	 * @param string $end   End Y-m-d.
	 * @param int    $days  Default days.
	 * @return array{start:string,end:string}
	 */
	public static function date_range( $start = '', $end = '', $days = 30 ) {
		$timezone = wp_timezone();
		$today    = new DateTimeImmutable( 'today', $timezone );
		$end_obj  = DateTimeImmutable::createFromFormat( '!Y-m-d', sanitize_text_field( $end ), $timezone );
		$start_obj = DateTimeImmutable::createFromFormat( '!Y-m-d', sanitize_text_field( $start ), $timezone );

		if ( ! $end_obj ) {
			$end_obj = $today;
		}
		if ( ! $start_obj ) {
			$start_obj = $end_obj->sub( new DateInterval( 'P' . max( 1, absint( $days ) - 1 ) . 'D' ) );
		}
		if ( $start_obj > $end_obj ) {
			$tmp       = $start_obj;
			$start_obj = $end_obj;
			$end_obj   = $tmp;
		}
		$minimum = $end_obj->sub( new DateInterval( 'P365D' ) );
		if ( $start_obj < $minimum ) {
			$start_obj = $minimum;
		}
		return array(
			'start' => $start_obj->format( 'Y-m-d' ),
			'end'   => $end_obj->format( 'Y-m-d' ),
		);
	}
}
