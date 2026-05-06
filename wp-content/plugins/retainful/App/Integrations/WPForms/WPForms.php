<?php
namespace RTFL\App\Integrations\WPForms;

use RTFL\App\Integrations\IntegrationInterface;
use RTFL\App\Helpers\Settings;

defined( "ABSPATH" ) or exit;

class WPForms implements IntegrationInterface {
	protected static $plugin_key = 'wpforms';

	public static function getName() {
		return 'WPForms';
	}

	public static function getDescription() {
		return 'Integrate WPForms with Retainful to capture leads and recover abandoned carts.';
	}

	public static function getSettings() {
		return function_exists('get_option')  ? get_option(RTFL_PLUGIN_PREFIX.self::$plugin_key.'_integrations', self::getDefaultSettings()) : self::getDefaultSettings();
	}

	public static function isPluginActive() {
		return function_exists('is_plugin_active') && (is_plugin_active( 'wpforms-lite/wpforms.php' ) || is_plugin_active( 'wpforms/wpforms.php' ));
	}

	public static function isActive() {
		$integration = self::getSettings();
		return self::isPluginActive() && isset($integration['is_active']) && $integration['is_active'];
	}

	public static function getPluginKey() {
		return self::$plugin_key;
	}

	/**
	 * Field mapping is handled by the WPForms provider; return empty for interface compliance.
	 *
	 * @return array
	 */
	public static function getFieldMapping() {
		return [];
	}

	public static function getDefaultSettings() {
		return [
			'api_key'   => '',
			'is_active' => false,
		];
	}

	/**
	 * Get Retainful API key (from integration or main plugin settings).
	 *
	 * @return string
	 */
	public static function getApiKey() {
		$integration = self::getSettings();
		$api_key     = ! empty( $integration['api_key'] ) ? $integration['api_key'] : '';
		if ( empty( $api_key ) ) {
			$plugin_options = Settings::getRetainfulPluginOption();
			$api_key        = $plugin_options['api_key'] ?? '';
		}
		return is_string( $api_key ) ? $api_key : '';
	}

	/**
	 * Get settings schema for generic settings UI.
	 *
	 * @return array
	 */
	public static function getSettingsSchema() {
		return [
			[
				'key'         => 'api_key',
				'type'        => 'password',
				'label'       => __( 'API Key', 'retainful' ),
				'description' => __( 'Enter your Retainful API key to sync WPForms submissions to Retainful contact lists.', 'retainful' ),
				'placeholder' => __( 'Enter your Retainful API key', 'retainful' ),
			],
			[
				'key'         => 'is_active',
				'type'        => 'switch',
				'label'       => __( 'Enable Integration', 'retainful' ),
				'description' => __( 'Turn on to sync WPForms submissions to Retainful when forms are submitted.', 'retainful' ),
			],
		];
	}

	public static function register() {
		if ( ! self::isPluginActive() || ! self::isActive() ) {
			return;
		}
		$path = defined( 'RTFL_PLUGIN_PATH' ) ? RTFL_PLUGIN_PATH . 'App/Integrations/WPForms/Retainful.php' : '';
		if ( $path && file_exists( $path ) ) {
			require_once $path;
		}
	}

	public static function update($data) {
		$settings = self::getDefaultSettings();
		foreach ($data as $key => $value) {
			if (array_key_exists($key, $settings)) {
				$settings[$key] = $value;
			}
		}
		update_option(RTFL_PLUGIN_PREFIX.self::$plugin_key.'_integrations', $settings);
	}
}