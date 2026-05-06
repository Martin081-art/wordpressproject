<?php

namespace RTFL\App\Helpers;


use RTFL\App\Modules\Storage\WooSession;

defined( "ABSPATH" ) or exit;

class Settings {
	private static $storage_instance = null;
	public static function getAdminDefaultSettings() {
		return [
			RTFL_PLUGIN_PREFIX . 'api_key'                        => '',
			RTFL_PLUGIN_PREFIX . 'enable_direct_sync'             => '0',
			RTFL_PLUGIN_PREFIX . 'enable_product_view'             => '0',
			RTFL_PLUGIN_PREFIX . 'enable_background_order_sync'   => 'no',
			RTFL_PLUGIN_PREFIX . 'track_zero_value_carts'         => 'no',
			RTFL_PLUGIN_PREFIX . 'enable_referral_widget'         => 'no',
			RTFL_PLUGIN_PREFIX . 'enable_dynamic_popup'           => 'yes',
			RTFL_PLUGIN_PREFIX . 'enable_embeded_referral_widget' => 'no',
			RTFL_PLUGIN_PREFIX . 'refresh_fragments_on_page_load' => '0',
			RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance'         => '0',
			RTFL_PLUGIN_PREFIX . 'cart_capture_msg'               => 'Keep me up-to-date on news and exclusive offers',
			RTFL_PLUGIN_PREFIX . 'gdpr_display_position'          => 'after_billing_email',
			RTFL_PLUGIN_PREFIX . 'enable_sms_consent'             => '0',
			RTFL_PLUGIN_PREFIX . 'sms_capture_msg'                => 'Keep me up-to-date on news and exclusive offers',
			RTFL_PLUGIN_PREFIX . 'sms_consent_display_position'   => 'after_billing_phone',
			RTFL_PLUGIN_PREFIX . 'enable_ip_filter'               => '0',
			RTFL_PLUGIN_PREFIX . 'ignored_ip_addresses'           => '',
			RTFL_PLUGIN_PREFIX . 'enable_debug_log'               => '0',
			RTFL_PLUGIN_PREFIX . 'clear_cache'                    => '1',
			RTFL_PLUGIN_PREFIX . 'handle_storage_using'           => 'woocommerce',
			RTFL_PLUGIN_PREFIX . 'enable_afterpay_action'         => 'no',
			RTFL_PLUGIN_PREFIX . 'varnish_check'                  => 'no',
			RTFL_PLUGIN_PREFIX . 'enable_contact_form_7'          => '0',
			RTFL_PLUGIN_PREFIX . 'enable_elementor_form'          => '0',
			RTFL_PLUGIN_PREFIX . 'enable_formidable_form'         => '0',
			RTFL_PLUGIN_PREFIX . 'enable_ninja_form'              => '0',
			RTFL_PLUGIN_PREFIX . 'enable_gravity_form'            => '0',
			RTFL_PLUGIN_PREFIX . 'order_placed_statuses'          => 'on-hold,pending',
			RTFL_PLUGIN_PREFIX . 'order_paid_statuses'            => 'processing',
			RTFL_PLUGIN_PREFIX . 'order_fulfilled_statuses'       => 'completed',
			RTFL_PLUGIN_PREFIX . 'order_refunded_statuses'        => 'refunded',
			RTFL_PLUGIN_PREFIX . 'order_cancelled_statuses'       => 'cancelled,expired',
		];
	}

	public static function getRetainfulDefaultPluginOption() {
		return [
			'auth_type'   => 'api_key',
			'api_key'     => '',
			'wordpress'   => [],
			'woocommerce' => [],
		];
	}

	private static $admin_settings_cache = null;

	public static function getAdminSettings() {
		if ( self::$admin_settings_cache !== null ) {
			return self::$admin_settings_cache;
		}
		$saved_options = Multisite::getOption( 'retainful_general_settings', [] );
		// Backward compatibility
		if ( is_string( $saved_options ) ) {
			$saved_options = json_decode( $saved_options, true );
		}
		$options = [];
		foreach ( self::getAdminDefaultSettings() as $key => $value ) {
			$options[ $key ] = $saved_options[ $key ] ?? $value;
		}
		self::$admin_settings_cache = $options;

		return self::$admin_settings_cache;
	}

