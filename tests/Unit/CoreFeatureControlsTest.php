<?php
/**
 * Switches for WordPress 7.2's random links, admin prefetching and browser-side
 * image processing.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use GTPerformance\Core\Settings;
use GTPerformance\Database\CoreFeatureControls;
use PHPUnit\Framework\TestCase;

final class CoreFeatureControlsTest extends TestCase {
	protected function tearDown(): void {
		unset( $GLOBALS['gtperf_test_options'][ Settings::OPTION ], $GLOBALS['gtperf_test_options']['rewrite_rules'] );
	}

	/**
	 * @param array<string, array<string, mixed>> $changes Section => key => value.
	 */
	private static function use( array $changes ): void {
		$settings = Settings::defaults();
		foreach ( $changes as $section => $values ) {
			$settings[ $section ] = array_merge( $settings[ $section ], $values );
		}
		$GLOBALS['gtperf_test_options'][ Settings::OPTION ] = $settings;
	}

	public function test_defaults_leave_every_wordpress_behaviour_alone(): void {
		self::use( array() );
		$controls = new CoreFeatureControls();

		self::assertTrue( $controls->randomRedirectEnabled( true ) );
		self::assertSame( array( 'randomable' => true ), $controls->postTypeArgs( array( 'randomable' => true ), 'product' ) );
		self::assertSame( array( array( 'href' => '/a.js' ) ), $controls->adminPrefetch( array( array( 'href' => '/a.js' ) ) ) );
		self::assertTrue( $controls->browserProcessing( true ) );
		self::assertTrue( $controls->animatedSubsizes( true ) );
		self::assertSame( 16, $controls->maxBitDepth( 16 ) );
	}

	public function test_random_links_can_be_turned_off(): void {
		self::use( array( 'bloat' => array( 'random_content' => 'disabled' ) ) );

		self::assertFalse( ( new CoreFeatureControls() )->randomRedirectEnabled( true ) );
	}

	public function test_posts_only_keeps_blog_posts_and_drops_every_other_type(): void {
		self::use( array( 'bloat' => array( 'random_content' => 'posts_only' ) ) );
		$controls = new CoreFeatureControls();

		self::assertTrue( $controls->randomRedirectEnabled( true ) );
		self::assertSame( array( 'public' => true ), $controls->postTypeArgs( array( 'public' => true ), 'post' ) );
		self::assertFalse( $controls->postTypeArgs( array( 'public' => true ), 'product' )['randomable'] );
		self::assertFalse( $controls->postTypeArgs( array( 'randomable' => true ), 'books' )['randomable'] );
	}

	public function test_admin_prefetch_hints_can_be_removed(): void {
		self::use( array( 'bloat' => array( 'disable_admin_prefetch' => true ) ) );

		self::assertSame( array(), ( new CoreFeatureControls() )->adminPrefetch( array( array( 'href' => '/a.js' ) ) ) );
	}

	public function test_browser_processing_modes(): void {
		self::use( array( 'media' => array( 'browser_processing' => 'static_only' ) ) );
		$controls = new CoreFeatureControls();
		self::assertTrue( $controls->browserProcessing( true ) );
		self::assertFalse( $controls->animatedSubsizes( true ) );

		self::use( array( 'media' => array( 'browser_processing' => 'disabled' ) ) );
		self::assertFalse( $controls->browserProcessing( true ) );
		self::assertFalse( $controls->animatedSubsizes( true ) );

		// A browser WordPress already ruled out stays ruled out.
		self::use( array() );
		self::assertFalse( $controls->browserProcessing( false ) );
	}

	public function test_png_depth_is_capped_at_eight_bits_only_when_deeper(): void {
		self::use( array( 'media' => array( 'cap_bit_depth' => true ) ) );
		$controls = new CoreFeatureControls();

		self::assertSame( 8, $controls->maxBitDepth( 16 ) );
		self::assertSame( 8, $controls->maxBitDepth( 8 ) );
		self::assertSame( 1, $controls->maxBitDepth( 1 ) );
	}

	public function test_unknown_modes_are_saved_as_the_default(): void {
		$input                                = Settings::defaults();
		$input['bloat']['random_content']     = 'sometimes';
		$input['media']['browser_processing'] = 'gpu';
		$clean                                = Settings::sanitize( $input );

		self::assertSame( 'default', $clean['bloat']['random_content'] );
		self::assertSame( 'default', $clean['media']['browser_processing'] );
	}

	public function test_changing_the_random_mode_rebuilds_rewrite_rules_and_keeps_the_cache(): void {
		$old                              = Settings::defaults();
		$new                              = $old;
		$new['bloat']['random_content']   = 'disabled';
		$new['media']['cap_bit_depth']    = true;
		$new['bloat']['disable_admin_prefetch'] = true;
		$GLOBALS['gtperf_test_options']['rewrite_rules'] = array( 'random/?$' => 'index.php?random=1' );

		( new CoreFeatureControls() )->settingsUpdated( $old, $old );
		self::assertArrayHasKey( 'rewrite_rules', $GLOBALS['gtperf_test_options'], 'An unrelated save leaves the rules alone.' );

		( new CoreFeatureControls() )->settingsUpdated( $old, $new );
		self::assertArrayNotHasKey( 'rewrite_rules', $GLOBALS['gtperf_test_options'] );
		self::assertFalse( Settings::affectsCachedPages( $old, $new ), 'None of these change a cached page.' );
	}
}
