<?php

namespace RTFL\App\Controllers\Payloads;

use RTFL\App\Constants;
use RTFL\App\Controllers\Payloads\Traits\SyncData;
use RTFL\App\Helpers\Cart;
use RTFL\App\Helpers\Cart as CartHelper;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;

defined( 'ABSPATH' ) or exit;

class AbandonedCart {

	use SyncData;

	public static function getModifiedPayLoadData( $args, $webhook_id ) {
		$payload = '';
		if ( ! function_exists( 'wc_get_webhook' ) || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) ) {
			Settings::logMessage( 'Invalid data for abandoned cart payload transformation', 'abandoned_cart_syn_error' );

			return $payload;
		}

		$webhook = wc_get_webhook( $webhook_id );
		if ( empty( $webhook ) || is_wp_error( $webhook ) ) {
			Settings::logMessage( 'Abandoned Cart Sync: Webhook not found.', 'abandoned_cart_syn_error' );

			return $payload;
		}

		if ( Util::isMethodExists( $webhook, 'get_status' ) && $webhook->get_status() !== 'active' ) {
			Settings::logMessage( 'Abandoned Cart Sync: Webhook is not active.', 'abandoned_cart_syn_error' );

			return $payload;
		}

		$track_id = sanitize_text_field( $args['track_id'] ?? '' );
		$email    = sanitize_email( $args['email'] ?? '' );
		$token    = sanitize_text_field( $args['token'] ?? '' );
		if ( empty( $track_id ) ) {
			Settings::logMessage( 'Abandoned Cart Sync: Track ID is missing.', 'abandoned_cart_syn_error' );

			return $payload;
		}

