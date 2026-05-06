<?php

namespace RTFL\App\Helpers;

defined( "ABSPATH" ) or exit();

class Platform {

	/**
	 * Format to Iso 8601
	 *
	 * @param int|string $timestamp Time stamp.
	 *
	 * @return string|null
	 */
	public static function formatToIso8601( $timestamp = '' ) {
		if ( empty( $timestamp ) ) {
			$timestamp = current_time( 'timestamp', true );
		}
		if ( $timestamp instanceof \WC_DateTime ) {
			$timestamp = $timestamp->getTimestamp();
		}

		try {
			$date      = gmdate( 'Y-m-d H:i:s', $timestamp );
			$date_time = new \DateTime( $date );

			return $date_time->format( \DateTime::ATOM );
		} catch ( \Exception $e ) {

		}

		return null;
	}

	/**
	 * Get default currency.
	 *
	 * @param string $currency Currency code.
	 *
	 * @return string
	 */
	public static function getDefaultCurrency( $currency = '' ) {
		if ( empty( $currency ) ) {
			$currency = get_woocommerce_currency();
		}

		return apply_filters( 'rtfl_get_default_currency_code', $currency );
	}

	/**
	 * Get user role by email.
	 *
	 * @param string $email User email.
	 *
	 * @return array
	 */
	public static function getUserRoles( $email ) {
		if ( empty( $email ) ) {
			return [];
		}

		try {
			$user = get_user_by( 'email', sanitize_email( $email ) );
			if ( is_object( $user ) && isset( $user->roles ) ) {
				return (array) $user->roles;
			}
		} catch ( \Exception $e ) {

		}

		return [];
	}

	/**
	 * Get the current currency.
	 *
	 * @return string
	 */
	public static function getCurrentCurrencyCode() {
		$default_currency = self::getDefaultCurrency();

		return apply_filters( 'rtfl_get_current_currency_code',
			$default_currency );
	}

	/**
	 * Format price
	 *
	 * @param float $price Price.
	 *
	 * @return float
	 */
	public static function formatDecimalPrice( $price ) {
		$decimals = self::getPriceDecimals();
		$price    = floatval( $price );

		return round( $price, $decimals );
	}


	/**
	 * Get price decimal.
	 *
	 * @return int
	 */
	public static function getPriceDecimals() {
		if ( function_exists( 'wc_get_price_decimals' ) ) {
			return wc_get_price_decimals();
		}

		return 2;
	}

	/**
	 * Generate UUID fallback.
	 *
	 * @return string
	 */
	public static function generateUuid() {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}

