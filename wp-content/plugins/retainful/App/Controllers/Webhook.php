<?php

namespace RTFL\App\Controllers;

use RTFL\App\Controllers\Payloads\AbandonedCart;
use RTFL\App\Controllers\Payloads\Category;
use RTFL\App\Controllers\Payloads\Orders;
use RTFL\App\Controllers\Payloads\Products;
use RTFL\App\Controllers\Payloads\ViewedProduct;
use RTFL\App\Helpers\Common;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Dispatch;
use RTFL\App\Helpers\Input;
use RTFL\App\Helpers\Order;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Product;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;

defined( "ABSPATH" ) or exit;

class Webhook implements Controller {
	public static function register() {

		//validate the webhook register
		add_filter( 'woocommerce_webhook_topics', [ self::class, 'addCustomWebhookTopics' ], 10000 );
		add_filter( 'woocommerce_valid_webhook_events', [ self::class, 'addCustomWebhookEvent' ], 10000 );
		add_filter( 'woocommerce_valid_webhook_resources', [ self::class, 'addCustomWebhookResource' ], 10000 );

		// Raise the default webhook failure threshold from 5 to 25.
		// WooCommerce auto-disables webhooks after this many consecutive
		// delivery failures. 5 is too aggressive for transient API issues.
		add_filter( 'woocommerce_max_webhook_delivery_failures', function () {
			return 25;
		} );

		//change payload filters
		//add_filter( 'woocommerce_webhook_payload', [ self::class, 'changeWebhookPayload' ], 10, 4 );
		add_filter( 'woocommerce_webhook_http_args', [ self::class, 'changeWebhookPayload' ], 11, 3 );
		add_filter( 'woocommerce_webhook_http_args', [ self::class, 'changeWebHookHeader' ], 10, 3 );
		add_filter( 'woocommerce_webhook_should_deliver', [ Products::class, 'shouldDeliverProductWebhook' ], 10, 4 );

		//category webhook trigger
		add_action( 'created_product_cat', function ( $term_id, $taxonomy ) {
			self::categoryWebhookTrigger( 'updated', $term_id, $taxonomy );
		}, 10, 2 );
		add_action( 'edited_product_cat', function ( $term_id, $taxonomy ) {
			self::categoryWebhookTrigger( 'updated', $term_id, $taxonomy );
		}, 10, 2 );
		add_action( 'delete_product_cat', function ( $term_id, $taxonomy ) {
			self::categoryWebhookTrigger( 'deleted', $term_id, $taxonomy );
		}, 10, 2 );
		add_action( 'retainful_category', [ self::class, 'categoryWebhookDelivery' ] );

		// Product Triggers
		/*foreach ( Products::getHooks( 'product.created' ) as $hook ) {
			add_action( $hook, [ self::class, 'scheduleProductCreateSync' ] );
		}
		add_action('transition_post_status',function($new_status, $old_status, $post){
			if($post->post_type === 'product' && $new_status === 'publish' && $old_status !== 'publish'){
				self::scheduleProductCreateSync($post->ID);
			}
		},10,3);*/

		foreach ( Products::getHooks( 'product.updated' ) as $hook ) {
			add_action( $hook, [ self::class, 'scheduleProductUpdateSync' ] );
		}

		foreach ( Products::getHooks( 'product.deleted' ) as $hook ) {
			add_action( $hook, [ self::class, 'scheduleProductDeleteSync' ] );
		}
		add_action( 'retainful_product_created_sync', [ self::class, 'handleProductSync' ], 10 );
		add_action( 'retainful_product_updated_sync', [ self::class, 'handleProductSync' ], 10 );
		add_action( 'retainful_product_deleted_sync', [ self::class, 'handleProductDeleteSync' ] );

		//Track Product
		add_action( 'retainful_track_product_viewed', [ self::class, 'productTrackWebhookDelivery' ], 10 );
		add_action( 'wp_ajax_rtfl_track_product_viewed',        [ self::class, 'handleProductViewedTracking' ] );
		add_action( 'wp_ajax_nopriv_rtfl_track_product_viewed', [ self::class, 'handleProductViewedTracking' ] );

		

		//Track cart
		add_action( 'retainful_checkout_started_sync', [ self::class, 'abandonedCartTrackWebhookTrigger' ] );


		//trigger the order status change
		add_action( 'retainful_order_status_change', [ self::class, 'deliverOrderStatusWebHook' ] );
	}

