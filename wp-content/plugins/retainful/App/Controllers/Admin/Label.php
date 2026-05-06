<?php

namespace RTFL\App\Controllers\Admin;

defined( "ABSPATH" ) or exit;

use RTFL\App\Helpers\Common;
use RTFL\App\Controllers\Admin\Common as AdminCommon;

class Label {

	/**
	 * Get nonce for admin requests.
	 *
	 * @return array Localization data with nonce.
	 */
	public static function getLocalData() {
		$localize = [
			'nonce' => Common::createNonce( 'rtfl_integration_nonce' ),
		];

		return $localize;
	}

	/**
	 * Get localized label/translation data for admin UI.
	 *
	 * @return void
	 */
	public static function getLabelData() {
//		 if (!Common::isSecurityValid('rtfl_integration_nonce')) {
//			 wp_send_json_error([
//				 'message' => __('Basic check failed', 'yuko-integration')
//			 ]);
//		 }
		$platform = \RTFL\App\Helpers\Plugins::isActive( 'woocommerce/woocommerce.php' ) ? 'woocommerce' : 'wordpress';
		$json     = [
			'common'              => [
				'plugin_name'            => __( 'Retainful', 'retainful' ),
				'plugin_version'         => RTFL_VERSION,
				'rtfl_plugin'            => __( 'Retainful', 'retainful' ),
				'isWooCommerceInstalled' => \RTFL\App\Helpers\Plugins::isActive( 'woocommerce/woocommerce.php' ),
				'site_url'               => home_url(),
				'connect_url'            => esc_url( 'https://app.retainful.net/connect?platform=' . $platform . '&site_url=' . urlencode( home_url() ) ),
			],
			'navigation'          => [
				'dashboard' => __( 'Dashboard', 'retainful' ),
				'settings'  => __( 'Settings', 'retainful' ),
				'addons'    => __( 'Addons', 'retainful' ),
			],
			'addons_page'         => [
				'title'        => __( 'Integrations', 'retainful' ),
				'description'  => __( 'Turn on integrations for WooCommerce and any form plugins that you are using. Not seeing your Form plugin? ', 'retainful' ),
				'contact_support' => __( 'Contact our support', 'retainful' ),
				'contact_support_link' => __( 'https://www.retainful.com/support', 'retainful' ),
				'enabled'      => __( 'Enabled', 'retainful' ),
				'disabled'     => __( 'Disabled', 'retainful' ),
				/*'form_plugins' => [
					[
						'key'          => 'rtfl_enable_contact_form_7',
						'name'         => __( 'Contact Form 7', 'retainful' ),
						'description'  => __( 'Enable integration with Contact Form 7 to capture leads and sync form submissions.', 'retainful' ),
						'is_installed' => \RTFL\App\Helpers\Plugins::isActive( 'contact-form-7/wp-contact-form-7.php' ),
					],
					[
						'key'          => 'rtfl_enable_elementor_form',
						'name'         => __( 'Elementor Form', 'retainful' ),
						'description'  => __( 'Enable integration with Elementor Forms to capture leads from your Elementor-built forms.', 'retainful' ),
						'is_installed' => \RTFL\App\Helpers\Plugins::isActive( 'elementor/elementor.php' ) || \RTFL\App\Helpers\Plugins::isActive( 'elementor-pro/elementor-pro.php' ),
					],
					[
						'key'          => 'rtfl_enable_formidable_form',
						'name'         => __( 'Formidable Form', 'retainful' ),
						'description'  => __( 'Enable integration with Formidable Forms to sync form submissions and capture leads.', 'retainful' ),
						'is_installed' => \RTFL\App\Helpers\Plugins::isActive( 'formidable/formidable.php' ),
					],
					[
						'key'          => 'rtfl_enable_ninja_form',
						'name'         => __( 'Ninja Form', 'retainful' ),
						'description'  => __( 'Enable integration with Ninja Forms to capture leads and sync form submissions.', 'retainful' ),
						'is_installed' => \RTFL\App\Helpers\Plugins::isActive( 'ninja-forms/ninja-forms.php' ),
					],
					[
						'key'          => 'rtfl_enable_gravity_form',
						'name'         => __( 'Gravity Form', 'retainful' ),
						'description'  => __( 'Enable integration with Gravity Forms to capture leads and sync form submissions.', 'retainful' ),
						'is_installed' => \RTFL\App\Helpers\Plugins::isActive( 'gravityforms/gravityforms.php' ),
					],
				],*/
				'woocommerce_name' => __( 'WooCommerce', 'retainful' ),
				'woocommerce_description' => __( 'WooCommerce integration to track abandoned carts & orders', 'retainful' ),
				'wordpress_name' => __( 'WordPress', 'retainful' ),
				'wordpress_description' => __( 'Core WordPress integration for form submissions and lead capture', 'retainful' ),
				'settings_button' => __( 'View Settings', 'retainful' ),
				
			],
			'yuko_dashboard_card' => [
				'title'           => __( 'Email Marketing, Newsletters & Marketing Automation for WordPress & WooCommerce', 'retainful' ),
				'description'     => __( 'Grow your email lists. Automate cart recovery, order follow ups & lifecycle marketing with Retainful. Send beautiful email campaigns & newsletters.', 'retainful' ),
				'go_to_dashboard' => __( 'Go to Retainful Dashboard', 'retainful' ),
			],
			'dashboard_page'      => [
				'dashboard'           => __( 'Dashboard', 'retainful' ),
				'description'         => __( 'Overview of your Retainful plugin and webhook statistics.', 'retainful' ),
				'total_webhook'       => __( 'Total Webhooks', 'retainful' ),
				'active'              => __( 'Active', 'retainful' ),
				'paused'              => __( 'Paused', 'retainful' ),
				'Disabled'            => __( 'Disabled', 'retainful' ),
				'plugin_name'         => __( 'Plugin Name:', 'retainful' ),
				'plugin_version'      => __( 'Plugin Version:', 'retainful' ),
				'connected_with_rtfl' => __( 'Retainful API connection status', 'retainful' ),
				'connect'             => __( 'Connected', 'retainful' ),
				'disconnect'          => __( 'Disconnected', 'retainful' ),
				'plugin_information'  => __( 'Plugin Information', 'retainful' ),
				'card_description'    => __( 'Details about your Retainful plugin installation', 'retainful' ),
			],
			'setting_page'        => [
				'save'                                => __( 'Save', 'retainful' ),
				'save_changes'                        => __( 'Save Changes', 'retainful' ),
				'track_settings'                      => __( 'Event tracking options', 'retainful' ),
				'general_settings'                    => __( 'General Setting', 'retainful' ),
				'enable_webhook_tracking'             => __( 'Enable Webhook Tracking', 'retainful' ),
				'enable_webhook_tracking_description' => __( 'Turning on this option will stop real-time tracking of order activities like order placement. Instead, the Retainful API will rely on WooCommerce\'s Webhooks to send the order information as a background task. Remember: WooCommerce uses the Scheduled Actions to execute webhooks in the background for this. So, make sure your cron setup is correct. If cron isn\'t working, order details won\'t reach Retainful API, and your workflow triggers won\'t work right.', 'retainful' ),
				'track_zero_value_cart'               => __( 'Track zero value orders', 'retainful' ),
				'track_zero_value_cart_description'   => __( 'By default, orders with zero value (free) are not tracked. Turn this on only when your store needs it.', 'retainful' ),
				'enable_direct_sync'                  => __( 'Fallback to WordPress Cron Job (Optional)', 'retainful' ),
				'enable_direct_sync_description'      => __( 'Turn on this option to use WordPress Cron for processing events instead of the default WooCommerce Scheduled Actions. Only do this if your flows are not triggering as expected.', 'retainful' ),
				'enable_product_view' 				=> __( 'Track Product View', 'retainful' ),
				'enable_product_view_description' 	=> __( 'Enable this option to track product view events. This will help you trigger flows based on product views and understand customer behavior better.', 'retainful' ),

				'order_status_settings'                          => __( 'Order Status Settings', 'retainful' ),
				'webhook_order_status_settings'                  => __( 'Map Order Events To Corresponding Flow Triggers', 'retainful' ),
				'webhook_order_status_settings_description'      => __( 'Map the order events to the right flow triggers. Change these options only when necessary.', 'retainful' ),
				'webhook_order_status_settings_note'             => __( 'NOTE: Checkout started event to track abandoned carts / checkouts is handled automatically. No manual mapping is required.', 'retainful' ),
				'order_placed_webhook'                           => __( 'Placed order event triggers when order status changes to', 'retainful' ),
				'order_placed_webhook_description'               => __( 'This event triggers the flow for Placed order NOTE: The customer may not have paid yet. See Order Paid trigger.', 'retainful' ),
				'order_paid_webhook'                             => __( 'Paid order event triggers when order status changes to', 'retainful' ),
				'order_paid_webhook_description'                 => __( 'This event triggers the flow for Paid order.', 'retainful' ),
				'order_fulfilled_webhook'                        => __( 'Fulfilled order event triggers when order status changes to', 'retainful' ),
				'order_fulfilled_webhook_description'            => __( 'This event triggers the flow for Fulfilled order.', 'retainful' ),
				'order_refunded_webhook'                         => __( 'Refunded order event triggers when order status changes to', 'retainful' ),
				'order_refunded_webhook_description'             => __( 'This event triggers the flow for Refunded order.', 'retainful' ),
				'order_canceled_webhook'                         => __( 'Cancelled order event triggers when order status changes to', 'retainful' ),
				'order_canceled_webhook_description'             => __( 'This event triggers the flow for Cancelled order.', 'retainful' ),
				'select_order_statuses'                          => __( 'Select order statuses...', 'retainful' ),
				'on_hold_status_as_abandoned_cart'               => __( ' On-Hold as Abandoned Cart', 'retainful' ),
				'on_hold_status_as_abandoned_cart_description'   => __( 'Consider On-Hold order status as abandoned cart?', 'retainful' ),
				'cancelled_status_as_abandoned_cart'             => __( ' Cancelled as Abandoned Cart', 'retainful' ),
				'cancelled_status_as_abandoned_cart_description' => __( 'Consider Cancelled order status as abandoned cart?	', 'retainful' ),
				'failed_status_as_abandoned_cart'                => __( ' failed as Abandoned Cart', 'retainful' ),
				'failed_status_as_abandoned_cart_description'    => __( 'Consider failed order status as abandoned cart?	', 'retainful' ),
				'fix_cart_sync_not_working'                      => __( 'Fix for Cart sync not working	', 'retainful' ),
				'fix_cart_sync_not_working_description'          => __( 'Enable this option only when you dont see your carts in Retainful dashboard', 'retainful' ),
				'enable_signup_form'                             => __( 'Enable Signup Forms / Popups', 'retainful' ),
				'enable_signup_form_description'                 => __( 'Enable this option if you are using the signup forms / popups in Retainful to build your audience list.', 'retainful' ),
				'marketing_consent'                              => __( 'Email Marketing Consider', 'retainful' ),
				'marketing_consent_description'                  => __( 'The "explicit" option will add an opt-in checkbox at the checkout to capture the consent from customers.', 'retainful' ),
				'consent_type'                                   => __( 'Consent Type', 'retainful' ),
				'consent_position'                               => __( 'Consent field position (in case of "Explicit" content type)', 'retainful' ),
				'marketing_consent_text'                         => __( 'Label for the opt-in checkbox', 'retainful' ),
				'phone_consent'                                  => __( 'SMS / Text / WhatsApp Message Consent', 'retainful' ),
				'phone_consent_position'                         => __( 'Consent field position (in case of "Explicit" content type)', 'retainful' ),
				'phone_consent_text'                             => __( ' Label for SMS / Text / WhatsApp opt-in checkbox', 'retainful' ),
				'plugin_information'                             => __( 'Plugin Information', 'retainful' ),
				'enable_ipfilter'                                => __( 'IP Filters', 'retainful' ),
				'enable_ipfilter_description'                    => __( 'Exclude tracking events from select IP addresses', 'retainful' ),
				'enable_debuglog'                                => __( 'Debug', 'retainful' ),
				'enable_debuglog_description'                    => __( 'Do not enable this option unless you\'re troubleshooting', 'retainful' ),
				'clear_cache'                                    => __( 'Clear Cache', 'retainful' ),
				'clear_cache_description'                        => __( 'Automatically clear cache when settings are saved', 'retainful' ),
				'session_handler'                                => __( 'Session handler	', 'retainful' ),
				'enable_after_pay'                               => __( 'Enable AfterPay payment gateway support (only enable this option if you installed AfterPay plugin) ?	', 'retainful' ),
				'enable_after_pay_description'                   => __( 'Enable this option if you are using the AfterPay payment gateway in your WooCommerce store.', 'retainful' ),
				'varnish cache'                                  => __( 'Varnish Cache Compatibility	', 'retainful' ),
				'varnish_cache_description'                      => __( 'Enable this compatibility if you are using a Varnish caching features from SiteGround, WPEngine or other similar hosting providers.', 'retainful' ),
				'yes'                                            => __( 'Yes', 'retainful' ),
				'no'                                             => __( 'NO', 'retainful' ),
				'select'                                         => __( 'Select...', 'retainful' ),
				'settings_saved_successfully'                    => __( 'Settings saved successfully', 'retainful' ),
				'failed_to_save_settings'                        => __( 'Failed to save settings', 'retainful' ),
				'show_less'                                      => __( 'Show less', 'retainful' ),
				'learn_more'                                     => __( 'Learn more', 'retainful' ),
				'general_settings_title'                         => __( 'General Settings', 'retainful' ),
				'save_changes_button'                            => __( 'Save Changes', 'retainful' ),
				'cart_sync_settings_description'                 => __( 'Manage cart synchronization and signup form settings', 'retainful' ),
				'marketing_consent_settings_description'         => __( 'Configure email marketing consent options to ensure GDPR compliance', 'retainful' ),
				'phone_consent_settings_description'             => __( 'Configure marketing consent for sending SMS / Text / WhatsApp messages', 'retainful' ),
				'system_configuration'                           => __( 'Advanced Settings', 'retainful' ),
				'ip_addresses_label'                             => __( 'IP Addresses (comma separated)', 'retainful' ),
				'ip_addresses_placeholder'                       => __( '192.168.1.1, 10.0.0.1', 'retainful' ),
				'enter_consent_text'                             => __( 'Enter consent text', 'retainful' ),
				'enter_phone_consent_text'                       => __( 'Enter phone consent text', 'retainful' ),
				'phone_consent_type'                             => __( 'Consent type', 'retainful' ),
				'consent_option'                                 => [
					[
						'label' => __( 'Implicit', 'retainful' ),
						'value' => false,
					],
					[
						'label' => __( 'Explicit', 'retainful' ),
						'value' => true,
					],
				],
				'marketing_consent_position_option'              => [
					[
						'label' => __( 'After Billing Email', 'retainful' ),
						'value' => 'after_billing_email',
					],
					[
						'label' => __( 'Checkout Terms and Conditions', 'retainful' ),
						'value' => 'after_term_and_condition',
					],
				],
				'phone_consent_position_option'                  => [
					[
						'label' => __( 'After Billing Phone', 'retainful' ),
						'value' => 'after_billing_phone',
					],
					[
						'label' => __( 'Checkout Terms and Conditions', 'retainful' ),
						'value' => 'after_term_and_condition',
					],
				],
				'cache_options'                                  => [
					[
						'label' => __( 'WooCommerce Session ( Default)', 'retainful' ),
						'value' => 'woocommerce',
					],
					[
						'label' => __( 'Cookie', 'retainful' ),
						'value' => 'cookie',
					],
				],
				'order_status_options'                           => self::getOrderStatusOptions(),
				'marketing_consent_message_required' => __( 'Marketing consent message is required', 'retainful' ),
				'phone_consent_message_required' => __( 'Phone consent message is required', 'retainful' ),
				'api_key_required' => __('Please enter API key','retainful'),
				'connected_successfully' => __('Connected to Retainful successfully','retainful'),
				'connection_failed' => __('Failed to connect','retainful'),
				'wordpress_settings' => __('WordPress Settings','retainful'),
				'api_key_settings' => __('API Key Settings','retainful'),
				'api_key_settings_description' => __('Enter your Retainful API key to connect your WordPress site','retainful'),
				'wordpress_connected_message' => __('Your site is connected to Retainful.','retainful'),
				'wordpress_disconnected_message' => __('Enter your API key and click Connect to connect to Retainful.','retainful'),
				'wordpress_settings_title' => __('WordPress Settings','retainful'),
			],
		];

		wp_send_json_success( $json );

	}

