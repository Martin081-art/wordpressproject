<?php

namespace RTFL\App\Controllers\Payloads;

use RTFL\App\Constants;
use RTFL\App\Controllers\Payloads\Traits\SyncData;
use RTFL\App\Controllers\Webhook;
use RTFL\App\Helpers\Cart;
use RTFL\App\Helpers\Common;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Order;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;

defined( 'ABSPATH' ) or exit();

class Orders {

	use SyncData;

	public static function getModifiedPayLoadData( $args, $webhook_id ) {
		$order_id = $args['order_id'] ?? 0;
		if ( empty( $order_id ) || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			Settings::logMessage( 'Invalid data for order payload transformation', 'order_sync_error' );

			return [];
		}

		$webhook        = wc_get_webhook( $webhook_id );
		$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
		if ( $webhook_status !== 'active' ) {
			Settings::logMessage( 'Order Sync: Webhook is not active.', 'order_sync_error' );

			return [];
		}

		$topic = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
		$order = Order::getOrder( $order_id );
		if ( empty( $order ) ) {
			Settings::logMessage( 'Order Sync: Order not found for ID ' . $order_id, 'order_sync_error' );

			return [];
		}

		if ( Order::getStatus( $order ) == 'checkout-draft' ) {
			Settings::logMessage( 'Order Sync: Order status is checkout-draft for ID ' . $order_id, 'order_sync_error' );

			return [];
		}
		//$cart_token = Order::getOrderDate( $order, Constants::DB_CART_TOKEN_KEY );
		$cart_token = Order::getOrderMeta( Constants::DB_CART_TOKEN_KEY, $order );
		if ( empty( $cart_token ) ) {
			// Only auto-generate for recent orders — orders created
			// within the last N hours. This prevents legacy orders
			// (bulk status updates) and old subscription renewals
			// from being treated as new orders and triggering email
			// flows (thank-you series, review requests, etc.).
			if ( self::isRecentOrder( $order ) ) {
				$force_generate_cart_token = apply_filters( 'rtfl_force_generate_cart_token', true, $args, $order_id, $webhook_id );
				if ( $force_generate_cart_token ) {
					$cart_token = AbandonedCart::generateCartToken();
					Order::setOrderMeta( $order_id, Constants::DB_CART_TOKEN_KEY, $cart_token );
					if ( is_object( $order ) && method_exists( $order, 'read_meta_data' ) ) {
						$order->read_meta_data( true );
					}
				}
			}
		}

		if ( empty( $cart_token ) ) {
			Settings::logMessage( 'Order Sync: Empty cart token for order ID ' . $order_id, 'order_sync_error' );

			//bail on empty cart token
			return [];
		}

		return self::buildOrderData( $order, $topic );

	}

	/**
	 * Transform the WooCommerce product payload for Retainful webhooks.
	 *
	 * @param array $payload Original payload.
	 * @param string $resource Resource type.
	 * @param int $resource_id Resource identifier.
	 * @param int $webhook_id Webhook identifier.
	 *
	 * @return array
	 */
	/*public static function changePayloadData( $payload, $resource, $resource_id, $webhook_id ) {

		if ( empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || $resource !== 'order' ) {
			return $payload;
		}

		try {
			if ( ! function_exists( 'wc_get_webhook' ) || ! function_exists( 'wc_get_order' ) || $resource !== 'order' || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) ) {
				return $payload;
			}

			$order = wc_get_order( $resource_id );
			if ( ! $order ) {
				return $payload;
			}

			$webhook        = wc_get_webhook( $webhook_id );
			$webhook_status = $webhook && util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
			$webhook_topic  = $webhook && util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
			if ( $webhook_status !== 'active' ) {
				return $payload;
			}
			$order_id = sanitize_text_field( $payload['id'] ?? $resource_id );
			$order    = Order::getOrder( $order_id );
			if ( Order::getStatus( $order ) == 'checkout-draft' ) {
				return $payload;
			}
			$cart_token = Order::getOrderDate( $order, Constants::DB_CART_TOKEN_KEY );
			if ( empty( $cart_token ) ) {
				//Usually we should not force generate the cart token as this would sync all the old orders otherwise, if their status changes.
				$force_generate_cart_token = apply_filters( 'rtfl_force_generate_cart_token', false, $payload, $order_id, $webhook_id );
				if ( $force_generate_cart_token === true ) {
					//Let's generate a token and set to the order meta
					$cart_token = AbandonedCart::generateCartToken();
					Order::setOrderMeta( $order_id, Constants::DB_CART_TOKEN_KEY, $cart_token );
				}
			}

			if ( empty( $cart_token ) ) {
				//bail on empty cart token
				return $payload;
			}

			return self::buildOrderData( $order, $webhook_topic );

		} catch ( \Exception $e ) {

		}

		return $payload;
	}*/

