<?php

namespace RTFL\App\Controllers\Store;


use RTFL\App\Constants;
use RTFL\App\Controllers\Controller;
use RTFL\App\Controllers\Payloads\AbandonedCart;
use RTFL\App\Helpers\Auth;
use RTFL\App\Helpers\Cart;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Input;
use RTFL\App\Helpers\Order;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Request;
use RTFL\App\Helpers\Settings;

defined( 'ABSPATH' ) or exit();

class RecreateCart implements Controller {
	public static function register() {
		add_action( 'woocommerce_api_retainful', [ self::class, 'recoverUserCart' ] );
	}


	public static function recoverUserCart() {

		$token  = (string) Input::get( 'token', '' );
		$hash   = (string) Input::get( 'hash', '' );
		$wc_api = (string) Input::get( 'wc_api', '' );
		if ( empty( $token ) && empty( $hash ) && empty( $wc_api ) ) {
			return;
		}
		$checkout_url = Platform::getCheckoutUrl();
		$checkout_url = add_query_arg( 'token', $token, $checkout_url );
		$checkout_url = add_query_arg( 'hash', $hash, $checkout_url );
		$checkout_url = add_query_arg( 'wc_api', $wc_api, $checkout_url );
		$retainful_ac_coupon = (string) Input::get( 'retainful_ac_coupon', '' );
		if ( ! empty( $retainful_ac_coupon ) ) {
			$checkout_url = add_query_arg( 'retainful_ac_coupon', $retainful_ac_coupon, $checkout_url );
		}

		try {
			self::reCreateCart( $token, $hash );
		} catch ( \Exception $e ) {


		}
		$checkout_url = apply_filters( 'retainful_recovery_redirect_url', $checkout_url );
		wp_safe_redirect( $checkout_url );
	}


	/**
	 * Recreate the woocommerce cart.
	 *
	 * @param string $token cart token.
	 * @param string $hash hash token.
	 *
	 * @return false|void
	 * @throws \Exception
	 */
	public static function reCreateCart( $token, $hash ) {
		if ( empty( $token ) && empty( $hash ) ) {
			return;
		}
//		$data    = wc_clean( rawurldecode( $token ) );
//		$hash    = wc_clean( $hash );
		$session = Settings::getStorage();

//		if ( ! Auth::isHashMatches( $hash, $data ) ) {
//			return false;
//		}

		$app_id     = Settings::getRetainfulPluginOption();
		$app_id      = $app_id['woocommerce']['sync']['organization_uid'] ?? '';

//		$data       = json_decode( base64_decode( $data ) );
//		$cart_token = is_object( $data ) && isset( $data->cart_token ) ? $data->cart_token : '';
//		if ( empty( $cart_token ) ) {
//			throw new \Exception( esc_html__( 'Cart token missed', 'retainful' ) );
//		}
		$cart_data = self::retrieveCartDetails( $app_id, $token );
		$cart_token = $cart_data['checkout_token'] ?? '';
		if ( empty( ( $cart_data ) ) ) {
			return false;
		}
		do_action( 'rtfl_retainful_cart_recreate', $cart_data );
		$order_id = self::getOrderIdFromCartToken( $cart_token );
		$note     = __( 'Customer visited Retainful order recovery URL.', 'retainful' );
		if ( ! empty ( $order_id ) ) {
			$order = Order::getOrder( $order_id );
			if ( Order::hasOrderStatus( $order, 'checkout-draft' ) ) {
				$session->set( 'store_api_draft_order', $order_id );
			} else {
				if ( Order::hasOrderStatus( $order, 'cancelled' ) ) {
					Order::setOrderStatus( $order, 'pending', $note );
				} else {
					Order::setOrderNote( $order, $note );
				}
				$session_coupon = $session->get( 'rtfl_ac_coupon' );

				if ( ! empty( $session_coupon ) && Order::isOrderNeedPayment( $order ) ) {
					Order::applyCouponToOrder( $session_coupon, $order );

					$session->remove( 'rtfl_ac_coupon' );
				}

				$redirect = Order::isOrderNeedPayment( $order ) ? Order::getOrderPaymentURL( $order ) : Order::getOrderReceivedURL( $order );
				$session->set( 'rtfl_is_pending_recovery', true );
				// set (or refresh, if already set) session
				Platform::setSessionCookie( true );
				wp_safe_redirect( $redirect );
				exit;
			}
		}
		$is_buyer_accept_marketing = ( isset( $cart_data['buyer_accepts_marketing'] ) && $cart_data['buyer_accepts_marketing'] ) ? $cart_data['buyer_accepts_marketing'] : 0;
		$session->set( 'is_buyer_accepting_marketing', $is_buyer_accept_marketing );
		$user_currency = isset( $cart_data['presentment_currency'] ) ? $cart_data['presentment_currency'] : Platform::getDefaultCurrency();
		apply_filters( 'rtfl_set_current_currency_code', $user_currency );
		$session->set( 'rtfl_recovered_at', current_time( 'timestamp', true ) );
		$session->set( 'rtfl_recovered_by_retainful', 1 );
		$session->set( 'rtfl_recovered_cart_token', $cart_token );

		$user_id        = Order::getUserIdFromCartToken( $cart_token );
		$cart_recreated = false;
		if ( $user_id && Customer::recoverCartUserLogin( $user_id ) ) {
			Platform::updateUserMeta( $user_id, '_rtfl_order_note', $note );
			$current_cart   = Cart::getCart();
			$cart_recreated = ! empty( $current_cart );
		}

		$cart_recreated = apply_filters( 'rtfl_cart_re_created', $cart_recreated, $cart_data );
		if ( ! $cart_recreated ) {
			$session->set( '_rtfl_order_note', $note );
			self::reCreateCartForGuestUsers( $cart_data );
		}
		self::populateSessionDetails( $cart_data );
		$cart_session = $session->get( 'cart' );
		if ( empty( $cart_session ) ) {
			$client_session = isset( $cart_data['client_session'] ) ? $cart_data['client_session'] : [];
			if ( ! empty( $client_session ) ) {
				$cart = json_decode( wp_json_encode( $client_session->cart ), true );
				if ( ! empty( $cart ) ) {
					$session->set( 'cart', $cart );
				}
			} else {
				$cart_contents = isset( $cart_data['cart_contents'] ) ? $cart_data['cart_contents'] : [];
				self::recreateCartFromCartContents( $cart_contents );
			}
		}


		return false;
	}