		return uniqid( '', true );
	}

	public static function getProduct( $id ) {
		if ( function_exists( 'wc_get_product' ) ) {
			return wc_get_product( $id );
		}

		return null;
	}


	/**
	 * Get the current language.
	 * @return string|null
	 */
	public static function getCurrentLanguage() {
		if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			return ICL_LANGUAGE_CODE;
		}
		if ( function_exists( 'pll_current_language' ) ) {
			return pll_current_language();
		}

		return self::getDefaultLanguage();
	}

	/**
	 * Get the default language.
	 * @return string|null
	 */
	public static function getDefaultLanguage() {
		$current_lang = null;
		$wpml_options = get_option( 'icl_sitepress_settings' );
		if ( ! empty( $wpml_options ) ) {
			return ( isset( $wpml_options['default_language'] ) ) ? $wpml_options['default_language'] : null;
		}
		if ( function_exists( 'pll_default_language' ) ) {
			return pll_default_language();
		}
		if ( function_exists( 'get_locale' ) ) {
			$current_lang = get_locale();
			if ( empty( $current_lang ) ) {
				$current_lang = 'en';
			}
		}

		return $current_lang;
	}


	/**
	 * Get site's default language
	 * @return string
	 */
	public static function getSiteDefaultLanagage() {
		$current_lang = 'en_US';
		if ( function_exists( 'get_locale' ) ) {
			$current_lang = get_locale();
			if ( empty( $current_lang ) || $current_lang == 'en' ) {
				$current_lang = 'en_US';
			}
		}

		return $current_lang;
	}

	/**
	 * Get login user email.
	 * @return string
	 */
	public static function getLoginUserEmail() {
		$user = self::getLoginUser();

		return is_object( $user ) && ! empty( $user->user_email ) ? $user->user_email : '';
	}

	/**
	 * Get login user.
	 * @return false|\WP_User|null
	 */
	public static function getLoginUser() {
		return is_user_logged_in() ? wp_get_current_user() : false;
	}

	/**
	 * Format price.
	 *
	 * @param float $price Price.
	 *
	 * @return string
	 */
	public static function formatDecimalPriceRemoveTrailingZeros( $price ) {
		$price         = (float) $price;
		$decimals      = Platform::getPriceDecimals();
		$rounded_price = round( $price, $decimals );

		return number_format( $rounded_price, $decimals, '.', '' );
	}

	/**
	 * Update the user meta data.
	 *
	 * @param int $user_id User id.
	 * @param string $meta_key User meta key.
	 * @param string|int|bool $meta_value User meta value.
	 *
	 * @return void
	 */
	public static function updateUserMeta( $user_id, $meta_key, $meta_value ) {
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, $meta_key, $meta_value );
		}
	}

	/**
	 * Is price excluding tax.
	 *
	 * @return bool
	 */
	public static function isPriceExcludingTax() {
		return ( 'excl' == get_option( 'woocommerce_tax_display_cart' ) );
	}


	public static function getTransient( $key ) {
		if ( function_exists( 'get_transient' ) ) {
			return get_transient( $key );
		}

		return null;
	}


	public static function setTransient( $key, $value, $time = 0 ) {
		if ( function_exists( 'set_transient' ) ) {
			return set_transient( $key, $value, $time );
		}

		return null;
	}

	public static function deleteTransient( $key ) {
		if ( empty( $key ) ) {
			return;
		}
		delete_transient( $key );
	}

	/**
	 * Get user by email address.
	 *
	 * @param string $email The email address to search for.
	 *
	 * @return \WP_User|null User object if found, null otherwise.
	 */
	public static function getUserByEmail( $email ) {
		// LOGIC FIX: Changed condition from if($email) to if(empty($email))
		if ( empty( $email ) ) {
			return null;
		}
		if ( function_exists( 'get_user_by' ) ) {
			return get_user_by( 'email', $email );
		} else {
			$query = new \WP_User_Query( [
				'search'         => $email,
				'search_columns' => [ 'user_email' ],
			] );
			$users = $query->get_results();
			if ( ! empty( $users ) ) {
				return $users[0];
			}
		}

		return null;
	}

	public static function removeUserMeta( $user_id, $key ) {
		if ( empty( $user_id ) || ! is_int( $user_id ) ) {
			return;
		}
		delete_user_meta( $user_id, $key );
	}


	/**
	 * Get session.
	 *
	 * @param string $key Session key.
	 * @param mixed $default Default value.
	 *
	 * @return mixed
	 */
	public static function getSession( $key, $default = null ) {
		if ( empty( $key ) ) {
			return $default;
		}
		if ( function_exists( 'WC' ) && isset( WC()->session ) && Util::isMethodExists( WC()->session, 'get' ) ) {
			return WC()->session->get( $key, $default );
		}

		return $default;
	}


	/**
	 * get the checkout url
	 * @return string|null
	 */
	public static function getCheckoutUrl() {
		$checkout_url = "";
		if ( function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = wc_get_checkout_url();
		}

		return apply_filters( 'rtfl_get_checkout_url', $checkout_url );
	}

	/**
	 * Set current user.
	 *
	 * @param int $user_id User id
	 *
	 * @return void
	 */
	public static function setCurrentUser( $user_id ) {
		//set_current_user function deprecated
		function_exists( 'wp_set_current_user' ) && wp_set_current_user( $user_id );
	}

	/**
	 * Get current user id.
	 * @return int
	 */
	public static function getCurrentUserId() {
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}


	/**
	 * Set the auth cookie.
	 *
	 * @param int $user_id User id.
	 */
	public static function setAuthCookie( $user_id ) {
		function_exists( 'wp_set_auth_cookie' ) && wp_set_auth_cookie( $user_id );
	}

	/**
	 * Add woocommerce notice.
	 *
	 * @param string $message Notice message.
	 *
	 */
	public static function addNotice( $message ) {
		function_exists( 'wc_add_notice' ) && wc_add_notice( $message );
	}

	/**
	 * Set session cookie.
	 *
	 * @param bool $value cookie value.
	 *
	 * @return void
	 */
	public static function setSessionCookie( $value ) {
		if ( ! function_exists( 'WC' ) || ! isset( WC()->session ) || is_null( WC()->session ) ) {
			return;
		}

		if ( Util::isMethodExists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( $value );
		}
	}

	/**
	 * Clear all notices.
	 */
	public static function clearWooNotices() {
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}
	}
}
