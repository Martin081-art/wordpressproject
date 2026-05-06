<?php

namespace RTFL\App\Controllers\Store;


defined( "ABSPATH" ) or exit;

use RTFL\App\Controllers\Controller;
use RTFL\App\Controllers\Orders;
use RTFL\App\Controllers\Payloads\AbandonedCart;
use RTFL\App\Controllers\Webhook;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Input;
use RTFL\App\Helpers\Util;
use RTFL\App\Helpers\Dispatch;
use RTFL\App\Helpers\Cart;
use RTFL\App\Helpers\Guard;
use RTFL\App\Helpers\Order;
use RTFL\App\Helpers\Plugins;

class Common implements Controller {
	public static function register() {
		add_action('wp_enqueue_scripts',[self::class,'addPopupScripts']);
		add_action( 'wp_enqueue_scripts', [ self::class, 'addCartTrackingScripts' ] );
		add_filter( 'woocommerce_checkout_fields', [ self::class, 'guestGdprMessage' ], 10, 1 );
		add_action( 'woocommerce_checkout_after_terms_and_conditions', [ self::class, 'guestTermGdprMessage' ] );
		//add_action( 'woocommerce_init', [ self::class, 'setIdentityData' ], 5 );
		add_action( 'wp', [ self::class, 'setIdentityData' ], 5 );
		// Alternative PHP hooks for cart sync (in addition to JavaScript events)
		//add_action( 'woocommerce_add_to_cart', [ Webhook::class, 'syncCart' ], 10 );
		add_action( 'woocommerce_cart_updated', [ Webhook::class, 'syncCart' ] );

		// AJAX handler for tracking user data from checkout
		add_action( 'wp_ajax_rnoc_track_user_data', [ Webhook::class,'syncCart' ] );
		add_action( 'wp_ajax_nopriv_rnoc_track_user_data', [ Webhook::class,'syncCart' ] );

		// Scheduled action handler for cart sync after user data update
		add_action( 'rtfl_track_user_data_cart_sync', [ self::class, 'handleScheduledCartSync' ] );
		add_action( 'wp', [ Popup::class, 'applyPopupCoupon' ] );
		// Apply abandoned cart coupon from URL parameter
		add_action( 'wp', [ self::class, 'applyAbandonedCartCoupon' ] );
		
		self::registerBlockCheckoutFields();
		Orders::register();
	}


	/**
	 * Get cart tracking js url.
	 *
	 * @return string
	 */
	public static function getCartTrackingJsUrl() {
		return apply_filters( 'rtfl_get_abandoned_cart_tracking_js_engine_url', RTFL_PLUGIN_URL . 'assets/store/js/retainful-store.js' );
	}

	public static function addPopupScripts() {
		$popup_data = [
			'popup_data' => Settings::getConnectionDetails(),
			//'popup_json'             => get_option( 'retainful_popup_json', [] ),
			'ajax_url'               => admin_url( 'admin-ajax.php' ),
			'retainful_coupon_nonce' => \RTFL\App\Helpers\Common::createNonce( 'retainful_apply_popup_coupon' ),
			'popup_redirect_timeout' => apply_filters( 'rtfl_popup_redirect_time_after_add_to_cart', 1500 )

		];
		wp_enqueue_script( RTFL_PLUGIN_PREFIX . 'popups-site', RTFL_PLUGIN_URL . 'assets/store/js/retainful-popup.js', array( 'jquery' ), RTFL_VERSION, true );
		wp_localize_script( RTFL_PLUGIN_PREFIX . 'popups-site', 'retainful_popup_localize_data', $popup_data );
		wp_enqueue_script( RTFL_PLUGIN_PREFIX . 'popups', 'https://pub-7f30c1db3f8f422e8655eb5c67fd3e23.r2.dev/script/popup.js', array( 'jquery' ), RTFL_VERSION, true );
	}