		if ( ! empty( $email ) && ! empty( $token ) ) {
			$user = Platform::getUserByEmail( $email );
			if ( ! empty( $user ) ) {
				$user_id         = $user->ID;
				$user_cart_token = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, Constants::DB_CART_TOKEN_KEY ) : '';
				if ( ! empty( $user_cart_token ) && $user_cart_token !== $token ) {
					Settings::logMessage( 'Abandoned Cart Sync: Cart token mismatch for user ' . $email, 'abandoned_cart_syn_error' );

					return $payload;
				}
			}
		}

		$track_data = Platform::getTransient( $track_id );
		if ( empty( $track_data ) ) {
			Settings::logMessage( 'Abandoned Cart Sync: No track data found for Track ID ' . $track_id, 'abandoned_cart_syn_error' );

			return $payload;
		}
		Settings::logMessage( $track_data, 'Checkout:' );
		$encoded_payload = base64_encode( wp_json_encode( $track_data ) );
		Platform::deleteTransient( $track_id );
		if ( ! empty( $email ) ) {
			Platform::deleteTransient( 'rtfl_cookie_id_track_abandoned_cart_' . base64_encode( $email ) );
		}

		return $encoded_payload;
	}

	/*public static function changePayloadData( $payload, $resource, $resource_data, $webhook_id ) {

		if ( ! function_exists( 'wc_get_webhook' ) || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || $resource !== 'checkout' ) {
			return $payload;
		}

		try {
			$webhook = wc_get_webhook( $webhook_id );
			if ( empty( $webhook ) || is_wp_error( $webhook ) ) {
				return $payload;
			}

			if ( Util::isMethodExists( $webhook, 'get_status' ) && $webhook->get_status() !== 'active' ) {
				return $payload;
			}

			$track_id = sanitize_text_field( $payload['track_id'] ?? $resource_data['track_id'] ?? '' );
			$email    = sanitize_email( $payload['email'] ?? $resource_data['email'] ?? '' );
			$token    = sanitize_text_field( $payload['token'] ?? $resource_data['token'] ?? '' );

			if ( empty( $track_id ) ) {
				return $payload;
			}

			if ( ! empty( $email ) && ! empty( $token ) ) {
				$user = Platform::getUserByEmail( $email );
				if ( ! empty( $user ) ) {
					$user_id         = $user->ID;
					$user_cart_token = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, Constants::DB_CART_TOKEN_KEY ) : '';
					if ( ! empty( $user_cart_token ) && $user_cart_token !== $token ) {
						return $payload;
					}
				}
			}

			$track_data = Platform::getTransient( $track_id );
			if ( empty( $track_data ) ) {
				return $payload;
			}
			Settings::logMessage( $track_data, 'Checkout:' );
			$encoded_payload = base64_encode( wp_json_encode( $track_data ) );
			Platform::deleteTransient( $track_id );
			if ( ! empty( $email ) ) {
				Platform::deleteTransient( 'rtfl_cookie_id_track_abandoned_cart_' . base64_encode( $email ) );
			}

			return $encoded_payload;
		} catch ( \Exception $e ) {
			Settings::logMessage( $e->getMessage(), 'category_payload_transformation' );
		}

		return $payload;

	}*/


	public static function changeWebhookHeader( $http_args, $arg, $webhook_id, $resource ) {
		if ( ! Settings::hasWebhookId( $webhook_id ) || $resource !== 'checkout' || empty( $arg ) || ! is_array( $arg ) ) {
			return $http_args;
		}
		try {
			if ( is_array( $http_args ) && ! empty( $http_args ) ) {
				$header_id = ! empty( $arg['header_id'] ) ? sanitize_text_field( $arg['header_id'] ) : '';
				$email     = ! empty( $arg['email'] ) ? sanitize_text_field( $arg['email'] ) : '';

				if ( ! empty( $header_id ) ) {
					$extra_headers = Platform::getTransient( $header_id );
					if ( ! empty( $extra_headers ) ) {
						foreach ( $extra_headers as $key => $value ) {
							$http_args['headers'][ $key ] = $value;
						}
					}
				}
				Platform::deleteTransient( $header_id );
				if ( ! empty( $email ) ) {
					Platform::deleteTransient( 'rtfl_cookie_id_for_abandoned_cart_header_' . base64_encode( $email ) );
				}

				return $http_args;
			}
		} catch ( \Exception $e ) {

		}

		return $http_args;
	}


	public static function getAbandonedCartCookieId( $email ) {
		$track_id = Platform::getTransient( 'rtfl_cookie_id_track_abandoned_cart_' . base64_encode( $email ) );
		if ( ! empty( $track_id ) && is_string( $track_id ) ) {
			return $track_id;
		}
		$track_id = Platform::generateUuid();
		$expiry   = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
		Platform::setTransient( 'rtfl_cookie_id_track_abandoned_cart_' . base64_encode( $email ), $track_id, time() + $expiry );

		return $track_id;
	}


	public static function getSyncHeaderId( $email ) {
		$header_id = Platform::getTransient( 'rtfl_cookie_id_for_abandoned_cart_header_' . base64_encode( $email ) );
		if ( ! empty( $header_id ) && is_string( $header_id ) ) {
			return $header_id;
		}
		$header_id = Platform::generateUuid();
		$expiry   = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
		Platform::setTransient( 'rtfl_cookie_id_for_abandoned_cart_header_' . base64_encode( $email ), $header_id, time() + $expiry );

		return $header_id;
	}

	public static function setAbandonedCartData( $track_id, $email, $cart_token ) {
		if ( empty( $track_id ) || empty( $email ) || ! is_email( $email ) || empty( $cart_token ) ) {
			return false;
		}

		$cart_data = self::buildPayloadData( $cart_token );

		if ( ! self::isValidCartToTrack() ) {
			Settings::logMessage( 'Abandoned Cart Sync: Zero value cart for ' . $email . ' not tracked as per settings.', 'abandoned_cart_syn_info' );

			return false;
		}

		$expiry = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;

		return Platform::setTransient( $track_id, $cart_data, $expiry );
	}


	public static function setHeaderData( $track_id ) {
		if ( empty( $track_id ) ) {
			return false;
		}
		$header_data = self::buildHeaderData();
		$expiry      = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;

		return Platform::setTransient( $track_id, $header_data, $expiry );
	}

	public static function buildPayloadData( $cart_token ) {

		$cart_token            = $cart_token ?? self::getCartToken();
		$customer_details      = Customer::getCustomerDetails();
		$created_at            = self::getTrackingStartAt();
		$cart_total            = Platform::formatDecimalPrice( CartHelper::getCartTotal( 'edit' ) );
		$current_currency_code = Platform::getCurrentCurrencyCode();
		$default_currency_code = Platform::getDefaultCurrency();
		$storage               = Settings::getStorage();
		$recovered_at          = $storage->get( 'rtfl_recovered_at' );
		$cart_data             = CartHelper::getCart();
		$cart                  = [
			'type'                        => 'checkout.created',
			'treat_on_hold_as_complete'   => Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'consider_on_hold_as_abandoned_status' ) == 0,
//			'cart_hash'                   => self::generateCartHash(),
			'ip'                          => Customer::getUserIPDetails(),
			'id'                          => $cart_token,
			'checkout_token'              => $cart_token,
			'email'                       => ( isset( $customer_details['email'] ) ) ? $customer_details['email'] : null,
			'currency'                    => $default_currency_code,
			'presentment_currency'        => $current_currency_code,
			'customer'                    => $customer_details,
			'tax_lines'                   => CartHelper::getCartTaxDetails(),
			'total_tax'                   => CartHelper::getCartTotalTax(),
			'created_at'                  => Platform::formatToIso8601( $created_at ),
			'line_items'                  => self::getLineItemsDetails( $cart_data ),
			'updated_at'                  => Platform::formatToIso8601( '' ),
			'total_price'                 => $cart_total,
			'completed_at'                => null,
			'discount_codes'              => Cart::getAppliedDiscounts(),
			'shipping_lines'              => [],
			'subtotal_price'              => Platform::formatDecimalPrice( CartHelper::getCartSubTotal() ),
			'total_price_set'             => self::getCurrencyDetails( $cart_total, $current_currency_code, $default_currency_code ),
			'taxes_included'              => ( ! Platform::isPriceExcludingTax() ),
			'customer_locale'             => Platform::getCurrentLanguage(),
			'order_status'                => null,
			'total_discounts'             => Platform::formatDecimalPrice( CartHelper::getCartTotalDiscount() ),
			'shipping_address'            => Customer::getCartShippingAddress(),
			'billing_address'             => Customer::getCartBillingAddress(),
			'abandoned_checkout_url'      => self::getRecoveryLink( $cart_token ),
			'total_line_items_price'      => $cart_total,
			'buyer_accepts_marketing'     => self::isBuyerAcceptsMarketing(),
			'buyer_accepts_sms_marketing' => self::isSmsConsent(),
			'client_session'              => self::getClientSession(),
			'woocommerce_totals'          => Cart::getCartTotals(),
//			'recovered_at'                => ( ! empty( $recovered_at ) ) ? Platform::formatToIso8601( $recovered_at ) : null,
//			'recovered_by_retainful'      => (bool) $storage->get( 'rtfl_recovered_by_retainful' ),
//			'recovered_cart_token'        => $storage->get( 'rtfl_recovered_cart_token' ),
			'client_details'              => Customer::getClientDetails()
		];

		return apply_filters( 'rtfl_get_user_cart', $cart );
	}


	/**
	 * Build header data for webhook request.
	 *
	 * @param $cart_token
	 *
	 * @return array
	 */
	public static function buildHeaderData() {

		return [
			//"X-Client-Referrer-IP" => Customer::getClientIP(),
			"X-Retainful-Version"  => RTFL_VERSION,
			//"X-Cart-Token"         => $cart_token,
			//"Cart-Token"           => $cart_token,
			"Content-Type"         => 'application/json',
			"organization_uid"     => Settings::getStoreInfo( 'organization_uid' ) ?? ''
		];
	}


}