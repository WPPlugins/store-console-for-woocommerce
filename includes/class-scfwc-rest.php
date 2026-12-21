<?php
/**
 * Authenticated REST API used by the standalone dashboard.
 *
 * @package StoreConsoleForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

class SCFWC_REST {

	const NAMESPACE = 'scfwc/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/dashboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'dashboard' ),
				'permission_callback' => self::permission( 'scfwc_access_dashboard' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'orders' ),
				'permission_callback' => self::permission( 'scfwc_view_orders' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'order' ),
					'permission_callback' => self::permission( 'scfwc_view_orders' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_order' ),
					'permission_callback' => self::permission( 'scfwc_manage_orders' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/refund',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'refund_order' ),
				'permission_callback' => self::permission( 'scfwc_refund_orders' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'products' ),
					'permission_callback' => self::permission( 'scfwc_view_products' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_product' ),
					'permission_callback' => self::permission( 'scfwc_create_products' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products/options',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'product_options' ),
				'permission_callback' => self::permission( 'scfwc_view_products' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products/categories',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_category' ),
				'permission_callback' => self::permission( 'scfwc_manage_product_categories' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products/brands',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_brand' ),
				'permission_callback' => self::permission( 'scfwc_manage_product_brands' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'product' ),
					'permission_callback' => self::permission( 'scfwc_view_products' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_product' ),
					'permission_callback' => self::permission( 'scfwc_edit_products' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_product' ),
					'permission_callback' => self::permission( 'scfwc_delete_products' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/inventory',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'inventory' ),
				'permission_callback' => self::permission( 'scfwc_manage_inventory' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/inventory/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'update_inventory' ),
				'permission_callback' => self::permission( 'scfwc_manage_inventory' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/customers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'customers' ),
				'permission_callback' => self::permission( 'scfwc_view_customers' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'customer' ),
					'permission_callback' => self::permission( 'scfwc_view_customers' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_customer' ),
					'permission_callback' => self::permission( 'scfwc_edit_customers' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/customers/(?P<id>\d+)/activity',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'customer_activity' ),
				'permission_callback' => self::permission( 'scfwc_view_logs' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'logs' ),
				'permission_callback' => self::permission( 'scfwc_view_logs' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/analytics',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'analytics' ),
				'permission_callback' => self::permission( 'scfwc_view_analytics' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/media',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload_media' ),
				'permission_callback' => self::permission( 'scfwc_edit_products' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/profile',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'profile' ),
					'permission_callback' => self::permission( 'scfwc_access_dashboard' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_profile' ),
					'permission_callback' => self::permission( 'scfwc_access_dashboard' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/profile/password',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_password' ),
				'permission_callback' => self::permission( 'scfwc_access_dashboard' ),
			)
		);
	}

	/**
	 * Build a capability permission callback.
	 *
	 * @param string $cap Capability.
	 * @return Closure
	 */
	private static function permission( $cap ) {
		// No capability fallbacks: an editor must not inherit taxonomy-creation rights.
		return function () use ( $cap ) {
			if ( current_user_can( $cap ) || current_user_can( 'manage_options' ) ) {
				return true;
			}
			return new WP_Error(
				'scfwc_rest_forbidden',
				__( 'You are not authorized to perform this action.', 'store-console-for-woocommerce' ),
				array( 'status' => rest_authorization_required_code() )
			);
		};
	}

	/** Dashboard. */
	public static function dashboard() {
		return rest_ensure_response( SCFWC_Dashboard_Service::get_overview() );
	}

	/** Orders list. */
	public static function orders( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Orders_Service::get_orders( $request->get_params() ) );
	}

	/** Order detail. */
	public static function order( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Orders_Service::get_order( $request['id'] ) );
	}

	/** Update order. */
	public static function update_order( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Orders_Service::update_order( $request['id'], self::body( $request ) ) );
	}

	/** Refund order. */
	public static function refund_order( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Orders_Service::create_refund( $request['id'], self::body( $request ) ) );
	}

	/** Products list. */
	public static function products( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Products_Service::get_products( $request->get_params() ) );
	}

	/** Product detail. */
	public static function product( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Products_Service::get_product( $request['id'] ) );
	}

	/** Create product. */
	public static function create_product( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Products_Service::save_product( 0, self::body( $request ) ) );
	}

	/** Update product. */
	public static function update_product( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Products_Service::save_product( $request['id'], self::body( $request ) ) );
	}

	/** Delete product. */
	public static function delete_product( WP_REST_Request $request ) {
		$result = SCFWC_Products_Service::delete_product( $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/** Product options. */
	public static function product_options() {
		return rest_ensure_response( SCFWC_Products_Service::get_options() );
	}

	/** Create category. */
	public static function create_category( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Products_Service::create_category( self::body( $request ) ) );
	}

	/** Create brand. */
	public static function create_brand( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Products_Service::create_brand( self::body( $request ) ) );
	}

	/** Inventory list. */
	public static function inventory( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Inventory_Service::get_inventory( $request->get_params() ) );
	}

	/** Update stock. */
	public static function update_inventory( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Inventory_Service::update_stock( $request['id'], self::body( $request ) ) );
	}

	/** Customers list. */
	public static function customers( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Customers_Service::get_customers( $request->get_params() ) );
	}

	/** Customer detail. */
	public static function customer( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Customers_Service::get_customer( $request['id'] ) );
	}

	/** Update customer. */
	public static function update_customer( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Customers_Service::update_customer( $request['id'], self::body( $request ) ) );
	}

	/** Customer activity logs. */
	public static function customer_activity( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Audit_Service::get_customer_logs( $request['id'] ) );
	}

	/** Operational audit logs list. */
	public static function logs( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Audit_Service::get_logs( $request->get_params() ) );
	}

	/** Analytics. */
	public static function analytics( WP_REST_Request $request ) {
		return rest_ensure_response( SCFWC_Analytics_Service::get_analytics( $request->get_params() ) );
	}

	/**
	 * Upload an image into the WordPress media library.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function upload_media( WP_REST_Request $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'scfwc_upload_forbidden', __( 'This account cannot upload files.', 'store-console-for-woocommerce' ), array( 'status' => 403 ) );
		}
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || empty( $files['file']['tmp_name'] ) ) {
			return new WP_Error( 'scfwc_upload_missing', __( 'Choose an image to upload.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$file  = $files['file'];
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
			return new WP_Error( 'scfwc_upload_invalid_type', __( 'Only image uploads are allowed.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$parent_id = absint( $request->get_param( 'parent_id' ) );
		if ( $parent_id ) {
			$parent_product = wc_get_product( $parent_id );
			if ( ! $parent_product || ! $parent_product->is_type( array( 'simple', 'variable', 'variation' ) ) ) {
				return new WP_Error( 'scfwc_upload_invalid_parent', __( 'The selected media parent is not a supported product.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
			}
		}

		$attachment_id = media_handle_upload( 'file', $parent_id );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		$alt = sanitize_text_field( (string) $request->get_param( 'alt' ) );
		if ( $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}
		return rest_ensure_response( SCFWC_Utils::image_data( $attachment_id ) );
	}

	/** Current profile. */
	public static function profile() {
		$user = wp_get_current_user();
		return rest_ensure_response( self::profile_data( $user ) );
	}

	/** Update current profile. */
	public static function update_profile( WP_REST_Request $request ) {
		$user = wp_get_current_user();
		$data = self::body( $request );
		$display_name = isset( $data['display_name'] ) ? sanitize_text_field( wp_unslash( $data['display_name'] ) ) : $user->display_name;
		$email        = isset( $data['email'] ) ? sanitize_email( wp_unslash( $data['email'] ) ) : $user->user_email;
		if ( '' === $display_name ) {
			return new WP_Error( 'scfwc_profile_name_required', __( 'Display name is required.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'scfwc_profile_invalid_email', __( 'Enter a valid email address.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$existing = get_user_by( 'email', $email );
		if ( $existing && (int) $existing->ID !== (int) $user->ID ) {
			return new WP_Error( 'scfwc_profile_email_exists', __( 'That email address is already in use.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$result = wp_update_user(
			array(
				'ID'           => $user->ID,
				'display_name' => $display_name,
				'user_email'   => $email,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::profile_data( get_user_by( 'id', $user->ID ) ) );
	}

	/** Update password after verifying current password. */
	public static function update_password( WP_REST_Request $request ) {
		$user = wp_get_current_user();
		$data = self::body( $request );
		$current = isset( $data['current_password'] ) ? (string) $data['current_password'] : '';
		$new     = isset( $data['new_password'] ) ? (string) $data['new_password'] : '';
		if ( ! wp_check_password( $current, $user->user_pass, $user->ID ) ) {
			return new WP_Error( 'scfwc_profile_wrong_password', __( 'The current password is incorrect.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( strlen( $new ) < 10 ) {
			return new WP_Error( 'scfwc_profile_weak_password', __( 'Use a new password with at least 10 characters.', 'store-console-for-woocommerce' ), array( 'status' => 400 ) );
		}
		wp_set_password( $new, $user->ID );
		return rest_ensure_response(
			array(
				'updated'  => true,
				'reauth'   => true,
				'login_url'=> SCFWC_Utils::login_url(),
			)
		);
	}

	/**
	 * Retrieve JSON/body params as an array.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function body( $request ) {
		$data = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			$data = $request->get_body_params();
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Serialize a user profile.
	 *
	 * @param WP_User $user User.
	 * @return array
	 */
	private static function profile_data( $user ) {
		$roles = array();
		foreach ( (array) $user->roles as $role_slug ) {
			$role_names = wp_roles()->get_names();
			$roles[]    = isset( $role_names[ $role_slug ] ) ? translate_user_role( $role_names[ $role_slug ] ) : $role_slug;
		}
		return array(
			'id'           => $user->ID,
			'username'     => $user->user_login,
			'display_name' => $user->display_name,
			'email'        => $user->user_email,
			'roles'        => $roles,
			'avatar'       => get_avatar_url( $user->ID, array( 'size' => 128 ) ),
		);
	}
}
