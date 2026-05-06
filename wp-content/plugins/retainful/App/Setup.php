<?php

namespace RTFL\App;

defined( 'ABSPATH' ) || exit;

use RTFL\App\Helpers\Request;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Multisite;


class Setup {
	/**
	 * Init setup.
	 */
	public static function init() {
		register_activation_hook( RTFL_PLUGIN_FILE, [ __CLASS__, 'activate' ] );
		register_deactivation_hook( RTFL_PLUGIN_FILE, [ __CLASS__, 'deactivate' ] );
		register_uninstall_hook( RTFL_PLUGIN_FILE, [ __CLASS__, 'uninstall' ] );

		if ( Multisite::isMultiSite() ) {
			add_action( 'network_activate_' . plugin_basename( RTFL_PLUGIN_FILE ), [ __CLASS__, 'networkActivate' ] );
			add_action( 'network_deactivate_' . plugin_basename( RTFL_PLUGIN_FILE ), [ __CLASS__, 'networkDeactivate' ] );
		}
	}

	/**
	 * Run plugin activation scripts.
	 */
	public static function activate() {
		// Store the plugin version so the upgrade routine
		// (checked on plugins_loaded) can detect version changes.
		update_option( 'retainful_db_version', RTFL_VERSION );

		// Re-enable any Retainful webhooks that may have been
		// auto-disabled by WooCommerce during a previous session.
		// Only meaningful when WC is active (webhooks are a WC feature).
		if ( function_exists( 'wc_get_webhook' ) ) {
			\RTFL\App\Controllers\Webhook::webhookHealthCheck();
		}
	}

	/**
	 * Run plugin network-wide activation scripts.
	 */
	public static function networkActivate() {
		// Network-wide activation - store settings at network level
		self::activate();
	}

	/**
	 * Run plugin deactivation scripts.
	 */
	public static function deactivate() {
		// Unschedule recurring actions so they don't fire while
		// the plugin is inactive.
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'retainful_webhook_health_check' );
			as_unschedule_all_actions( 'retainful_action_scheduler_cleanup' );
		}
	}

	/**
	 * Run plugin network-wide deactivation scripts.
	 */
	public static function networkDeactivate() {
		// Network-wide deactivation
		self::deactivate();
	}

	/**
	 * Run plugin uninstall scripts.
	 */
	public static function uninstall() {
		$settings = Settings::getRetainfulOption('sync', 'woocommerce');
		
		if(empty($settings) || !is_array($settings) || empty($settings['webhook_secret']) || empty($settings['organization_uid']) || empty($settings['app_url'])) {
			return;
		}
		
		$secret_key = $settings['webhook_secret'];
		$organization_uid = $settings['organization_uid'];
		$app_id = $settings['app_id'];

		$url = self::getDomain() . '/v5/api/woocommerce/'. $organization_uid .'/webhooks/uninstall';
		
		$signature = hash_hmac('sha256', $organization_uid, $secret_key);
		$headers = [
			'x-organization-uid' => $organization_uid,
			'x-signature' => $signature,
			'Content-Type' => 'application/json',
		];
		$response = Request::request($url, [], 'post', '', $headers);
		if(!$response->success) {
			return;
		}
		$sync_options = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		if ( ! empty( $sync_options['webhook_secret'] ) && function_exists( 'wc_get_webhook' ) ) {
			\RTFL\App\Controllers\Webhook::deletePreviousWebhooksForThisOrganization( $sync_options['webhook_secret'] );
		}
		if(!empty($app_id)){
			Settings::deleteRestKeys($app_id);
		}
		Multisite::deleteOption( 'retainful_plugin_options' );
		Multisite::deleteOption( 'retainful_general_settings' );
		Multisite::deleteOption( 'retainful_popup_json' );

		if ( Multisite::isMultiSite() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs} WHERE public = '1' AND archived = '0' AND spam = '0' AND deleted = '0'" );
			foreach ( $blog_ids as $blog_id ) {
				switch_to_blog( $blog_id );
				delete_option( 'retainful_plugin_options' );
				delete_option( 'retainful_general_settings' );
				delete_option( 'retainful_popup_json' );
				restore_current_blog();
			}
		}

		return true;
	}
	private static function getDomain(){
		return apply_filters('rtfl_retainful_disconnect_domain', 'https://events.retainful.net');
	}
}