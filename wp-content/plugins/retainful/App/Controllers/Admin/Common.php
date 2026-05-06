<?php

namespace RTFL\App\Controllers\Admin;


defined( "ABSPATH" ) or exit;

use RTFL\App\Controllers\Controller;
use RTFL\App\Controllers\Webhook;
use RTFL\App\Helpers\Common as CommonHelper;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;
use RTFL\App\Helpers\Input;
use Valitron\Validator;

class Common implements Controller {

	public static function register() {
		add_action( 'admin_menu', [ self::class, 'addMenu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'adminScripts' ] );

	}

	public static function addMenu() {
		if ( ! CommonHelper::hasAdminPrivilege() ) {
			return;
		}

		$pluginName = __( 'Retainful', 'retainful' );
		add_menu_page(
			$pluginName,
			$pluginName,
			'manage_options',
			RTFL_PLUGIN_SLUG,
			[ self::class, 'render' ],
			'dashicons-controls-repeat',
			56
		);
	}

	public static function render() {
		$path = RTFL_PLUGIN_PATH . 'App/Views/Admin/main.php';
		Util::renderTemplate( $path, [], true );
	}


	public static function adminScripts() {

		if ( ! CommonHelper::hasAdminPrivilege() || Input::get( 'page', null ) != RTFL_PLUGIN_SLUG ) {
			return;
		}
		wp_dequeue_style( 'retainful-admin-css' );
		wp_deregister_style( 'retainful-admin-css' );
		wp_dequeue_style( 'retainful-admin-style-css' );
		wp_deregister_style( 'retainful-admin-style-css' );

		wp_enqueue_style( RTFL_PLUGIN_SLUG . "-plugin-styles", RTFL_PLUGIN_URL . "assets/admin/dist/main.css", [], RTFL_VERSION );
		wp_enqueue_script( RTFL_PLUGIN_SLUG . "-plugin-script", RTFL_PLUGIN_URL . "assets/admin/dist/main.bundle.js", [ 'wp-element' ], RTFL_VERSION, true );

		remove_all_actions( 'admin_notices' );

	}

	public static function getPluginInfo() {
		$options       = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		$dashboard_url = ! empty( $options['frontend_url'] ) ? $options['frontend_url'] : "https://app.retainful.net";
		$is_woocommerce_connected = ! empty( $options['organization_uid'] ) && ! empty( $options['webhook_secret'] );

		$wordpress_options = Settings::getRetainfulOption( 'organization_uid', 'wordpress' );
		$is_wordpress_connected = ! empty( $wordpress_options );

		$is_woo_installed = \RTFL\App\Helpers\Plugins::isActive( 'woocommerce/woocommerce.php' );
		$is_connected = $is_woo_installed ? $is_woocommerce_connected : $is_wordpress_connected;

		$api_key = Settings::getRetainfulOption( 'api_key', 'wordpress' );

		return [
			'name'         => apply_filters( 'rtfl_yuko_get_plugin_name', RTFL_PLUGIN_NAME ),
			'version'      => RTFL_VERSION,
			'isConnected'  => $is_connected,
			'dashboardUrl' => esc_url( $dashboard_url ),
			'apiKey'       => ! empty( $api_key ) ? $api_key : '',
		];
	}

	public static function wordpressConnect() {
		if ( ! CommonHelper::hasAdminPrivilege() ) {
			wp_send_json_error( [
				'message' => __( 'You do not have sufficient permissions to perform this action', 'retainful' ),
			] );
		}

		$api_key = sanitize_text_field( Input::get( 'api_key', '' ) );
		if ( empty( $api_key ) ) {
			wp_send_json_error( [
				'message' => __( 'API key is required', 'retainful' ),
			] );
		}

		$response = \RTFL\App\Helpers\Request::request(
			'https://app.retainful.net/v1/api/wordpress/exchange-token',
			[],
			'post',
			json_encode( [ 'token' => $api_key,'storeUrl' => home_url() ] ),
			[ 'Content-Type' => 'application/json' ]
		);

		if ( empty( $response ) || ! isset( $response->success ) || ! $response->success ) {
			wp_send_json_error( [
				'message' => isset( $response->error->message ) ? $response->error->message : __( 'Failed to connect to Retainful', 'retainful' ),
			] );
		}

		$org_uuid = $response->data->organizationUUID ?? $response->organizationUUID ?? '';
		if ( empty( $org_uuid ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid response from Retainful', 'retainful' ),
			] );
		}

		$option_data = Settings::getRetainfulPluginOption();
		$option_data['wordpress'] = [
			'api_key'          => $api_key,
			'token'          => $response->data->token ?? $response->token ?? '',
			'organization_uid' => $org_uuid,
			'app_url'          => $response->data->app_url ?? $response->app_url ?? 'https://app.retainful.net',
		];
		Settings::updateRetainfulOptionSettings( $option_data );

		wp_send_json_success( [
			'message'     => __( 'Connected successfully', 'retainful' ),
			'apiKey'      => $api_key,
			'orgUuid'     => $org_uuid,
		] );
	}

	public static function saveSettings() {
		if ( ! CommonHelper::hasAdminPrivilege() ) {
			wp_send_json_error( [
				'message' => __( 'You do not have sufficient permissions to perform this action', 'retainful' ),
			] );
		}
		$settings = Settings::getAdminSettings();
		foreach ( $settings as $key => $value ) {
			$settings[ $key ] = sanitize_text_field( Input::get( $key, $value ) );
		}
		$errors = self::settingsValidation( $settings );
		if ( is_array( $errors ) ) {
			foreach ( $errors as $field => $messages ) {
				$errors[ $field ] = current( $messages );
			}
			wp_send_json_error( [
				'error_fields' => $errors,
				'message'      => __( 'Settings not saved!', 'retainful' )
			] );
		}
		Settings::updateAdminSettings( $settings );
		
		do_action( 'rtfl_clear_cache' );
		wp_send_json_success( [
			'message' => __( 'Settings saved successfully', 'retainful' ),
		] );
	}


	/**
	 * validate settings date.
	 *
	 * @param $post_data
	 *
	 * @return string|array
	 */
	public static function settingsValidation( $post_data ) {
		$default_label = [
			RTFL_PLUGIN_PREFIX . 'track_zero_value_carts',
			RTFL_PLUGIN_PREFIX . 'enable_background_order_sync',
			RTFL_PLUGIN_PREFIX . 'consider_on_hold_as_abandoned_status',
			RTFL_PLUGIN_PREFIX . 'consider_cancelled_as_abandoned_status',
			RTFL_PLUGIN_PREFIX . 'consider_failed_as_abandoned_status',
			RTFL_PLUGIN_PREFIX . 'refresh_fragments_on_page_load',
			RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance',
			RTFL_PLUGIN_PREFIX . 'enable_ip_filter',
			RTFL_PLUGIN_PREFIX . 'enable_debug_log',
			RTFL_PLUGIN_PREFIX . 'cart_capture_msg',
			RTFL_PLUGIN_PREFIX . 'clear_cache',
		];

		if ( empty( $post_data ) || ! is_array( $post_data ) ) {
			return [ 'general' => [ __( 'validation failed!', 'retainful' ) ] ];
		}
		$valid_order_statuses = self::getValidOrderStatuses();
		$validator            = new Validator( $post_data );
		$this_field           = __( "This field", "retainful" );
		$labels_array         = [];
		foreach ( $default_label as $key => $label ) {
			$labels_array[ $label ] = $this_field;
		}

		// Add labels for order status fields
		$order_status_fields = [
			RTFL_PLUGIN_PREFIX . 'order_placed_statuses',
			RTFL_PLUGIN_PREFIX . 'order_paid_statuses',
			RTFL_PLUGIN_PREFIX . 'order_fulfilled_statuses',
			RTFL_PLUGIN_PREFIX . 'order_refunded_statuses',
			RTFL_PLUGIN_PREFIX . 'order_cancelled_statuses',
		];
		foreach ( $order_status_fields as $field ) {
			$labels_array[ $field ] = $this_field;
		}

		$validator->labels( $labels_array );
		$validator->rule( 'in', [
			RTFL_PLUGIN_PREFIX . 'track_zero_value_carts',
			RTFL_PLUGIN_PREFIX . 'enable_background_order_sync',

		], [ 'yes', 'no' ] )->message( '{field} contains invalid value' );

		// Validate order status fields (comma-separated strings)
		$order_status_errors = [];
		foreach ( $order_status_fields as $field ) {
			if ( isset( $post_data[ $field ] ) && ! empty( $post_data[ $field ] ) ) {
				$statuses         = array_map( 'trim', explode( ',', $post_data[ $field ] ) );
				$invalid_statuses = [];
				foreach ( $statuses as $status ) {
					if ( ! empty( $status ) && ! in_array( $status, $valid_order_statuses, true ) ) {
						$invalid_statuses[] = $status;
					}
				}
				
				if ( ! empty( $invalid_statuses ) ) {
					$order_status_errors[ $field ] = [
						sprintf(
						/* translators: 1. this field text 2. invalid status */
							__( '%1$s contains invalid status(es): %2$s', 'retainful' ),
							$this_field,
							implode( ', ', $invalid_statuses )
						)
					];
				}
			}
		}

		$validator->rule( 'in', [
			RTFL_PLUGIN_PREFIX . 'consider_on_hold_as_abandoned_status',
			RTFL_PLUGIN_PREFIX . 'consider_cancelled_as_abandoned_status',
			RTFL_PLUGIN_PREFIX . 'consider_failed_as_abandoned_status',
			RTFL_PLUGIN_PREFIX . 'refresh_fragments_on_page_load',
			RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance',
			RTFL_PLUGIN_PREFIX . 'enable_ip_filter',
			RTFL_PLUGIN_PREFIX . 'enable_debug_log',
			RTFL_PLUGIN_PREFIX . 'clear_cache',
		], [ '1', '0' ] )->message( '{field} contains invalid value' );

		$validator->rule( 'required', [ RTFL_PLUGIN_PREFIX . 'cart_capture_msg' ] )->message( '{field} is required' );

		$validator_errors = [];
		if ( ! $validator->validate() ) {
			$validator_errors = $validator->errors();
		}

		// Merge order status errors with validator errors
		if ( ! empty( $order_status_errors ) ) {
			$validator_errors = array_merge( $validator_errors, $order_status_errors );
		}

		if ( empty( $validator_errors ) ) {
			return true;
		}

		return $validator_errors;
	}

	/**
	 * Get list of valid order status values for settings validation.
	 * Uses WooCommerce-registered statuses (including custom statuses from plugins).
	 *
	 * @return array List of status slugs (e.g. 'pending', 'this-is-a-custom').
	 */
	public static function getValidOrderStatuses() {
		$core_statuses = [ 'pending', 'on-hold', 'processing', 'completed', 'refunded', 'cancelled', 'failed', 'expired' ];
		$values        = [];
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$statuses = wc_get_order_statuses();
			if ( ! empty( $statuses ) && is_array( $statuses ) ) {
				foreach ( array_keys( $statuses ) as $status_key ) {
					$value    = ( strpos( $status_key, 'wc-' ) === 0 ) ? substr( $status_key, 3 ) : $status_key;
					$values[] = $value;
				}
			}
		}
		// Merge with core list so saved settings (e.g. "expired") stay valid even if WC doesn't register that status.
		$values = array_values( array_unique( array_merge( $core_statuses, $values ) ) );

		return apply_filters( 'retainful_valid_order_ststaus', $values );
	}

}