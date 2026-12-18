<?php
/**
 * A reused CSS build is keyed to the stylesheet files it read.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use GTPerformance\Optimization\Css\UnusedCssOptimizer;
use PHPUnit\Framework\TestCase;

final class CssReuseStampTest extends TestCase {
	private string $file = '';

	protected function setUp(): void {
		$dir = WP_CONTENT_DIR . '/themes/gtperf-stamp';
		@mkdir( $dir, 0o777, true );
		$this->file = $dir . '/style.css';
		file_put_contents( $this->file, '.a{color:red}' );
	}

	protected function tearDown(): void {
		@unlink( $this->file );
		@rmdir( dirname( $this->file ) );
	}

	private function stamp( string $html ): string {
		return (string) ( new \ReflectionMethod( UnusedCssOptimizer::class, 'localStylesheetStamp' ) )->invoke( null, $html );
	}

	public function test_editing_a_stylesheet_in_place_changes_the_stamp(): void {
		$html   = '<link rel="stylesheet" href="' . content_url( '/themes/gtperf-stamp/style.css?ver=1' ) . '">';
		$before = $this->stamp( $html );
		self::assertNotSame( '', $before );

		file_put_contents( $this->file, '.a{color:red}.b{color:blue}' );
		clearstatcache();

		self::assertNotSame( $before, $this->stamp( $html ), 'Same URL, new content: the old build must not be reused.' );
	}

	public function test_remote_and_missing_stylesheets_add_nothing(): void {
		self::assertSame( '', $this->stamp( '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter">' ) );
		self::assertSame( '', $this->stamp( '<link rel="stylesheet" href="' . content_url( '/themes/gtperf-stamp/missing.css' ) . '">' ) );
	}
}
