<?php

namespace RTFL\App\Controllers\Payloads;

defined( 'ABSPATH' ) or exit;

use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Product as ProductHelper;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Customer;

class ViewedProduct {

	const TRANSIENT_PREFIX = RTFL_PLUGIN_PREFIX . 'viewed_products_';

	/**
	 * Transform the WooCommerce product payload for Retainful webhooks.
	 *
	 * @param array $payload Original payload.
	 * @param string $resource Resource type.
	 * @param int $resource_data Resource identifier.
	 * @param int $webhook_id Webhook identifier.
	 *
	 */
	public static function changePayloadData( $payload, $resource, $resource_data, $webhook_id ) {
		if ( empty( $resource ) || $resource !== 'product' ) {
			return $payload;
		}

		if ( function_exists( 'wc_get_webhook' ) ) {
			$webhook = wc_get_webhook( $webhook_id );
			$topic   = $webhook && method_exists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
			if ( $topic !== 'product.retainful_viewed' ) {
				return $payload;
			}
		}

		// Extract product_id from payload (could be integer or array)
		$product_id = null;
		if ( is_numeric( $payload ) ) {
			$product_id = (int) $payload;
		} elseif ( is_array( $payload ) && isset( $payload['product_id'] ) ) {
			$product_id = (int) $payload['product_id'];
		} elseif ( is_numeric( $resource_data ) ) {
			$product_id = (int) $resource_data;
		}


		if ( empty( $product_id ) ) {
			return $payload;
		}

		// Try to get session_id from different sources
		$session_id = '';

		// First, try to get from transient (stored when deliver() was called)
		$transient_key = RTFL_PLUGIN_PREFIX . 'product_viewed_session_' . $product_id . '_' . $webhook_id;
		$session_id    = Platform::getTransient( $transient_key );

		// Fallback: try to get from payload array
		if ( empty( $session_id ) && is_array( $payload ) && isset( $payload['session_id'] ) ) {
			$session_id = sanitize_text_field( $payload['session_id'] );
		}

		// Fallback: try to get from resource_data array
		if ( empty( $session_id ) && is_array( $resource_data ) && isset( $resource_data['session_id'] ) ) {
			$session_id = sanitize_text_field( $resource_data['session_id'] );
		}

		if ( empty( $session_id ) ) {
			return $payload;
		}

		// Clean up the transient after retrieving session_id
		Platform::deleteTransient( $transient_key );

		$track_data = Platform::getTransient( $session_id );
		if ( empty( $track_data ) ) {
			return $payload;
		}
		Settings::logMessage( $track_data, 'Product Viewed:' );
		$encoded_payload = base64_encode( wp_json_encode( $track_data ) );
		Platform::deleteTransient( $session_id );

		return $encoded_payload;
	}

	public static function getModifiedPayLoadData( $args, $webhook_id ) {
		$payload = '{}';
		if ( function_exists( 'wc_get_webhook' ) ) {
			$webhook = wc_get_webhook( $webhook_id );
			$topic   = $webhook && method_exists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
			if ( $topic !== 'retainful_product.retainful_viewed' ) {
				return $payload;
			}
		}
		//$product_id         = $args['product_id'] ?? '';
		$payload_session_id = $args['session_id'] ?? '';
		/*if ( empty( $product_id ) ) {
			return $payload;
		}*/

		// First, try to get from transient (stored when deliver() was called)
		$transient_key = RTFL_PLUGIN_PREFIX . 'product_viewed_session_' . $webhook_id;
		$session_id    = Platform::getTransient( $transient_key );

		// Fallback: try to get from payload array
		if ( empty( $session_id ) && $payload_session_id ) {
			$session_id = sanitize_text_field( $payload_session_id );
		}

		if ( empty( $session_id ) ) {
			return $payload;
		}
		// Clean up the transient after retrieving session_id
		Platform::deleteTransient( $transient_key );

		$track_data = Platform::getTransient( $session_id );
		if ( empty( $track_data ) ) {
			return $payload;
		}
		Settings::logMessage( $track_data, 'Product Viewed:' );
		$encoded_payload = base64_encode( wp_json_encode( $track_data ) );
		Platform::deleteTransient( $session_id );

		return $encoded_payload;
	}

