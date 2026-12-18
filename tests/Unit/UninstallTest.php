<?php
/**
 * Uninstall behaviour.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Tests\Unit;

use GTPerformance\Core\Paths;
use PHPUnit\Framework\TestCase;

/**
 * uninstall.php runs as a script with WordPress loaded and the plugin not
 * loaded, so it is exercised here in a subprocess with the test stubs, rather
 * than included into this process where its globals would leak.
 */
final class UninstallTest extends TestCase {
	private string $root = '';

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/gtperf-uninstall-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->root . '/wp-content/cache/gt-performance/pages/ab', 0o777, true );
		mkdir( $this->root . '/wp-content/cache/gt-performance/logs', 0o777, true );
	}

	protected function tearDown(): void {
		if ( ! is_dir( $this->root ) ) {
			return;
		}

		$entries = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $this->root, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $entries as $entry ) {
			( $entry->isLink() || ! $entry->isDir() ) ? @unlink( $entry->getPathname() ) : @rmdir( $entry->getPathname() );
		}
		@rmdir( $this->root );
	}

	private function seedCache(): string {
		$cache = $this->root . '/wp-content/cache/gt-performance';
		file_put_contents( $cache . '/config.json.php', "<?php exit; ?>\n{}" );
		file_put_contents( $cache . '/redis-config.json.php', "<?php exit; ?>\n{\"password\":\"s3cret\"}" );
		file_put_contents( $cache . '/index.html', '' );
		file_put_contents( $cache . '/pages/ab/abcd.html', '<html>' );
		file_put_contents( $cache . '/pages/ab/abcd.meta.json', '{}' );
		file_put_contents( $cache . '/logs/gt-performance.log', 'log' );
		mkdir( $cache . '/assets/js', 0o777, true );
		mkdir( $cache . '/assets/css', 0o777, true );
		mkdir( $cache . '/sites/2/assets/js', 0o777, true );
		file_put_contents( $cache . '/assets/js/' . str_repeat( 'a', 64 ) . '.js', 'window.a=1;' );
		file_put_contents( $cache . '/assets/js/index.html', '' );
		file_put_contents( $cache . '/assets/css/' . str_repeat( 'b', 64 ) . '-used.css', 'a{}' );
		file_put_contents( $cache . '/sites/2/assets/js/' . str_repeat( 'c', 64 ) . '.js', 'window.c=1;' );

		return $cache;
	}

	private function runUninstall( bool $removeData, bool $settingsOnly = false ): string {
		$script = $this->root . '/runner.php';
		$body   = "<?php\n"
			. 'define( \'WP_UNINSTALL_PLUGIN\', true );' . "\n"
			. 'define( \'WP_CONTENT_DIR\', ' . var_export( $this->root . '/wp-content', true ) . " );\n"
			. 'define( \'ABSPATH\', ' . var_export( $this->root . '/', true ) . " );\n"
			. '$GLOBALS[\'gtperf_remove_data\'] = ' . var_export( $removeData, true ) . ";\n"
			. '$GLOBALS[\'gtperf_settings_only\'] = ' . var_export( $settingsOnly, true ) . ";\n"
			. 'function get_option( $name, $default = false ) { if ( \'gt_performance_settings\' === $name ) { return array( \'remove_data_on_uninstall\' => $GLOBALS[\'gtperf_remove_data\'] ); } return \'gt_performance_remove_data_on_uninstall\' === $name && ! $GLOBALS[\'gtperf_settings_only\'] ? $GLOBALS[\'gtperf_remove_data\'] : $default; }' . "\n"
			. 'function delete_post_meta_by_key( $key ) { return true; }' . "\n"
			. 'function delete_option( $name ) { return true; }' . "\n"
			. 'function delete_transient( $name ) { return true; }' . "\n"
			. 'function wp_unschedule_hook( $name ) { return 0; }' . "\n"
			. 'function wp_delete_file( $file ) { @unlink( $file ); }' . "\n"
			. 'class gtperf_Fake_Wpdb { public $prefix = \'wp_\'; public $options = \'wp_options\'; public function query( $q ) { return 1; } public function prepare( $q, ...$a ) { return $q; } public function esc_like( $t ) { return $t; } }' . "\n"
			. '$GLOBALS[\'wpdb\'] = new gtperf_Fake_Wpdb();' . "\n"
			. 'require ' . var_export( GTPERF_DIR . '/uninstall.php', true ) . ";\n"
			. "echo 'OK';\n";
		file_put_contents( $script, $body );

		return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 ' . escapeshellarg( $script ) . ' 2>&1' );
	}

	public function test_opting_in_removes_the_cache_directory(): void {
		$cache  = $this->seedCache();
		$output = $this->runUninstall( true );

		self::assertStringNotContainsString( 'Fatal error', $output );
		self::assertStringEndsWith( 'OK', trim( $output ) );
		self::assertDirectoryDoesNotExist(
			$cache,
			'Opting in to data removal must not leave Redis credentials and cached content on disk.'
		);
	}

	public function test_opting_in_through_the_settings_alone_still_removes_data(): void {
		// Chosen through import or WP-CLI, or before the mirror option existed: only the
		// settings array holds the choice, and uninstall must honor it.
		$cache  = $this->seedCache();
		$output = $this->runUninstall( true, true );

		self::assertStringEndsWith( 'OK', trim( $output ) );
		self::assertDirectoryDoesNotExist( $cache );
	}

	public function test_opting_in_leaves_the_shared_cache_directory_for_other_plugins(): void {
		$this->seedCache();
		$this->runUninstall( true );

		self::assertDirectoryExists( $this->root . '/wp-content/cache' );
	}

	public function test_not_opting_in_keeps_everything_but_generated_scripts(): void {
		$cache  = $this->seedCache();
		$output = $this->runUninstall( false );

		self::assertStringEndsWith( 'OK', trim( $output ) );
		self::assertFileExists( $cache . '/config.json.php' );
		self::assertFileExists( $cache . '/pages/ab/abcd.html' );
		self::assertFileExists( $cache . '/assets/css/' . str_repeat( 'b', 64 ) . '-used.css' );
		self::assertDirectoryDoesNotExist( $cache . '/assets/js', 'Generated scripts must not outlive the plugin.' );
		self::assertDirectoryDoesNotExist( $cache . '/sites/2/assets/js' );
	}

	public function test_a_linked_script_directory_is_never_followed(): void {
		$cache   = $this->seedCache();
		$foreign = $this->root . '/foreign-js';
		mkdir( $foreign );
		file_put_contents( $foreign . '/keep.js', 'keep' );
		symlink( $foreign, $cache . '/sites/2/assets/js-link' );
		rename( $cache . '/sites/2/assets/js', $cache . '/sites/2/assets/js-real' );
		rename( $cache . '/sites/2/assets/js-link', $cache . '/sites/2/assets/js' );

		self::assertStringEndsWith( 'OK', trim( $this->runUninstall( false ) ) );
		self::assertFileExists( $foreign . '/keep.js' );
	}

	public function test_missing_cache_directory_is_not_an_error(): void {
		$output = $this->runUninstall( true );

		self::assertStringNotContainsString( 'Fatal error', $output );
		self::assertStringNotContainsString( 'Warning', $output );
		self::assertStringEndsWith( 'OK', trim( $output ) );
	}

	/** @dataProvider aliases */
	public function test_root_and_ancestor_symlinks_never_delete_foreign_files( string $part ): void {
		$foreign = $this->root . '/wp-content/plugins/foreign';
		mkdir( $foreign . '/gt-performance', 0777, true );
		file_put_contents( $foreign . '/keep.txt', 'keep' );
		file_put_contents( $foreign . '/gt-performance/keep.txt', 'keep' );
		$alias = $this->root . '/wp-content/' . $part;
		rename( $alias, $this->root . '/original-cache' );
		symlink( $foreign, $alias );
		self::assertStringEndsWith( 'OK', trim( $this->runUninstall( true ) ) );
		self::assertFileExists( $foreign . '/keep.txt' );
		self::assertFileExists( $foreign . '/gt-performance/keep.txt' );
	}
	public static function aliases(): array { return array( array( 'cache/gt-performance' ), array( 'cache' ) ); }

	public function test_descendant_links_are_removed_without_traversing_their_targets(): void {
		$foreign = $this->root . '/foreign';
		mkdir( $foreign );
		file_put_contents( $foreign . '/keep.txt', 'keep' );
		symlink( $foreign, $this->root . '/wp-content/cache/gt-performance/foreign' );
		self::assertStringEndsWith( 'OK', trim( $this->runUninstall( true ) ) );
		self::assertFileExists( $foreign . '/keep.txt' );
		self::assertDirectoryDoesNotExist( $this->root . '/wp-content/cache/gt-performance' );
	}

	/**
	 * The current cache root must stay the one uninstall targets. A rename that
	 * missed this file would silently leave every install's data behind.
	 */
	public function test_uninstall_targets_the_path_the_plugin_actually_uses(): void {
		$source = (string) file_get_contents( GTPERF_DIR . '/uninstall.php' );

		self::assertStringContainsString( "/cache/gt-performance", $source );
		self::assertStringEndsWith( '/cache/gt-performance', Paths::cacheRoot() );
	}
}
