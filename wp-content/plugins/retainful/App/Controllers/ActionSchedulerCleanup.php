<?php 
namespace RTFL\App\Controllers;

use RTFL\App\Controllers\Controller;
use RTFL\App\Helpers\Guard;
use RTFL\App\Helpers\Platform;

defined( 'ABSPATH' ) || exit;

class ActionSchedulerCleanup implements Controller {
	public static function register() {
		add_action( 'admin_init', [ self::class, 'cleanupActionScheduler' ], 20 );
		add_action( 'retainful_action_scheduler_cleanup', [ self::class, 'runCleanup' ] );
	}

    public static function cleanupActionScheduler() {
		$isCleanUpScheduleAdded = (bool)Platform::getTransient( 'retainful_action_scheduler_cleanup_added' );
        if( $isCleanUpScheduleAdded ) {
            return;
        }
        if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) || !function_exists('set_transient')) {
			return;
		}
		
		if( ! Guard::isWCGuard() ){
			return;
		}
        $time = apply_filters( 'retainful_action_scheduler_cleanup_time', 7 * DAY_IN_SECONDS );
        Platform::setTransient( 'retainful_action_scheduler_cleanup_added', true, $time );
		
        if(as_has_scheduled_action('retainful_action_scheduler_cleanup')) {
            return;
        }
        as_schedule_recurring_action( time()+10, $time, 'retainful_action_scheduler_cleanup' );
    }

    /**
	 * Default allowlist of Retainful webhook/sync Action Scheduler hooks whose completed rows may be removed.
	 *
	 * @return string[]
	 */
	public static function getWebhookActionHooks() {
		// Webhook/sync hooks only (excludes retainful_cleanup_completed_actions by default).
		// Pending rows are never deleted. Use retainful_action_scheduler_cleanup_hooks to add more hooks.
		$hooks = [
			'retainful_category',
			'retainful_track_product_viewed',
			'retainful_product_created_sync',
			'retainful_product_updated_sync',
			'retainful_product_deleted_sync',
			'retainful_checkout_started_sync',
			'retainful_order_status_change',
			'rtfl_track_user_data_cart_sync',
			'retainful_cleanup_completed_actions'
		];

		/**
		 * Filters hook names whose *completed* scheduled actions may be deleted by Retainful cleanup.
		 *
		 * Only hooks registered here are queried; pending/failed/canceled actions are never selected.
		 *
		 * @param string[] $hooks Action Scheduler hook names.
		 */
		return apply_filters( 'retainful_action_scheduler_cleanup_hooks', $hooks );
	}

    public static function runCleanup() {
        $hooks = self::getWebhookActionHooks();

		if ( empty( $hooks ) || ! is_array( $hooks ) ) {
			return;
		}
        $hooks = array_filter( array_unique( array_map( 'sanitize_key', $hooks ) ) );

		if ( empty( $hooks ) || ! class_exists( '\ActionScheduler' ) || ! class_exists( '\ActionScheduler_Store' ) ) {
			return;
		}

		$store = \ActionScheduler::store();

		if ( ! is_object( $store ) || ! method_exists( $store, 'query_actions' ) || ! method_exists( $store, 'delete_action' ) ) {
			return;
		}

		$batchSize = 100;
		// Cap total deletions per run to prevent long-running queries
		// that can time out the cron worker or lock DB tables.
		$maxTotal  = apply_filters( 'retainful_cleanup_max_deletions', 1000 );
		$deleted   = 0;

		foreach ( $hooks as $hook ) {
			if ( $deleted >= $maxTotal ) {
				break;
			}
			do {
				$actionIds = $store->query_actions(
					[
						'hook'     => $hook,
						'status'   => \ActionScheduler_Store::STATUS_COMPLETE,
						'per_page' => $batchSize,
						'orderby'  => 'date',
						'order'    => 'ASC',
					]
				);

				if ( empty( $actionIds ) ) {
					break;
				}

				foreach ( $actionIds as $actionId ) {
					$store->delete_action( (int) $actionId );
					$deleted++;
					if ( $deleted >= $maxTotal ) {
						break 3;
					}
				}
			} while ( count( $actionIds ) === $batchSize );
		}
    }
}