	/**
	 * add retainful js file
	 *
	 * @return void
	 */
	public static function addCartTrackingScripts() {
		if( ! Guard::isWCGuard() ){
			return;
		}
		if ( ! wp_script_is( RTFL_PLUGIN_PREFIX . 'track-user-cart' ) ) {
			wp_enqueue_script( RTFL_PLUGIN_PREFIX . 'track-user-cart', self::getCartTrackingJsUrl(),['jquery'], RTFL_VERSION, false );
			$data = [
				'ajax_url'               => admin_url( 'admin-ajax.php' ),
				'nonce'                  => \RTFL\App\Helpers\Common::createNonce( 'rtfl-cart-sync' ),
				
			];
			if ( function_exists( 'is_product' ) && is_product() ) {
				$product_id = function_exists( 'get_the_ID' ) ? get_the_ID() : 0;
				if ( $product_id && function_exists( 'wc_get_product' ) ) {
					$product = \RTFL\App\Helpers\Product::getProduct( $product_id );
					if ( $product && is_a( $product, 'WC_Product' ) ) {
						$stock_quantity = $product->is_in_stock() ? 1 : 0;
						$data['viewed_product'] = [
							'product_id' => (int) $product_id,
							'quantity'   => $stock_quantity,
						];
					}
				}
			}

			$data = apply_filters( 'rtfl_add_cart_tracking_scripts', $data );
			$data['viewed_product_tracking'] = [
				'enabled'        => (bool)Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_product_view' ),
				'customer_email' => self::getIdentifiedCustomerEmail(), // new helper below
				'dedup_window'   => apply_filters( RTFL_PLUGIN_PREFIX.'viewed_product_dedup_minutes', 10 ),
			];
			wp_localize_script( RTFL_PLUGIN_PREFIX . 'track-user-cart', 'retainful_localize_data', $data );
		}

	}

	/**
	 * Get the identified customer's email for product view tracking.
	 * Checks logged-in user first, then WooCommerce customer session.
	 * Never exposes email to unauthenticated visitors who haven't engaged yet.
	 */
	private static function getIdentifiedCustomerEmail(): string {
		// 1. Logged-in user — most reliable
		$user = wp_get_current_user();
		if ( $user->ID > 0 && is_email( $user->user_email ) ) {
			return $user->user_email;
		}

		// 2. Guest who already typed email into checkout (stored in WC session)
		if ( function_exists( 'WC' ) && WC()->session ) {
			$session_email = WC()->session->get( 'rtfl_customer_email', '' );
			if ( is_email( $session_email ) ) {
				return $session_email;
			}
		}

		// 3. Guest who submitted a popup form (stored in WooCommerce session by Popup handler)
		$guest_email = \RTFL\App\Helpers\Common::getGuestEmail();
		if ( is_email( $guest_email ) ) {
			return $guest_email;
		}

		return ''; // Not identified — JS will skip tracking
	}

