<?php

namespace RTFL\App\Controllers;

use RTFL\App\Constants;
use RTFL\App\Controllers\Payloads\AbandonedCart;
use RTFL\App\Controllers\Payloads\Orders as OrderPayloads;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Dispatch;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Settings;

defined( 'ABSPATH' ) or exit();


class Orders implements Controller {
	public static function register() {
		add_action( 'woocommerce_payment_complete', [ self::class, 'unsetTemporaryCartData' ] );
		add_action( 'woocommerce_thankyou', [ self::class, 'unsetTemporaryCartData' ] );
		add_action( 'woocommerce_checkout_update_order_meta', [ self::class, 'checkoutUpdateOrderMeta' ] );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', [
			self::class,
			'blockCheckoutUpdateOrderMeta'
		] );

		add_action( 'woocommerce_order_status_changed', [ self::class, 'triggerOrderStatusWebhook' ], 1000, 3 );

		// Expose Retainful event mapping in WooCommerce REST order responses.
		add_filter(
			'woocommerce_rest_prepare_shop_order_object',
			[ self::class, 'addWebhookEventNameToOrderResponse' ],
			10,
			3
		);
	}


	public static function triggerOrderStatusWebhook( $order_id, $old_status, $new_status ) {
		$order_id   = ! empty( $order_id ) ? absint( $order_id ) : '';
		$new_status = is_string( $new_status ) ? $new_status : '';

		if ( ! $order_id || $new_status === '' || ! function_exists( 'as_next_scheduled_action' ) || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$order = \RTFL\App\Helpers\Order::getOrder( $order_id );

		if(!\RTFL\App\Controllers\Payloads\Orders::isRecentOrder($order)){
			return; // it will stop, schedule action listing
		}

		if ( ! AbandonedCart::isValidCartToTrack( $order ) ) {
			Settings::logMessage( "Order #{$order_id} status change webhook not triggered as abandoned cart tracking is disabled or invalid." );

			return;
		}

		// For backwards compatibility we only trigger the first matching Retainful status.
		$matching_statuses = self::getRetainfulStatusesForWooStatus( $new_status );
		// Currently order status is the first status in the array of matching statuses 
		$retainful_status  = ! empty( $matching_statuses ) ? reset( $matching_statuses ) : '';

		if ( ! empty( $retainful_status ) && ! empty( $order_id ) ) {
			$action_args = [
				'args' => [
					'order_id'     => $order_id,
					'order_status' => $retainful_status
				]
			];

			$callback = function ( $args ) {
				Webhook::deliverOrderStatusWebHook( $args['args'] ?? [] );
			};

			Dispatch::dispatchAction( 'retainful_order_status_change', $action_args, $callback, 60, false );
		}
	}

	/**
	 * Map a WooCommerce order status to one or more Retainful internal statuses
	 * based on the configured trigger mappings.
	 *
	 * Example: if both Paid and Fulfilled are configured to use 'processing',
	 * this will return [ 'paid', 'fulfilled' ] for $new_status = 'processing'.
	 *
	 * @param string $new_status WooCommerce order status (e.g. 'completed').
	 *
	 * @return array List of Retainful statuses (placed, paid, fulfilled, refunded, cancelled).
	 */
	private static function getRetainfulStatusesForWooStatus( $new_status ) {
		$statuses = [];

		$order_cancelled_status = apply_filters(
			'retainful_order_cancelled_status',
			explode( ',', Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'order_cancelled_statuses' ) ) ?? [ 'cancelled' ]
		);
		$order_fulfilled_status = apply_filters(
			'retainful_order_fulfilled_status',
			explode( ',', Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'order_fulfilled_statuses' ) ) ?? [ 'fulfilled' ]
		);
		$order_paid_status      = apply_filters(
			'retainful_order_paid_status',
			explode( ',', Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'order_paid_statuses' ) ) ?? [ 'processing' ]
		);
		$order_refunded_status  = apply_filters(
			'retainful_order_refunded_status',
			explode( ',', Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'order_refunded_statuses' ) ) ?? [ 'refunded' ]
		);
		$order_placed_status    = apply_filters(
			'retainful_order_placed_status',
			explode( ',', Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'order_placed_statuses' ) ) ?? [ 'on-hold', 'pending' ]
		);
		if ( in_array( $new_status, $order_cancelled_status, true ) ) {
			$statuses[] = 'cancelled';
		}
		if ( in_array( $new_status, $order_fulfilled_status, true ) ) {
			$statuses[] = 'fulfilled';
		}
		if ( in_array( $new_status, $order_paid_status, true ) ) {
			$statuses[] = 'paid';
		}
		if ( in_array( $new_status, $order_refunded_status, true ) ) {
			$statuses[] = 'refunded';
		}
		if ( in_array( $new_status, $order_placed_status, true ) ) {
			$statuses[] = 'placed';
		}

		// Ensure uniqueness and consistent ordering.
		return array_values( array_unique( $statuses ) );
	}

	/**
	 * Add Retainful event mapping info to WooCommerce REST order responses.
	 *
	 * - order_status: Retainful internal status (placed, paid, fulfilled, refunded, cancelled).
	 * - event_name:   WooCommerce status that triggered / will trigger this event (e.g. 'completed').
	 *
	 * @param \WP_REST_Response $response REST response object.
	 * @param \WC_Order         $object   Order object.
	 * @param \WP_REST_Request  $request  Request object.
	 *
	 * @return \WP_REST_Response
	 */
	public static function addWebhookEventNameToOrderResponse( $response, $object, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $object instanceof \WC_Order ) {
			return $response;
		}

		$data       = $response->get_data();
		$woo_status = $object->get_status(); // e.g. 'completed'.

		$event_names = self::getRetainfulStatusesForWooStatus( $woo_status );
		if ( empty( $event_names ) ) {
			// No matching Retainful event configured for this status.
			return $response;
		}

		// Expose the Retainful event names as an array (e.g. ['paid','fulfilled']).
		$data['event_name'] = $event_names;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Unset the temporary cart token and order data.
	 */
	public static function unsetTemporaryCartData( $order_id ) {
		if ( empty( $order_id ) ) {
			return;
		}
		$cart_token = AbandonedCart::getCartToken();
		if ( ! empty( $cart_token ) ) {
			$session = Settings::getStorage();
			$session->remove( Constants::CART_TOKEN_KEY );
			$session->remove( Constants::CART_TRACKING_STARTED_KEY );
			if ( $user_id = get_current_user_id() ) {
				Platform::removeUserMeta( $user_id, Constants::DB_CART_TOKEN_KEY );
			}
		}
	}

	/**
	 * Update normal checkout order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function checkoutUpdateOrderMeta( $order_id ) {
		if ( $order_id <= 0 ) {
			return;
		}
		try {
			$cart_token = OrderPayloads::retrieveCartToken();
			if ( ! empty( $cart_token ) ) {
				self::updateOrderMeta( $order_id );
			}
		} catch ( \Exception $e ) {
		}
	}


	/**
	 * Update block checkout checkout order.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return void
	 */
	public static function blockCheckoutUpdateOrderMeta( $order ) {
		if ( ! is_object( $order ) || ! $order instanceof \WC_Order ) {
			return;
		}
		$order_id = \RTFL\App\Helpers\Order::getOrderId( $order );
		try {
			$cart_token = OrderPayloads::retrieveCartToken();
			if ( ! empty( $cart_token ) ) {
				self::updateOrderMeta( $order_id );
			}
		} catch ( \Exception $e ) {
		}
	}


	/**
	 * Update the order metadata after purchase.
	 *
	 * @param int $order_id Order id.
	 *
	 * @return void
	 */
	public static function updateOrderMeta( $order_id ) {
		if ( empty( $order_id ) ) {
			return;
		}
		$cart_token = OrderPayloads::retrieveCartToken();
		// If no cart token exists in the session (e.g. express
		// payment, session expiry, quick-checkout plugin), generate
		// one now so the order can still be synced to Retainful.
		if ( empty( $cart_token ) ) {
			$cart_token = OrderPayloads::generateCartToken();
		}
		$cart_created_at            = OrderPayloads::getTrackingStartAt();
		$user_ip                    = Customer::getUserIPDetails();
		$is_buyer_accepts_marketing = ( OrderPayloads::isBuyerAcceptsMarketing() ) ? 1 : 0;
		$session = Settings::getStorage();
		$recovered_at               = $session->get( 'rtfl_recovered_at' );
		$recovered_by               = $session->get( 'rtfl_recovered_by_retainful' );
		$recovered_cart_token       = $session->get( 'rtfl_recovered_cart_token' );
		$user_agent                 = Customer::getUserAgent();
		$user_accept_language       = Customer::getUserAcceptLanguage();
		$order_object               = \RTFL\App\Helpers\Order::getOrder( $order_id );
		if ( is_object( $order_object ) && ! empty( $order_object ) ) {
			$order_object->update_meta_data( Constants::DB_CART_TOKEN_KEY, $cart_token );
			$order_object->update_meta_data( Constants::CART_TRACKING_STARTED_KEY_FOR_DB, $cart_created_at );
			$order_object->update_meta_data( Constants::USER_IP_KEY_FOR_DB, $user_ip );
			$order_object->update_meta_data( Constants::ACCEPTS_MARKETING_KEY_FOR_DB, $is_buyer_accepts_marketing );
			$order_object->update_meta_data( '_retainful_recovered_at', $recovered_at );
			$order_object->update_meta_data( '_retainful_recovered_by', $recovered_by );
			$order_object->update_meta_data( '_retainful_recovered_cart_token', $recovered_cart_token );
			$order_object->update_meta_data( '_retainful_get_http_user_agent', $user_agent );
			$order_object->update_meta_data( '_retainful_get_http_accept_language', $user_accept_language );
			$order_object->update_meta_data( Constants::PENDING_RECOVERY_KEY_FOR_DB, true );
			$order_object->save();
		}

	}


}