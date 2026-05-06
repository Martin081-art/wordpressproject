<?php

namespace RTFL\App\Controllers\Payloads;

use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;


defined( "ABSPATH" ) or exit();

class Category {

	public static function getModifiedPayLoadData( $payload, $webhook_id ) {
		$term_id = $payload['term_id'] ?? 0;
		$payload = [];
		if ( empty( $term_id ) || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || ! function_exists( 'wc_get_webhook' ) ) {
			Settings::logMessage( 'Invalid data for category payload transformation', 'category_syn_error' );

			return $payload;
		}

		$webhook        = wc_get_webhook( $webhook_id );
		$webhook_status = Util::isMethodExists( $webhook, 'get_status' ) ? $webhook->get_status() : '';
		if ( $webhook_status !== 'active' ) {
			Settings::logMessage( 'Category Sync: Webhook is not active.', 'product_sync_error' );

			return $payload;
		}
		$topic = $webhook->get_topic();
		if ( $topic == 'category.retainful_deleted' ) {
			return [
				'id'        => $term_id,
				'deletedAt' => current_time( 'timestamp', true )
			];
		}

		return self::getCategoryData( $term_id );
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
	/*public static function changePayloadData( $payload, $resource, $resource_id, $webhook_id ) {
		if ( ! function_exists( 'wc_get_webhook' ) || empty( $webhook_id ) || ! Settings::hasWebhookId( $webhook_id ) || $resource !== 'category' ) {
			return $payload;
		}

		try {
			$webhook = wc_get_webhook( $webhook_id );
			if ( empty( $webhook ) || is_wp_error( $webhook ) ) {
				return $payload;
			}
			if ( Util::isMethodExists( $webhook, 'get_status' ) && $webhook->get_status() !== 'active' ) {
				return $payload;
			}
			$transformed_payload = self::getCategoryData( $resource_id );
			$topic               = $webhook->get_topic();
			if ( ! empty( $transformed_payload ) ) {
				$payload = $transformed_payload;
				if ( $topic == 'category.retainful_deleted' ) {
					$payload['deletedAt'] = current_time( 'timestamp', true );
				}
			}
			Settings::logMessage( $payload, 'Category:' . $topic );
		} catch ( \Exception $e ) {
			Settings::logMessage( $e->getMessage(), 'category_payload_transformation' );
		}

		return $payload;
	}*/

	public static function getCategoryData( $term_id ) {
		if ( empty( $term_id ) ) {
			return [];
		}
		$category = get_term( $term_id, 'product_cat' );
		if ( empty( $category ) || is_wp_error( $category ) ) {
			return [];
		}

		$organization_uuid   = Settings::getStoreInfo( 'organization_uid' ) ?? '';
		$current_timestamp   = current_time( 'timestamp', true );
		$formatted_timestamp = Platform::formatToIso8601( $current_timestamp );

		return [
			'id'                  => null,
			'organizationUUID'    => $organization_uuid,
			'type'                => 'category',
			'name'                => ! empty( $category->name ) ? $category->name : null,
			'slug'                => isset( $category->slug ) ? $category->slug : null,
			'platformAttributeId' => (string) $term_id,
			'createdAt'           => $formatted_timestamp,
			'updatedAt'           => $formatted_timestamp,
			'deletedAt'           => null,
			'source'              => 'woocommerce',
			'platform'            => 'woocommerce',
			'organization'        => $organization_uuid ? [ 'organizationUUID' => $organization_uuid ] : null,
		];
	}

	public static function changeWebhookHeader( $http_args, $term_id, $webhook_id, $resource ) {
		if ( ! Settings::hasWebhookId( $webhook_id ) || $resource !== 'category' ) {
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

}
