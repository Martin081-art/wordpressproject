<?php

namespace RTFL\App\Helpers;

defined( "ABSPATH" ) or exit();

use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Traits\CartAddress;

class Customer {

	use CartAddress;

	protected static $default = [
		'id'                => 0,
		'email'             => '',
		'phone'             => '',
		'state'             => '',
		'currency'          => '',
		'last_name'         => '',
		'created_at'        => '',
		'first_name'        => '',
		'updated_at'        => '',
		'total_spent'       => 0,
		'orders_count'      => 0,
		'last_order_id'     => 0,
		'verified_email'    => true,
		'last_order_name'   => null,
		'accepts_marketing' => true,
		'user_roles'        => ''
	];


	/**
	 * Set customer email.
	 *
	 * @param string $billing_email Customer email.
	 *
	 * @return void
	 */
	public static function setCustomerEmail( $billing_email ) {
		if ( is_email( $billing_email ) && function_exists( 'WC' ) && isset( WC()->customer ) && Util::isMethodExists( WC()->customer, 'set_billing_email' ) ) {
			WC()->customer->set_billing_email( $billing_email );
		}
	}


	/**
	 * Get address fields.
	 * @return array
	 */
	public static function getAddressFields() {
		return apply_filters( 'rtfl_get_checkout_mapping_fields', [
			'first_name',
			'last_name',
			'state',
			'phone',
			'postcode',
			'city',
			'country',
			'address_1',
			'address_2',
			'company'
		] );
	}


	/**
	 * Get cart customer.
	 * @return array
	 */
	public static function getCustomerDetails() {
		$billing_email = self::getCartBillingEmail();
		$session = Settings::getStorage();
		$created_at    = $session->get( 'rtfl_session_created_at', current_time( 'timestamp', true ) );
		$updated_at    = current_time( 'timestamp', true );
		if ( $user_id = get_current_user_id() ) {
			$user       = wp_get_current_user();
			$created_at = $updated_at = is_object( $user->user_registered ) && ! empty( $user->user_registered ) ? strtotime( $user->user_registered ) : current_time( 'timestamp', true );
		}

		// Get customer data from WooCommerce customer object
		/*$first_name = self::getCartFirstName();
		$last_name  = self::getCartLastName();
		$phone      = self::getCartPhone();
		
		// Fallback to session storage if WooCommerce customer object is empty
		// This ensures data is available even when customer object is not populated
		if ( empty( $first_name ) ) {
			$first_name = $session->get( 'rtfl_customer_first_name', '' );
		}
		if ( empty( $last_name ) ) {
			$last_name = $session->get( 'rtfl_customer_last_name', '' );
		}
		if ( empty( $phone ) ) {
			$phone = $session->get( 'rtfl_customer_phone', '' );
		}*/
		$first_name = $session->get( 'rtfl_customer_first_name', '' );
		if(empty($first_name)){
			$first_name = self::getCartFirstName();
		}
		$last_name = $session->get( 'rtfl_customer_last_name', '' );
		if(empty($last_name)){
			$last_name = self::getCartLastName();
		}
		$phone = $session->get( 'rtfl_customer_phone', '' );
		if(empty($phone)){
			$phone = self::getCartPhone();
		}
		
		if ( empty( $billing_email ) ) {
			$billing_email = $session->get( 'rtfl_customer_email', '' );
		}

		return wp_parse_args( [
			'id'         => $user_id,
			'email'      => $billing_email,
			'phone'      => $phone,
			'state'      => self::getCartState(),
			'last_name'  => $last_name,
			'first_name' => $first_name,
			'created_at' => Platform::formatToIso8601( $created_at ),
			'updated_at' => Platform::formatToIso8601( $updated_at ),
			'currency'   => Platform::getDefaultCurrency(),
			'user_roles' => Platform::getUserRoles( $billing_email )
		], self::$default );
	}


