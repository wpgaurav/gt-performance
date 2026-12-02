<?php
/**
 * On-demand breakdown of WordPress's effective autoload payload.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Diagnostics;

use GTPerformance\Core\NamedLock;

final class AutoloadReport {
	public const OPTION = 'gt_performance_autoload_report';

	/** @return array<string, mixed>|\WP_Error */
	public static function scan(): array|\WP_Error {
		if ( ! NamedLock::acquire( 'autoload_report', 60 ) ) {
			return new \WP_Error( 'autoload-busy', __( 'Another autoload scan is running. Try again shortly.', 'gt-performance' ) );
		}
		try {
			$previous = get_option( self::OPTION, array() );
			$options  = wp_load_alloptions();
			$sizes    = array();
			foreach ( $options as $name => $value ) {
				$sizes[ $name ] = strlen( is_string( $value ) ? $value : (string) maybe_serialize( $value ) );
			}
			arsort( $sizes, SORT_NUMERIC );
			$total = (int) array_sum( $sizes );
			$rows  = array();
			foreach ( array_slice( $sizes, 0, 20, true ) as $name => $bytes ) {
				$rows[] = array(
					'name'    => (string) $name,
					'bytes'   => $bytes,
					'percent' => $total > 0 ? round( 100 * $bytes / $total, 1 ) : 0,
				);
			}
			$report = array(
				'scanned_at'  => time(),
				'count'       => count( $options ),
				'bytes'       => $total,
				'delta_bytes' => isset( $previous['bytes'] ) ? $total - (int) $previous['bytes'] : null,
				'rows'        => $rows,
			);
			if ( ! update_option( self::OPTION, $report, false ) && get_option( self::OPTION ) !== $report ) {
				return new \WP_Error( 'autoload-save', __( 'WordPress could not save the autoload report.', 'gt-performance' ) );
			}
			return $report;
		} finally {
			NamedLock::release( 'autoload_report' );
		}
	}
}