	/**
	 * Sync the cart details to server.
	 *
	 * @param string $app_id app id.
	 * @param string $cart_token cart token.
	 *
	 * @return array|bool|mixed|object|string
	 */
	public static function retrieveCartDetails( $app_id, $cart_token ) {
		$session = Settings::getStorage();
		$response = Request::getRetrieveCart( $app_id, $cart_token );
		
		// Check if response is object or array and has success property
		$is_valid_response = false;
		$success_value = null;
		
		if ( is_object( $response ) ) {
			$success_value = $response->success ?? null;
			$is_valid_response = ! empty( $success_value );
			// Convert object to array for consistent handling
			if ( $is_valid_response ) {
				$response = json_decode( wp_json_encode( $response ), true );
			}
		} elseif ( is_array( $response ) ) {
			$success_value = $response['success'] ?? null;
			$is_valid_response = ! empty( $success_value );
		}
		
		if ( $is_valid_response ) {
			$referrer_automation_id = Input::get( 'referrer_automation_id', 0 );
			if ( ! empty( $referrer_automation_id ) ) {
				$session->set( $cart_token . '_referrer_automation_id', $referrer_automation_id );
				$response['data']['referrer_automation_id'] = $referrer_automation_id;
			}
			return $response['data'] ?? null;
		}
		
		return null;
	}



	/**
	 * Get Order ID from cart token
	 *
	 * @param string $cart_token cart token
	 *
	 * @return string|null
	 */
	public static function getOrderIdFromCartToken( $cart_token ) {
		if ( empty( $cart_token ) ) {
			return null;
		}

		// Use WooCommerce API (HPOS-aware) to get order by cart token.
		// OrderUtil was added in WC 7.1; guard with class_exists so
		// the plugin does not fatal on older WC versions.
		$hpos_enabled = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		if ( $hpos_enabled ) {
			// HPOS site - use wc_get_orders with meta_query
			$orders = wc_get_orders([
				'limit'      => 1,
				'return'     => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query' => [
					[
						'key'     => Constants::DB_CART_TOKEN_KEY,
						'value'   => $cart_token,
					],
				],
			]);
		} else {
			// Non-HPOS site - fallback to get_posts
			$orders = get_posts([
				'post_type'      => 'shop_order',
				'post_status'    => 'any',
				'numberposts'    => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => [
					[
						'key'     => Constants::DB_CART_TOKEN_KEY,
						'value'   => $cart_token,
					],
				],
			]);
		}


		// Return the first order ID if found
		if ( ! empty( $orders ) && is_array( $orders ) ) {
			return (string) $orders[0];
		}