	public static function buildOrderData( $order, $event_type = '' ) {
		// Can track order.
		$user_ip = Order::getOrderMeta( Constants::USER_IP_KEY_FOR_DB, $order );
		if ( ! $order instanceof \WC_Order || ! self::isValidCartToTrack( $order ) ) {
			Settings::logMessage( 'Invalid order or user IP for order ID ' . Order::getOrderId( $order ), 'order_sync_error' );

			return [];
		}
		$order_id                   = Order::getOrderId( $order );

		/*
		 * Cart hash validation removed. Previously orders without a stored
		 * _retainful_cart_hash were skipped or had a hash generated from
		 * their line items. Cart hash is no longer required for order sync.
		 *
		 * $cart_hash = Order::getOrderMeta( Constants::CART_HASH_KEY_FOR_DB, $order );
		 * if ( empty( $cart_hash ) ) {
		 *     if ( self::isRecentOrder( $order ) ) {
		 *         $force_generate = apply_filters( 'rtfl_force_generate_cart_hash', true, $order, $event_type );
		 *         if ( $force_generate ) {
		 *             $cart_hash = self::generateCartHashFromOrder( $order );
		 *             if ( ! empty( $cart_hash ) ) {
		 *                 Order::setOrderMeta( $order_id, Constants::CART_HASH_KEY_FOR_DB, $cart_hash );
		 *                 if ( is_object( $order ) && method_exists( $order, 'read_meta_data' ) ) {
		 *                     $order->read_meta_data( true );
		 *                 }
		 *             }
		 *         }
		 *     }
		 *     if ( empty( $cart_hash ) ) {
		 *         Settings::logMessage( 'Empty cart hash for order ID ' . Order::getOrderId( $order ), 'order_sync_info' );
		 *         return [];
		 *     }
		 * }
		 */

		// is valid cart token
		$cart_token = self::getOrderCartToken( $order );
		if ( empty( $cart_token ) ) {
			Settings::logMessage( 'Empty cart token for order ID ' . Order::getOrderId( $order ), 'order_sync_error' );

			return [];
		}

		$customer_details           = Customer::getOrderCustomer( $order );
		$default_currency_code      = Platform::getDefaultCurrency();
		$current_currency_code      = Order::getOrderData( 'currency', $order );
		$cart_created_at            = Order::getOrderMeta( Constants::CART_TRACKING_STARTED_KEY_FOR_DB, $order );
		$cart_total                 = Platform::formatDecimalPrice( Order::getOrderTotal( $order ) );
		$order_status               = Order::getStatus( $order );
		$order_status               = Order::getRetainFulOrderStatus( $order_status );
		$excluding_tax              = Platform::isPriceExcludingTax();
		$is_buyer_accepts_marketing = Order::getOrderMeta( Constants::ACCEPTS_MARKETING_KEY_FOR_DB, $order );
		$order_items                = $order->get_items();
		$order_data                 = [
			'type'                      => Webhook::getWebhookEventTopics($event_type) ??  'checkout.started',
			'treat_on_hold_as_complete' => Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'consider_on_hold_as_abandoned_status' ) == 0,
			'order_number'              => $order_id,
			'order_date'                => Platform::formatToIso8601( Order::getOrderDate( $order ) ),
//			'woo_r_order_number'        => Order::getOrderNumber( $order ),
//			'cart_hash'                 => $cart_hash,
			'ip'                        => $user_ip,
			'id'                        => Order::getOrderNumber( $order ),
			'email'                     => ( isset( $customer_details['email'] ) ) ? $customer_details['email'] : null,
//			'token'                     => $cart_token,
			'checkout_token'            => $cart_token,
			'currency'                  => $default_currency_code,
			'customer'                  => $customer_details,
			'tax_lines'                 => [],
			'total_tax'                 => Platform::formatDecimalPrice( Order::getOrderData( 'total_tax', $order, 0 ) ),
			'cart_token'                => $cart_token,
			'created_at'                => Platform::formatToIso8601( $cart_created_at ),
			'line_items'                => self::getLineItemsDetails( $order_items ),
			'updated_at'                => Platform::formatToIso8601(),
			'source_name'               => 'web',
			'total_price'               => $cart_total,
			'completed_at'              => self::getCompletedAt( $order ),
			'total_weight'              => 0,
			'discount_codes'            => Cart::getAppliedDiscounts( $order ),
			'order_status'              => apply_filters( 'rtfl_abandoned_cart_order_status', $order_status, $order ),
			'shipping_lines'            => [],
			'subtotal_price'            => Platform::formatDecimalPrice( Order::getOrderSubTotal( $order ) ),
			'total_price_set'           => self::getCurrencyDetails( $cart_total, $current_currency_code, $default_currency_code ),
			'taxes_included'            => ( ! Platform::isPriceExcludingTax() ),
			'customer_locale'           => Order::getOrderLanguage( $order ),
			'total_discounts'           => Platform::formatDecimalPrice( Order::getOrderDiscount( $order, $excluding_tax ) ),
			'shipping_address'          => Customer::getOrderShippingAddress( $order ),
			'billing_address'           => Customer::getOrderBillingAddress( $order ),
			'presentment_currency'      => $current_currency_code,
			'abandoned_checkout_url'    => self::getRecoveryLink( $cart_token ),
			'total_line_items_price'    => Platform::formatDecimalPrice( Order::getOrderItemsTotal( $order ) ),
			'buyer_accepts_marketing'   => ( $is_buyer_accepts_marketing == 1 ),
			'cancelled_at'              => Platform::formatToIso8601( Order::getOrderMeta( Constants::ORDER_CANCELLED_DATE_KEY_FOR_DB, $order ) ),
			'woocommerce_totals'        => self::getOrderTotals( $order, $excluding_tax ),
//			'recovered_by_retainful'    => (bool) Order::getOrderMeta( '_retainful_recovered_by', $order ),
//			'recovered_cart_token'      => Order::getOrderMeta( '_retainful_recovered_cart_token', $order ),
//			'recovered_at'              => ( ! empty( $recovered_at ) ) ? Platform::formatToIso8601( $recovered_at ) : null,
			'client_details'            => Customer::getClientDetails( $order ),
			'payment_method'            => [
				'value' => Order::getPaymentMethod( $order ),
				'name'  => Order::getPaymentMethodTitle( $order ),
			]
		];
		Settings::logMessage( $order_data, 'Order:' . $event_type );

