<?php
/**
 * Image variant queue tests.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use GTPerformance\Core\Logger;
use GTPerformance\Core\Settings;
use GTPerformance\Optimization\ImageVariantGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ImageVariantGeneratorTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['gtperf_test_actions'] = array();
		$GLOBALS['gtperf_test_filters'] = array();
		$GLOBALS['gtperf_test_options'] = array( Settings::OPTION => Settings::defaults() );
	}

	public function test_variant_urls_never_borrow_another_images_conversion(): void {
		$dir = WP_CONTENT_DIR . '/uploads/gtperf-variants';
		@mkdir( $dir, 0o777, true );
		$settings                             = Settings::defaults();
		$settings['media']['rewrite_variants'] = true;
		$GLOBALS['gtperf_test_options'][ Settings::OPTION ] = $settings;
		$put = static function ( string $name, int $age ) use ( $dir ): void {
			file_put_contents( $dir . '/' . $name, 'x' );
			touch( $dir . '/' . $name, time() - $age );
		};
		$url = static fn ( string $name ): string => content_url( '/uploads/gtperf-variants/' . $name );
		$rewrite = static fn ( string $name ): string => ( new ImageVariantGenerator( new Logger() ) )->rewriteHtml( '<img src="' . $url( $name ) . '">' );

		try {
			// New names belong to exactly one source.
			$put( 'a.jpg', 100 );
			$put( 'a.jpg.webp', 50 );
			self::assertStringContainsString( $url( 'a.jpg.webp' ), $rewrite( 'a.jpg' ) );

			// A legacy photo.webp is used only when it can only be this image's.
			$put( 'b.jpg', 100 );
			$put( 'b.webp', 50 );
			self::assertStringContainsString( $url( 'b.webp' ), $rewrite( 'b.jpg' ) );

			$put( 'c.jpg', 100 );
			$put( 'c.png', 100 );
			$put( 'c.webp', 50 );
			self::assertStringContainsString( $url( 'c.png' ), $rewrite( 'c.png' ), 'Two sources share c.webp: neither may use it.' );

			$put( 'd.jpg', 50 );
			$put( 'd.webp', 100 );
			self::assertStringContainsString( $url( 'd.jpg' ), $rewrite( 'd.jpg' ), 'An older photo.webp is an unrelated upload.' );
		} finally {
			array_map( 'unlink', (array) glob( $dir . '/*' ) );
			@rmdir( $dir );
		}
	}

	public function testUploadMetadataReturnsImmediatelyAndQueuesAttachment(): void {
		$settings                              = Settings::defaults();
		$settings['media']['optimize_uploads'] = true;
		$GLOBALS['gtperf_test_options']           = array( Settings::OPTION => $settings );
		$metadata                              = array(
			'file'  => '2026/08/example.png',
			'width' => 1254,
		);

		$result = ( new ImageVariantGenerator( new Logger() ) )->enqueue( $metadata, 42 );

		self::assertSame( $metadata, $result );
		self::assertSame(
			array(
				array(
					'hook' => ImageVariantGenerator::ENQUEUE_HOOK,
					'args' => array( 42, 'full' ),
				),
			),
			$GLOBALS['gtperf_test_actions']
		);
	}

	public function testUploadQueuesOneJobPerUniqueImageFile(): void {
		$settings                              = Settings::defaults();
		$settings['media']['optimize_uploads'] = true;
		$GLOBALS['gtperf_test_options']           = array( Settings::OPTION => $settings );
		$metadata                              = array(
			'file'  => '2026/08/example.png',
			'sizes' => array(
				'medium'       => array( 'file' => 'example-800x600.png' ),
				'medium_large' => array( 'file' => 'example-800x600.png' ),
				'large'        => array( 'file' => 'example-1024x768.png' ),
			),
		);

		( new ImageVariantGenerator( new Logger() ) )->enqueue( $metadata, 42 );

		self::assertSame(
			array(
				array(
					'hook' => ImageVariantGenerator::ENQUEUE_HOOK,
					'args' => array( 42, 'full' ),
				),
				array(
					'hook' => ImageVariantGenerator::ENQUEUE_HOOK,
					'args' => array( 42, 'medium' ),
				),
				array(
					'hook' => ImageVariantGenerator::ENQUEUE_HOOK,
					'args' => array( 42, 'large' ),
				),
			),
			$GLOBALS['gtperf_test_actions']
		);
	}

	public function test_exclusions_filter_sizes_before_alias_deduplication(): void {
		$settings = Settings::defaults();
		$settings['media']['optimize_uploads'] = true;
		$settings['media']['excluded_variant_sizes'] = array( 'full', 'medium' );
		$GLOBALS['gtperf_test_options'][ Settings::OPTION ] = $settings;
		$metadata = array( 'file' => '2026/08/fixture.png', 'sizes' => array(
			'medium' => array( 'file' => '400.png' ),
			'theme-alias' => array( 'file' => '400.png' ),
			'new-theme-size' => array( 'file' => '600.png' ),
		) );
		$generator = new ImageVariantGenerator( new Logger() );
		$generator->enqueue( $metadata, 42 );
		self::assertSame( array( array( 42, 'theme-alias' ), array( 42, 'new-theme-size' ) ), array_column( $GLOBALS['gtperf_test_actions'], 'args' ) );
		self::assertFalse( Settings::affectsCachedPages( Settings::defaults(), $settings ) );
	}

	public function test_plans_only_convertible_sources_in_mixed_attachment_metadata(): void {
		$GLOBALS['gtperf_test_options'][ Settings::OPTION ]['media']['optimize_uploads'] = true;
		$worker = new ImageVariantGenerator( new Logger() );
		$metadata = array( 'file' => 'already.webp', 'sizes' => array(
			'modern' => array( 'file' => 'small.webp' ),
			'preview' => array( 'file' => 'preview.JPG' ),
		) );
		self::assertSame( array( 'preview' ), $worker->plannedSizes( $metadata, 42 ) );
		self::assertSame( array(), $worker->plannedSizes( array( 'file' => 'audio.mp3' ), 42 ) );
	}

	public function testDisabledUploadOptimizationDoesNotQueueAttachment(): void {
		$metadata = array( 'file' => '2026/08/example.png' );

		$result = ( new ImageVariantGenerator( new Logger() ) )->enqueue( $metadata, 42 );

		self::assertSame( $metadata, $result );
		self::assertSame( array(), $GLOBALS['gtperf_test_actions'] );
	}

	public function testCompatibilityFilterCanYieldVariantGeneration(): void {
		$settings                              = Settings::defaults();
		$settings['media']['optimize_uploads'] = true;
		$GLOBALS['gtperf_test_options']           = array( Settings::OPTION => $settings );
		$GLOBALS['gtperf_test_filters']['gt_performance_generate_image_variants'][] = static fn(): bool => false;
		$metadata = array( 'file' => '2026/08/example.png' );

		$result = ( new ImageVariantGenerator( new Logger() ) )->enqueue( $metadata, 42 );

		self::assertSame( $metadata, $result );
		self::assertSame( array(), $GLOBALS['gtperf_test_actions'] );
	}

	public function testQueuedJobRequiresAnAttachmentId(): void {
		$settings                              = Settings::defaults();
		$settings['media']['optimize_uploads'] = true;
		$GLOBALS['gtperf_test_options']           = array( Settings::OPTION => $settings );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Missing image attachment ID.' );

		( new ImageVariantGenerator( new Logger() ) )->generateQueued( array() );
	}
}