		return null;
	}


	/**
	 * recreate the cart for gust user.
	 *
	 * @param array $data recover cart data.
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function reCreateCartForGuestUsers( $data ) {
		$session = Settings::getStorage();
		AbandonedCart::setCartToken( $data['checkout_token'] );//$data['cart_token'] is cart token
		$session->set( Constants::PENDING_RECOVERY_KEY, true );
		$created_at = isset( $data['created_at'] ) ? strtotime( $data['created_at'] ) : current_time( 'mysql', true );
		AbandonedCart::setCartCreatedDate( $created_at );
		$data           = apply_filters( 'rtfl_abandoned_cart_recover_guest_cart', $data );
		$client_session = ! empty( $data['client_session'] ) ? $data['client_session'] : [];
		if ( ! empty( $client_session ) ) {
			$cart = json_decode( wp_json_encode( $client_session['cart'] ), true );
			if ( ! empty( $cart ) ) {
				$applied_coupons         = isset( $data['discount_codes'] ) ? $data['discount_codes'] : [];
				$chosen_shipping_methods = (array) $client_session['chosen_shipping_methods'];
				$shipping_method_counts  = (array) $client_session['shipping_method_counts'];
				$chosen_payment_method   = $client_session['chosen_payment_method'];
				// base session data
				$session->set( 'cart', $cart );
				$session->set( 'applied_coupons', self::getValidCoupons( $applied_coupons ) );
				$session->set( 'chosen_shipping_methods', $chosen_shipping_methods );
				$session->set( 'shipping_method_counts', $shipping_method_counts );
				$session->set( 'chosen_payment_method', $chosen_payment_method );
			}
		} else {
			$cart_contents = isset( $data['cart_contents'] ) ? $data['cart_contents'] : [];
			self::recreateCartFromCartContents( $cart_contents );
		}
		// set (or refresh, if already set) session
		Platform::setSessionCookie( true );
	}

	/**
	 * Returns $coupons, with any invalid coupons removed.
	 *
	 * @param \WC_Coupon $coupons coupon object.
	 *
	 * @return mixed|null
	 * @throws \Exception
	 */
	protected static function getValidCoupons( $coupons ) {
		if ( ! is_object( $coupons ) && empty( $coupons ) ) {
			return [];
		}
		$valid_coupons = [];
		foreach ( $coupons as $coupon ) {
			$coupon_code = isset( $coupon->code ) ? $coupon->code : null;
			$coupon_code = apply_filters( 'rtfl_recover_cart_before_validate_coupon', $coupon_code, $coupon );
			if ( ! empty( $coupon_code ) && Order::isValidCoupon( $coupon_code ) ) {
				$valid_coupons[] = $coupon_code;
			}
		}

		return apply_filters( "rtfl_recover_cart_coupons", $valid_coupons );
	}


	/**
	 * recreate the cart from cart content.
	 *
	 * @param array $cart_contents cart content.
	 */
	public static function recreateCartFromCartContents( $cart_contents ) {

		if ( ! empty( $cart_contents ) ) {
			Cart::clearCart();
			Platform::clearWooNotices();
			$remove_list = self::mustCartItemsKeys();
			foreach ( $cart_contents as $key => $cart_item ) {
				$array_cart_item = json_decode( wp_json_encode( $cart_item ), true );
				self::unsetFromArray( $array_cart_item, $remove_list );
				if ( ! is_array( $array_cart_item ) ) {
					$array_cart_item = [];
				}
				$variant_id = isset( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : 0;
				$variation  = isset( $cart_item['variation'] ) ? $cart_item['variation'] : [];
				if ( is_object( $variation ) ) {
					$variation = json_decode( wp_json_encode( $variation ), true );
				}
				Cart::addToCart( $cart_item->product_id, $variant_id, $cart_item->quantity, $variation, $array_cart_item );
			}
		}
	}

	/**
	 * Contains the list of keys that every cart ites have.
	 *
	 * @return array
	 */
	public static function mustCartItemsKeys() {
		return array(
			'key',
			'line_tax',
			'quantity',
			'variation',
			'line_total',
			'product_id',
			'line_tax_data',
			'line_subtotal_tax',
			'variation_id',
			'data_hash',
			'line_subtotal',
			'data'
		);
	}


	/**
	 * Remove key value pairs from list.
	 *
	 * @param array $full_list
	 * @param array $remove_list
	 */
	public static function unsetFromArray( &$full_list, $remove_list = array() ) {
		if ( ! empty( $remove_list ) ) {
			foreach ( $remove_list as $key ) {
				if ( isset( $full_list[ $key ] ) ) {
					unset( $full_list[ $key ] );
				}
			}
		}
	}


	/**
	 * populate cart from session data
	 *
	 * @param array $data cart data
	 */
	public static function populateSessionDetails( $data ) {
		$customer_email = ! empty( $data['email'] ) ? $data['email'] : '';

		Customer::setCustomerEmail( $customer_email );
		Settings::setIdentity( 'email', $customer_email );

		$billing_details = ! empty( $data['billing_address'] ) ? $data['billing_address'] : [];
		Customer::setCustomerDetails( 'billing', 'billing', self::normalizeAddressKeys( $billing_details ) );

		$shipping_details = ! empty( $data['shipping_address'] ) ? $data['shipping_address'] : [];
		Customer::setCustomerDetails( 'shipping', 'shipping', self::normalizeAddressKeys( $shipping_details ) );
	}

	/**
	 * Normalize address field keys to WooCommerce conventions.
	 *
	 * @param array $address raw address array.
	 *
	 * @return array
	 */
	private static function normalizeAddressKeys( array $address ) {
		$map = array(
			'zip'      => 'postcode',
			'address1' => 'address_1',
			'address2' => 'address_2',
		);
		foreach ( $map as $from => $to ) {
			if ( isset( $address[ $from ] ) ) {
				$address[ $to ] = $address[ $from ];
			}
		}
		return $address;
	}
}