	/**
	 * Set customer details.
	 *
	 * @param string $from From address.
	 * @param string $set To address.
	 * @param string|object $address_value To address.
	 *
	 * @return void
	 */
	public static function setCustomerDetails( $from = 'billing', $set = 'billing', $address_value = [] ) {
		if ( ! function_exists( 'WC' ) || ! is_object( WC()->customer ) ) {
			return;
		}
		$address_fields = self::getAddressFields();
		foreach ( $address_fields as $field ) {
			if ( $field == 'email' ) {
				continue;
			}
			$field_name = $from . '_' . $field;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST[ $field_name ] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing
				$field_value = $_POST[ $field_name ];
			}

			if ( is_array( $address_value ) && ! empty( $address_value ) ) {
				$field_value = isset( $address_value[ $field ] ) ? $address_value[ $field ] : null;
			}

			if ( empty( $field_value ) ) {
				continue;
			}
			$method_name = 'set_' . $set . '_' . $field;
			if ( is_callable( [ WC()->customer, $method_name ] ) ) {
				WC()->customer->$method_name( $field_value );
			}
		}
	}


	/**
	 * Customer user ip.
	 * @return string
	 */
	public static function getUserIPDetails() {
		$ip = self::getClientIp();

		return (string) trim( current( preg_split( '/,/', sanitize_text_field( wp_unslash( $ip ) ) ) ) );
	}


	public static function getClientIP(): string {
		$candidates = [
			'HTTP_X_REAL_IP',
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		];
		foreach ( $candidates as $key ) {
			if ( ! isset( $_SERVER[ $key ] ) ) {
				continue;
			}
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			// X-Forwarded-For and similar can be comma-separated; grab the first entry.
			$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
			foreach ( $parts as $ip ) {
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6 ) ) {
					return $ip;
				}
			}
		}

		return '';
	}

	/**
	 * Get customer data.
	 *
	 * @param string $key Customer key.
	 * @param mixed $default Customer data default value.
	 *
	 * @return mixed
	 */
	public static function getCustomerData( $key, $default = '' ) {
		if ( empty( $key ) ) {
			return $default;
		}
		$method = 'get_' . $key;
		if ( function_exists( 'WC' ) && isset( WC()->customer ) && Util::isMethodExists( WC()->customer, $method ) ) {
			return WC()->customer->$method();
		}

		return $default;
	}


	/**
	 * Get user by filed.
	 *
	 * @param string $field Field.
	 * @param string $user_name User name.
	 *
	 * @return false|\stdClass|\WP_User
	 */
	public static function getUserBy( $field, $user_name ) {
		return function_exists( 'get_user_by' ) ? get_user_by( $field, $user_name ) : new \stdClass();
	}

	/**
	 * Get Customer email.
	 * @return string
	 */
	public static function getCustomerBillingEmail() {

		if ( function_exists( 'WC' ) && isset( WC()->customer ) && Util::isMethodExists( WC()->customer, 'get_billing_email' ) ) {
			return WC()->customer->get_billing_email();
		}

		return '';
	}

	/**
	 * Check the IP address is valid.
	 *
	 * @param string $client_ip Client ip.
	 * @param array $black_list_ip List of blocked ip.
	 *
	 * @return bool
	 */
	public static function isBlockedIp( $client_ip, $black_list_ip ) {
		if ( empty( $black_list_ip ) ) {
			return false;
		}

		$blocked = false;
		foreach ( $black_list_ip as $ip ) {
			if ( $client_ip == $ip ) {
				$blocked = true;
				break;
			} elseif ( strpos( $ip, '*' ) !== false ) {
				$digits           = explode( ".", $ip );
				$client_ip_digits = explode( ".", $client_ip );
				if ( isset( $digits[1] ) && isset( $client_ip_digits[0] ) && $digits[1] == '*' && $digits[0] == $client_ip_digits[0] ) {
					$blocked = true;
					break;
				} elseif ( isset( $digits[2] ) && isset( $client_ip_digits[1] ) && $digits[2] == '*' && $digits[0] == $client_ip_digits[0] && $digits[1] == $client_ip_digits[1] ) {
					$blocked = true;
					break;
				} elseif ( isset( $digits[3] ) && isset( $client_ip_digits[2] ) && $digits[3] == '*' && $digits[0] == $client_ip_digits[0] && $digits[1] == $client_ip_digits[1] && $digits[2] == $client_ip_digits[2] ) {
					$blocked = true;
					break;
				}
			} elseif ( strpos( $ip, "-" ) !== false ) {
				list( $start_ip, $end_ip ) = explode( "-", $ip );
				$start_ip       = preg_replace( '/\s+/', '', $start_ip );
				$end_ip         = preg_replace( '/\s+/', '', $end_ip );
				$start_ip_long  = ip2long( $start_ip );
				$end_ip_long    = ip2long( $end_ip );
				$client_ip_long = ip2long( $client_ip );
				if ( $client_ip_long >= $start_ip_long && $client_ip_long <= $end_ip_long ) {
					$blocked = true;
					break;
				}
			}
		}

		return $blocked;
	}

	/**
	 * Get billing address.
	 * @return array
	 */
	public static function getCartBillingAddress() {
		return [
			'zip'           => self::getCartZipCode(),
			'city'          => self::getCartCity(),
			'name'          => self::getCartFirstName() . ' ' . self::getCartLastName(),
			'phone'         => self::getCartPhone(),
			'company'       => self::getCartCompany(),
			'country'       => self::getCartCountry(),
			'address1'      => self::getCartAddressOne(),
			'address2'      => self::getCartAddressTwo(),
			'province'      => self::getCartState(),
			'last_name'     => self::getCartLastName(),
			'first_name'    => self::getCartFirstName(),
			'country_code'  => self::getCartCountry(),
			'province_code' => self::getCartState(),
		];
	}

	/**
	 * Get shipping address.
	 * @return array
	 */
	public static function getCartShippingAddress() {
		return [
			'zip'           => self::getCartZipCode( 'shipping' ),
			'city'          => self::getCartCity( 'shipping' ),
			'name'          => self::getCartFirstName( 'shipping' ) . ' ' . self::getCartLastName( 'shipping' ),
			'phone'         => null, // TODO: Need to ask, why we need to send null value
			'company'       => null,// TODO: Need to ask, why we need to send null value
			'country'       => self::getCartCountry( 'shipping' ),
			'address1'      => self::getCartAddressOne( 'shipping' ),
			'address2'      => self::getCartAddressTwo( 'shipping' ),
			'latitude'      => '',
			'longitude'     => '',
			'province'      => self::getCartState( 'shipping' ),
			'last_name'     => self::getCartLastName( 'shipping' ),
			'first_name'    => self::getCartFirstName( 'shipping' ),
			'country_code'  => self::getCartCountry( 'shipping' ),
			'province_code' => self::getCartState( 'shipping' ),
		];
	}

	/**
	 * Get client details.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return array
	 */
	public static function getClientDetails( $order = '' ) {
		$client_details = [
			'accept_language' => self::getUserAcceptLanguage( $order )
		];

		return apply_filters( 'rtfl_get_client_details', $client_details, $order );
	}

	/**
	 * Get user agent language.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return string
	 */
	public static function getUserAcceptLanguage( $order = '' ) {
		if ( ! empty( $order ) ) {
			return ''; //Order::getOrderMeta( '_rtfl_get_http_accept_language', $order );
		} else if ( ! empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$lang = trim( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );

			return substr( $lang, 0, 2 );
		}

		return '';
	}


	/**
	 * Get Order customer.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return array
	 */
	public static function getOrderCustomer( $order ) {
		if ( ! ( $order instanceof \WC_Order ) ) {
			return [];
		}
		$created_at = $updated_at = current_time( 'timestamp', true );

		if ( $user_id = Order::getOrderData( 'user_id', $order, 0 ) ) {
			$user       = Order::getOrderData( 'user', $order );
			$created_at = $updated_at = is_object( $user->user_registered ) && ! empty( $user->user_registered ) ? strtotime( $user->user_registered ) : current_time( 'timestamp', true );
		}
		$billing_email   = Order::getOrderBillingEmail( $order );

		// Fetch aggregate data with targeted queries instead of loading
		// every order into memory (the previous limit=-1 approach could
		// hydrate hundreds of WC_Order objects for high-volume customers).
		$total_spent  = 0;
		$orders_count = 0;
		$last_order_id = 0;

		if ( ! empty( $user_id ) && function_exists( 'wc_get_customer_order_count' ) ) {
			// Registered customer — WC provides efficient aggregate helpers.
			$wc_customer  = new \WC_Customer( $user_id );
			$total_spent  = (float) $wc_customer->get_total_spent();
			$orders_count = (int) $wc_customer->get_order_count();
		}

		// Last order — just need the most recent ID, not all orders.
		$last_orders = function_exists( 'wc_get_orders' ) ? wc_get_orders( [
			'billing_email' => $billing_email,
			'limit'         => 1,
			'orderby'       => 'date',
			'order'         => 'DESC',
			'return'        => 'ids',
		] ) : [];
		$last_order_id = ! empty( $last_orders ) ? (int) $last_orders[0] : 0;

		// Fallback for guest customers (no user_id) — use a direct
		// aggregate query instead of hydrating every WC_Order object
		// (the previous loop was an N+1 that could load hundreds of
		// orders just to sum their totals).
		if ( empty( $user_id ) && $last_order_id > 0 && function_exists( 'wc_get_orders' ) ) {
			global $wpdb;

			$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
				&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

			if ( $hpos ) {
				// HPOS — orders live in the wc_orders table.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$row = $wpdb->get_row( $wpdb->prepare(
					"SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS total
					 FROM {$wpdb->prefix}wc_orders
					 WHERE billing_email = %s AND type = 'shop_order'",
					$billing_email
				) );
			} else {
				// Legacy post-based orders.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$row = $wpdb->get_row( $wpdb->prepare(
					"SELECT COUNT(*) AS cnt, COALESCE(SUM(pm.meta_value), 0) AS total
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
					 INNER JOIN {$wpdb->postmeta} be ON p.ID = be.post_id AND be.meta_key = '_billing_email'
					 WHERE p.post_type = 'shop_order' AND be.meta_value = %s",
					$billing_email
				) );
			}

			if ( $row ) {
				$orders_count = (int) $row->cnt;
				$total_spent  = (float) $row->total;
			}
		}

		return wp_parse_args( [
			'id'            => $user_id,
			'email'         => $billing_email,
			'phone'         => Order::getOrderData( 'billing_phone', $order ),
			'state'         => Order::getOrderData( 'billing_state', $order ),
			'last_name'     => Order::getOrderData( 'billing_last_name', $order ),
			'first_name'    => Order::getOrderData( 'billing_first_name', $order ),
			'created_at'    => Platform::formatToIso8601( $created_at ),
			'updated_at'    => Platform::formatToIso8601( $updated_at ),
			'currency'      => Order::getOrderData( 'currency', $order ),
			'user_roles'    => Platform::getUserRoles( $billing_email ),
			'last_order_id' => $last_order_id,
			'total_spent'   => $total_spent,
			'orders_count'  => $orders_count
		], self::$default );

	}


	/**
	 * Get order billing address.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return array
	 */
	public static function getOrderBillingAddress( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return [];
		}

		return [
			'zip'           => Order::getOrderData( 'billing_postcode', $order ),
			'city'          => Order::getOrderData( 'billing_city', $order ),
			'name'          => Order::getOrderData( 'billing_first_name', $order ) . ' ' . Order::getOrderData( 'billing_last_name', $order ),
			'phone'         => Order::getOrderData('billing_phone',$order),
			'company'       => Order::getOrderData('billing_company',$order),
			'country'       => Order::getOrderData( 'billing_country', $order ),
			'address1'      => Order::getOrderData( 'billing_address_1', $order ),
			'address2'      => Order::getOrderData( 'billing_address_2', $order ),
			'latitude'      => '',
			'longitude'     => '',
			'province'      => Order::getOrderData( 'billing_state', $order ),
			'last_name'     => Order::getOrderData( 'billing_last_name', $order ),
			'first_name'    => Order::getOrderData( 'billing_first_name', $order ),
			'country_code'  => Order::getOrderData( 'billing_country', $order ),
			'province_code' => Order::getOrderData( 'billing_state', $order ),
		];
	}

	/**
	 * Get order shipping address.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return array
	 */
	public static function getOrderShippingAddress( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return [];
		}

		return [
			'zip'           => Order::getOrderData( 'shipping_postcode', $order ),
			'city'          => Order::getOrderData( 'shipping_city', $order ),
			'name'          => Order::getOrderData( 'shipping_first_name', $order ) . ' ' . Order::getOrderData( 'shipping_last_name', $order ),
			'phone'         => Order::getOrderData('shipping_phone',$order),
			'company'       => Order::getOrderData('shipping_company',$order),
			'country'       => Order::getOrderData( 'shipping_country', $order ),
			'address1'      => Order::getOrderData( 'shipping_address_1', $order ),
			'address2'      => Order::getOrderData( 'shipping_address_2', $order ),
			'latitude'      => '',
			'longitude'     => '',
			'province'      => Order::getOrderData( 'shipping_state', $order ),
			'last_name'     => Order::getOrderData( 'shipping_last_name', $order ),
			'first_name'    => Order::getOrderData( 'shipping_first_name', $order ),
			'country_code'  => Order::getOrderData( 'shipping_country', $order ),
			'province_code' => Order::getOrderData( 'shipping_state', $order ),
		];

	}

	/**
	 * Get the user agent of a client.
	 *
	 * @param \WC_Order|null $order Order object.
	 *
	 * @return string
	 */
	public static function getUserAgent( $order = null ) {

		if ( ! empty( $order ) ) {
			return Order::getOrderMeta( '_retainful_get_http_user_agent', $order );
		}

		if ( ! empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			return $_SERVER['HTTP_USER_AGENT'];
		}

		return '';
	}

	/**
	 * Login the recover cart user.
	 *
	 * @param int $user_id user id.
	 *
	 * @return bool
	 */
	public static function recoverCartUserLogin( $user_id ) {
		if ( $login_user = Platform::getCurrentUserId() ) {
			if ( (int) $user_id !== $login_user ) {
				wp_logout();

				return self::updateRecoverCartUser( $user_id );
			}
		} else {
			return self::updateRecoverCartUser( $user_id );
		}

		return false;
	}

	/**
	 * update recover cart user data.
	 *
	 * @param int $user_id user id.
	 *
	 * @return bool
	 */
	public static function updateRecoverCartUser( $user_id ) {
		if ( self::allowCartRecoveryUserLogin( $user_id ) ) {
			Platform::setCurrentUser( $user_id );
			Platform::setAuthCookie( $user_id );
			Platform::updateUserMeta( $user_id, '_rtfl_is_pending_recovery', true );

			return true;
		}
		Platform::addNotice( __( 'Note: Auto-login disabled when recreating cart for WordPress Admin account. Checking out as guest.', 'retainful' ) );

		return false;
	}


	/**
	 * Allowed to be logged in for cart recovery.
	 *
	 * @param int|\WP_User $user user id
	 *
	 * @return bool
	 */
	public static function allowCartRecoveryUserLogin( $user ) {
		return (bool) apply_filters( 'rtfl_wc_retainful_allow_cart_recovery_user_login', ! user_can( $user, 'edit_others_posts' ), $user );
	}

	/**
	 * Is customer page.
	 *
	 * @return bool
	 */
	public static function isCustomerPage() {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		return ! is_admin();
	}


}