	public static function guestGdprMessage( $fields ) {
		$enable_gdpr_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance' );
		$message                = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'cart_capture_msg' ) ?? 'Keep me up-to-date on news and exclusive offers';
		$field_name             = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'gdpr_display_position' ) ?? 'after_billing_email';
		//sms consent settings
		$enable_sms_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_sms_consent' );

		$sms_message    = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'sms_capture_msg' ) ?? 'Keep me up-to-date on news and exclusive offers';
		$sms_field_name = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'sms_consent_display_position' ) ?? 'after_billing_phone';
		if ( $enable_gdpr_compliance && $field_name == 'after_billing_email' && $message && isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing'][ RTFL_PLUGIN_PREFIX . 'allow_gdpr' ] = [
				//phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
				'label'    => __( $message, 'retainful' ),
				'type'     => 'checkbox',
				'priority' => $fields['billing']['billing_email']['priority'],
				'default'  => (int) AbandonedCart::isBuyerAcceptsMarketing()
			];
		}

		if ( $enable_sms_compliance && $sms_field_name == 'after_billing_phone' && $sms_message && isset( $fields['billing']['billing_phone'] ) ) {
			$fields['billing'][ RTFL_PLUGIN_PREFIX . 'sms_consent' ] = [
				//phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
				'label'    => __( $sms_message, 'retainful' ),
				'type'     => 'checkbox',
				'priority' => $fields['billing']['billing_phone']['priority'],
				'default'  => (int) AbandonedCart::isSmsConsent()
			];

		}

		return $fields;
	}

	public static function guestTermGdprMessage() {
		$enable_gdpr_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance' );
		$message                = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'cart_capture_msg' ) ?? 'Keep me up-to-date on news and exclusive offers';
		$field_name             = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'gdpr_display_position' ) ?? 'after_billing_email';
		//sms consent settings
		$enable_sms_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_sms_consent' );
		$sms_message           = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'sms_capture_msg' ) ?? 'Keep me up-to-date on news and exclusive offers';
		$sms_field_name        = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'sms_consent_display_position' ) ?? 'after_billing_phone';

		if ( $enable_gdpr_compliance && $field_name == 'after_term_and_condition' && $message ) {
			echo '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" 
            name="' . esc_attr( RTFL_PLUGIN_PREFIX . 'allow_gdpr' ) . '" id="' . esc_attr( RTFL_PLUGIN_PREFIX . 'allow_gdpr' ) . '" ' . ( AbandonedCart::isBuyerAcceptsMarketing() ? 'checked="checked"' : '' ) . ' />
					<span class="woocommerce-terms-and-conditions-checkbox-text">' . esc_html__( $message, 'retainful' ) . ' ' . esc_html__( '(optional)', 'retainful' ) . '</span><br>'; //phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		}
		if ( $enable_sms_compliance && $sms_field_name == 'after_term_and_condition' && $sms_message ) {
			echo '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox"
            name="' . esc_attr( RTFL_PLUGIN_PREFIX . 'sms_consent' ) . '" id="' . esc_attr( RTFL_PLUGIN_PREFIX . 'sms_consent' ) . '" ' . ( AbandonedCart::isSmsConsent() ? 'checked="checked"' : '' ) . ' />
					<span class="woocommerce-terms-and-conditions-checkbox-text">' . esc_html__( $sms_message, 'retainful' ) . ' ' . esc_html__( '(optional)', 'retainful' ) . '</span><br>'; //phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		}
	}

	/**
	 * Set login identity data.
	 *
	 * @return void
	 */
	public static function setIdentityData() {
		if( ! Guard::isWCGuard() ){
			return;
		}
		// Skip on REST API requests. wp_doing_ajax() does NOT cover
		// REST endpoints (REST does not set DOING_AJAX), so without
		// this guard the WC Store API endpoints used by Blocks
		// checkout / cart and many third-party search/filter
		// plugins would still mark WC()->customer dirty on every
		// concurrent request and reproduce the wc_sessions
		// contention pattern that caused PHP-FPM "Premature end of
		// script headers" 500s under FiboSearch load.
		// Retainful's identity flow does not run via REST.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if(function_exists('wp_doing_ajax') && wp_doing_ajax()) {
			$current_ajax_action = Input::get('action', '');
			if(empty($current_ajax_action) || !in_array($current_ajax_action, ['rnoc_track_user_data','retainful_integration','retainful_set_popup_coupon_code','rtfl_track_product_viewed',])) {
				return;
			}
		}

		// It is customer viewing page or front end ajax request
		if(!Customer::isCustomerPage()) {
			return;
		}
		
		// Checkout already have email, no need to set identity
		$customer_billing_email = Customer::getCustomerBillingEmail();
		if(!empty($customer_billing_email)) {
			return;
		}
		
		// Set identity for logged in user
		$cookie_email = self::getIdentity( '_wc_retainful_tk_session' );
		if(is_user_logged_in() && empty($cookie_email)) {
			$user         = wp_get_current_user();
			if ( is_object( $user ) && ! empty( $user->user_email ) ) {
				self::setIdentity( $user->user_email );
			}
		}
		
		// we have to get cookie email again, because identity may changed in logged in user
		$cookie_email = self::getIdentity( '_wc_retainful_tk_session' );
		// Set identity 
		if ( ! empty( $cookie_email ) ) {
			$cookie_email = json_decode( base64_decode( $cookie_email ), true );
			if ( is_array( $cookie_email ) && ! empty( $cookie_email['email'] ) ) {
				Customer::setCustomerEmail( $cookie_email['email'] );
			}
		}
	}

	/**
	 * Get identity.
	 *
	 * @param $key
	 * @param $default_value
	 *
	 * @return mixed|string|null
	 */
	public static function getIdentity( $key, $default_value = '' ) {

		if ( isset( $_COOKIE[ $key ] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return $_COOKIE[ $key ];
		}

		return $default_value;
	}

	/**
	 * Set identity.
	 *
	 * @param $value
	 *
	 * @return void
	 */
	public static function setIdentity( $value = '' ) {
		if ( ! Customer::isCustomerPage() || empty( $value ) || ! Guard::isWCGuard() ) {
			return;
		}
		$cookie_data = [ 'email' => trim( $value ) ];
		unset( $_COOKIE['_wc_retainful_tk_session'] );
		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( '_wc_retainful_tk_session', base64_encode( json_encode( $cookie_data ) ), strtotime( '+30 days' ) );
		}

	}

	/**
	 * Add abandon cart coupon automatically from URL parameter.
	 * Handles the retainful_ac_coupon URL parameter and applies it to the cart.
	 *
	 * @return void
	 * @since 2.0.0
	 */
	public static function applyAbandonedCartCoupon() {
		if( ! Guard::isWCGuard() ){
			return;
		}
		
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		
		// Skip WooCommerce session access on any AJAX request.
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}

		// Don't run in admin area
		if ( is_admin() ) {
			return;
		}

		// Get coupon code from URL parameter
		$coupon_code = Input::get( 'retainful_ac_coupon', '' );
		$session = Settings::getStorage();
		// Store coupon in session if found in URL
		if ( ! empty( $coupon_code ) ) {
			
			$session->set( 'rtfl_ac_coupon', sanitize_text_field( $coupon_code ) );
		}

		// Get coupon from session (either from URL or previously stored)
		$session_coupon = $session->get( 'rtfl_ac_coupon' );
		
		if ( empty( $session_coupon ) ) {
			return;
		}

		// Validate the coupon
		$is_valid = Order::isValidCoupon( $session_coupon );
		
		if ( $is_valid instanceof \WP_Error || ! $is_valid ) {
			// Invalid coupon, remove from session
			$session->remove( 'rtfl_ac_coupon' );
			return;
		}

		// Check if WooCommerce cart is available
		if ( ! function_exists( 'WC' ) || ! is_object( WC()->cart ) ) {
			return;
		}

		// Check if cart is empty
		if ( Cart::isCartEmpty() ) {
			return;
		}

		// Check if coupon is already applied
		$applied_coupons = Cart::getAppliedCartCoupons();
		$is_already_applied = false;

		if ( ! empty( $applied_coupons ) ) {
			foreach ( $applied_coupons as $applied_coupon ) {
				$applied_coupon_code = $applied_coupon instanceof \WC_Coupon
					? $applied_coupon->get_code()
					: $applied_coupon;

				if ( strtolower( $applied_coupon_code ) === strtolower( $session_coupon ) ) {
					$is_already_applied = true;
					break;
				}
			}
		}

		// If coupon is already applied, remove from session and return
		if ( $is_already_applied ) {
			$session->remove( 'rtfl_ac_coupon' );
			return;
		}

		// Apply the coupon to cart
		if ( Util::isMethodExists( WC()->cart, 'apply_coupon' ) ) {
			try {
				$result = WC()->cart->apply_coupon( $session_coupon );
				if ( $result ) {
					$session->remove( 'rtfl_ac_coupon' );
					Settings::logMessage( 
						sprintf( 'Abandoned cart coupon applied successfully from URL: %s', $session_coupon ), 
						'applyAbandonedCartCoupon_success' 
					);
				}
			} catch ( \Exception $e ) {
				// Handle any exceptions during coupon application
				Settings::logMessage(
					sprintf( 'Exception applying abandoned cart coupon: %s - %s', $session_coupon, $e->getMessage() ),
					'applyAbandonedCartCoupon_exception'
				);
				$session->remove( 'rtfl_ac_coupon' );
			}
		}
	}

	public static function registerBlockCheckoutFields() {
		if(!Plugins::isActive('woocommerce/woocommerce.php')) {
			return;
		}
		$enable_gdpr_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance' );
		$enable_sms_compliance  = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_sms_consent' );
	
		if ( ! $enable_gdpr_compliance && ! $enable_sms_compliance ) {
			return;
		}
	
		$gdpr_message  = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'cart_capture_msg' ) ?? 'Keep me up-to-date on news and exclusive offers';
		$sms_message   = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'sms_capture_msg' ) ?? 'Keep me up-to-date on news and exclusive offers';
		$gdpr_position = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'gdpr_display_position' ) ?? 'after_billing_email';
		$sms_position  = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'sms_consent_display_position' ) ?? 'after_billing_phone';
	
		$marketing_location = 'contact';
		$sms_location       = 'contact';
	
		if ( $gdpr_position === 'after_term_and_condition' ) {
			$marketing_location = 'order';
		} elseif ( $gdpr_position === 'after_billing_phone' ) {
			$marketing_location = 'address';
		}
	
		if ( $sms_position === 'after_term_and_condition' ) {
			$sms_location = 'order';
		} elseif ( $sms_position === 'after_billing_phone' ) {
			$sms_location = 'address';
		}
	
		// IMPORTANT: namespace/name format for block checkout fields.
		$namespace = 'rtfl';
	
		// woocommerce_register_additional_checkout_field() was introduced
		// in WooCommerce 8.6. Guard with function_exists so the plugin
		// does not fatal on WC < 8.6 when consent features are enabled.
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		if ( $enable_gdpr_compliance ) {
			woocommerce_register_additional_checkout_field( [
				'id'       => $namespace . '/allow_gdpr',
				'label'    => $gdpr_message,
				'location' => $marketing_location,
				'type'     => 'checkbox',
				'required' => false,
			] );
		}

		if ( $enable_sms_compliance ) {
			woocommerce_register_additional_checkout_field( [
				'id'       => $namespace . '/sms_consent',
				'label'    => $sms_message,
				'location' => $sms_location,
				'type'     => 'checkbox',
				'required' => false,
			] );
		}
	}
	


}