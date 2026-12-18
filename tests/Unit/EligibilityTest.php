<?php
/**
 * Eligibility tests.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use GTPerformance\Cache\Eligibility;
use GTPerformance\Cache\RequestContext;
use PHPUnit\Framework\TestCase;

final class EligibilityTest extends TestCase {
	/**
	 * @return array<string, mixed>
	 */
	private function config(): array {
		return array(
			'enabled'              => true,
			'ignored_query_params' => array( 'utm_source' ),
			'bypass_query_params'  => array( 'wc-ajax' ),
			'bypass_paths'         => array( '/checkout/', '/wp-admin/' ),
			'bypass_cookies'       => array( 'wordpress_logged_in_', 'fct_cart_hash' ),
		);
	}

	public function test_public_request_is_cacheable(): void {
		$request = new RequestContext( 'GET', 'https', 'example.com', '/', array(), array(), array(), '' );

		self::assertTrue( ( new Eligibility() )->decide( $request, $this->config() )->cacheable );
	}

	public function test_empty_authorization_server_value_is_cacheable(): void {
		$request = new RequestContext( 'GET', 'https', 'example.com', '/', array(), array(), array( 'authorization' => '' ), '' );

		self::assertTrue( ( new Eligibility() )->decide( $request, $this->config() )->cacheable );
	}

	public function test_real_authorization_header_bypasses_cache(): void {
		$request  = new RequestContext( 'GET', 'https', 'example.com', '/', array(), array(), array( 'authorization' => 'Bearer private-token' ), '' );
		$decision = ( new Eligibility() )->decide( $request, $this->config() );

		self::assertFalse( $decision->cacheable );
		self::assertSame( 'authorization', $decision->reason );
	}

	public function test_empty_signed_bypass_header_is_cacheable(): void {
		$request = new RequestContext( 'GET', 'https', 'example.com', '/', array(), array(), array( 'x-gt-performance-bypass' => '  ' ), '' );

		self::assertTrue( ( new Eligibility() )->decide( $request, $this->config() )->cacheable );
	}

	public function test_tracking_query_is_ignored(): void {
		$request = new RequestContext( 'GET', 'https', 'example.com', '/', array( 'utm_source' => 'newsletter' ), array(), array(), '' );

		self::assertTrue( ( new Eligibility() )->decide( $request, $this->config() )->cacheable );
	}

	/**
	 * @dataProvider bypassProvider
	 *
	 * @param array<string, string> $query Query.
	 * @param array<string, string> $cookies Cookies.
	 */
	public function test_stateful_requests_bypass( string $path, array $query, array $cookies, string $expected ): void {
		$request  = new RequestContext( 'GET', 'https', 'example.com', $path, $query, $cookies, array(), '' );
		$decision = ( new Eligibility() )->decide( $request, $this->config() );

		self::assertFalse( $decision->cacheable );
		self::assertStringStartsWith( $expected, $decision->reason );
	}

	/**
	 * @return iterable<string, array{string,array<string,string>,array<string,string>,string}>
	 */
	public static function bypassProvider(): iterable {
		yield 'checkout path' => array( '/checkout/', array(), array(), 'path:' );
		yield 'checkout without trailing slash' => array( '/checkout', array(), array(), 'path:' );
		yield 'checkout child path' => array( '/checkout/order-pay', array(), array(), 'path:' );
		yield 'checkout in capitals' => array( '/CHECKOUT/', array(), array(), 'path:' );
		yield 'checkout percent-encoded' => array( '/%63heckout/', array(), array(), 'path:' );
		yield 'Woo AJAX' => array( '/', array( 'wc-ajax' => 'add_to_cart' ), array(), 'query:' );
		yield 'FluentCart session' => array( '/', array(), array( 'fct_cart_hash' => 'abc' ), 'cookie:' );
		yield 'unknown query' => array( '/', array( 'anything' => '1' ), array(), 'unknown_query:' );
	}

	public function test_only_the_sites_own_port_is_cacheable(): void {
		$config          = $this->config();
		$config['ports'] = array();
		$decide          = static fn ( string $host ): \GTPerformance\Cache\Decision => ( new Eligibility() )->decide( new RequestContext( 'GET', 'https', $host, '/', array(), array(), array(), '' ), $config );

		self::assertTrue( $decide( 'example.com' )->cacheable );
		self::assertSame( 'foreign_port', $decide( 'example.com:8443' )->reason, 'Every port would otherwise be its own stored copy.' );

		$config['ports'] = array( '8881' );
		self::assertTrue( ( new Eligibility() )->decide( new RequestContext( 'GET', 'http', 'example.com:8881', '/', array(), array(), array(), '' ), $config )->cacheable, 'A local site on a port still caches.' );
	}

	public function test_sibling_of_a_bypass_path_stays_cacheable(): void {
		// `/checkout-summary` must not be captured by the `/checkout/` bypass.
		$request  = new RequestContext( 'GET', 'https', 'example.com', '/checkout-summary', array(), array(), array(), '' );
		$decision = ( new Eligibility() )->decide( $request, $this->config() );

		self::assertTrue( $decision->cacheable );
	}
}
