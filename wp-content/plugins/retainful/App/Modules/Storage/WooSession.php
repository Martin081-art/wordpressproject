<?php

namespace RTFL\App\Modules\Storage;

use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;

defined( 'ABSPATH' ) || exit;

class WooSession extends Base {
	/**
	 * Construct
	 */
	function __construct() {
		/*if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->session ) && Util::isMethodExists( WC()->session, 'has_session' ) ) {
			if ( ! WC()->session->has_session() && ! defined( 'DOING_CRON' ) ) {
				if ( Util::isMethodExists( WC()->session, 'set_customer_session_cookie' ) ) {
					$varnish_check = Settings::getAdminSetting( 'rtfl_varnish_check' );
					if ( $varnish_check === 'no' ) {
						WC()->session->set_customer_session_cookie( true );
					}
				}
			}
		}*/
	}

	private function ensureSessionCookie() {
		if ( defined( 'DOING_CRON' ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! isset( WC()->session ) ) {
			return;
		}
		if ( ! Util::isMethodExists( WC()->session, 'has_session' ) || WC()->session->has_session() ) {
			return;
		}
		if ( ! Util::isMethodExists( WC()->session, 'set_customer_session_cookie' ) ) {
			return;
		}
		if ( Settings::getAdminSetting( 'rtfl_varnish_check' ) !== 'no' ) {
			return;
		}
		// Headers may already have been sent by a previous chunk of output.
		// In that case set_customer_session_cookie() would emit a PHP
		// warning and (depending on the SAPI) a "headers already sent"
		// notice. Guarding here avoids poisoning the response.
		if ( headers_sent() ) {
			return;
		}
		WC()->session->set_customer_session_cookie( true );
	}

	/**
	 * Set Woocommerce session.
	 *
	 * @param string $key Session key.
	 * @param mixed $value session value.
	 *
	 * @return void
	 */
	function set( $key, $value = '' ) {
		if ( empty( $key ) ) {
			return;
		}
		if ( function_exists( 'WC' ) && Util::isMethodExists( WC()->session, 'set' ) ) {
			$this->ensureSessionCookie();
			WC()->session->set( $key, $value );
		}
	}

	/**
	 * Get Woocommerce session.
	 *
	 * @param string $key Session key.
	 * @param mixed $default Session default value.
	 *
	 * @return mixed
	 */
	function get( $key, $default = '' ) {
		if ( empty( $key ) ) {
			return $default;
		}
		if ( function_exists( 'WC' ) && Util::isMethodExists( WC()->session, 'get' ) ) {
			return WC()->session->get( $key, $default );
		}

		return $default;
	}

	/**
	 * Remove session key.
	 *
	 * @param string $key Session key.
	 *
	 * @return void
	 */
	function remove( $key ) {
		if ( empty( $key ) ) {
			return;
		}
		if ( function_exists( 'WC' ) && Util::isMethodExists( WC()->session, '__unset' ) ) {
			WC()->session->__unset( $key );
		}
	}

	/**
	 * Has session key.
	 *
	 * @param string $key Session key.
	 *
	 * @return bool
	 */
	function has( $key ) {
		if ( empty( $key ) ) {
			return false;
		}
		$session = [];
		if ( function_exists( 'WC' ) && Util::isMethodExists( WC()->session, 'get_session_data' ) ) {
			$session = WC()->session->get_session_data();
		}

		return array_key_exists( $key, $session );
	}
}