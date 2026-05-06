<?php

namespace RTFL\App\Helpers;


use RTFL\App\Constants;

defined( 'ABSPATH' ) or exit;

class Auth {


	/**
	 * Get consumer key or secret from request.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @param string $type Type of key to retrieve: 'secret_key' or 'client_id'.
	 *
	 * @return string The consumer key or secret.
	 */
	public static function getConsumerKey( \WP_REST_Request $request, string $type = 'secret_key' ): string {
		if ( $type == 'secret_key' ) {
			$consumer_secret = $request->get_param( 'consumer_secret' ) ? sanitize_text_field( $request->get_param( 'consumer_secret' ) ) : '';
			if ( empty( $consumer_secret ) ) {
				//phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$consumer_secret = $_SERVER['PHP_AUTH_PW'] ?? '';
				///isset( $_SERVER['PHP_AUTH_PW'] )? sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_PW'] ) ): '';
			}

			return $consumer_secret;
		}
		$consumer_key = $request->get_param( 'consumer_key' ) ? sanitize_text_field( $request->get_param( 'consumer_key' ) ) : '';
		if ( empty( $consumer_key ) ) {
			//phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$consumer_key = $_SERVER['PHP_AUTH_USER'] ?? '';
			//isset( $_SERVER['PHP_AUTH_USER'] )? sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ): '';
		}

		return $consumer_key;
	}

	/**
	 * Verify user credentials from REST request.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 *
	 * @return bool True if valid credentials, false otherwise.
	 */
	public static function getUserId( \WP_REST_Request $request ): bool {
		// Instantiate WooCommerce's built-in authentication class
		$consumer_key    = self::getConsumerKey( $request, 'client_id' );
		$consumer_secret = self::getConsumerKey( $request );
		if (strpos($consumer_secret, 'cs_' ) === 0) {
			$user = self::getUserDataByConsumerKey( $consumer_key );
			if ( ! empty( $user ) && ! empty( $user->consumer_secret ) && $user->consumer_secret ==  $consumer_secret) {//hash_equals( $user->consumer_secret, $consumer_secret )
				return true;
			}
		}else {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput
			$authenticated = wp_authenticate_application_password( null, $consumer_key, $consumer_secret );
			if ( $authenticated instanceof \WP_User ) {
				return true;
			}
		}
		return false;
	}

	public static function verifyApiAuth( \WP_REST_Request $request ) {
		// Instantiate WooCommerce’s built-in authentication class
		// Try authenticating the request
		$user_id = self::getUserId( $request );
		if ( ! $user_id ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to access this resource.', 'retainful' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	private static function getUserDataByConsumerKey( $consumer_key ) {
		if ( empty( $consumer_key ) ) {
			return null;
		}

		$consumer_key = function_exists( 'wc_api_hash' ) ? wc_api_hash( sanitize_text_field( $consumer_key ) ) : '';
		if(empty($consumer_key)){
			return null;
		}

		global $wpdb;
		//phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$user = $wpdb->get_row(
			$wpdb->prepare(
				"
			SELECT key_id, user_id, permissions, consumer_key, consumer_secret, nonces
			FROM {$wpdb->prefix}woocommerce_api_keys
			WHERE consumer_key = %s
		",
				$consumer_key
			)
		);

		return $user;
	}

	/**
	 * Check the hash matches or not
	 *
	 * @param $hash
	 * @param $data
	 *
	 * @return bool
	 */
	public static function isHashMatches( $hash, $data ) {
		$is_valid_hash = false;
		if ( hash_equals( self::hashTheData( $data ), $hash ) ) {
			$is_valid_hash = true;
		}

		return $is_valid_hash;
	}

	/**
	 * Hash the data
	 *
	 * @param $data
	 *
	 * @return false|string
	 */
	public static function hashTheData( $data ) {
		$setting_data = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		if ( empty( $setting_data ) || ! is_array( $setting_data ) || empty( $setting_data['webhook_secret'] ) ) {
			return '';
		}

		return hash_hmac( Constants::HMAC_ALGORITHEM, $data, $setting_data['webhook_secret'] );
	}

	public static function isEligibleForRetainfulData( \WP_REST_Request $request ) {
		$security_key = self::getConsumerKey( $request );
		if ( empty( $security_key ) ) {
			return false;
		}

		$sync_options = Settings::getRetainfulOption( 'sync', 'woocommerce' );

		if ( empty( $sync_options ) || ! is_array( $sync_options ) || empty( $sync_options['hash_key'] ) ) {
			return false;
		}

		if ( $sync_options['hash_key'] !== $security_key ) {
			return false;
		}

		return true;
	}


}