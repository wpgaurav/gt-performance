<?php
/** Backend diagnostics and order-note behavior in WordPress. */
declare(strict_types=1);

namespace GTPerformance\Tests\Integration;

use GTPerformance\Cache\PageCacheModule;
use GTPerformance\Core\Logger;
use GTPerformance\Diagnostics\AutoloadReport;
use GTPerformance\Diagnostics\HttpCapture;
use PHPUnit\Framework\TestCase;

final class BackendDiagnosticsTest extends TestCase {
	public function test_autoload_bytes_and_delta_exclude_values_and_non_autoloaded_options(): void {
		delete_option( AutoloadReport::OPTION );
		$secret = str_repeat( 'private-測', 9000 );
		try {
			update_option( 'gtperf_fixture_autoload_large', $secret, true );
			update_option( 'gtperf_fixture_skip_large', $secret, false );
			$first = AutoloadReport::scan();
			self::assertIsArray( $first );
			self::assertNull( $first['delta_bytes'] );
			$rows = array_column( $first['rows'], 'bytes', 'name' );
			self::assertSame( strlen( $secret ), $rows['gtperf_fixture_autoload_large'] );
			self::assertArrayNotHasKey( 'gtperf_fixture_skip_large', $rows );
			self::assertStringNotContainsString( 'private-', wp_json_encode( $first ) );
			update_option( 'gtperf_fixture_autoload_large', $secret . 'abc', true );
			self::assertSame( 3, AutoloadReport::scan()['delta_bytes'] );
		} finally {
			delete_option( 'gtperf_fixture_autoload_large' );
			delete_option( 'gtperf_fixture_skip_large' );
			delete_option( AutoloadReport::OPTION );
		}
	}

