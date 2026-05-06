<?php

namespace RTFL\App\Helpers;

defined( "ABSPATH" ) or exit;

/**
 * Dispatch helper class for managing scheduled actions.
 * Handles both scheduling and direct execution of actions based on settings.
 */
class Dispatch {

	/**
	 * Generic dispatch wrapper for all scheduled actions.
	 * Handles both scheduling and direct execution based on settings.
	 *
	 * @param string $action_hook The action hook name (e.g., 'retainful_category', 'retainful_track_product_viewed').
	 * @param array $action_args Arguments to pass to the action callback.
	 * @param callable $callback The callback function to execute (for direct execution).
	 * @param int $delay_seconds Delay in seconds before scheduling (default: 10 seconds).
	 * @param bool $force_direct Force direct execution (bypasses setting check, used when action is already scheduled).
	 *
	 * @return array Array with 'success' (bool) and 'message' (string) keys.
	 */
	public static function dispatchAction( $action_hook, $action_args, $callback, $delay_seconds = 10, $force_direct = false ) {
		// Validate required functions
		if ( ! function_exists( 'as_next_scheduled_action' ) || ! function_exists( 'as_schedule_single_action' ) ) {
			return [
				'success' => false,
				'message' => __( 'Action scheduler functions not available', 'retainful' )
			];
		}

		// Validate callback
		if ( ! is_callable( $callback ) ) {
			return [
				'success' => false,
				'message' => __( 'Invalid callback function', 'retainful' )
			];
		}

		$enable_direct_sync = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_direct_sync' );
		// If force_direct is true (e.g., when executing a scheduled action), always execute directly
		// Otherwise, check the setting

		if ( $force_direct || $enable_direct_sync ) {
			// Direct execution - execute callback immediately
			try {

				// Handle both indexed arrays and associative arrays
				if ( is_array( $action_args ) && isset( $action_args[0] ) && ! isset( $action_args['order_id'] ) && ! isset( $action_args['term_id'] ) && ! isset( $action_args['track_id'] ) ) {
					// Indexed array - pass as individual arguments
					call_user_func_array( $callback, $action_args );
				} else {
					// Associative array - pass as single argument
					call_user_func( $callback, $action_args );
				}

				return [
					'success' => true,
					'message' => $force_direct
						/* translators: 1. action hook */
						? sprintf( __( 'Action executed via scheduled action: %s', 'retainful' ), $action_hook )
						/* translators: 1. action hook */
						: sprintf( __( 'Action executed directly: %s', 'retainful' ), $action_hook )
				];
			} catch ( \Exception $e ) {
				Settings::logMessage( $e->getMessage(), 'dispatchAction error: ' . $action_hook );

				return [
					'success' => false,
					/* translators: 1. error message */
					'message' => sprintf( __( 'Error executing action: %s', 'retainful' ), $e->getMessage() )
				];
			}
		} else {
			// Scheduled execution - schedule action
			$time = time() + $delay_seconds;

			// Check if action is already scheduled to avoid duplicates
			if ( ! as_next_scheduled_action( $action_hook, $action_args ) ) {
				as_schedule_single_action( $time, $action_hook, $action_args );
			}

			return [
				'success' => true,
				/* translators: 1. action hook */
				'message' => sprintf( __( 'Action scheduled: %s', 'retainful' ), $action_hook )
			];
		}
	}

	/**
	 * Common webhook delivery helper function.
	 * Handles webhook delivery for all webhook types.
	 *
	 * @param string|array $topics Topic(s) to match. Can be a single topic string or array of topics.
	 * @param mixed $payload Payload data to deliver.
	 * @param callable|null $topic_matcher Optional callback function to match topics. Receives ($webhook_topic, $expected_topic) and should return bool.
	 * @param callable|null $webhook_validator Optional callback function to validate webhook before delivery. Receives ($webhook, $webhook_id) and should return bool.
	 *
	 * @return void
	 */
	public static function deliverWebhook( $topics, $payload, $topic_matcher = null, $webhook_validator = null ) {
		if ( empty( $topics ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}

		// Normalize topics to array
		$topics_array = is_array( $topics ) ? $topics : [ $topics ];

		$webhooks = Settings::getRetainfulOption( 'webhooks', 'woocommerce' );
		if ( empty( $webhooks ) || ! is_array( $webhooks ) ) {
			return;
		}

		foreach ( $webhooks as $topic_key => $webhook_id ) {
			// Skip if topic doesn't match any expected topics
			if ( ! in_array( $topic_key, $topics_array ) ) {
				continue;
			}

			$webhook = wc_get_webhook( $webhook_id );
			if ( empty( $webhook ) || $webhook->get_status() !== 'active' ) {
				continue;
			}

			// Additional webhook validation if provided
			if ( is_callable( $webhook_validator ) ) {
				if ( ! call_user_func( $webhook_validator, $webhook, $webhook_id ) ) {
					continue;
				}
			}

			$webhook_topic = Util::isMethodExists( $webhook, 'get_topic' ) ? $webhook->get_topic() : '';
			if ( empty( $webhook_topic ) ) {
				continue;
			}

			// Use custom topic matcher if provided, otherwise use exact match
			$should_deliver = false;
			if ( is_callable( $topic_matcher ) ) {
				foreach ( $topics_array as $expected_topic ) {
					if ( call_user_func( $topic_matcher, $webhook_topic, $expected_topic ) ) {
						$should_deliver = true;
						break;
					}
				}
			} else {
				// Default: exact topic match
				$should_deliver = in_array( $webhook_topic, $topics_array );
			}

			if ( $should_deliver && Util::isMethodExists( $webhook, 'deliver' ) ) {
				$webhook->deliver( $payload );
			}
		}
	}
}