	/**
	 * Get order status options for the admin UI dropdown (label + value).
	 * Uses the same source as validation (getValidOrderStatuses) so dropdown and save stay in sync.
	 *
	 * @return array List of [ 'label' => string, 'value' => string ] for dropdown.
	 */
	public static function getOrderStatusOptions() {
		$valid_values = AdminCommon::getValidOrderStatuses();
		$statuses     = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : [];
		$options      = [];
		foreach ( $valid_values as $value ) {
			$key   = ( strpos( $value, 'wc-' ) === 0 ) ? $value : 'wc-' . $value;
			$label = isset( $statuses[ $key ] ) ? $statuses[ $key ] : ( isset( $statuses[ $value ] ) ? $statuses[ $value ] : $value );
			$options[] = [
				'label' => $label,
				'value' => $value,
			];
		}
		if ( empty( $options ) ) {
			$options = [
				[ 'label' => __( 'Pending', 'retainful' ), 'value' => 'pending' ],
				[ 'label' => __( 'On Hold', 'retainful' ), 'value' => 'on-hold' ],
				[ 'label' => __( 'Processing', 'retainful' ), 'value' => 'processing' ],
				[ 'label' => __( 'Completed', 'retainful' ), 'value' => 'completed' ],
				[ 'label' => __( 'Refunded', 'retainful' ), 'value' => 'refunded' ],
				[ 'label' => __( 'Cancelled', 'retainful' ), 'value' => 'cancelled' ],
				[ 'label' => __( 'Failed', 'retainful' ), 'value' => 'failed' ],
				[ 'label' => __( 'Expired', 'retainful' ), 'value' => 'expired' ],
			];
		}

		return apply_filters( 'rtfl_order_status_options', $options );
	}
}