	public static function getTrackProductCookieID( $email ) {
		$track_id = Platform::getTransient( RTFL_PLUGIN_PREFIX . 'cookie_id_track_product' . base64_encode( $email ) );
		if ( ! empty( $track_id ) && is_string( $track_id ) ) {
			return $track_id;
		}
		$track_id = Platform::generateUuid();
		$expiry   = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
		Platform::setTransient( RTFL_PLUGIN_PREFIX . 'cookie_id_track_product' . base64_encode( $email ), $track_id, time() + $expiry );

		return $track_id;
	}

	public static function setTrackProduct( $track_id, $product_id, $email ) {
		if ( empty( $track_id ) || empty( $product_id ) || empty( $email ) || ! is_email( $email ) ) {
			return [];
		}
		$get_product_data = self::getProductData( $product_id );

		$decode_data = [ 'products' => [] ];

		if ( ! empty( $get_product_data ) ) {
			// Try to get existing products from cookie first
			/*$cookie_data = self::getProductViewedCookie();
			if ( $cookie_data !== false && isset( $cookie_data['data']['products'] ) && is_array( $cookie_data['data']['products'] ) ) {
				$decode_data['products'] = $cookie_data['data']['products'];
			} else {
				// Fallback to transient
				$transient_data = Platform::getTransient( $track_id );
				if ( is_array( $transient_data ) && isset( $transient_data['products'] ) && is_array( $transient_data['products'] ) ) {
					$decode_data['products'] = $transient_data['products'];
				}
			}*/
			$transient_data = Platform::getTransient( $track_id );

			if ( is_array( $transient_data ) && isset( $transient_data['products'] ) && is_array( $transient_data['products'] ) ) {
				$decode_data['products'] = $transient_data['products'];
			}
			$need_to_update = true;
			if ( ! empty( $decode_data['products'] ) ) {
				foreach ( $decode_data['products'] as &$product_data ) {
					if ( is_array( $product_data ) && ! empty( $product_data['productId'] ) && $product_data['productId'] == $product_id ) {
						$product_data['viewed_count'] = (int) $product_data['viewed_count'] + 1;
						$need_to_update               = false;
						break;
					}
				}
			}
			if ( $need_to_update ) {
				$decode_data['products'][] = $get_product_data;
			}
		}

		$payload = self::buildPayloadData( $track_id, $email, $decode_data );
		$expiry  = apply_filters( RTFL_PLUGIN_PREFIX.'viewed_product_store_data_dedup_minutes', (2*24*60) ) * 60; // Default to 48 hours
		Platform::setTransient( $track_id, $payload, $expiry );

		return $payload;
	}


	protected static function persistSessionData( $session_id, array $data ) {
		if ( empty( $session_id ) ) {
			return;
		}

		$expiry = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
		set_transient( self::TRANSIENT_PREFIX . $session_id, $data, $expiry );
	}


	public static function getProductData( $product_id ) {
		$product = ProductHelper::getProduct( $product_id );
		if ( ! $product ) {
			return [];
		}
		$variant_id = ProductHelper::getVariantId( $product );
		//$variation  = ProductHelper::getProduct( $variant_id );

		return [
			"variantId"                => $variant_id,
			/*"variantTitle"             => ProductHelper::getTitle( $variation ),
			"variantUntranslatedTitle" => ProductHelper::getName( $variation ),
			"sku"                      => ProductHelper::getSku( $product ),
			"priceAmount"              => ProductHelper::getPrice( $product ),
			"currencyCode"             => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',*/
			"productId"                => ProductHelper::getId( $product ),
			/*"productVendor"            => '',
			"productTitle"             => ProductHelper::getTitle( $product ),
			"productUrl"               => method_exists( $product, 'get_permalink' ) ? $product->get_permalink() : '',
			"productType"              => method_exists( $product, 'get_type' ) ? $product->get_type() : '',*/
			'viewed_count'             => 1,
			//'imageUrl'                 => ProductHelper::getProductImageSrc( $product ),
			"viewedAt"                 => current_time( 'Y-m-d H:i:s' ),
		];
	}