	public function test_order_notes_skip_all_comment_purge_paths_and_review_approval_purges(): void {
		$post = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'Comment purge fixture', 'post_status' => 'publish' ) );
		$id   = wp_insert_comment( array( 'comment_post_ID' => $post, 'comment_type' => 'order_note', 'comment_approved' => 1 ) );
		$note = get_comment( $id );
		$seen = array();
		$record = static function ( array $urls ) use ( &$seen ): void { $seen[] = $urls; };
		add_action( 'gt_performance_purged_urls', $record );
		add_action( 'gt_performance_enqueue_preload', $record );
		try {
			$module = new PageCacheModule( new Logger() );
			$module->purgeInsertedComment( $id, $note );
			$module->purgeCommentById( $id );
			$module->purgeCommentTransition( 'approved', 'unapproved', $note );
			$module->purgeDeletedComment( $id, $note );
			self::assertSame( array(), $seen );
			$review = clone $note;
			$review->comment_type = 'review';
			$module->purgeCommentTransition( 'approved', 'unapproved', $review );
			self::assertContains( get_permalink( $post ), $seen[0] );
			self::assertContains( home_url( '/' ), $seen[1] );
		} finally {
			remove_action( 'gt_performance_purged_urls', $record );
			remove_action( 'gt_performance_enqueue_preload', $record );
			wp_delete_post( $post, true );
		}
	}

	public function test_worker_rechecks_old_jobs_and_retains_a_file_that_an_enabled_alias_uses(): void {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			self::markTestSkipped( 'The WordPress image editor needs WebP support.' );
		}
		$saved = get_option( \GTPerformance\Core\Settings::OPTION, false );
		$dir = wp_upload_dir()['path'] . '/gtperf-' . wp_generate_uuid4();
		wp_mkdir_p( $dir );
		$source = ABSPATH . WPINC . '/images/w-logo-blue-white-bg.png';
		foreach ( array( 'image.png', 'shared.png', 'unused.png' ) as $name ) {
			copy( $source, $dir . '/' . $name );
		}
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'GT conversion fixture' ), $dir . '/image.png' );
		try {
			$settings = \GTPerformance\Core\Settings::all();
			$settings['media']['optimize_uploads'] = true;
			$settings['media']['format'] = 'webp';
			$settings['media']['rewrite_variants'] = true;
			$settings['media']['excluded_variant_sizes'] = array( 'full', 'old', 'unused' );
			update_option( \GTPerformance\Core\Settings::OPTION, $settings );
			wp_update_attachment_metadata( $id, array(
				'file' => _wp_relative_upload_path( $dir . '/image.png' ),
				'sizes' => array(
					'old' => array( 'file' => 'shared.png' ),
					'current' => array( 'file' => 'shared.png' ),
					'unused' => array( 'file' => 'unused.png' ),
				),
			) );
			// Older WordPress image editors can report a successful save after writing zero bytes.
			touch( $dir . '/shared.webp' );
			$worker = new \GTPerformance\Optimization\ImageVariantGenerator( new Logger() );
			foreach ( array( 'full', 'old', 'unused' ) as $key ) {
				$worker->generateQueued( array( 'attachment_id' => $id, 'variant_key' => $key ) );
			}
			self::assertSame( 'image/webp', wp_get_image_mime( $dir . '/shared.webp' ) );
			self::assertFileDoesNotExist( $dir . '/image.webp' );
			self::assertFileDoesNotExist( $dir . '/unused.webp' );
			self::assertFileExists( $dir . '/unused.png' );
			$base = trailingslashit( wp_get_upload_dir()['baseurl'] ) . _wp_relative_upload_path( $dir . '/shared' );
			$plain = '<img src="' . $base . '.png">';
			self::assertStringContainsString( $base . '.webp', $worker->rewriteHtml( $plain ) );
			foreach ( array( '.png?width=40', '.webp?version=2', '.png#crop' ) as $suffix ) {
				$html = '<img src="' . $base . $suffix . '">';
				self::assertSame( $html, $worker->rewriteHtml( $html ) );
			}
			$inline = '<img srcset="data:image/png;base64,AA== 1x, ' . $base . '.png 2x">';
			self::assertSame( $inline, $worker->rewriteHtml( $inline ) );
		} finally {
			if ( false === $saved ) {
				delete_option( \GTPerformance\Core\Settings::OPTION );
			} else {
				update_option( \GTPerformance\Core\Settings::OPTION, $saved );
			}
			wp_delete_attachment( $id, true );
			foreach ( glob( $dir . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( $dir );
		}
	}

	public function test_http_capture_aggregates_by_host_and_never_saves_urls_or_bodies(): void {
		$capture = new HttpCapture();
		$args = $capture->timestamp( array( 'body' => 'sensitive', 'headers' => array( 'Authorization' => 'secret' ) ) );
		foreach ( array( 'https://USER:PASS@api.example.com/customer?token=secret', 'https://API.example.com/private', 'https://other.example.org/' ) as $url ) {
			$capture->response( 'sensitive response', 'response', '', $args, $url );
		}
		$capture->response( '', 'response', '', array(), 'https://untracked.test/' );
		for ( $n = 0; $n < 55; ++$n ) {
			$capture->response( null, 'response', '', $args, "https://h$n.example/" );
		}
		$capture->finish();
		$report = get_transient( HttpCapture::RESULT );
		delete_transient( HttpCapture::RESULT );
		$rows = array_column( $report['rows'], null, 'host' );
		self::assertCount( 50, $rows );
		self::assertSame( 7, $report['omitted_calls'] );
		self::assertSame( 2, $rows['api.example.com']['calls'] );
		self::assertGreaterThanOrEqual( $rows['api.example.com']['slowest_ms'], $rows['api.example.com']['total_ms'] );
		self::assertArrayNotHasKey( 'untracked.test', $rows );
		self::assertDoesNotMatchRegularExpression( '/USER|PASS|customer|token|secret|private|sensitive|Authorization/', wp_json_encode( $report ) );
	}
}
