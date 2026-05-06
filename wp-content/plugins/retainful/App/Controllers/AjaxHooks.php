<?php

namespace RTFL\App\Controllers;

defined( "ABSPATH" ) or exit;

use RTFL\App\Controllers\Store\Popup;
use RTFL\App\Controllers\Webhook;
use RTFL\App\Controllers\Admin\Common as CommonController;
use RTFL\App\Controllers\Admin\Label;
use RTFL\App\Integrations\Integrations;
use RTFL\App\Helpers\Common;
use RTFL\App\Helpers\Input;
use RTFL\App\Helpers\Settings;

class AjaxHooks {
	public static function register() {
		add_action( 'wp_ajax_retainful_integration', [ self::class, 'handleAuthRequests' ] );
		add_action( 'wp_ajax_nopriv_retainful_integration', [ self::class, 'handleAuthRequests' ] );
		self::storeAjaxHooks();
	}

	public static function storeAjaxHooks() {
		// Add store-specific AJAX hooks here if needed in the future
		add_action( 'wp_ajax_retainful_set_popup_coupon_code', [ Popup::class, 'addPopupCouponToSession' ] );
		// For non-logged-in users (guests)
		add_action( 'wp_ajax_nopriv_retainful_set_popup_coupon_code', [ Popup::class, 'addPopupCouponToSession' ] );
	}


	/**
	 * Handle authenticated AJAX requests.
	 *
	 * @return void
	 */
	public static function handleAuthRequests() {
		try {
			$method   = Input::get( 'method', '' );
			$handlers = self::getAdminAjaxHandlers();
			// Verify nonce for methods that require it
			if ( ! in_array( $method, [ 'get_local_data', 'rtfl_sync_cart' ] ) ) {
				if ( ! Common::isSecurityValid() ) {
					wp_send_json_error( [
						'message' => __( 'Basic check failed', 'retainful' )
					] );
				}
			}

			// Verify method exists
			if ( ! isset( $handlers[ $method ] ) ) {

				wp_send_json_error( [
					'message' => __( 'Method not exists', 'retainful' )
				] );
			}

			$targetAction = $handlers[ $method ];
			static::handleRequest( $targetAction );

		} catch ( \Exception $e ) {
			Settings::logMessage( $e->getMessage(), 'handleAuthRequests error' );
			wp_send_json_error( [
				'message' => __( 'An error occurred while processing your request', 'retainful' ),
				'error'   => $e->getMessage()
			] );
		}
	}

	/**
	 * Get registered AJAX handlers.
	 *
	 * @return array Array of handler configurations.
	 */
	public static function getAdminAjaxHandlers() {
		return [
			'get_label_data'    => [ 'callable' => [ Label::class, 'getLabelData' ] ],
			'get_local_data'    => [ 'callable' => [ Label::class, 'getLocalData' ] ],
			'get_settings'      => [ 'callable' => [ Settings::class, 'getAdminSettings' ] ],
			'save_settings'     => [ 'callable' => [ CommonController::class, 'saveSettings' ] ],
			'rtfl_sync_cart'    => [ 'callable' => [ Webhook::class, 'scheduleCartSync' ] ],
			'get_plugin_info'           => [ 'callable' => [ CommonController::class, 'getPluginInfo' ] ],
			'get_integrations'          => [ 'callable' => [ Integrations::class, 'getIntegrationsForAddons' ] ],
			'get_integration_settings'  => [ 'callable' => [ Integrations::class, 'getIntegrationSettingsAjax' ] ],
			'save_integration_settings' => [ 'callable' => [ Integrations::class, 'saveIntegrationSettingsAjax' ] ],
			'wordpress_connect'        => [ 'callable' => [ CommonController::class, 'wordpressConnect' ] ],
		];
	}


	public static function handleRequest( $targetAction ) {
		// Validate action configuration
		if ( empty( $targetAction ) || ! isset( $targetAction['callable'] ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid target action', 'retainful' )
			] );
		}

		$target = $targetAction['callable'];

		// Validate callable structure
		if ( empty( $target ) || ! is_array( $target ) || empty( $target[0] ) || empty( $target[1] ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid target action', 'retainful' )
			] );
		}

		$class        = $target[0];
		$targetMethod = $target[1];
		
		// Check if method exists
		if ( ! class_exists( $class ) || ! method_exists( $class, $targetMethod ) ) {
			wp_send_json_error( [
				'message' => __( 'Method does not exist', 'retainful' )
			] );
		}
		try {
			// Try static call first
			if ( ( new \ReflectionMethod( $class, $targetMethod ) )->isStatic() ) {
				$response = call_user_func( [ $class, $targetMethod ] );
			} else {
				// Instance call
				$controller = new $class();
				$response   = $controller->{$targetMethod}();
			}

			wp_send_json_success( $response );
		} catch ( \Exception $e ) {

		}

		// Fallback error (should never reach here)
		wp_send_json_error( [
			'message' => __( 'Unable to execute request', 'retainful' )
		] );
	}


}