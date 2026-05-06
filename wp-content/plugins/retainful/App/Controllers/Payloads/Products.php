<?php

namespace RTFL\App\Controllers\Payloads;

use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Product;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;

defined( 'ABSPATH' ) or exit();

class Products {
	public static function getHooks( $topic ) {
		if ( ! in_array( $topic, [ 'product.created', 'product.updated', 'product.deleted' ] ) ) {
			return [];
		}
		$hooks = [
			'product.created' => [
				//'woocommerce_process_product_meta',
				'woocommerce_new_product',
				'woocommerce_new_product_variation',
			],
			'product.updated' => [
				'woocommerce_process_product_meta',
				'woocommerce_update_product',
				'woocommerce_update_product_variation',
			],
			'product.deleted' => [
				'wp_trash_post',
			]
		];

		return $hooks[ $topic ] ?? [];
	}

	public static function getProductSyncActionData( $topic, $product_id ) {
		if ( empty( $product_id ) || empty( $topic ) ) {
			return [];
		}

		$product_id = self::getParentProductId( $product_id );

		$webhooks = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );

		if ( empty( $webhooks ) || ! is_array( $webhooks ) || empty( $webhooks[ $topic ] ) ) {
			return [];
		}
		$webhook_id = $webhooks[ $topic ];
		if ( empty( $webhook_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			return [];
		}

		$webhook        = wc_get_webhook( $webhook_id );
		$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
		if ( $webhook_status !== 'active' ) {
			return [];
		}


		return [
			'args' => [
				'webhook_id' => $webhook_id,
				'product_id' => $product_id
			]
		];
	}

	public static function getParentProductId( $product_id ) {
		$product = Product::getProduct( $product_id );
		if ( ! $product ) {
			return $product_id;
		}
		if ( $product->is_type( 'variation' ) ) {
			return $product->get_parent_id();
		}

		return $product_id;
	}

	public static function getModifiedPayLoadData( $args, $webhook_id ) {
		$product_id = $args['product_id'] ?? 0;
		$payload    = [];
		if ( empty( $product_id ) || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) ) {
			Settings::logMessage( 'Product Sync: Missing product ID or invalid webhook ID.', 'product_sync_error' );

			return $payload;
		}
		$webhook        = wc_get_webhook( $webhook_id );
		$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
		if ( $webhook_status !== 'active' ) {
			Settings::logMessage( 'Product Sync: Webhook is not active.', 'product_sync_error' );

			return $payload;
		}
		$topic = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
		if ( empty( $topic ) || ! in_array( $topic, [
				'retainful_product.retainful_created',
				'retainful_product.retainful_updated'
			] ) ) {
			Settings::logMessage( 'Product Sync: Invalid webhook topic.', 'product_sync_error' );

			return $payload;
		}
		$product = Product::getProduct( $product_id );
		if ( empty( $product ) ) {
			Settings::logMessage( 'Product Sync: Product not found for ID ' . $product_id, 'product_sync_error' );

			return $payload;
		}

		return [
			'id'                                  => (int) $product_id,
			'body_html'                           => Product::getDescription( $product ),
			'handle'                              => Product::getSlug( $product ),
			'categories'                          => Product::getProductCategoryIds( $product_id ),
			'created_at'                          => Product::getCreatedDate( $product ),
			'image'                               => Product::getProductImageUrl( $product ),
			//'images'       => [],
			//'media'        => [],
			//'options'      => [],
			'product_type'                        => Product::getProductType( $product ),
			'published_at'                        => Product::getCreatedDate( $product ),
			'status'                              => Product::getStatus( $product ),
			'tags'                                => Product::getProductTags( $product_id, 'slug' ),
			'title'                               => Product::getName( $product ),
			'updated_at'                          => $product->get_date_modified(),
			'variants'                            => Product::getChildren( $product_id ),
			'vendor'                              => '',
			'currency'                            => Platform::getDefaultCurrency( $payload['currency'] ?? '' ),
			'retainful_product_last_updated_time' => time(),
		];
	}

	/**
	 * Transform the WooCommerce product payload for Retainful webhooks.
	 *
	 * @param array $payload Original payload.
	 * @param string $resource Resource type.
	 * @param int $resource_id Resource identifier.
	 * @param int $webhook_id Webhook identifier.
	 *
	 * @return array
	 */
	public static function changePayloadData( $payload, $resource, $resource_id, $webhook_id ) {

		if ( empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || $resource !== 'retainful_product' ) {

			return $payload;
		}

		if ( empty( $payload['id'] ) || ! is_array( $payload ) ) {

			return $payload;
		}
		$product_id = intval( $payload['id'] );


		$payload['currency']                            = Platform::getDefaultCurrency( $payload['currency'] ?? '' );
		$payload['retainful_product_last_updated_time'] = time();

		return $payload;
	}


	public static function changeWebhookHeader( $http_args, $product_id, $webhook_id, $resource ) {
		if ( ! Settings::hasWebhookId( $webhook_id ) || !in_array($resource, ['product','retainful_product'] )) {
			return $http_args;
		}
		try {
			if ( is_array( $http_args ) && ! empty( $http_args ) ) {
				$extra_headers = [
					"X-Retainful-Version" => RTFL_VERSION,
					"organization_uid"    => Settings::getStoreInfo( 'organization_uid' ) ?? '',
					"Content-Type"        => 'application/json'
				];
				foreach ( $extra_headers as $key => $value ) {
					$http_args['headers'][ $key ] = $value;
				}

				return $http_args;

			}
		} catch ( \Exception $e ) {

		}

		return $http_args;
	}


	public static function shouldDeliverProductWebhook( $should_deliver, $webhook, $arg ) {
		if ( Util::isMethodExists( $webhook, 'get_resource' ) && $webhook->get_resource() !== 'product' ) {
			return $should_deliver;
		}

		$webhooks_data      = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
		$webhook_ids        = ! empty( $webhooks_data ) && is_array( $webhooks_data ) ? array_values( $webhooks_data ) : [];
		$current_webhook_id = Util::isMethodExists( $webhook, 'get_id' ) ? $webhook->get_id() : null;
		if ( ! in_array( $current_webhook_id, $webhook_ids, true ) ) {
			return $should_deliver;
		}
		$last_updated = ! empty( $arg ) && is_numeric( $arg ) && function_exists( 'get_metadata' ) ? get_metadata( 'post', $arg, 'retainful_product_last_updated_time', true ) : '';
		if ( ! empty( $last_updated ) ) {
			$last_updated_ts = is_numeric( $last_updated ) ? intval( $last_updated ) : strtotime( $last_updated );
			$compare_time    = apply_filters( 'retainful_product_update_time_period', 7 * DAY_IN_SECONDS );
			// If product not updated in last 7 days → DO NOT DELIVER WEBHOOK
			if ( ( time() - $last_updated_ts ) < $compare_time ) {
				return false;
			}
		}

		return $should_deliver;
	}

}