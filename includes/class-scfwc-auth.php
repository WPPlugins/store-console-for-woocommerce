<?php
/**
 * Authentication and wp-admin access control.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Auth {

	/**
	 * Register authentication/access hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'restrict_wp_admin' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		add_filter( 'logout_redirect', array( __CLASS__, 'logout_redirect' ), 20, 3 );
	}

	/**
	 * Redirect operational store managers away from wp-admin while allowing AJAX/cron.
	 *
	 * @return void
	 */
	public static function restrict_wp_admin() {
		if ( ! is_user_logged_in() || ! SCFWC_Roles::is_store_manager() ) {
			return;
		}

		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		wp_safe_redirect( SCFWC_Utils::dashboard_url() );
		exit;
	}

	/**
	 * Hide WordPress's toolbar from operational store managers.
	 *
	 * @param bool $show Current visibility.
	 * @return bool
	 */
	public static function hide_admin_bar( $show ) {
		return SCFWC_Roles::is_store_manager() ? false : $show;
	}

	/**
	 * Redirect Store Manager logins to the frontend dashboard.
	 *
	 * @param string           $redirect_to Requested redirect.
	 * @param string           $requested   Requested URL.
	 * @param WP_User|WP_Error $user        User/result.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && SCFWC_Roles::is_store_manager( $user ) ) {
			return SCFWC_Utils::dashboard_url();
		}
		return $redirect_to;
	}

	/**
	 * Redirect Store Manager logouts to the branded login screen.
	 *
	 * @param string  $redirect_to Redirect URL.
	 * @param string  $requested   Requested URL.
	 * @param WP_User $user        User.
	 * @return string
	 */
	public static function logout_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && SCFWC_Roles::is_store_manager( $user ) ) {
			return SCFWC_Utils::login_url();
		}
		return $redirect_to;
	}

	/**
	 * Process the custom login form and return a user-facing error message.
	 * Redirects on success.
	 *
	 * @return string
	 */
	public static function handle_login_request() {
		if ( is_user_logged_in() ) {
			if ( SCFWC_Roles::can_access() ) {
				wp_safe_redirect( SCFWC_Utils::dashboard_url() );
				exit;
			}
			return __( 'Your account does not have access to the Store Manager dashboard.', 'store-console-for-woocommerce' );
		}

		if ( 'POST' !== strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			return '';
		}

		if ( ! isset( $_POST['scfwc_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['scfwc_login_nonce'] ) ), 'scfwc_login' ) ) {
			return __( 'The login request expired. Please refresh and try again.', 'store-console-for-woocommerce' );
		}

		$login    = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
		$password = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '';
		$remember = ! empty( $_POST['rememberme'] );

		if ( '' === $login || '' === $password ) {
			return __( 'Enter your email or username and password.', 'store-console-for-woocommerce' );
		}

		$rate_key = self::rate_limit_key( $login );
		$attempts = absint( get_transient( $rate_key ) );
		if ( $attempts >= 7 ) {
			return __( 'Too many unsuccessful attempts. Please wait 15 minutes and try again.', 'store-console-for-woocommerce' );
		}

		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
			return __( 'The sign-in details are incorrect or the account cannot access this dashboard.', 'store-console-for-woocommerce' );
		}

		if ( ! user_can( $user, 'scfwc_access_dashboard' ) && ! user_can( $user, 'manage_options' ) ) {
			wp_logout();
			set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
			return __( 'This account is not authorized to access the Store Manager dashboard.', 'store-console-for-woocommerce' );
		}

		delete_transient( $rate_key );

		$redirect = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : '';
		$redirect = wp_validate_redirect( $redirect, SCFWC_Utils::dashboard_url() );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Build a privacy-preserving rate-limit key.
	 *
	 * @param string $login Login identifier.
	 * @return string
	 */
	private static function rate_limit_key( $login ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'scfwc_login_' . md5( wp_salt( 'auth' ) . '|' . strtolower( $login ) . '|' . $ip );
	}
}
