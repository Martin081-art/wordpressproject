<?php

namespace RTFL\App\Controllers\Store;


defined( 'ABSPATH' ) or exit;


use RTFL\App\Controllers\Controller;
use RTFL\App\Helpers\Customer as CustomerHelper;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Settings;


class Users implements Controller {
	public static function register() {
		add_action( 'wp_authenticate', [ self::class, 'setUserDateOnLogin' ] );
		add_action( 'user_register', [ self::class, 'setUserData' ] );
		add_action( 'wp_logout', [ self::class, 'removeUserData' ] );
	}

	public static function setUserDateOnLogin( $user_name ) {
		if ( ! empty( $user_name ) ) {
			$user = ! empty( CustomerHelper::getUserBy( 'login', $user_name ) ) ? CustomerHelper::getUserBy( 'login', $user_name ) : CustomerHelper::getUserBy( 'email', $user_name );
			if ( ! empty( $user ) && is_object( $user ) && isset( $user->ID ) ) {
				self::setUserData( $user->ID );
			}
		}

	}


	/**
	 * Set the user data.
	 *
	 * @param string $user_name User name.
	 *
	 */
	public static function setUserData( $user_id ) {
		if ( empty( $user_id ) && ! is_int( $user_id ) ) {
			return;
		}
		$session = Settings::getStorage();
		$cart_token = $session->get( '_retainful_user_cart_token' );
		if ( ! empty( $cart_token ) ) {
			Platform::updateUserMeta( $user_id, '_retainful_user_cart_token', $cart_token );
		}
		$cart_created_at = $session->get( 'retainful_cart_created_at' );
		if ( ! empty( $cart_created_at ) ) {
			Platform::updateUserMeta( $user_id, '_retainful_cart_tracking_started_at', $cart_created_at );
		}
	}


	/**
	 * Remove user data on local storage.
	 */
	public static function removeUserData( $user_id ) {
		if ( empty( $user_id ) && ! is_int( $user_id ) ) {
			return;
		}
		$session = Settings::getStorage();
		$session->remove( '_retainful_user_cart_token' );
		$session->remove( 'retainful_cart_created_at' );
	}

	/**
	 * Order payment completed - This is a paying customer.
	 *
	 * @param int $order_id Order id.
	 *
	 */
	public static function setCustomerPayingForOrder( $order_id ) {
		if ( function_exists( 'wc_paying_customer' ) ) {
			wc_paying_customer( intval( $order_id ) );
		}
	}

}