	public static function updateAdminSettings( $data ) {
		if ( ! is_array( $data ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$default_value = self::getAdminDefaultSettings();
		$options       = [];
		foreach ( $default_value as $key => $value ) {
			$options[ $key ] = $data[ $key ] ?? $value;
		}
		Multisite::updateOption( 'retainful_general_settings', $options );
		self::$admin_settings_cache = null;
	}

	public static function getAdminSetting( $key ) {
		$options = self::getAdminSettings();

		return $options[ $key ] ?? null;
	}


	private static $plugin_options_cache = null;

	/**
	 * Get Plugin Options like sync and webhooks
	 *
	 * @return array
	 */
	public static function getRetainfulPluginOption() {
		if ( self::$plugin_options_cache !== null ) {
			return self::$plugin_options_cache;
		}
		$saved_options = Multisite::getOption( 'retainful_plugin_options', [] );
		// Backward compatibility
		if ( is_string( $saved_options ) ) {
			$saved_options = json_decode( $saved_options, true );
		}
		$options = [];
		foreach ( self::getRetainfulDefaultPluginOption() as $key => $value ) {
			$options[ $key ] = $saved_options[ $key ] ?? $value;
		}
		self::$plugin_options_cache = $options;

		return self::$plugin_options_cache;
	}


	/**
	 * Get specific option from plugin options
	 *
	 * @param string $key
	 * @param mixed $type
	 *
	 * @return array|mixed|null
	 */
	public static function getRetainfulOption( $key, $type = null ) {
		$options = self::getRetainfulPluginOption();
		if ( ! empty( $type ) && ! empty( $options[ $type ] ) ) {
			return $options[ $type ][ $key ] ?? null;
		}

		return $options[ $key ] ?? null;
	}


	/**
	 * Update retainful plugin option settings.
	 *
	 * @param $data
	 *
	 * @return void
	 */
	public static function updateRetainfulOptionSettings( $data ) {
		if ( ! is_array( $data ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$default_value = self::getRetainfulDefaultPluginOption();
		$options       = [];
		foreach ( $default_value as $key => $value ) {
			$options[ $key ] = $data[ $key ] ?? $value;
		}
		Multisite::updateOption( 'retainful_plugin_options', $options );
		self::$plugin_options_cache = null;
	}

	/**
	 * Update Options for per key.
	 *
	 * @param string $type
	 * @param string $option_key
	 * @param array $data
	 *
	 * @return void
	 */
	public static function updateRetainfulOptions( $type, $option_key, $data ) {
		$saved_options = self::getRetainfulPluginOption();
		if ( ! isset( $saved_options[ $type ] ) ) {
			$saved_options[ $type ] = [];
		}
		$saved_options[ $type ][ $option_key ] = $data;
		$default_value                         = self::getRetainfulDefaultPluginOption();

		$options = [];
		foreach ( $default_value as $key => $value ) {
			$options[ $key ] = $saved_options[ $key ] ?? $value;
		}
		Multisite::updateOption( 'retainful_plugin_options', $options );
		self::$plugin_options_cache = null;
	}


	/**
	 * Delete woocommerce api keys.
	 *
	 * @param $api_id
	 *
	 * @return bool|int|null
	 */
	public static function deleteRestKeys( $api_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deleting API keys using wpdb->delete with prepared values
		$delete = $wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', array( 'key_id' => $api_id ), array( '%d' ) );

		return $delete;
	}


	/**
	 * Log a message to the WordPress debug log.
	 *
	 * @param  $message
	 * @param  $context
	 *
	 */
	public static function logMessage( $message, $context = '' ) {
		$enable_debug_log = self::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_debug_log' );
		if ( ! $enable_debug_log ) {
			return;
		}
		if ( is_array( $message ) || is_object( $message ) ) {
			$message = json_encode( $message );
		}
		$to_print = $context . ":\n" . $message;

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->add( 'Retainful', $to_print );
		} else {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( $to_print );
		}
	}

	public static function getStoreInfo( $key = '' ) {
		$settings = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		if ( empty( $settings ) || ! is_array( $settings ) ) {
			return [];
		}

		if ( empty( $key ) ) {
			return [
				'organization_uuid' => $settings['organization_uid'] ?? null,
				'webhook_secret'        => $settings['webhook_secret'] ?? null,
				'app_url'           => $settings['app_url'] ?? null,
			];
		}

		return ! empty( $settings [ $key ] ) ? $settings[ $key ] : '';

	}

	/**
	 * Get storage object.
	 *
	 * @return WooSession
	 */
	public static function getStorage() {
		if(self::$storage_instance === null) {
			self::$storage_instance = new WooSession();
		}
		return self::$storage_instance;
	}


	public static function hasWebhookId( $id ) {
		if ( empty( $id ) || $id <= 0 ) {
			return false;
		}
		$webhooks = self::getRetainfulOption( 'webhooks', 'woocommerce' );
		if ( empty( $webhooks ) || ! is_array( $webhooks ) ) {
			return false;
		}

		return in_array( $id, $webhooks );
	}

	/**
	 * Set identity value.
	 *
	 * @param string $key Identity key.
	 * @param array $value Identity value.
	 *
	 * @return void
	 */
	public static function setIdentity( $key, $value ) {
		if ( ! Customer::isCustomerPage() || empty( $key ) || empty( $value ) || ! is_array( $value ) ) {
			return;
		}
		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( $key, base64_encode( json_encode( $value ) ), strtotime( '+30 days' ) );
		}
	}

	public static function getConnectionDetails(){
		$options       = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		$is_woocommerce_connected = ! empty( $options['organization_uid'] ) && ! empty( $options['webhook_secret'] );

		$wordpress_options = Settings::getRetainfulOption( 'organization_uid', 'wordpress' );
		$is_wordpress_connected = ! empty( $wordpress_options );

		$is_woo_installed = \RTFL\App\Helpers\Plugins::isActive( 'woocommerce/woocommerce.php' );
		$is_connected = $is_woo_installed ? $is_woocommerce_connected : $is_wordpress_connected;
		$org_uuid = $is_woo_installed ? ($options['organization_uid'] ?? '') : ($wordpress_options ?? '');
		return [
			'connection_type' => $is_woo_installed ? 'woocommerce' : 'wordpress',
			'is_connected' => $is_connected,
			'data' => $is_woo_installed ? get_option( 'retainful_popup_json', [] ) : $wordpress_options,
			'organization_uuid' => $org_uuid,
		];
	}
}

