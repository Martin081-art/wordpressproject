<?php

namespace RTFL\App\Controllers\Store;

use RTFL\App\Helpers\Auth;
use RTFL\App\Helpers\Common;
use RTFL\App\Helpers\Input;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Cart;
use RTFL\App\Helpers\Guard;
use RTFL\App\Helpers\Order;
use RTFL\App\Helpers\Util;

defined( 'ABSPATH' ) or exit;

class Popup {

	/**
	 * Add coupon code into session.
	 *
	 * @return void
	 * @since 2.0.0
	 */
	public static function addPopupCouponToSession() {
		try {
			// Verify nonce for security
			$nonce = Input::get( 'nonce', '' );
			if ( ! Common::verifyNonce( $nonce, 'retainful_apply_popup_coupon' ) ) {
				wp_send_json_error( [
					'message' => __( 'Security verification failed', 'retainful' )
				] );
			}

			$coupon_code = Input::get( 'coupon_code', '' );
			if ( empty( $coupon_code ) ) {
				wp_send_json_error( [
					'message' => __( 'Coupon code is required', 'retainful' )
				] );
			}

			Settings::getStorage()->set( 'retainful_popup_coupon_code', sanitize_text_field( $coupon_code ) );
			wp_send_json_success( [
				'message' => __( 'Coupon code added to session', 'retainful' )
			] );
		} catch ( \Exception $e ) {
			Settings::logMessage( $e->getMessage(), 'addPopupCouponToSession error' );
			wp_send_json_error( [
				'message' => __( 'An error occurred while processing your request', 'retainful' ),
				'error'   => $e->getMessage()
			] );
		}
	}


	/**
	 * Apply popup coupon to cart.
	 *
	 * @return void
	 * @since 2.0.0
	 */
	public static function applyPopupCoupon() {
		if( ! Guard::isWCGuard() ){
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		
		// Skip WooCommerce session access on any AJAX request (e.g. FiboSearch) to avoid
		// concurrent session contention and PHP-FPM premature header termination.
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}

		// Get coupon from session
		$session = Settings::getStorage();
		$popup_coupon_code = $session->get( 'retainful_popup_coupon_code' );

		// Early return checks
		if ( empty( $popup_coupon_code ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! is_object( WC()->cart ) ) {
			Settings::logMessage( 'WooCommerce cart not available', 'applyPopupCoupon_error' );

			return;
		}

		// Check if cart is empty
		if ( Cart::isCartEmpty() ) {
			return;
		}

		// Check if coupon is already applied
		$applied_coupons    = Cart::getAppliedCartCoupons();
		$is_already_applied = false;

		if ( ! empty( $applied_coupons ) ) {
			foreach ( $applied_coupons as $applied_coupon ) {
				$coupon_code = $applied_coupon instanceof \WC_Coupon
					? $applied_coupon->get_code()
					: $applied_coupon;

				if ( strtolower( $coupon_code ) === strtolower( $popup_coupon_code ) ) {
					$is_already_applied = true;
					break;
				}
			}
		}

		// If coupon is already applied, clear session and return
		if ( $is_already_applied ) {
			$session->set( 'retainful_popup_coupon_code', '' );

			return;
		}

		// Validate coupon before applying
		$is_valid = Order::isValidCoupon( $popup_coupon_code );

		// Check if result is WP_Error or false (invalid)
		if ( $is_valid instanceof \WP_Error || ! $is_valid ) {
			// Invalid coupon, clear from session and log
			$session->set( 'retainful_popup_coupon_code', '' );

			if ( $is_valid instanceof \WP_Error ) {
				Settings::logMessage(
					sprintf( 'Invalid popup coupon: %s - %s', $popup_coupon_code, $is_valid->get_error_message() ),
					'applyPopupCoupon_validation'
				);
			}

			return;
		}

		// Apply the coupon
		if ( Util::isMethodExists( WC()->cart, 'apply_coupon' ) ) {
			try {
				$result = WC()->cart->apply_coupon( $popup_coupon_code );
				if ( $result ) {
					$session->remove( 'retainful_popup_coupon_code' );
					Settings::logMessage( sprintf( 'Popup coupon applied successfully: %s', $popup_coupon_code ), 'applyPopupCoupon_success' );
				}
			} catch ( \Exception $e ) {
				// Handle any exceptions during coupon application
				Settings::logMessage(
					sprintf( 'Exception applying popup coupon: %s - %s', $popup_coupon_code, $e->getMessage() ),
					'applyPopupCoupon_exception'
				);

				$session->remove( 'retainful_popup_coupon_code' );
			}
		}
	}

	public static function isPopupHaveMarketingConsent() {
		$popup_consent = \RTFL\App\Controllers\Store\Common::getIdentity( '_wc_retainful_tk_session' );

		if ( empty( $popup_consent ) ) {
			return false;
		}

		// Verify base64 decode
		$decoded = base64_decode( $popup_consent, true );
		if ( $decoded === false ) {
			return false;
		}

		try {
			$session_data = json_decode( $decoded, true, 512, JSON_THROW_ON_ERROR );

			if ( ! is_array( $session_data ) ) {
				return false;
			}

			// Verify HMAC if available
			if ( isset( $session_data['signature'] ) ) {
				$data_to_sign = json_encode( array_diff_key( $session_data, ['signature' => ''] ) );
				if ( ! Auth::isHashMatches( $session_data['signature'], $data_to_sign ) ) {
					return false;
				}
			}

			return ! empty( $session_data['consent'] );

		} catch ( \JsonException $e ) {
			Settings::logMessage( 'Invalid popup consent data: ' . $e->getMessage(), 'security' );
			return false;
		}
	}
	


}