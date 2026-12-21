<?php
/**
 * Store Console settings for each WooCommerce installation.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_Settings {

	const OPTION = 'scfwc_settings';

	/** Default settings that are safe for an unconfigured store. */
	public static function defaults() {
		return array(
			'store_name'           => '',
			'login_slug'           => 'store-staff-login',
			'dashboard_slug'       => 'store-login',
			'product_tag_limit'    => 0,
			'audit_retention_days' => 90,
		);
	}

	/** Retrieve saved settings, with defaults for missing keys. */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/** Validated single-segment slug. */
	public static function slug( $name ) {
		$options = self::all();
		$default = self::defaults();
		$value   = isset( $options[ $name ] ) ? sanitize_title( $options[ $name ] ) : '';
		return $value && ! in_array( $value, array( 'wp-admin', 'wp-login', 'wp-json', 'feed', 'author', 'category', 'tag' ), true )
			? $value
			: $default[ $name ];
	}

	/** Display name for store owners. */
	public static function store_name() {
		$options = self::all();
		return '' !== trim( $options['store_name'] ) ? $options['store_name'] : get_bloginfo( 'name' );
	}

	/** Per-product tag limit. Zero means unlimited. */
	public static function tag_limit() {
		$options = self::all();
		return min( 50, max( 0, absint( $options['product_tag_limit'] ) ) );
	}

	/** How long audit events are retained; zero disables automated pruning. */
	public static function retention_days() {
		$options = self::all();
		return min( 3650, max( 0, absint( $options['audit_retention_days'] ) ) );
	}

	/** WordPress settings hooks, independent of staff capabilities. */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'updated' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'route_notice' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'migrate_previous_default_routes' ), 20 );
	}

	/** Register a single sanitized settings array. */
	public static function register() {
		register_setting(
			'scfwc_options',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/** Sanitize and validate submitted options. */
	public static function sanitize( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$current = self::all();
		$default = self::defaults();
		$result  = array();
		$result['store_name'] = isset( $raw['store_name'] )
			? sanitize_text_field( wp_unslash( $raw['store_name'] ) ) : $current['store_name'];

		foreach ( array( 'login_slug', 'dashboard_slug' ) as $key ) {
			$slug = isset( $raw[ $key ] ) ? sanitize_title( wp_unslash( $raw[ $key ] ) ) : $current[ $key ];
			if ( ! $slug || in_array( $slug, array( 'wp-admin', 'wp-login', 'wp-json', 'feed', 'author', 'category', 'tag' ), true ) ) {
				$slug = $default[ $key ];
				add_settings_error( self::OPTION, 'scfwc_invalid_slug', __( 'One of the URL slugs was invalid and has been reset to its default.', 'store-console-for-woocommerce' ), 'error' );
			}
			$result[ $key ] = $slug;
		}
		if ( $result['login_slug'] === $result['dashboard_slug'] ) {
			$result['login_slug'] = $default['login_slug'];
			if ( $result['login_slug'] === $result['dashboard_slug'] ) {
				$result['dashboard_slug'] = $default['dashboard_slug'];
			}
			add_settings_error( self::OPTION, 'scfwc_matching_slugs', __( 'Login and dashboard URLs must be different. Defaults were restored.', 'store-console-for-woocommerce' ), 'error' );
		}
		$result['product_tag_limit']    = min( 50, max( 0, absint( isset( $raw['product_tag_limit'] ) ? $raw['product_tag_limit'] : $current['product_tag_limit'] ) ) );
		$result['audit_retention_days'] = min( 3650, max( 0, absint( isset( $raw['audit_retention_days'] ) ? $raw['audit_retention_days'] : $current['audit_retention_days'] ) ) );
		return $result;
	}

	/**
	 * Migrate only the original pair of defaults from the unpublished 1.0.0 build.
	 * Respect any store that has customized either route. Saving the option
	 * fires updated(), which refreshes permalink rules once.
	 *
	 * @return void
	 */
	public static function migrate_previous_default_routes() {
		$saved = get_option( self::OPTION, array() );
		if (
			is_array( $saved )
			&& isset( $saved['login_slug'], $saved['dashboard_slug'] )
			&& 'store-console-login' === $saved['login_slug']
			&& 'store-console' === $saved['dashboard_slug']
		) {
			$saved['login_slug']     = self::defaults()['login_slug'];
			$saved['dashboard_slug'] = self::defaults()['dashboard_slug'];
			update_option( self::OPTION, $saved );
		}
	}

	/** Regenerate route rules only when route slugs change. */
	public static function updated( $old, $new ) {
		$old = wp_parse_args( is_array( $old ) ? $old : array(), self::defaults() );
		$new = wp_parse_args( is_array( $new ) ? $new : array(), self::defaults() );
		if ( $old['login_slug'] !== $new['login_slug'] || $old['dashboard_slug'] !== $new['dashboard_slug'] ) {
			SCFWC_Router::register_rewrite_rules();
			flush_rewrite_rules();
		}
	}

	/** Admin-only Settings submenu. */
	public static function menu() {
		add_options_page(
			__( 'Store Console Settings', 'store-console-for-woocommerce' ),
			__( 'Store Console', 'store-console-for-woocommerce' ),
			'manage_options',
			'scfwc-settings',
			array( __CLASS__, 'render' )
		);
	}

	/** Display a collision warning without changing the existing page. */
	public static function route_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( array( 'login_slug', 'dashboard_slug' ) as $key ) {
			$slug = self::slug( $key );
			if ( get_page_by_path( $slug ) ) {
				printf(
					'<div class="notice notice-warning"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %s: Conflicting URL slug used by a WordPress page. */
							__( 'Store Console: the URL slug "%s" is already used by a WordPress page. Change it in Settings > Store Console to avoid conflicts.', 'store-console-for-woocommerce' ),
							$slug
						)
					)
				);
				break;
			}
		}
	}

	/** Output Settings API form; built-in Settings API provides nonce checks. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o = self::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Store Console for WooCommerce', 'store-console-for-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Customize the separate staff login and dashboard URL slugs. Staff members do not have access to these WordPress settings. Avoid slugs used by other pages or plugins.', 'store-console-for-woocommerce' ); ?></p>
			<form action="options.php" method="post">
				<?php settings_fields( 'scfwc_options' ); ?>
				<table class="form-table" role="presentation"><tbody>
				<tr><th scope="row"><label for="scfwc-store-name"><?php esc_html_e( 'Store display name', 'store-console-for-woocommerce' ); ?></label></th><td><input class="regular-text" type="text" id="scfwc-store-name" name="scfwc_settings[store_name]" value="<?php echo esc_attr( $o['store_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"><p class="description"><?php esc_html_e( 'Leave blank to use the WordPress site name.', 'store-console-for-woocommerce' ); ?></p></td></tr>
				<tr><th scope="row"><label for="scfwc-login-slug"><?php esc_html_e( 'Login URL slug', 'store-console-for-woocommerce' ); ?></label></th><td><input class="regular-text" type="text" id="scfwc-login-slug" name="scfwc_settings[login_slug]" value="<?php echo esc_attr( $o['login_slug'] ); ?>"><p class="description"><?php esc_html_e( 'Enter a single URL slug (letters, numbers, and hyphens). Default: store-staff-login. Current URL:', 'store-console-for-woocommerce' ); ?> <code><?php echo esc_html( SCFWC_Utils::login_url() ); ?></code></p></td></tr>
				<tr><th scope="row"><label for="scfwc-dashboard-slug"><?php esc_html_e( 'Dashboard URL slug', 'store-console-for-woocommerce' ); ?></label></th><td><input class="regular-text" type="text" id="scfwc-dashboard-slug" name="scfwc_settings[dashboard_slug]" value="<?php echo esc_attr( $o['dashboard_slug'] ); ?>"><p class="description"><?php esc_html_e( 'Enter a different URL slug. Default: store-login. Current URL:', 'store-console-for-woocommerce' ); ?> <code><?php echo esc_html( SCFWC_Utils::dashboard_url() ); ?></code></p></td></tr>
				<tr><th scope="row"><label for="scfwc-tag-limit"><?php esc_html_e( 'Maximum product tags', 'store-console-for-woocommerce' ); ?></label></th><td><input type="number" min="0" max="50" id="scfwc-tag-limit" name="scfwc_settings[product_tag_limit]" value="<?php echo esc_attr( $o['product_tag_limit'] ); ?>"><p class="description"><?php esc_html_e( 'Use 0 for no product-tag limit.', 'store-console-for-woocommerce' ); ?></p></td></tr>
				<tr><th scope="row"><label for="scfwc-retention"><?php esc_html_e( 'Audit log retention (days)', 'store-console-for-woocommerce' ); ?></label></th><td><input type="number" min="0" max="3650" id="scfwc-retention" name="scfwc_settings[audit_retention_days]" value="<?php echo esc_attr( $o['audit_retention_days'] ); ?>"><p class="description"><?php esc_html_e( 'Default: 90 days. Use 0 to disable automatic deletion. Removing the plugin permanently deletes its audit log table.', 'store-console-for-woocommerce' ); ?></p></td></tr>
				</tbody></table>
				<?php submit_button(); ?>
			</form>
			<p><strong><?php esc_html_e( 'Staff login:', 'store-console-for-woocommerce' ); ?></strong> <a href="<?php echo esc_url( SCFWC_Utils::login_url() ); ?>"><?php echo esc_html( SCFWC_Utils::login_url() ); ?></a></p>
			<p><strong><?php esc_html_e( 'Staff dashboard:', 'store-console-for-woocommerce' ); ?></strong> <a href="<?php echo esc_url( SCFWC_Utils::dashboard_url() ); ?>"><?php echo esc_html( SCFWC_Utils::dashboard_url() ); ?></a></p>
		</div>
		<?php
	}
}
