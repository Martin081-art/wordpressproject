<?php

namespace RTFL\App;



defined( 'ABSPATH' ) || exit;

use RTFL\App\Controllers\ActionSchedulerCleanup;
use RTFL\App\Controllers\Admin\Common;
use RTFL\App\Controllers\AjaxHooks;
use RTFL\App\Controllers\RestApi;
use RTFL\App\Controllers\Store\Common as Store;
use RTFL\App\Controllers\Store\RecreateCart;
use RTFL\App\Controllers\Store\Users;
use RTFL\App\Controllers\Webhook;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\PurgeCache;
use RTFL\App\Helpers\Settings;
use RTFL\App\Integrations\Integrations;

class Route {
	public static function init() {
		// Upgrade routine: runs once per version bump.
		// WordPress plugin updates do NOT fire register_activation_hook,
		// so we detect version changes here and run migrations.
		$stored_version = get_option( 'retainful_db_version', '0' );
		if ( version_compare( $stored_version, RTFL_VERSION, '<' ) ) {
			update_option( 'retainful_db_version', RTFL_VERSION );
			// Re-enable webhooks on upgrade — only meaningful when WC
			// is active (webhooks are a WC feature).
			if ( function_exists( 'wc_get_webhook' ) ) {
				Webhook::webhookHealthCheck();
			}
		}

		// Define your routes here
		do_action( 'rtfl_before_init' );
		if ( is_admin() ) {
			Common::register();
		}
		add_action('rtfl_clear_cache', function () {
			if(Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'clear_cache' ) == '1'){
				PurgeCache::clearCache();
			}
        }, 10);
		AjaxHooks::register();
		Store::register();
		RestApi::register();
		Webhook::register();
		Users::register();
		RecreateCart::register();
		ActionSchedulerCleanup::register();

		// Schedule daily webhook health check — only when WooCommerce
		// is active (webhooks are a WC-specific feature; scheduling
		// this on a WC-free WordPress site is a wasted cron).
		add_action( 'retainful_webhook_health_check', [ Webhook::class, 'webhookHealthCheck' ] );
		add_action('action_scheduler_init', function () {
			if ( function_exists( 'wc_get_webhook' ) ) {
				
				if ( function_exists( 'as_next_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) && function_exists( 'get_transient' ) && function_exists( 'set_transient' ) ) {
					
					$webhook_schedule_check_key = 'retainful_webhook_health_check_schedule_checked';
					$webhook_schedule_check_ttl = (int) apply_filters( 'retainful_webhook_health_check_schedule_check_ttl', DAY_IN_SECONDS );

					// Avoid store lookups on every request; periodically re-check and self-heal.
					if (! Platform::getTransient( $webhook_schedule_check_key ) ) {
					
						if ( ! as_next_scheduled_action( 'retainful_webhook_health_check' ) ) {
							// Run hourly so disabled webhooks are re-activated quickly.
							as_schedule_recurring_action( time() + 300, HOUR_IN_SECONDS, 'retainful_webhook_health_check' );
						}
						Platform::setTransient( $webhook_schedule_check_key, 1, $webhook_schedule_check_ttl );
					}
				}
			}
		});

		$integrations = Integrations::getIntegrations();
		foreach ($integrations as $integration){
			if($integration['is_active']){
				$class = $integration['class'];
				if(class_exists($class)){
					$class::register();
				}
			}
		}
	}
}