		return $order_data;
	}

	/**
	 * Generate a deterministic cart hash from an order's line items.
	 *
	 * Fallback for orders that were not placed through Retainful's
	 * tracked checkout flow (admin orders, REST API orders,
	 * subscription renewals, express payments, etc.) and therefore
	 * have no _retainful_cart_hash meta. Uses only stable fields
	 * (product ID, variation ID, quantity) plus the order total so
	 * the hash does not change across the order's lifecycle.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return string MD5 hash or empty string if order has no items.
	 */
	/**
	 * Check if an order was created recently enough to be treated
	 * as a new order for auto-generation purposes.
	 *
	 * This prevents legacy orders (bulk status updates, old imports)
	 * and routine subscription renewals from being assigned fresh
	 * cart tokens and triggering email flows (thank-you series,
	 * review requests) that only make sense for genuinely new orders.
	 *
	 * Default window: 48 hours. Filterable via
	 * rtfl_recent_order_threshold_hours.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return bool True if the order was created within the threshold.
	 */
	public static function isRecentOrder( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		// Skip WooCommerce Subscription renewal orders by default.
		// Renewals are created at renewal time (always "fresh"), but
		// they should not trigger new-customer email flows (thank-you
		// series, welcome emails, review requests) on every billing
		// cycle. Stores can opt in via the filter if they DO want
		// renewal orders synced to Retainful.
		if ( self::isSubscriptionRenewalOrder( $order ) ) {
			$track_renewals = apply_filters( 'rtfl_track_subscription_renewals', false, $order );
			if ( ! $track_renewals ) {
				return false;
			}
		}

		$threshold_hours = (int) apply_filters( 'rtfl_recent_order_threshold_hours', 48 );

		$date_created = $order->get_date_created();
		if ( empty( $date_created ) ) {
			return false;
		}

		$order_timestamp   = $date_created->getTimestamp();
		$cutoff_timestamp  = time() - ( $threshold_hours * HOUR_IN_SECONDS );

		return $order_timestamp >= $cutoff_timestamp;
	}

	/**
	 * Detect whether an order is a WooCommerce Subscriptions
	 * renewal order. Uses multiple detection methods so it works
	 * regardless of which WCS version is installed:
	 *
	 *   1. WCS helper function (wcs_order_contains_renewal)
	 *   2. Order meta (_subscription_renewal)
	 *   3. Order type (shop_order_refund is not a renewal but
	 *      shop_subscription is handled by WCS itself)
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return bool
	 */
	private static function isSubscriptionRenewalOrder( \WC_Order $order ) {
		// Method 1: WCS helper (most reliable, available in WCS 2.0+).
		if ( function_exists( 'wcs_order_contains_renewal' ) ) {
			return wcs_order_contains_renewal( $order );
		}

		// Method 2: Order meta set by WCS during renewal creation.
		$renewal_meta = $order->get_meta( '_subscription_renewal', true );
		if ( ! empty( $renewal_meta ) ) {
			return true;
		}

		// Method 3: Check for the relationship meta used in newer WCS.
		$related_subscriptions = $order->get_meta( '_subscription_switch', true );
		if ( ! empty( $related_subscriptions ) ) {
			return true;
		}

		return false;
	}

	/*
	 * Cart hash generation from order removed.
	 * These methods built a deterministic MD5 hash from order line items as a
	 * fallback for orders lacking _retainful_cart_hash meta (admin orders,
	 * REST API orders, subscription renewals). No longer needed.
	 *
	public static function generateCartHashFromOrderStatic( \WC_Order $order ) {
		return self::generateCartHashFromOrder( $order );
	}

	private static function generateCartHashFromOrder( \WC_Order $order ) {
		$items = [];
		foreach ( $order->get_items() as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			$items[] = [
				$item->get_product_id(),
				$item->get_variation_id(),
				$item->get_quantity(),
			];
		}

		if ( empty( $items ) ) {
			return '';
		}

		return md5( wp_json_encode( $items ) . Order::getOrderTotal( $order ) );
	}
	*/

	/**
	 * Get order cart token.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return string
	 */
	public static function getOrderCartToken( $order ) {
		return apply_filters( 'rtfl_get_order_cart_token', Order::getOrderMeta( Constants::DB_CART_TOKEN_KEY, $order ), $order );
	}


	/**
	 * @param \WC_Order $order Order object.
	 *
	 * @return void|null
	 */
	public static function getCompletedAt( $order ) {

		if ( ! $order instanceof \WC_Order ) {
			return null;
		}
		$order_placed_at = Order::getOrderMeta( Constants::ORDER_PLACED_DATE_KEY_FOR_DB, $order );
		if ( empty( $order_placed_at ) ) {
			$order_placed_at = Order::getOrderPaidDate( $order );
			$order_placed_at = Platform::formatToIso8601( $order_placed_at );
			$order_id = Order::getOrderId( $order );
			self::setOrderMetaWithoutSave( $order_id, Constants::ORDER_PLACED_DATE_KEY_FOR_DB, $order_placed_at );
			$is_order_pending_recovery = (bool) Order::getOrderMeta( Constants::ORDER_RECOVERED_KEY_FOR_DB, $order );
			if ( $is_order_pending_recovery ) {
				$is_order_recovered = (bool) Order::getOrderMeta( Constants::ORDER_RECOVERED_KEY_FOR_DB, $order );
				if ( ! $is_order_recovered && Order::getOrderMeta( '_retainful_recovered_by', $order ) == 1 ) {
					self::setOrderMetaWithoutSave( $order_id, Constants::ORDER_RECOVERED_KEY_FOR_DB, true );
					$order->add_order_note( __( 'Order recovered by Retainful.', 'retainful' ) );
					$order->save();
					do_action( 'rtfl_abandoned_order_recovered', $order );
				}
			}
		}
		$completed_at = ( ! empty( $order_placed_at ) ) ? Platform::formatToIso8601( strtotime( $order_placed_at ) ) : null;

		return apply_filters( 'rtfl_order_completed_at', $completed_at, $order );
	}

	/**
	 * Set order meta directly without triggering full order save.
	 *
	 * @param int $order_id Order ID.
	 * @param string $key Meta key.
	 * @param mixed $value Meta value.
	 */
	private static function setOrderMetaWithoutSave( $order_id, $key, $value ) {
		global $wpdb;

		$hpos_enabled = Common::isHPOSEnabld();
		if ( $hpos_enabled ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->replace(
				$wpdb->prefix . 'wc_orders_meta',
				[
					'order_id' => $order_id,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Querying meta_key is required for this lookup.
					'meta_key' => $key,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- meta_value lookup is required for this exact query.
					'meta_value' => is_array( $value ) || is_object( $value ) ? maybe_serialize( $value ) : $value,
				]
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->replace(
				$wpdb->postmeta,
				[
					'post_id' => $order_id,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Querying meta_key is required for this lookup.
					'meta_key' => $key,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- meta_value lookup is required for this exact query.
					'meta_value' => is_array( $value ) || is_object( $value ) ? maybe_serialize( $value ) : $value,
				]
			);
		}
	}
	/**
	 * Get order totals.
	 *
	 * @param \WC_Order $order Order object.
	 * @param bool $excluding_tax Is excluding tax.
	 *
	 * @return array
	 */
	public static function getOrderTotals( $order, $excluding_tax ) {
		return [
			'total_price'     => Platform::formatDecimalPrice( Order::getOrderTotal( $order ) ),
			'subtotal_price'  => Platform::formatDecimalPrice( Order::getOrderItemsTotal( $order ) ),
			'total_tax'       => Platform::formatDecimalPrice( Order::getOrderData( 'total_tax', $order, 0 ) ),
			'total_discounts' => Platform::formatDecimalPrice( Order::getOrderDiscount( $order, $excluding_tax ) ),
			'total_shipping'  => Platform::formatDecimalPrice( Order::getOrderShippingTotal( $order ) ),
			'fee_items'       => self::getOrderFeeDetails( $order, $excluding_tax ),
		];
	}

	/**
	 * Get order fee details.
	 *
	 * @param \WC_Order $order Order object.
	 * @param bool $excluding_tax Is excluding tax.
	 *
	 * @return array
	 */
	public static function getOrderFeeDetails( $order, $excluding_tax ) {
		$fees = Order::getOrderFees( $order );
		if ( empty( $fees ) ) {
			return [];
		}

		$fee_items = [];
		foreach ( $fees as $id => $fee ) {
			$fee_items[] = array(
				'title'  => html_entity_decode( $fee['name'] ? $fee['name'] : __( 'Fee', 'retainful' ) ),
				'key'    => $id,
				'amount' => Platform::formatDecimalPrice( ( $excluding_tax ) ? $fee['line_total'] : $fee['line_total'] + $fee['line_tax'] )
			);
		}

		return $fee_items;
	}

	public static function changeWebhookHeader( $http_args, $order_id, $webhook_id, $resource ) {
		if ( ! Settings::hasWebhookId( $webhook_id ) || !in_array($resource, ['order','retainful_order']) || empty( $order_id ) ) {
			return $http_args;
		}
		try {
			if ( is_array( $http_args ) && ! empty( $http_args ) ) {
				//$order         = Order::getOrder( $order_id );
				//$client_ip     = Order::getOrderMeta( Constants::USER_IP_KEY_FOR_DB, $order );
				//$token         = Order::getOrderMeta( Constants::DB_CART_TOKEN_KEY, $order );
				$extra_headers = [
					//"X-Client-Referrer-IP" => ( ! empty( $client_ip ) ) ? $client_ip : null,
					"X-Retainful-Version"  => RTFL_VERSION,
					//"X-Cart-Token"         => $token,
					//"Cart-Token"           => $token,
					"Content-Type"         => 'application/json',
					"organization_uid"     => Settings::getStoreInfo( 'organization_uid' ) ?? ''
				];
				foreach ( $extra_headers as $key => $value ) {
					$http_args['headers'][ $key ] = $value;
				}

				return $http_args;

			}
		} catch ( \Exception $e ) {

		}

		return $http_args;
	}


}