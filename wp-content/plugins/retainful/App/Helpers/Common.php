<?php

namespace RTFL\App\Helpers;

use RTFL\App\Helpers\Settings;

defined( "ABSPATH" ) or die();

class Common {

	public static function hasAdminPrivilege() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		} else {
			return false;
		}
	}

	/**
	 * Create nonce for security.
	 *
	 * @param string $action Action name.
	 *
	 * @return string Nonce string.
	 */
	public static function createNonce( $action ) {
		return wp_create_nonce( $action );
	}

	/**
	 * Verify nonce for security.
	 *
	 * @param string $nonce_name Action name.
	 *
	 * @return bool True if valid, false otherwise.
	 */
	public static function isSecurityValid( $nonce_name = 'rtfl_integration_nonce' ) {
		$retainful_nonce = Input::get( 'nonce', '' );

		if ( ! self::hasAdminPrivilege() || ! self::verifyNonce( $retainful_nonce, $nonce_name ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Verify nonce.
	 *
	 * @param string $nonce Nonce.
	 * @param string $action Action.
	 *
	 * @return bool
	 */
	public static function verifyNonce( string $nonce, string $action = '' ): bool {
		if ( empty( $nonce ) || empty( $action ) ) {
			return false;
		}

		return wp_verify_nonce( $nonce, $action );
	}


	/**
	 * Check HPOS enabled or not
	 *
	 * @return bool
	 */
	public static function isHPOSEnabld() {
		return function_exists( 'wc_get_container' ) &&
		       class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) &&
		       wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled();
	}

	public static function getGuestEmail() {
		$cookie_data = \RTFL\App\Controllers\Store\Common::getIdentity( '_wc_retainful_tk_session' );
	
		if ( empty( $cookie_data ) ) {
			return '';
		}
	
		$decoded = base64_decode( $cookie_data, true );
		if ( $decoded === false ) {
			return '';
		}
	
		$cookie_data = json_decode( $decoded, true );
	
		if ( ! is_array( $cookie_data ) || empty( $cookie_data['email'] ) ) {
			return '';
		}
	
		// Sanitize email before returning
		return sanitize_email( $cookie_data['email'] );
	}
}