	/**
	 * Get the product viewed cookie data.
	 * Cookie structure: {hash: "xxx", data: {products: [...]}}
	 *
	 * @return array|false Cookie data or false if not found/invalid.
	 */
	protected static function getProductViewedCookie() {
		$cookie_name = 'retainful_product_viewed';
		
		if ( ! isset( $_COOKIE[ $cookie_name ] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cookie_value = wp_unslash($_COOKIE[ $cookie_name ]);
		
		// Decode base64 encoded cookie value
		$decoded = base64_decode( $cookie_value, true );
		if ( $decoded === false ) {
			return false;
		}

		$cookie_data = json_decode( $decoded, true );
		if ( ! is_array( $cookie_data ) || ! isset( $cookie_data['hash'] ) || ! isset( $cookie_data['data'] ) ) {
			return false;
		}

		return $cookie_data;
	}

	/**
	 * Set the product viewed cookie with hash and products data.
	 * Cookie structure: {hash: "xxx", data: {products: [...]}}
	 *
	 * @param string $hash Event hash.
	 * @param array  $products_data Products data array.
	 *
	 * @return void
	 */
	protected static function setProductViewedCookie( $hash, $products_data ) {
		if ( empty( $hash ) || ! is_string( $hash ) ) {
			return;
		}

		$cookie_name = 'retainful_product_viewed';
		$cookie_data = [
			'hash' => $hash,
			'data' => [
				'products' => $products_data,
			],
		];

		// Encode cookie data as base64 JSON
		$cookie_value = base64_encode( wp_json_encode( $cookie_data ) );
		
		// Set cookie for 1 day (24 hours)
		$expiry = strtotime( '+1 day' );
		
		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( $cookie_name, $cookie_value, $expiry );
		}
	}

	/**
	 * Get or generate event hash from cookie.
	 * Returns existing hash if cookie is valid (within 1 day), otherwise generates new one.
	 *
	 * @param array $products_data Products data to store in cookie.
	 *
	 * @return string Event hash.
	 */
	protected static function getOrGenerateEventHash( $products_data ) {
		$cookie_data = self::getProductViewedCookie();
		
		// If cookie exists and has valid hash, reuse it
		if ( $cookie_data !== false && ! empty( $cookie_data['hash'] ) && is_string( $cookie_data['hash'] ) ) {
			$hash = $cookie_data['hash'];
			// Update cookie with latest products data
			self::setProductViewedCookie( $hash, $products_data );
			return $hash;
		}

		// Generate new hash if cookie doesn't exist or is invalid
		$hash = Platform::generateUuid();
		self::setProductViewedCookie( $hash, $products_data );
		
		return $hash;
	}

	public static function buildPayloadData( $session_id, $email, $data ) {
		if ( empty( $email ) || ! is_email( $email ) || empty( $session_id ) || ! is_string( $session_id ) ) {
			return [];
		}
		
		// Ensure products array exists
		$products_data = isset( $data['products'] ) && is_array( $data['products'] ) ? $data['products'] : [];
		$transient_data = Platform::getTransient( $session_id );
		// Get or generate event hash from cookie (reuses same hash for 1 day)
		//$event_hash = self::getOrGenerateEventHash( $products_data );
		$event_hash = isset( $transient_data['eventHash'] ) && ! empty( $transient_data['eventHash'] ) ?  $transient_data['eventHash']  : Platform::generateUuid();
		$order_count = 0;
		$user        = function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : '';
		$user_ip     = Customer::getClientIP();

		return [
			'eventHash'   => $event_hash,
			'sessionUUID' => $session_id,
			'ip'          => $user_ip,
			'customer'    => [
				'id'          => $user && ! empty( $user->ID ) ? $user->ID : 0,
				'email'       => $email,
				'firstName'   => $user && ! empty( $user->first_name ) ? $user->first_name : '',
				'lastName'    => $user && ! empty( $user->last_name ) ? $user->last_name : '',
				"phone"       => $user && ! empty( $user->phone ) ? $user->phone : '',
				"ordersCount" => $user && function_exists( 'wc_get_customer_order_count' ) ? wc_get_customer_order_count( $user->ID ) : 0,
			],
			'products'    => $products_data,
			// 'shopId'      => ''
		];
	}


}