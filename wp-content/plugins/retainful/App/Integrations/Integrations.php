<?php
namespace RTFL\App\Integrations;

use RTFL\App\Integrations\WPForms\WPForms;
use RTFL\App\Helpers\Plugins;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Input;

defined( "ABSPATH" ) or exit;

class Integrations {
	protected static array $integration_list = [
		WPForms::class,
	];

	public static function getIntegrations() {
		$integrations = [];
		foreach (self::$integration_list as $integration) {
			if($integration::isPluginActive()){
				$integrations[$integration::getPluginKey()] = [
					'key' => $integration::getPluginKey(),
					'name' => $integration::getName(),
					'description' => $integration::getDescription(),
					'is_active' => $integration::isActive(),
					'settings' => $integration::getSettings(),
					'class' => $integration,
				];
			}
		}
		return $integrations;
	}

	/**
	 * Get integrations list for Addons page (WooCommerce + form plugins).
	 * Used by AJAX get_integrations.
	 *
	 * @return array
	 */
	public static function getIntegrationsForAddons() {
		$list = [];
		$is_woo_installed = Plugins::isActive( 'woocommerce/woocommerce.php' );
		$options = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		$is_connected = ! empty( $options['organization_uid'] ) && ! empty( $options['webhook_secret'] );

		if ( $is_woo_installed ) {
			$list[] = [
				'key'         => 'woocommerce',
				'name'        => __( 'WooCommerce', 'retainful' ),
				'description' => __( 'WooCommerce integration to track abandoned carts & orders', 'retainful' ),
				'type'        => 'woocommerce',
				'is_connected' => $is_connected,
			];
		}

		if ( ! $is_woo_installed ) {
			$org_uuid = Settings::getRetainfulOption( 'organization_uid', 'wordpress' );
			$list[] = [
				'key'         => 'wordpress',
				'name'        => __( 'WordPress', 'retainful' ),
				'description' => __( 'Core WordPress integration for form submissions and lead capture', 'retainful' ),
				'type'        => 'wordpress',
				'is_connected' => ! empty( $org_uuid ),
			];
		}

		$form_integrations = self::getIntegrations();
		foreach ( $form_integrations as $integration ) {
			$settings = $integration['settings'] ?? [];
			$list[] = [
				'key'         => $integration['key'],
				'name'        => $integration['name'],
				'description' => $integration['description'],
				'type'        => 'form_plugin',
				'is_active'   => $integration['is_active'],
				'settings'    => $settings,
			];
		}

		return $list;
	}

	/**
	 * Get settings for a specific integration (for settings page).
	 * WooCommerce and WordPress return null (they use custom pages).
	 *
	 * @param string $key Integration key (e.g. 'wpforms').
	 *
	 * @return array|null Integration data with settings and schema, or null if not found.
	 */
	public static function getIntegrationSettings( $key ) {
		if ( $key === 'woocommerce' || $key === 'wordpress' ) {
			return null;
		}

		$integrations = self::getIntegrations();
		if ( ! isset( $integrations[ $key ] ) ) {
			return null;
		}

		$integration = $integrations[ $key ];
		$class      = $integration['class'] ?? null;
		$settings   = $integration['settings'] ?? [];

		$result = [
			'key'         => $integration['key'],
			'name'        => $integration['name'],
			'description' => $integration['description'],
			'type'        => 'form_plugin',
			'settings'    => is_array( $settings ) ? $settings : [],
		];

		if ( $class && method_exists( $class, 'getSettingsSchema' ) ) {
			$result['schema'] = $class::getSettingsSchema();
		}

		return $result;
	}

	/**
	 * Save settings for a specific integration.
	 *
	 * @param string $key   Integration key.
	 * @param array  $data  Settings to save.
	 *
	 * @return array [ 'success' => bool, 'message' => string ]
	 */
	public static function saveIntegrationSettings( $key, $data ) {
		$integrations = self::getIntegrations();
		if ( ! isset( $integrations[ $key ] ) ) {
			return [ 'success' => false, 'message' => __( 'Integration not found', 'retainful' ) ];
		}
		$integration = $integrations[ $key ];
		$class      = $integration['class'] ?? null;
		if ( ! $class || ! method_exists( $class, 'update' ) ) {
			return [ 'success' => false, 'message' => __( 'Integration does not support settings', 'retainful' ) ];
		}
		$class::update( $data );
		return [ 'success' => true, 'message' => __( 'Settings saved successfully', 'retainful' ) ];
	}

	/**
	 * AJAX: Get settings for an integration.
	 *
	 * @return array|null
	 */
	public static function getIntegrationSettingsAjax() {
		$key = sanitize_text_field( Input::get( 'integration_key', '' ) );
		if ( empty( $key ) ) {
			return null;
		}
		return self::getIntegrationSettings( $key );
	}

	/**
	 * AJAX: Save integration settings. Generic - collects all POST data for known setting keys.
	 *
	 * @return array
	 */
	public static function saveIntegrationSettingsAjax() {
		$key = sanitize_text_field( Input::get( 'integration_key', '' ) );
		if ( empty( $key ) ) {
			return [ 'success' => false, 'message' => __( 'Integration key required', 'retainful' ) ];
		}

		$integrations = self::getIntegrations();
		if ( ! isset( $integrations[ $key ] ) ) {
			return [ 'success' => false, 'message' => __( 'Integration not found', 'retainful' ) ];
		}

		$class  = $integrations[ $key ]['class'] ?? null;
		$data   = [];

		if ( $class && method_exists( $class, 'getDefaultSettings' ) ) {
			$defaults = $class::getDefaultSettings();
			foreach ( array_keys( $defaults ) as $field_key ) {
				$value = Input::get( $field_key, $defaults[ $field_key ] );
				if ( $field_key === 'is_active' || $field_key === 'is_enabled' ) {
					$data[ $field_key ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
				} else {
					$data[ $field_key ] = sanitize_text_field( $value );
				}
			}
		}

		return self::saveIntegrationSettings( $key, $data );
	}
}