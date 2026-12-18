<?php
/**
 * WordPress.org readme limits.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReadmeLimitsTest extends TestCase {
	/**
	 * The directory truncates a Changelog section longer than 5,000 characters, and
	 * Plugin Check warns about it. Keep the latest releases in readme.txt and every
	 * earlier one in CHANGELOG.md.
	 */
	public function test_the_changelog_section_fits_the_directory_limit(): void {
		$readme = (string) file_get_contents( GTPERF_DIR . '/readme.txt' );
		$start  = strpos( $readme, '== Changelog ==' );
		self::assertNotFalse( $start );

		$end     = strpos( $readme, "\n== ", (int) $start + 1 );
		$section = substr( $readme, (int) $start, false === $end ? null : $end - (int) $start );

		self::assertLessThanOrEqual( 5000, strlen( $section ), 'Move older entries out of readme.txt; CHANGELOG.md keeps them.' );
		preg_match( '/^\s*\*?\s*Version:\s*(\S+)/m', (string) file_get_contents( GTPERF_DIR . '/gt-performance.php' ), $version );
		self::assertStringContainsString( '= ' . ( $version[1] ?? '' ) . ' =', $section, 'The current release must stay in the readme.' );
		self::assertStringContainsString( 'CHANGELOG.md', $section, 'Point readers at the full history.' );
	}
}
