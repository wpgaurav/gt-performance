<?php
/**
 * Read a bounded sample from the active Action Scheduler store.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Diagnostics;

final class SchedulerHealth {
	/** @return array{status:string,value:string}|null */
	public static function read(): ?array {
		if ( ! did_action( 'action_scheduler_init' ) ) {
			return null;
		}
		$now = time();
		try {
			$getStore = array( 'ActionScheduler', 'store' );
			$store    = is_callable( $getStore ) ? $getStore() : null;
			// The hybrid store migrates legacy records as a side effect of querying IDs.
			if ( is_a( $store, 'ActionScheduler_HybridStore' ) ) {
				return array(
					'status' => 'info',
					'value'  => __( 'Action Scheduler is migrating its data. Queue statistics will be available after migration.', 'gt-performance' ),
				);
			}
			// One extra ID distinguishes 100 from 100+ without counting an entire backlog.
			$due = self::ids(
				array(
					'status' => 'pending',
					'date' => $now - 15 * MINUTE_IN_SECONDS,
					'per_page' => 101,
					'orderby' => 'date',
					'order' => 'ASC',
				)
			);
			$failed = self::ids(
				array(
					'status' => 'failed',
					'modified' => $now - DAY_IN_SECONDS,
					'modified_compare' => '>=',
					'per_page' => 101,
					'orderby' => 'none',
				)
			);
			$value = sprintf(
				/* translators: 1: actions at least 15 minutes overdue, 2: failures in the last day. */
				__( 'Overdue by at least 15 minutes: %1$s. Failed in the past 24 hours: %2$s.', 'gt-performance' ),
				count( $due ) > 100 ? '100+' : (string) count( $due ),
				count( $failed ) > 100 ? '100+' : (string) count( $failed )
			);
			if ( $due && is_object( $store ) ) {
				try {
					$id   = reset( $due );
					$date = $store->get_date( $id )->getTimestamp();
					if ( $date <= 0 || $date > $now - 15 * MINUTE_IN_SECONDS || 'pending' !== $store->get_status( $id ) ) {
						$date = null;
					}
				} catch ( \Exception $error ) {
					// A runner can remove the sampled action between the two reads.
					$date = null;
				}
				$value .= ' ' . ( null !== $date
					/* translators: %s: elapsed time. */
					? sprintf( __( 'Oldest due action: %s ago.', 'gt-performance' ), human_time_diff( $date, $now ) )
					: __( 'The oldest scheduled time could not be confirmed.', 'gt-performance' ) );
			}
			return array(
				'status' => $due || $failed ? 'warning' : 'pass',
				'value' => $value,
			);
		} catch ( \Throwable $error ) {
			return array(
				'status' => 'warning',
				'value' => __( 'The scheduler store could not provide a current reading.', 'gt-performance' ),
			);
		}
	}

	/**
	 * @param array<string,mixed> $filters Store filters.
	 * @return array<int,int|string>
	 */
	private static function ids( array $filters ): array {
		global $wpdb;
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			throw new \RuntimeException();
		}
		$ids = as_get_scheduled_actions( $filters, 'ids' );
		if ( $wpdb->last_error || ! is_array( $ids ) ) {
			throw new \RuntimeException();
		}
		return $ids;
	}
}
