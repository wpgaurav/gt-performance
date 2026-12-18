<?php
/**
 * Bounded, first-party field samples for public template and viewport experiments.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Optimization;

use GTPerformance\Core\NamedLock;
use GTPerformance\Core\Settings;

final class LoadingMetrics {
	public const INDEX = 'gtperf_loading_groups';
	private const PREFIX = 'gtperf_loading_';
	private const MAX_GROUPS = 48;
	private const MAX_SAMPLES = 120;

	public static function epoch(): string {
		return substr( hash( 'sha256', wp_json_encode( array( get_stylesheet(), Settings::get( 'generation' ), Settings::get( 'delivery' ) ) ) ), 0, 16 );
	}

	/**
	 * The token printed in pages, which changes every UTC day.
	 *
	 * It was fixed per template and epoch, so one copied from any page worked for a
	 * script for as long as the settings stayed the same. Yesterday's token is still
	 * accepted, for pages cached across midnight.
	 */
	public static function token( string $template, string $epoch, ?string $day = null ): string {
		return hash_hmac( 'sha256', get_current_blog_id() . '|loading|' . $template . '|' . $epoch . '|' . ( $day ?? gmdate( 'Ymd' ) ), wp_salt( 'auth' ) );
	}

	/** Samples one visitor network may add per hour. */
	private const SOURCE_HOURLY_LIMIT = 20;

	/** Different visitor networks a candidate needs, so one script cannot elect it. */
	public const MIN_SOURCES = 5;

	/** A short, salted tag for the sender's network; the address itself is never stored. */
	private static function sourceTag(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only hashed.
		$ip = (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' );

		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 8 );
	}

	public static function register(): void {
		register_rest_route(
			'gt-performance/v1',
			'/loading-sample',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'ingest' ),
				'permission_callback' => '__return_true', // Public sampled navigations; signed context, origin and bounds checked below.
			)
		);
	}

	public static function ingest( \WP_REST_Request $request ): \WP_REST_Response {
		$reject = new \WP_REST_Response( null, 400, array( 'Cache-Control' => 'no-store' ) );
		$ok     = new \WP_REST_Response( null, 204, array( 'Cache-Control' => 'no-store' ) );
		$origin = wp_parse_url( home_url() );
		$site   = $origin['scheme'] . '://' . $origin['host'] . ( isset( $origin['port'] ) ? ':' . $origin['port'] : '' );
		if ( $site !== $request->get_header( 'origin' ) || strlen( $request->get_body() ) > 768 || 'off' === Settings::get( 'delivery.mode', 'off' ) ) {
			return $reject;
		}
		$d = $request->get_json_params();
		if ( ! is_array( $d ) ) {
			return $reject;
		}
		foreach ( array( 'template', 'epoch', 'token', 'viewport', 'arm', 'winner' ) as $key ) {
			if ( ! isset( $d[ $key ] ) || ! is_string( $d[ $key ] ) ) {
				return $reject;
			}
		}
		$template = $d['template'];
		$epoch = self::epoch();
		if ( ! preg_match( '/^[a-z0-9_-]{1,64}$/D', $template ) || $epoch !== $d['epoch']
			|| ! ( hash_equals( self::token( $template, $epoch ), $d['token'] ) || hash_equals( self::token( $template, $epoch, gmdate( 'Ymd', time() - DAY_IN_SECONDS ) ), $d['token'] ) )
			|| ! in_array( $d['viewport'], array( 'mobile', 'desktop' ), true ) || ! in_array( $d['arm'], array( 'observe', 'control', 'hint' ), true )
			|| ! preg_match( '/^(?:text|other|img-(?:[0-9]|1[01]))$/D', $d['winner'] ) ) {
			return $reject;
		}
		if ( 'observe' !== $d['arm'] && ( 'trial' !== Settings::get( 'delivery.mode' ) || ! str_starts_with( (string) Settings::get( 'delivery.target' ), $template . '|' . $d['viewport'] . '|' ) ) ) {
			return $reject;
		}
		foreach ( array(
			'lcp' => 120000,
			'cls' => 10000,
			'inp' => 60000,
		) as $key => $max ) {
			$v = $d[ $key ] ?? null;
			if ( ( null !== $v || 'lcp' === $key ) && ( ! is_int( $v ) || $v < 0 || $v > $max ) ) {
				return $reject;
			}
		}
		$source = self::sourceTag();
		$quota  = 'gtperf_loading_src_' . $source;
		$used   = (int) get_transient( $quota );
		if ( $used >= self::SOURCE_HOURLY_LIMIT ) {
			return $ok;
		}
		set_transient( $quota, $used + 1, HOUR_IN_SECONDS );
		if ( ! NamedLock::acquire( 'loading_samples', 10 ) ) {
			return $ok;
		}
		try {
			$group = $template . '|' . $d['viewport'];
			$name = self::PREFIX . md5( $group );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( self::INDEX, 'options' );
			wp_cache_delete( $name, 'options' );
			$index = (array) get_option( self::INDEX, array() );
			$now = time();
			if ( ! isset( $index[ $group ] ) && count( $index ) >= self::MAX_GROUPS ) {
				asort( $index, SORT_NUMERIC );
				$old = array_key_first( $index );
				delete_option( self::PREFIX . md5( (string) $old ) );
				unset( $index[ $old ] );
			}
			if ( $now - (int) ( $index[ $group ] ?? 0 ) >= DAY_IN_SECONDS ) {
				$index[ $group ] = $now;
				update_option( self::INDEX, $index, false );
			}
			$data = (array) get_option( $name, array() );
			if ( (int) ( $data['last'] ?? 0 ) >= $now ) {
				return $ok;
			}
			if ( ( $data['epoch'] ?? '' ) !== $epoch ) {
				$data = array( 'epoch' => $epoch );
			}
			$arm = $d['arm'];
			$items = (array) ( $data[ $arm ] ?? array() );
			$items[] = array( $now, $d['winner'], $d['lcp'], $d['cls'] ?? null, $d['inp'] ?? null, $source );
			$data[ $arm ] = array_slice( $items, -self::MAX_SAMPLES );
			$data['last'] = $now;
			update_option( $name, $data, false );
		} finally {
			NamedLock::release( 'loading_samples' );
		}
		return $ok;
	}

	/**
	 * @param list<array<mixed>> $items Field readings.
	 * @return list<array<mixed>>
	 */
	private static function recent( array $items ): array {
		$cutoff = time() - 28 * DAY_IN_SECONDS;
		return array_values( array_filter( $items, static fn( array $item ): bool => $item[0] >= $cutoff ) );
	}

	/** The existing hourly maintenance run also expires samples after collection is switched off. */
	public static function expire(): void {
		if ( ! get_option( self::INDEX ) || ! NamedLock::acquire( 'loading_samples', 30 ) ) {
			return;
		}
		try {
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( self::INDEX, 'options' );
			$index = (array) get_option( self::INDEX, array() );
			foreach ( array_keys( $index ) as $group ) {
				$name = self::PREFIX . md5( $group );
				wp_cache_delete( $name, 'options' );
				$data = (array) get_option( $name, array() );
				if ( (int) ( $data['last'] ?? 0 ) < time() - 28 * DAY_IN_SECONDS ) {
					delete_option( $name );
					unset( $index[ $group ] );
					continue;
				}
				$clean = $data;
				foreach ( array( 'observe', 'control', 'hint' ) as $arm ) {
					if ( isset( $data[ $arm ] ) ) {
						$clean[ $arm ] = self::recent( $data[ $arm ] );
					}
				}
				if ( $clean !== $data ) {
					update_option( $name, $clean, false );
				}
			}
			update_option( self::INDEX, $index, false );
		} finally {
			NamedLock::release( 'loading_samples' );
		}
	}

	/** @return list<array<string,mixed>> */
	public static function report(): array {
		$rows = array();
		$epoch = self::epoch();
		foreach ( (array) get_option( self::INDEX, array() ) as $group => $seen ) {
			$data = (array) get_option( self::PREFIX . md5( $group ), array() );
			if ( ( $data['epoch'] ?? '' ) !== $epoch ) {
				continue;
			}
			foreach ( array( 'observe', 'control', 'hint' ) as $arm ) {
				$items = self::recent( $data[ $arm ] ?? array() );
				if ( ! $items ) {
					continue;
				}
				$votes = array_count_values( array_column( $items, 1 ) );
				arsort( $votes );
				$winner = (string) array_key_first( $votes );
				$row = array(
					'group' => $group,
					'arm' => $arm,
					'n' => count( $items ),
					'winner' => $winner,
					'sources' => count( array_unique( array_filter( array_map( static fn ( array $item ): string => (string) ( $item[5] ?? '' ), $items ) ) ) ),
					'candidate' => count( $items ) >= 30 && reset( $votes ) >= 0.8 * count( $items ) && 'other' !== $winner
						&& count( array_unique( array_filter( array_map( static fn ( array $item ): string => (string) ( $item[5] ?? '' ), $items ) ) ) ) >= self::MIN_SOURCES
						? $group . '|' . $winner : '',
				);
				foreach ( array(
					'lcp' => 2,
					'cls' => 3,
					'inp' => 4,
				) as $key => $column ) {
					$values = array_values( array_filter( array_column( $items, $column ), 'is_int' ) );
					sort( $values, SORT_NUMERIC );
					$row[ $key . '_n' ] = count( $values );
					$row[ $key ] = $values ? $values[ (int) ceil( count( $values ) * 0.75 ) - 1 ] : null;
				}
				$rows[] = $row;
			}
		}
		return $rows;
	}
}