	/**
	 * Periodic health check: re-enable any Retainful webhooks that
	 * WooCommerce auto-disabled after consecutive delivery failures,
	 * and reset their failure counters so they get a fresh start.
	 *
	 * Scheduled via Action Scheduler (daily) from Route::init().
	 */
	public static function webhookHealthCheck() {
		$webhooks = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
		if ( empty( $webhooks ) || ! is_array( $webhooks ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		foreach ( $webhooks as $topic => $webhook_id ) {
			if ( empty( $webhook_id ) ) {
				continue;
			}
			$webhook = wc_get_webhook( $webhook_id );
			if ( empty( $webhook ) || ! Util::isMethodExists( $webhook, 'get_status' ) ) {
				continue;
			}
			if(in_array($topic,['category.retainful_created','retainful_product.retainful_created'])){//$webhook->get_topic() === 'retainful_product.retainful_created'
				$webhook->delete();
				unset($webhooks[$topic]);
				$options = Settings::getRetainfulPluginOption();
				$options['webhooks'] = $webhooks;
				Settings::updateRetainfulOptionSettings($options);
				continue;
			}
			if ( $webhook->get_status() !== 'active' ) {
				// Re-enable the webhook.
				$webhook->set_status( 'active' );
				if(Util::isMethodExists($webhook,'set_failure_count')){
					$webhook->set_failure_count(0);
				}
				$webhook->save();

				Settings::logMessage(
					sprintf( 'Re-enabled auto-disabled webhook #%d (topic: %s) and reset failure count.', $webhook_id, $topic ),
					'webhook_health_check'
				);
			}
		}
	}

	public static function topics() {
		$webhook_names = [
			//'retainful_product.retainful_created' => __( 'Retainful Product Created', 'retainful' ),
			'retainful_product.retainful_updated' => __( 'Retainful Product Updated', 'retainful' ),
			'retainful_product.retainful_deleted' => __( 'Retainful Product Deleted', 'retainful' ),
			'retainful_product.retainful_viewed'  => __( 'Retainful Product viewed', 'retainful' ),

			//'category.retainful_created'          => __( 'Retainful Category Created', 'retainful' ),
			'category.retainful_deleted'          => __( 'Retainful Category Deleted', 'retainful' ),

			//order sync webhook
			'checkout.retainful_started'          => __( 'Retainful checkout started', 'retainful' ),
			'retainful_order.retainful_placed'    => __( 'Retainful Order Placed', 'retainful' ),
			'retainful_order.retainful_fulfilled' => __( 'Retainful Order Fulfilled', 'retainful' ),
			'retainful_order.retainful_paid'      => __( 'Retainful Order Paid', 'retainful' ),
			'retainful_order.retainful_cancelled' => __( 'Retainful Order Status Cancelled', 'retainful' ),
			'retainful_order.retainful_refunded'  => __( 'Retainful Order Status Refunded', 'retainful' )
		];

		return apply_filters( 'retainful_webhook_topics', $webhook_names );
	}

	public static function changeWebHookHeader( $http_args, $order_id, $webhook_id ) {
		if ( $webhook_id <= 0 || ! class_exists( 'WC_Webhook' ) || ! Settings::hasWebhookId( $webhook_id ) ) {
			return $http_args;
		}
		try {
			$webhook  = new \WC_Webhook( $webhook_id );
			$resource = Util::isMethodExists( $webhook, 'get_resource' ) ? $webhook->get_resource() : '';
			if ( empty( $resource ) ) {
				return $http_args;
			}
			switch ( $resource ) {
				case 'checkout':
					$http_args = AbandonedCart::changeWebhookHeader( $http_args, $order_id, $webhook_id, $resource );
					break;
				case 'order':
				case 'retainful_order':
					$http_args = Orders::changeWebhookHeader( $http_args, $order_id, $webhook_id, $resource );
					break;
				case 'product':
				case 'retainful_product':
					$http_args = Products::changeWebhookHeader( $http_args, $order_id, $webhook_id, $resource );
					break;
				case 'category':
					$http_args = Category::changeWebhookHeader( $http_args, $order_id, $webhook_id, $resource );
					break;
				default:
			}
		} catch ( \Exception $e ) {

		}

		return $http_args;
	}

	public static function addCustomWebhookEvent( $events ) {
		$new_events = [
			'retainful_created',
			'retainful_updated',
			'retainful_deleted',
			'retainful_cancelled',
			'retainful_fulfilled',
			'retainful_paid',
			'retainful_refunded',
			'retainful_placed',
			'retainful_started',
			'retainful_viewed',
		];

		return array_merge( $events, $new_events );

	}

	public static function addCustomWebhookResource( $resources ) {
		return array_merge( $resources, [ 'category', 'checkout', 'retainful_product', 'retainful_order' ] );
	}

	public static function addCustomWebhookTopics( $topics ) {
		$new_topics = [
			// Product webhooks
			'retainful_product.retainful_created' => __( 'Retainful Product Created', 'retainful' ),
			'retainful_product.retainful_updated' => __( 'Retainful Product Updated', 'retainful' ),
			'retainful_product.retainful_deleted' => __( 'Retainful Product Deleted', 'retainful' ),
			'retainful_product.retainful_viewed'  => __( 'Retainful Product Viewed', 'retainful' ),
			//
			'category.retainful_created'          => __( 'Retainful Category Created', 'retainful' ),
			'category.retainful_deleted'          => __( 'Retainful Category Deleted', 'retainful' ),


			//order sync webhook
			'checkout.retainful_started'          => __( 'Retainful checkout started', 'retainful' ),
			'retainful_order.retainful_placed'    => __( 'Retainful Order Placed', 'retainful' ),
			'retainful_order.retainful_fulfilled' => __( 'Retainful Order Fulfilled', 'retainful' ),
			'retainful_order.retainful_paid'      => __( 'Retainful Order Paid', 'retainful' ),
			'retainful_order.retainful_cancelled' => __( 'Retainful Order Status Cancelled', 'retainful' ),
			'retainful_order.retainful_refunded'  => __( 'Retainful Order Status Refunded', 'retainful' )
		];

		return array_merge( $topics, $new_topics );
	}

	public static function getWebhookUrls( $received_webhook_urls ) {
		if ( empty( $received_webhook_urls ) || ! is_array( $received_webhook_urls ) ) {
			return [];
		}
		/*'product.retainful_created'  => __( 'Retainful Product Created', 'retainful' ),
			'product.retainful_updated'  => __( 'Retainful Product Updated', 'retainful' ),
			'product.retainful_deleted'  => __( 'Retainful Product Deleted', 'retainful' ),
			'product.retainful_viewed'   => __( 'Retainful Product Viewed', 'retainful' ),*/

		$mapping      = [
			'retainful_product.retainful_created' => 'product.created',
			'retainful_product.retainful_updated' => 'product.updated',
			'retainful_product.retainful_deleted' => 'product.deleted',
			'retainful_product.retainful_viewed'  => 'product.viewed',
			'category.retainful_created'          => 'category.created',
			'category.retainful_deleted'          => 'category.deleted',
			'checkout.retainful_started'          => 'checkout.started',
			'retainful_order.retainful_placed'    => 'order.placed',
			'retainful_order.retainful_fulfilled' => 'order.fulfilled',
			'retainful_order.retainful_paid'      => 'order.paid',
			'retainful_order.retainful_cancelled' => 'order.cancelled',
			'retainful_order.retainful_refunded'  => 'order.refunded',
		];
		$webhook_urls = [];
		foreach ( self::topics() as $topic => $name ) {
			if ( ! isset( $mapping[ $topic ] ) ) {
				continue;
			}
			$webhook_urls[ $topic ] = esc_url_raw( trim( $received_webhook_urls[ $mapping[ $topic ] ] ) );
		}

		return $webhook_urls;
	}
	public static function getWebhookEventTopics( $event_type = '' ) {
		$mapping = [
			'retainful_product.retainful_created' => 'product.created',
			'retainful_product.retainful_updated' => 'product.updated',
			'retainful_product.retainful_deleted' => 'product.deleted',
			'retainful_product.retainful_viewed'  => 'product.viewed',
			'category.retainful_created'          => 'category.created',
			'category.retainful_deleted'          => 'category.deleted',
			'checkout.retainful_started'          => 'checkout.started',
			'retainful_order.retainful_placed'    => 'orders.placed',
			'retainful_order.retainful_fulfilled' => 'orders.fulfilled',
			'retainful_order.retainful_paid'      => 'orders.paid',
			'retainful_order.retainful_cancelled' => 'orders.cancelled',
			'retainful_order.retainful_refunded'  => 'orders.refunded',
		];

		if ( empty( $event_type ) ) {
			return $mapping;
		}

		if ( isset( $mapping[ $event_type ] ) ) {
			return $mapping[ $event_type ];
		}
		return null;
	}


	public static function categoryWebhookDelivery( $args ) {
		$term_id = $args['term_id'] ?? 0;
		$action  = $args['action'] ?? '';
		if ( empty( $term_id ) || ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		// Map 'updated' action to 'created' since both use the same webhook topic
		$topic_action = ( $action === 'updated' ) ? 'retainful_created' : 'retainful_' . $action;
		$topics       = [ 'category.' . $topic_action ];

		// Custom topic matcher for category webhooks
		$topic_matcher = function ( $webhook_topic, $expected_topic ) use ( $topic_action ) {
			return strpos( $webhook_topic, 'category' ) !== false && $webhook_topic === "category.{$topic_action}";
		};

		Dispatch::deliverWebhook( $topics, $args, $topic_matcher );
	}

	public static function categoryWebhookTrigger( $action, $term_id, $taxonomy ) {
		// Map 'updated' action to 'created' since both use the same webhook topic
		$webhook_action = ( $action === 'updated' ) ? 'retainful_created' : 'retainful_' . $action;
		$webhooks       = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
		if ( ! empty( $webhooks ) && ! empty( $webhooks[ 'category.' . $webhook_action ] ) ) {
			$webhook        = wc_get_webhook( $webhooks[ 'category.' . $webhook_action ] );
			$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
			if ( $webhook_status !== 'active' ) {
				return;
			}
		}

		$action_args = [
			'args' => [
				'term_id' => $term_id,
				'action'  => $action
			]
		];

		$callback = function ( $args ) {
			self::categoryWebhookDelivery( $args['args'] ?? [] );
		};

		Dispatch::dispatchAction( 'retainful_category', $action_args, $callback, 5*60, false );// wait 5 minutes, then all updated data sync once
	}

	public static function changeWebhookPayload( $http_args, $args, $webhook_id ) {
		if ( $webhook_id <= 0 || ! class_exists( 'WC_Webhook' ) || ! Settings::hasWebhookId( $webhook_id ) ) {
			return $http_args;
		}
		$webhook = function_exists( 'wc_get_webhook' ) ? wc_get_webhook( $webhook_id ) : '';
		if ( empty( $webhook ) ) {
			return $http_args;
		}
		$resource = Util::isMethodExists( $webhook, 'get_resource' ) ? $webhook->get_resource() : '';
		$topic    = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
		try {
			switch ( $resource ) {
				case 'retainful_product':
					if ( $topic == 'retainful_product.retainful_viewed' ) {
						$http_args['body'] = ViewedProduct::getModifiedPayLoadData( $args, $webhook_id );
					} else if ( $topic == 'retainful_product.retainful_deleted' ) {
						$http_args['body'] = trim( wp_json_encode( [ 'id' => $args['product_id'] ?? 0 ] ) );
					} else {
						$http_args['body'] = trim( wp_json_encode( Products::getModifiedPayLoadData( $args, $webhook_id ) ) );
					}
					Settings::logMessage( 'Product ' . $topic . ' payload: ' . $http_args['body'] );
					break;
				case 'category':
					$http_args['body'] = trim( wp_json_encode( Category::getModifiedPayLoadData( $args, $webhook_id ) ) );
					Settings::logMessage( 'Category ' . $topic . ' payload: ' . $http_args['body'] );
					break;
				case 'checkout':
					$http_args['body'] = AbandonedCart::getModifiedPayLoadData( $args, $webhook_id );
					Settings::logMessage( 'Checkout ' . $topic . ' payload: ' . $http_args['body'] );
					break;
				case 'retainful_order':
					$http_args['body'] = trim( wp_json_encode( Orders::getModifiedPayLoadData( $args, $webhook_id ) ) );
					Settings::logMessage( 'Order ' . $topic . ' payload: ' . $http_args['body'] );
			}
		} catch ( \Exception $exception ) {

		}

		return $http_args;
	}

	/*public static function changeWebhookPayload( $payload, $resource, $resource_id, $webhook_id ) {
		Settings::logMessage( 'Change Payload Called' );
		// Return original payload if resource is empty
		if ( empty( $resource ) ) {
			return $payload;
		}

		try {
			switch ( $resource ) {
				case 'category'    :
					$payload = Category::changePayloadData( $payload, $resource, $resource_id, $webhook_id );
					break;
				case 'retainful_product':
					$webhook = function_exists( 'wc_get_webhook' ) ? wc_get_webhook( $webhook_id ) : '';
					if ( empty( $webhook ) ) {
						Settings::logMessage( 'Webhook not found for ID: ' . $webhook_id, 'Product change payload' );

						return $payload;
					}
					Settings::logMessage( $payload, 'Product income payload:' );
					$topic = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
					if ( $topic == 'product.retainful_viewed' ) {
						$payload = ViewedProduct::changePayloadData( $payload, $resource, $resource_id, $webhook_id );
					} else {
						$payload = Products::changePayloadData( $payload, $resource, $resource_id, $webhook_id );
					}
					Settings::logMessage( $payload, 'Product:' . $topic );
					break;
				case 'checkout':
					$payload = AbandonedCart::changePayloadData( $payload, $resource, $resource_id, $webhook_id );
					break;
				case 'order':
					$payload = Orders::changePayloadData( $payload, $resource, $resource_id, $webhook_id );
					break;
			}
		} catch ( \Exception $e ) {
			Settings::logMessage( $e->getMessage(), 'error in generate yuko payload' );
		}

		return $payload;
	}*/


	public static function registerWebhooks( $webhook_url, $secret_key ) {
		if ( empty( $webhook_url ) || empty( $secret_key ) ) {
			return [];
		}
		$webhooks = [];
		foreach ( self::topics() as $topic => $name ) {
			$webhook_id = self::registerOrderCreatedWebhook( $topic, $webhook_url, $secret_key );
			if ( empty( $webhook_id ) ) {
				self::deletePreviousWebhooksForThisOrganization( $secret_key );

				return [];
			}
			$webhooks[ $topic ] = $webhook_id;
		}

		return array_filter( $webhooks );
	}


	public static function registerOrderCreatedWebhook( $topic, $webhook_url, $secret_key ) {
		if ( ! class_exists( 'WC_Webhook' ) || empty( $topic ) || empty( $webhook_url ) || empty( $secret_key ) ) {
			return 0; // Exit if WooCommerce is not active.
		}

		global $wpdb;
		$webhook_id = self::getWebhookID( $topic );
		if ( ! empty( $webhook_id ) ) {
			return $webhook_id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking webhook existence before creation
		$existing_id = $wpdb->get_var(
			$wpdb->prepare( "SELECT webhook_id FROM {$wpdb->prefix}wc_webhooks WHERE topic = %s AND delivery_url =%s", $topic, $webhook_url )
		);
		if ( ! empty( $existing_id ) && $existing_id > 0 ) {
			return absint( $existing_id ); // Webhook already exists for this topic.
		}

		// Create a new webhook.
		$webhook       = new \WC_Webhook();
		$webhook_topic = self::topics();
		$webhook->set_name( $webhook_topic[ $topic ] ); // Set the webhook name.
		$webhook->set_user_id( get_current_user_id() ); //set the current user_id
		$webhook->set_status( 'active' ); // Can be 'active', 'paused', or 'disabled'.
		$webhook->set_topic( $topic ); // Define the event topic.
		$webhook->set_delivery_url( $webhook_url[ $topic ] ); // Set your delivery URL.
		$webhook->set_secret( $secret_key ); // Optional: Set a secret key for validation.
		$webhook->set_api_version( 2 ); // Set the WooCommerce REST API version.

		return $webhook->save(); // Save the webhook.
	}

	public static function getWebhookID( $topic ) {
		$data = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
		if ( empty( $data ) || ! is_array( $data ) ) {
			return null;
		}

		return ! empty( $data[ $topic ] ) ? $data[ $topic ] : '';
	}

	public static function deletePreviousWebhooksForThisOrganization( $secret_key ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deleting webhooks by secret key, uses wpdb->delete with prepared values
		return $wpdb->delete( "{$wpdb->prefix}wc_webhooks", [ 'secret' => $secret_key ] );
	}

	/**
	 * AJAX: track a "product viewed" event for an identified customer.
	 *
	 * Replaces the old template_redirect + Action Scheduler approach.
	 * This AJAX call IS the async delivery — no extra scheduling needed.
	 */
	public static function handleProductViewedTracking(): void {
		// 1. Security
		if ( ! \RTFL\App\Helpers\Common::verifyNonce( Input::get( 'nonce', '' ), 'rtfl-cart-sync' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed.', 'retainful' ) ], 403 );
		}
		$isEnabled = (bool)Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_product_view' );
		if( ! $isEnabled ) {
			wp_send_json_error( [ 'message' => __( 'Product View track disabled.', 'retainful' ) ], 403 );
		}

		// 2. Input validation
		$product_id = absint( Input::get( 'product_id', 0 ) );
		$email      = sanitize_email( Input::get( 'email', '' ) );

		if ( ! $product_id || ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'retainful' ) ], 400 );
		}

		// 3. Check webhook is configured and active before doing any work
		$webhooks   = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
		$webhook_id = $webhooks['retainful_product.retainful_viewed'] ?? 0;
		if ( empty( $webhook_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			wp_send_json_success( [ 'message' => 'Webhook not configured.' ] );
		}
		$webhook = wc_get_webhook( $webhook_id );
		if ( empty( $webhook ) || $webhook->get_status() !== 'active' ) {
			wp_send_json_success( [ 'message' => 'Webhook inactive.' ] );
		}

		// Step 3: Get or create the track product cookie ID
		$track_product_cookie_id = ViewedProduct::getTrackProductCookieID( $email );
		if ( empty( $track_product_cookie_id ) ) {
			wp_send_json_success( [ 'message' => 'Track key invalid.' ] );
		}

		// Step 4: Set the viewed product data
		ViewedProduct::setTrackProduct( $track_product_cookie_id, (int) $product_id, $email );

		$action_args = [ 'args' => [ /*'product_id' => (int) $product_id,*/ "session_id" => $track_product_cookie_id] ];
		$callback    = function ( $action_args ) {
			self::productTrackWebhookDelivery( $action_args['args'] ?? [] );
		};

		// Step 6: Create scheduled action to deliver the webhook
		$dedupe_key = 'rtfl_viewed_' . $track_product_cookie_id;
		if ( get_transient( $dedupe_key ) ) {
			wp_send_json_success( [ 'message' => 'Track product updated.' ] );
		}

		set_transient( $dedupe_key, 1, apply_filters( RTFL_PLUGIN_PREFIX.'viewed_product_dispatch_dedup_minutes', (2*24*60) ) * 60 );
		Dispatch::dispatchAction( 'retainful_track_product_viewed', $action_args, $callback, 300, false );
		wp_send_json_success( [ 'message' => 'Tracked.' ] );
	}

	/**
	 * Get a stable session UUID for this customer for today.
	 * Reuses the same UUID across multiple product views in the same day,
	 * so the SaaS side sees one session with multiple products rather than
	 * N separate sessions.
	 */
	private static function getOrCreateViewedProductSessionId( string $email ): string {
		$key      = RTFL_PLUGIN_PREFIX . 'pv_session_' . md5( $email . gmdate( 'Y-m-d' ) );
		$existing = get_transient( $key );
		if ( $existing ) {
			return $existing;
		}
		$session_id = \RTFL\App\Helpers\Platform::generateUuid();
		set_transient( $key, $session_id, DAY_IN_SECONDS );
		return $session_id;
	}

	/**
	 * Merge the newly-viewed product into the session's running product list.
	 * Increments viewed_count if the product was already seen this session.
	 */
	private static function mergeProductIntoSession( string $session_id, string $email, array $new_product ): array {
		// Read existing session payload (if customer viewed products earlier today)
		$existing = Platform::getTransient( $session_id );
		$products = ( is_array( $existing ) && isset( $existing['products'] ) )
			? $existing['products']
			: [];

		$variant_id = $new_product['variantId'] ?? 0;
		$found      = false;
		foreach ( $products as &$p ) {
			if ( isset( $p['variantId'] ) && (int) $p['variantId'] === (int) $variant_id ) {
				$p['viewed_count'] = ( (int) ( $p['viewed_count'] ?? 1 ) ) + 1;
				$p['viewedAt']     = current_time( 'Y-m-d H:i:s' );
				$found             = true;
				break;
			}
		}
		unset( $p );

		if ( ! $found ) {
			$products[] = $new_product;
		}

		$payload = \RTFL\App\Controllers\Payloads\ViewedProduct::buildPayloadData(
			$session_id,
			$email,
			[ 'products' => $products ]
		);

		// Persist merged session (extends TTL on each new view — sessions last 24 h from last activity)
		Platform::setTransient( $session_id, $payload, DAY_IN_SECONDS );

		return $payload;
	}

	public static function scheduleProductCreateSync( $product_id ) {
		$topic   = 'retainful_product.retainful_created';
		$payload = Products::getProductSyncActionData( $topic, $product_id );
		if ( empty( $payload ) ) {
			return;
		}

		$callback = function ( $payload ) {
			self::handleProductSync( $payload['args'] ?? [] );
		};

		// Step 6: Create scheduled action to deliver the webhook
		Dispatch::dispatchAction( 'retainful_product_created_sync', $payload, $callback, 10, false );
	}

	public static function scheduleProductUpdateSync( $product_id ) {
		static $scheduled_products = [];

		$parent_id = Products::getParentProductId( $product_id );
		if ( isset( $scheduled_products[ $parent_id ] ) ) {
			return;
		}
		$scheduled_products[ $parent_id ] = true;

		$topic   = 'retainful_product.retainful_updated';
		$payload = Products::getProductSyncActionData( $topic, $product_id );
		if ( empty( $payload ) ) {
			return;
		}
		$callback = function ( $payload ) {
			self::handleProductSync( $payload['args'] ?? [] );
		};

		// Step 6: Create scheduled action to deliver the webhook
		Dispatch::dispatchAction( 'retainful_product_updated_sync', $payload, $callback, 5*60 ); // wait 5 minutes, all updated product data sync once.
	}

	public static function scheduleProductDeleteSync( $product_id ) {
		$topic   = 'retainful_product.retainful_deleted';
		$payload = Products::getProductSyncActionData( $topic, $product_id );
		if ( empty( $payload ) ) {
			return;
		}
		$callback = function ( $payload ) {
			self::handleProductDeleteSync( $payload['args'] ?? [] );
		};

		// Step 6: Create scheduled action to deliver the webhook
		Dispatch::dispatchAction( 'retainful_product_deleted_sync', $payload, $callback );
	}

	public static function handleProductDeleteSync( $payload ) {
		$product_id = $payload['product_id'] ?? '';
		$webhook_id = $payload['webhook_id'] ?? '';
		if ( empty( $product_id ) || empty( $webhook_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		$webhook        = wc_get_webhook( $webhook_id );
		$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
		if ( $webhook_status !== 'active' ) {
			return;
		}
		$topic = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
		if ( empty( $topic ) || ! in_array( $topic, [ 'retainful_product.retainful_deleted' ] ) ) {
			return;
		}
		$topics = [ $topic ];
		Dispatch::deliverWebhook( $topics, $payload );
	}

	public static function handleProductSync( $payload ) {
		$product_id = $payload['product_id'] ?? '';
		$webhook_id = $payload['webhook_id'] ?? '';
		if ( empty( $product_id ) || empty( $webhook_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			Settings::logMessage( 'Product Sync: Missing product_id or webhook_id or wc_get_webhook function not found.', 'product_sync_error' );

			return;
		}

		$webhook        = wc_get_webhook( $webhook_id );
		$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
		if ( $webhook_status !== 'active' ) {
			Settings::logMessage( 'Product Sync: Webhook is not active.', 'product_sync_error' );

			return;
		}
		$topic = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
		if ( empty( $topic ) || ! in_array( $topic, [
				'retainful_product.retainful_created',
				'retainful_product.retainful_updated'
			] ) ) {
			Settings::logMessage( 'Product Sync: Invalid webhook topic.', 'product_sync_error' );

			return;
		}

		$product = Product::getProduct( $product_id );
		if ( empty( $product ) ) {
			Settings::logMessage( 'Product Sync: Product not found for ID ' . $product_id, 'product_sync_error' );

			return;
		}


		$topics = [ $topic ];
		Dispatch::deliverWebhook( $topics, $payload );
	}

	public static function productTrackWebhookDelivery( $payload, $is_direct = false ) {
		$isEnabled = (bool)Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_product_view' );
		if( ! $isEnabled ) {
			return;
		}
		//$product_id = $payload['product_id'] ?? '';
		$session_id = $payload['session_id'] ?? '';
		if ( empty( $session_id ) || ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		$topics = [ 'retainful_product.retainful_viewed' ];

		// Store session_id temporarily for payload filter to retrieve
		// Key includes product_id to avoid conflicts with concurrent requests
		$webhooks = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );

		if ( empty( $webhooks ) || ! is_array( $webhooks ) || empty( $webhooks['retainful_product.retainful_viewed'] ) ) {
			return;
		}

		$webhook_id    = $webhooks['retainful_product.retainful_viewed'];
		$transient_key = 'rtfl_product_viewed_session_' . $webhook_id;
		$expiry        = 300; // 5 minutes - enough time for webhook to process

		// Store session_id in transient for payload filter to retrieve
		Platform::setTransient( $transient_key, $session_id, $expiry );
		// Custom topic matcher for product viewed webhooks
		$topic_matcher = function ( $webhook_topic, $expected_topic ) {
			return strpos( $webhook_topic, 'retainful_product' ) !== false && $webhook_topic === "retainful_product.retainful_viewed";
		};
		Dispatch::deliverWebhook( $topics, $payload, $topic_matcher );
	}

	/**
	 * Re-entrancy guard for syncCart(). syncCart() is hooked to
	 * woocommerce_cart_updated, but its own body accesses WC()->cart
	 * (via the abandoned cart payload build) which calls
	 * WC_Cart::calculate_totals() — and that fires
	 * woocommerce_cart_updated again. Without this guard the inner
	 * call runs the entire pipeline a second time, doubling
	 * transient writes and creating a small race window between the
	 * two writes for the same cart.
	 *
	 * @var bool
	 */
	private static $sync_cart_running = false;

	/**
	 * Core cart sync logic that can be called from both AJAX and PHP hooks.
	 *
	 *
	 * @return void Returns true on success, false on failure, or void if called from AJAX.
	 */
	public static function syncCart() {
		// Skip on third-party requests that are not Retainful's own.
		// We previously only checked wp_doing_ajax(), which left a
		// blind spot for REST API requests because REST does not set
		// DOING_AJAX. WooCommerce Blocks (cart, checkout, coupon) and
		// many search/filter plugins use REST endpoints that touch
		// WC()->cart, which would otherwise fan out into the full
		// syncCart pipeline on every concurrent request and reproduce
		// the FiboSearch-style "Premature end of script headers"
		// 500s under load. REST requests are skipped entirely
		// because Retainful's own cart-sync flow does not go via
		// REST.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		$is_ajax = false;
		if(function_exists('wp_doing_ajax') && wp_doing_ajax()) {
			$current_ajax_action = Input::get('action', '');
			if(empty($current_ajax_action) || !in_array($current_ajax_action, ['rnoc_track_user_data'])) {
				return;
			}
			$is_ajax = true;
		}
		if ( ! function_exists( 'wc_get_webhook' ) || ! function_exists( 'as_next_scheduled_action' ) || ! function_exists( 'as_schedule_single_action' ) ) {
			if($is_ajax){
				wp_send_json_success( [
					'message' => __( 'Webhook/Scheduled action function is not available', 'retainful' )
				] );
			}
			return;
		}

		// Re-entrancy guard. The pipeline below accesses WC()->cart
		// which can trigger another woocommerce_cart_updated and so
		// recursively call syncCart on the same request. Bail out
		// of the inner call so we only run the pipeline once.
		if ( self::$sync_cart_running ) {
			if($is_ajax){
				wp_send_json_success( [
					'message' => __( 'Cart sync still running', 'retainful' )
				] );
			}
			return;
		}
		self::$sync_cart_running = true;

		try {
			$webhooks = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
			if ( ! empty( $webhooks ) && ! empty( $webhooks['checkout.retainful_started'] ) ) {
				$webhook        = wc_get_webhook( $webhooks['checkout.retainful_started'] );
				$webhook_id     = Util::isMethodExists( $webhook, 'get_id' ) ? $webhook->get_id() : '';
				$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
				if ( empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || $webhook_status !== 'active' ) {
					if($is_ajax) {
						wp_send_json_success( [
							'message' => __( 'Webhook is not active', 'retainful' )
						] );
					}
					return;
				}
			}

			// Priority 1: Get email from checkout field (billing_email)
			$email = '';
			if ( function_exists( 'WC' ) && isset( WC()->checkout ) && Util::isMethodExists( WC()->checkout, 'get_value' ) ) {
				$email = WC()->checkout->get_value( 'billing_email' );
			}
			// Check if this is an AJAX request for tracking user data
			$ajax_action = wp_doing_ajax() ? Input::get( 'action', '' ) : '';
			if ( empty( $email ) && $ajax_action === 'rnoc_track_user_data' ) {
				$retainful_nonce = Input::get( 'nonce', '' );
				if ( ! \RTFL\App\Helpers\Common::verifyNonce( $retainful_nonce, 'rtfl-cart-sync' ) ) {
					wp_send_json_error( [
						'message' => __( 'Security check failed', 'retainful' )
					] );
				}
				$email = Input::get( 'billing_email', '' );
				$is_buyer_accept_sms = Input::get( 'sms_consent', '' );
				$is_buyer_accept_marketing = Input::get( 'allow_gdpr', '' );
				$billing_email      = Input::get( 'billing_email', '' );
				$billing_phone      = Input::get( 'billing_phone', '' );
				$billing_first_name = Input::get( 'billing_first_name', '' );
				$billing_last_name  = Input::get( 'billing_last_name', '' );
				$session = Settings::getStorage();
				if ( ! empty( $billing_first_name ) ) {
					$session->set( 'rtfl_customer_first_name', $billing_first_name );
				}
				if ( ! empty( $billing_last_name ) ) {
					$session->set( 'rtfl_customer_last_name', $billing_last_name );
				}
				if ( ! empty( $billing_phone ) ) {
					$session->set( 'rtfl_customer_phone', $billing_phone );
				}
				if ( ! empty( $billing_email ) && is_email( $billing_email ) ) {
					$session->set( 'rtfl_customer_email', $billing_email );
				}
				
				if(!empty($is_buyer_accept_sms)){
					$session->set( 'is_buyer_accepting_sms_marketing', $is_buyer_accept_sms );
				}
				if(!empty($is_buyer_accept_marketing)){
					$session->set( 'is_buyer_accepting_marketing', $is_buyer_accept_marketing );
				}
				if ( ! empty( $email ) && is_email( $email ) ) {
					Customer::setCustomerEmail( $email );
				}
				
			}

			// Priority 2: Get email from customer billing email
			if ( empty( $email ) && function_exists( 'WC' ) && isset( WC()->customer ) && Util::isMethodExists( WC()->customer, 'get_billing_email' ) ) {
				$email = WC()->customer->get_billing_email();
			}

			// Priority 3: Get email from logged-in user
			if ( empty( $email ) && function_exists( 'wp_get_current_user' ) ) {
				$current_user = wp_get_current_user();
				$email        = ! empty( $current_user->user_email ) ? $current_user->user_email : '';
			}

			// Priority 4: Get email from cookie data (for non-logged-in users)
			if ( empty( $email ) ) {
				$email = Common::getGuestEmail();
			}
			$is_valid_cart_to_track = AbandonedCart::isValidCartToTrack();
			// Explicit parentheses to fix operator-precedence bug.
			// Previously && bound tighter than ||, so needToTrackCart()
			// was ALWAYS evaluated on non-AJAX paths (every page load).
			$is_ajax_track    = ( ! empty( $email ) && wp_doing_ajax() && $ajax_action === 'rnoc_track_user_data' );
			$is_need_to_track = $is_ajax_track || (!empty($email) && !wp_doing_ajax());
			if ( ! $is_valid_cart_to_track || ! $is_need_to_track ) {
				if($is_ajax) {
					wp_send_json_success( [
						'message' => __( 'Cart is not valid to track', 'retainful' )
					] );
				}
				return;
			}

			if ( empty( $email ) || ! is_email( $email ) ) {
				if($is_ajax) {
					wp_send_json_success( [
						'message' => __( 'Email is not valid', 'retainful' )
					] );
				}
				return;
			}

			$track_id  = AbandonedCart::getAbandonedCartCookieId( $email );
			$header_id = AbandonedCart::getSyncHeaderId( $email );

			if ( empty( $track_id ) || empty( $header_id ) ) {
				if($is_ajax) {
					wp_send_json_success( [
						'message' => __( 'Track ID or header ID is not valid', 'retainful' )
					] );
				}
				return;
			}

			$cart_token = AbandonedCart::getCartToken();
			AbandonedCart::setAbandonedCartData( $track_id, $email, $cart_token );
			AbandonedCart::setHeaderData( $header_id);

			// Dispatch cart sync (handles both direct and scheduled sync) via dispatch function
			$action_args = [
				'args' => [
					'track_id'      => $track_id,
					'cart_token'    => $cart_token,
					'email'         => $email,
					'header_id'     => $header_id
				]
			];

			$callback = function ( $args ) {
				/*if ( is_array( $args ) ) {
					$track_id   = $args['track_id'] ?? '';
					$cart_token = $args['cart_token'] ?? '';
					$email      = $args['email'] ?? '';
					$header_id  = $args['header_id'] ?? '';
					$time       = $args['schedule_time'] ?? time();
					self::abandonedCartTrackWebhookTrigger( $track_id, $cart_token, $email, $header_id, $time );
				}*/
				self::abandonedCartTrackWebhookTrigger( $args['args'] ?? [] );
			};

			$sync_result = Dispatch::dispatchAction(
				'retainful_checkout_started_sync',
				$action_args,
				$callback,
				60, // 10 * 10 seconds delay
				false
			);

			if($is_ajax) {
				wp_send_json_success( [
					'message' => __( 'Cart sync completed successfully', 'retainful' )
				] );
			}
			return;
			/*if (
				wp_doing_ajax()
				&& $ajax_action === 'rnoc_track_user_data'
				&& ! empty( $sync_result['success'] )
			) {
				wp_send_json_success(
					[
						'message' => 'User data updated successfully.',
					]
				);
			}

			return $sync_result['success'];*/
		} catch ( \Exception $e ) {
			Settings::logMessage( $e->getMessage(), 'cart_sync_error' );
			if($is_ajax) {
				wp_send_json_success( [
					'message' => $e->getMessage()
				] );
			}
			return;
		} finally {
			// Always release the re-entrancy guard so a subsequent
			// hook in the same request can run syncCart again.
			// Note: this finally does not run when wp_send_json_*
			// exits the script, but in those cases the request is
			// over so the static flag does not matter.
			self::$sync_cart_running = false;
		}
	}


	/**
	 * AJAX handler for cart sync.
	 *
	 * @return void
	 */
	public static function scheduleCartSync() {
//		self::syncCart( true );
	}


	public static function abandonedCartTrackWebhookTrigger( $args ) {
		$track_id   = $args['track_id'] ?? '';
		$email      = $args['email'] ?? '';
		$cart_token = $args['cart_token'] ?? '';
		$header_id  = $args['header_id'] ?? '';
		if ( empty( $track_id ) || empty( $email ) || empty( $cart_token ) || ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		$topics  = [ 'checkout.retainful_started' ];
		$payload = [
			'track_id'   => $track_id,
			'email'      => $email,
			'cart_token' => $cart_token,
			'header_id'  => $header_id
		];

		// Custom topic matcher for checkout webhooks
		$topic_matcher = function ( $webhook_topic, $expected_topic ) {
			return strpos( $webhook_topic, 'checkout' ) !== false && $webhook_topic === "checkout.retainful_started";
		};

		// Custom validator to check resource and webhook ID
		$webhook_validator = function ( $webhook, $webhook_id ) {
			$resource = Util::isMethodExists( $webhook, 'get_resource' ) ? $webhook->get_resource() : '';

			return Settings::hasWebhookId( $webhook_id ) && $resource === 'checkout';
		};

		Dispatch::deliverWebhook( $topics, $payload, $topic_matcher, $webhook_validator );
	}

	public static function OrderWebhookDeliver( $order_id ) {
		if ( empty( $order_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		$topics  = [ 'order.updated' ];
		$payload = [
			'order_id' => (int) $order_id,
		];

		// Custom topic matcher for order webhooks
		$topic_matcher = function ( $webhook_topic, $expected_topic ) {
			return strpos( $webhook_topic, 'order' ) !== false && $webhook_topic === "order.updated";
		};

		Dispatch::deliverWebhook( $topics, $payload, $topic_matcher );
	}

	/**
	 * Deliver order status change webhook.
	 *
	 * @param int $order_id The order ID.
	 * @param string $order_status The order status.
	 *
	 * @return void
	 */
	public static function deliverOrderStatusWebHook( $args ): void {
		$order_id     = $args['order_id'] ?? '';
		$order_status = $args['order_status'] ?? '';
		if ( empty( $order_id ) || empty( $order_status ) ) {
			return;
		}

		$order = Order::getOrder( $order_id );
		// SYNTAX FIX: Changed |! to || !
		if ( empty( $order ) || ! $order instanceof \WC_Order ) {
			return;
		}
		$topic = '';
		switch ( $order_status ) {
			case 'cancelled':
				$topic = 'retainful_order.retainful_cancelled';
				break;
			case 'fulfilled':
				$topic = 'retainful_order.retainful_fulfilled';
				break;
			case 'paid':
				$topic = 'retainful_order.retainful_paid';
				break;
			case 'refunded':
				$topic = 'retainful_order.retainful_refunded';
				break;
			case 'placed':
				$topic = 'retainful_order.retainful_placed';
				break;
		}
		// Custom validator to check webhook ID
		$webhook_validator = function ( $webhook, $webhook_id ) {
			return Settings::hasWebhookId( $webhook_id );
		};

		Dispatch::deliverWebhook( $topic, $args, null, $webhook_validator );
	}

}