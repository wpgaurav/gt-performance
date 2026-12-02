<?php
/**
 * Per-request outbound HTTP timing for an explicitly opened administrator view.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Diagnostics;

final class HttpCapture {
	public const RESULT = 'gtperf_http_capture';
	private const NONCE = 'gtperf_capture_http';

	/** @var array<string, array{host:string,calls:int,total_ms:float,slowest_ms:float}> */
	private array $hosts = array();
	private int $omitted = 0;

	public static function link( string $url ): string {
		return add_query_arg( self::NONCE, wp_create_nonce( self::NONCE ), $url );
	}

	public static function start(): void {
		$nonce = isset( $_GET[ self::NONCE ] ) && is_string( $_GET[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::NONCE ] ) ) : '';
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'get' !== $method || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}

		add_filter( 'admin_referrer_policy', static fn(): string => 'no-referrer', PHP_INT_MAX );
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}
		$capture = new self();
		add_filter( 'http_request_args', array( $capture, 'timestamp' ), PHP_INT_MAX );
		add_action( 'http_api_debug', array( $capture, 'response' ), 10, 5 );
		add_action( 'shutdown', array( $capture, 'finish' ), PHP_INT_MAX );
	}

	/**
	 * WP_Http carries private request arguments through to http_api_debug.
	 * The marker stays in PHP and also pairs nested requests to the same host.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 * @return array<string, mixed>
	 */
	public function timestamp( array $args ): array {
		$args['gtperf_http_start'] = hrtime( true );
		return $args;
	}

	/** @param array<string, mixed> $args Request arguments. */
	public function response( mixed $response, string $context, string $transport, array $args, mixed $url ): void {
		if ( 'response' !== $context || ! isset( $args['gtperf_http_start'] ) || ! is_string( $url ) ) {
			return;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || strlen( $host ) > 253 ) {
			return;
		}
		if ( ! isset( $this->hosts[ $host ] ) ) {
			if ( count( $this->hosts ) >= 50 ) {
				++$this->omitted;
				return;
			}
			$this->hosts[ $host ] = array(
				'host' => $host,
				'calls' => 0,
				'total_ms' => 0.0,
				'slowest_ms' => 0.0,
			);
		}
		$elapsed = max( 0.0, ( hrtime( true ) - $args['gtperf_http_start'] ) / 1000000 );
		++$this->hosts[ $host ]['calls'];
		$this->hosts[ $host ]['total_ms']  += $elapsed;
		$this->hosts[ $host ]['slowest_ms'] = max( $elapsed, $this->hosts[ $host ]['slowest_ms'] );
	}

	public function finish(): void {
		$rows = array_values( $this->hosts );
		usort( $rows, static fn( array $a, array $b ): int => $b['total_ms'] <=> $a['total_ms'] );
		foreach ( $rows as &$row ) {
			$row['total_ms']   = round( $row['total_ms'], 1 );
			$row['slowest_ms'] = round( $row['slowest_ms'], 1 );
		}
		unset( $row );
		set_transient(
			self::RESULT,
			array(
				'captured_at' => time(),
				'area' => is_admin() ? 'admin' : 'frontend',
				'omitted_calls' => $this->omitted,
				'rows' => $rows,
			),
			DAY_IN_SECONDS
		);
	}
}
