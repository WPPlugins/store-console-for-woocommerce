<?php
/**
 * Frontend routing and template delivery.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Router {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), 0 );
	}

	/**
	 * Register public frontend routes.
	 *
	 * @return void
	 */
	public static function register_rewrite_rules() {
		$login = preg_quote( SCFWC_Settings::slug( 'login_slug' ), '/' );
		$dash  = preg_quote( SCFWC_Settings::slug( 'dashboard_slug' ), '/' );
		add_rewrite_rule( '^' . $login . '/?$', 'index.php?scfwc_route=login', 'top' );
		add_rewrite_rule( '^' . $dash . '/?$', 'index.php?scfwc_route=dashboard&scfwc_section=dashboard', 'top' );
		add_rewrite_rule( '^' . $dash . '/products/new/?$', 'index.php?scfwc_route=dashboard&scfwc_section=product-edit', 'top' );
		add_rewrite_rule( '^' . $dash . '/products/([0-9]+)/?$', 'index.php?scfwc_route=dashboard&scfwc_section=product-edit&scfwc_item_id=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $dash . '/orders/([0-9]+)/?$', 'index.php?scfwc_route=dashboard&scfwc_section=order-detail&scfwc_item_id=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $dash . '/customers/([0-9]+)/?$', 'index.php?scfwc_route=dashboard&scfwc_section=customer-detail&scfwc_item_id=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $dash . '/logs/?$', 'index.php?scfwc_route=dashboard&scfwc_section=logs', 'top' );
		add_rewrite_rule( '^' . $dash . '/([^/]+)/?$', 'index.php?scfwc_route=dashboard&scfwc_section=$matches[1]', 'top' );
	}

	/**
	 * Register query vars.
	 *
	 * @param array $vars Existing vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'scfwc_route';
		$vars[] = 'scfwc_section';
		$vars[] = 'scfwc_item_id';
		return $vars;
	}

	/**
	 * Serve the standalone login/dashboard templates.
	 *
	 * @return void
	 */
	public static function dispatch() {
		$route = sanitize_key( (string) get_query_var( 'scfwc_route' ) );
		if ( ! $route ) {
			return;
		}

		status_header( 200 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );

		if ( 'login' === $route ) {
			$error       = SCFWC_Auth::handle_login_request();
			$redirect_to = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), SCFWC_Utils::dashboard_url() ) : SCFWC_Utils::dashboard_url();
			include SCFWC_PATH . 'templates/login.php';
			exit;
		}

		if ( 'dashboard' !== $route ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( SCFWC_Utils::login_url( self::current_url() ) );
			exit;
		}

		if ( ! SCFWC_Roles::can_access() ) {
			wp_die(
				esc_html__( 'You are not authorized to access the Store Manager dashboard.', 'store-console-for-woocommerce' ),
				esc_html__( 'Access denied', 'store-console-for-woocommerce' ),
				array( 'response' => 403 )
			);
		}

		$section = self::section();
		$item_id = absint( get_query_var( 'scfwc_item_id' ) );
		$user    = wp_get_current_user();
		include SCFWC_PATH . 'templates/dashboard.php';
		exit;
	}

	/**
	 * Return a supported section name.
	 *
	 * @return string
	 */
	public static function section() {
		$section = sanitize_key( (string) get_query_var( 'scfwc_section' ) );
		$allowed = array(
			'dashboard',
			'orders',
			'order-detail',
			'products',
			'product-edit',
			'inventory',
			'customers',
			'customer-detail',
			'analytics',
			'logs',
			'profile',
		);
		return in_array( $section, $allowed, true ) ? $section : 'dashboard';
	}

	/**
	 * Current URL for a safe post-login redirect.
	 *
	 * @return string
	 */
	private static function current_url() {
		$parts  = wp_parse_url( home_url( '/' ) );
		$scheme = is_ssl() ? 'https' : ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'http' );
		$host   = isset( $parts['host'] ) ? $parts['host'] : '';
		$port   = isset( $parts['port'] ) ? ':' . absint( $parts['port'] ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : wp_parse_url( SCFWC_Utils::dashboard_url(), PHP_URL_PATH );
		$uri    = '/' . ltrim( sanitize_url( $uri ), '/' );

		if ( ! $host ) {
			return SCFWC_Utils::dashboard_url();
		}

		return wp_validate_redirect( $scheme . '://' . $host . $port . $uri, SCFWC_Utils::dashboard_url() );
	}
}
