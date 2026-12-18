<?php
/**
 * FluentCart pages that render per visitor are never shared.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use GTPerformance\Commerce\FluentCartAdapter;
use PHPUnit\Framework\TestCase;

final class FluentCartAdapterTest extends TestCase {
	protected function tearDown(): void {
		unset( $GLOBALS['gtperf_test_options']['fluent_cart_store_settings'], $GLOBALS['gtperf_test_options']['fluent_cart_settings'] );
	}

	public function test_private_pages_come_from_the_store_settings_option(): void {
		// The shape FluentCart 2.3 stores, with the order review page that has no default slug.
		$GLOBALS['gtperf_test_options']['fluent_cart_store_settings'] = array(
			'checkout_page_id'         => '1147618',
			'cart_page_id'             => 1147615,
			'receipt_page_id'          => '1147616',
			'order_review_page_id'     => 1180206,
			'customer_profile_page_id' => 1147614,
			'login_page_id'            => '',
			'shop_page_id'             => 1147613,
			'currency'                 => 'USD',
		);

		$ids = FluentCartAdapter::privatePageIds();
		sort( $ids );

		self::assertSame( array( 1147614, 1147615, 1147616, 1147618, 1180206 ), $ids );
		self::assertNotContains( 1147613, $ids, 'The shop lists products the same way for everyone.' );
	}

	public function test_paths_before_permalinks_exist_never_call_get_permalink(): void {
		// The cache policy is read on plugins_loaded, before WordPress creates
		// $wp_rewrite; resolving a page there fataled every uncached request.
		$GLOBALS['gtperf_test_options']['fluent_cart_store_settings'] = array( 'order_review_page_id' => 1180206 );
		$saved = $GLOBALS['wp_rewrite'] ?? null;
		unset( $GLOBALS['wp_rewrite'] );
		try {
			self::assertSame(
				array( '/cart/', '/checkout/', '/account/', '/receipt/', '/wp-json/fluent-cart/' ),
				( new FluentCartAdapter() )->bypassPaths()
			);
		} finally {
			if ( null !== $saved ) {
				$GLOBALS['wp_rewrite'] = $saved;
			}
		}
	}

	public function test_without_store_settings_nothing_is_guessed(): void {
		self::assertSame( array(), FluentCartAdapter::privatePageIds() );
	}
}
