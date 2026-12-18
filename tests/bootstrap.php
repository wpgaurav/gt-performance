<?php
/**
 * PHPUnit bootstrap.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'GTPERF_VERSION' ) ) {
	define( 'GTPERF_VERSION', 'test' );
}

if ( ! defined( 'GTPERF_DIR' ) ) {
	define( 'GTPERF_DIR', dirname( __DIR__ ) );
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/gt-performance-wordpress/' );
}

if ( ! defined( 'MB_IN_BYTES' ) ) {
	define( 'MB_IN_BYTES', 1024 * 1024 );
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 604800 );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'GTPERF_BASENAME' ) ) {
	define( 'GTPERF_BASENAME', 'gt-performance/gt-performance.php' );
}

if ( ! function_exists( 'current_filter' ) ) {
	function current_filter(): string {
		return '';
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return 0;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return 'https://example.com/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'site_url' ) ) {
	function site_url( string $path = '' ): string {
		return 'https://example.com' . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) );
	}
}

if ( ! function_exists( 'gtperf_test_site_transients' ) ) {
	/**
	 * Shared store behind the site-transient stubs.
	 *
	 * @return array<string, mixed>
	 */
	function &gtperf_test_site_transients(): array {
		static $store = array();

		return $store;
	}

	function get_site_transient( string $transient ): mixed {
		$store = &gtperf_test_site_transients();

		return $store[ $transient ] ?? false;
	}

	function set_site_transient( string $transient, mixed $value, int $expiration = 0 ): bool {
		unset( $expiration );
		$store               = &gtperf_test_site_transients();
		$store[ $transient ] = $value;

		return true;
	}

	function delete_site_transient( string $transient ): bool {
		$store = &gtperf_test_site_transients();
		unset( $store[ $transient ] );

		$GLOBALS['gtperf_test_transient_deletions'][] = $transient;

		// Stands in for any listener on the generic deleted_site_transient /
		// deleted_option hooks that refreshes the plugin update cache, which is
		// what re-enters the deletion hook on a live site.
		$listener = $GLOBALS['gtperf_test_deleted_site_transient_listener'] ?? null;
		if ( is_callable( $listener ) ) {
			$listener( $transient );
		}

		return true;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text ): string {
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $number ): string {
		return 1 === $number ? $single : $plural;
	}
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( string $target ): bool {
		return is_dir( $target ) || mkdir( $target, 0o777, true );
	}
}

if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4(): string {
		return sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			wp_rand_int(),
			wp_rand_int(),
			wp_rand_int(),
			wp_rand_int() & 0x0fff | 0x4000,
			wp_rand_int() & 0x3fff | 0x8000,
			wp_rand_int(),
			wp_rand_int(),
			wp_rand_int()
		);
	}

	function wp_rand_int(): int {
		return random_int( 0, 0xffff );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct(
			private readonly string $code = '',
			private readonly string $message = '',
			private mixed $data = null,
		) {
		}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}
		public function get_error_data(): mixed { return $this->data; }
		public function add_data( mixed $data ): void { $this->data = $data; }
	}
}

if ( ! class_exists( 'WP_CLI' ) ) {
	class WP_CLI {
		/** @var list<string> */
		public static array $successes = array();

		/** @var list<string> */
		public static array $lines = array();

		/** @var list<string> */
		public static array $logs = array();

		public static function error( string $message ): void {
			throw new RuntimeException( $message );
		}

		public static function success( string $message ): void {
			self::$successes[] = $message;
		}

		public static function line( string $message ): void {
			self::$lines[] = $message;
		}

		public static function log( string $message ): void {
			self::$logs[] = $message;
		}

		/** @var list<string> */
		public static array $warnings = array();

		public static function warning( string $message ): void {
			self::$warnings[] = $message;
		}

		/** Exit status a command asked for, or null when it finished normally. */
		public static ?int $halted = null;

		public static function halt( int $code ): void {
			self::$halted = $code;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $value ): bool {
		return $value instanceof WP_Error;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, mixed $default = false ): mixed {
		return $GLOBALS['gtperf_test_options'][ $name ] ?? $default;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite(): bool {
		return (bool) ( $GLOBALS['gtperf_test_is_multisite'] ?? false );
	}
}

if ( ! function_exists( 'get_site_option' ) ) {
	function get_site_option( string $name, mixed $default = false ): mixed {
		return $GLOBALS['gtperf_test_site_options'][ $name ] ?? $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $name, mixed $value, bool $autoload = false ): bool {
		unset( $autoload );
		$GLOBALS['gtperf_test_options'][ $name ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $name ): bool {
		unset( $GLOBALS['gtperf_test_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'add_settings_error' ) ) {
	function add_settings_error( string $setting, string $code, string $message, string $type = 'error' ): void {
		$GLOBALS['gtperf_test_settings_errors'][] = compact( 'setting', 'code', 'message', 'type' );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
		$callbacks = $GLOBALS['gtperf_test_filters'][ $hook ] ?? array();
		foreach ( $callbacks as $callback ) {
			$value = $callback( $value, ...$args );
		}

		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook, mixed ...$args ): void {
		$GLOBALS['gtperf_test_actions'][] = array(
			'hook' => $hook,
			'args' => $args,
		);
		foreach ( $GLOBALS['gtperf_test_action_handlers'][ $hook ] ?? array() as $callback ) {
			$callback( ...$args );
		}
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		$GLOBALS['gtperf_test_registered_actions'][ $hook ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		$GLOBALS['gtperf_test_filters'][ $hook ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( int $when, string $hook, array $args = array(), bool $wp_error = false ): bool|WP_Error {
		if ( ! empty( $GLOBALS['gtperf_test_cron_failure'] ) ) {
			return new WP_Error( 'could_not_set', 'Cron storage failed' );
		}
		$GLOBALS['gtperf_test_cron'][ $hook ][ md5( serialize( $args ) ) ] = array( 'when' => $when, 'args' => $args );
		return true;
	}
	function wp_next_scheduled( string $hook, array $args = array() ): int|false {
		return $GLOBALS['gtperf_test_cron'][ $hook ][ md5( serialize( $args ) ) ]['when'] ?? false;
	}
	function wp_clear_scheduled_hook( string $hook, array $args = array() ): int {
		$key   = md5( serialize( $args ) );
		$found = isset( $GLOBALS['gtperf_test_cron'][ $hook ][ $key ] ) ? 1 : 0;
		unset( $GLOBALS['gtperf_test_cron'][ $hook ][ $key ] );
		return $found;
	}
	function wp_unschedule_hook( string $hook ): int {
		$count = count( $GLOBALS['gtperf_test_cron'][ $hook ] ?? array() );
		unset( $GLOBALS['gtperf_test_cron'][ $hook ] );
		return $count;
	}
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( mixed $key, string $group = '', bool $deprecated = false ): bool {
		unset( $deprecated );
		$GLOBALS['gtperf_test_cache_deletions'][] = array( $key, $group );

		return true;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( string $url ): string {
		$sanitized = filter_var( $url, FILTER_SANITIZE_URL );

		return is_string( $sanitized ) ? $sanitized : '';
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( string $file ): void {
		is_file( $file ) && unlink( $file );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( mixed $value ): mixed {
		return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ): mixed {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
		$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text ) ?? '';
		$text = strip_tags( $text );
		if ( $remove_breaks ) {
			$text = preg_replace( '/[\r\n\t ]+/', ' ', $text ) ?? '';
		}

		return trim( $text );
	}
}

if ( ! function_exists( 'wp_is_writable' ) ) {
	function wp_is_writable( string $path ): bool {
		return is_writable( $path );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( string $path = '' ): string {
		return 'https://example.com' . $path;
	}
}

// Request context: an anonymous front-end request unless a test says otherwise.
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin(): bool {
		return (bool) ( $GLOBALS['gtperf_test_context']['admin'] ?? false );
	}
}

if ( ! function_exists( 'wp_doing_ajax' ) ) {
	function wp_doing_ajax(): bool {
		return (bool) ( $GLOBALS['gtperf_test_context']['ajax'] ?? false );
	}
}

if ( ! function_exists( 'wp_doing_cron' ) ) {
	function wp_doing_cron(): bool {
		return (bool) ( $GLOBALS['gtperf_test_context']['cron'] ?? false );
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( int $length = 12, bool $special_chars = true, bool $extra_special_chars = false ): string {
		return substr( bin2hex( random_bytes( $length ) ), 0, $length );
	}
}

// Capabilities: $GLOBALS['gtperf_test_capabilities'] lists the ones the current user has.
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( string $capability, mixed ...$args ): bool {
		return in_array( $capability, (array) ( $GLOBALS['gtperf_test_capabilities'] ?? array() ), true );
	}
}

if ( ! function_exists( 'is_feed' ) ) {
	function is_feed(): bool {
		return false;
	}
}

if ( ! function_exists( 'is_robots' ) ) {
	function is_robots(): bool {
		return false;
	}
}

if ( ! function_exists( 'nocache_headers' ) ) {
	function nocache_headers(): void {
	}
}

// Post meta: $GLOBALS['gtperf_test_post_meta'][ post id ][ key ] = value.
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ): mixed {
		$value = $GLOBALS['gtperf_test_post_meta'][ $post_id ][ $key ] ?? '';
		return $single ? $value : ( '' === $value ? array() : array( $value ) );
	}
	function update_post_meta( int $post_id, string $key, mixed $value ): bool {
		$GLOBALS['gtperf_test_post_meta'][ $post_id ][ $key ] = $value;
		return true;
	}
	function delete_post_meta( int $post_id, string $key ): bool {
		unset( $GLOBALS['gtperf_test_post_meta'][ $post_id ][ $key ] );
		return true;
	}
}

// URL to post id: $GLOBALS['gtperf_test_url_posts'][ url ] = id.
if ( ! function_exists( 'url_to_postid' ) ) {
	function url_to_postid( string $url ): int {
		return (int) ( $GLOBALS['gtperf_test_url_posts'][ $url ] ?? 0 );
	}
}

// The main query: set $GLOBALS['gtperf_test_singular'] to a post type to render one.
if ( ! function_exists( 'is_singular' ) ) {
	function is_singular(): bool {
		return isset( $GLOBALS['gtperf_test_singular'] );
	}
}

if ( ! function_exists( 'get_queried_object_id' ) ) {
	function get_queried_object_id(): int {
		return isset( $GLOBALS['gtperf_test_singular'] ) ? 1 : 0;
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( mixed $post = null ): string|false {
		return $GLOBALS['gtperf_test_singular'] ?? false;
	}
}

if ( ! function_exists( 'is_search' ) ) {
	function is_search(): bool {
		return ! empty( $GLOBALS['gtperf_test_is_search'] );
	}
}

if ( ! function_exists( 'wp_get_upload_dir' ) ) {
	function wp_get_upload_dir(): array {
		return array(
			'basedir' => WP_CONTENT_DIR . '/uploads',
			'baseurl' => content_url( '/uploads' ),
		);
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in(): bool {
		return ! empty( $GLOBALS['gtperf_test_logged_in'] );
	}
}

if ( ! function_exists( 'content_url' ) ) {
	function content_url( string $path = '' ): string {
		return 'https://example.com/wp-content/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'is_ssl' ) ) {
	function is_ssl(): bool {
		return true;
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( string $value ): string {
		return rtrim( $value, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	/**
	 * @param array<string, mixed> $args Request arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	function wp_safe_remote_get( string $url, array $args = array() ): array|WP_Error {
		$GLOBALS['gtperf_test_http_requests'][] = array(
			'url'  => $url,
			'args' => $args,
		);

		return $GLOBALS['gtperf_test_http_responses'][ $url ] ?? $GLOBALS['gtperf_test_http_response'] ?? array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'content-type' => 'text/css' ),
			'body'     => '.remote{}',
		);
	}
}

if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	/** @param array<string, mixed> $response Response. */
	function wp_remote_retrieve_header( array $response, string $header ): string {
		return (string) ( $response['headers'][ strtolower( $header ) ] ?? '' );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
		return json_encode( $value, $flags );
	}
}

if ( ! function_exists( 'wp_remote_request' ) ) {
	/**
	 * @param array<string, mixed> $args Request arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	function wp_remote_request( string $url, array $args ): array|WP_Error {
		$GLOBALS['gtperf_test_http_requests'][] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( isset( $GLOBALS['gtperf_test_http_callback'] ) ) {
			return $GLOBALS['gtperf_test_http_callback']( $url, $args );
		}

		return $GLOBALS['gtperf_test_http_response'] ?? array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"success":true,"result":{}}',
		);
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( string $url, array $args = array() ): array|WP_Error {
		return wp_remote_request( $url, array_merge( $args, array( 'method' => 'GET' ) ) );
	}
	function wp_remote_retrieve_headers( array $response ): array { return $response['headers'] ?? array(); }
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/** @param array<string, mixed> $response Response. */
	function wp_remote_retrieve_response_code( array $response ): int {
		return (int) ( $response['response']['code'] ?? 0 );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/** @param array<string, mixed> $response Response. */
	function wp_remote_retrieve_body( array $response ): string {
		return (string) ( $response['body'] ?? '' );
	}
}

// Multisite: off unless a test sets $GLOBALS['gtperf_test_is_multisite'], with the
// network described by $GLOBALS['gtperf_test_sites'] (blog id => WP_Site).
if ( ! class_exists( 'WP_Site' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing
	final class WP_Site {
		public string $blog_id = '1';
		public string $domain  = 'example.com';
		public string $path    = '/';
		public string $archived = '0';
		public string $deleted  = '0';
		public string $spam     = '0';
	}
}

if ( ! function_exists( 'get_current_blog_id' ) ) {
	function get_current_blog_id(): int {
		return (int) ( $GLOBALS['gtperf_test_blog_id'] ?? 1 );
	}
}

if ( ! function_exists( 'is_main_site' ) ) {
	function is_main_site(): bool {
		return 1 === get_current_blog_id();
	}
}

if ( ! function_exists( 'get_site' ) ) {
	function get_site( mixed $site = null ): ?WP_Site {
		$id = null === $site ? get_current_blog_id() : (int) $site;

		return $GLOBALS['gtperf_test_sites'][ $id ] ?? null;
	}
}

if ( ! function_exists( 'get_sites' ) ) {
	/** @return list<WP_Site|int> */
	function get_sites( array $args = array() ): array {
		$sites = array_values( (array) ( $GLOBALS['gtperf_test_sites'] ?? array() ) );

		return 'ids' === ( $args['fields'] ?? '' ) ? array_map( static fn ( WP_Site $site ): int => (int) $site->blog_id, $sites ) : $sites;
	}
}

if ( ! function_exists( 'switch_to_blog' ) ) {
	function switch_to_blog( int $blogId ): bool {
		$GLOBALS['gtperf_test_blog_stack'][] = get_current_blog_id();
		$GLOBALS['gtperf_test_blog_id']      = $blogId;

		return true;
	}
}

if ( ! function_exists( 'restore_current_blog' ) ) {
	function restore_current_blog(): bool {
		$GLOBALS['gtperf_test_blog_id'] = array_pop( $GLOBALS['gtperf_test_blog_stack'] ) ?? 1;

		return true;
	}
}

if ( ! function_exists( 'update_site_option' ) ) {
	function update_site_option( string $name, mixed $value ): bool {
		$GLOBALS['gtperf_test_site_options'][ $name ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_site_option' ) ) {
	function delete_site_option( string $name ): bool {
		unset( $GLOBALS['gtperf_test_site_options'][ $name ] );

		return true;
	}
}

if ( ! function_exists( 'get_home_path' ) ) {
	function get_home_path(): string {
		return (string) ( $GLOBALS['gtperf_test_home_path'] ?? dirname( WP_CONTENT_DIR ) . '/' );
	}
}

if ( ! function_exists( 'get_main_site_id' ) ) {
	function get_main_site_id(): int {
		return 1;
	}
}

if ( ! function_exists( 'get_network' ) ) {
	function get_network(): object {
		return (object) array( 'path' => '/' );
	}
}

if ( ! function_exists( 'wp_remote_post' ) ) {
	/** @return array<string, mixed> */
	function wp_remote_post( string $url, array $args = array() ): array {
		$GLOBALS['gtperf_test_remote_posts'][] = compact( 'url', 'args' );

		return array( 'response' => array( 'code' => 200 ), 'body' => '' );
	}
}

// Paths::cacheRoot() derives every cache directory from WP_CONTENT_DIR. Point it
// at a scratch directory so filesystem-backed tests never touch a real site.
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	$gtperf_test_content = sys_get_temp_dir() . '/gt-performance-tests-' . getmypid();
	if ( ! is_dir( $gtperf_test_content ) ) {
		mkdir( $gtperf_test_content, 0o777, true );
	}
	define( 'WP_CONTENT_DIR', $gtperf_test_content );
}

if ( ! defined( 'AUTH_KEY' ) ) {
	define( 'AUTH_KEY', 'gt-performance-test-auth-key' );
}
if ( ! defined( 'SECURE_AUTH_SALT' ) ) {
	define( 'SECURE_AUTH_SALT', 'gt-performance-test-secure-auth-salt' );
}

// Settings::sanitize() is the one place every saved value is bounded, and it was
// unreachable from the suite for want of three sanitizers. These mirror WordPress
// closely enough to exercise the bounding logic, not to replace it.
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $value ): string {
		$value = strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		$value = preg_replace( '/[\r\n\t ]+/', ' ', $value ) ?? '';

		return trim( $value );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $value ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) ?? '';
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( string $value ): string {
		$value = trim( $value );

		return false === filter_var( $value, FILTER_VALIDATE_EMAIL ) ? '' : $value;
	}
}

// Output-escaping shims. EmbedOptimizer builds markup, so its tests need these.
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, ?string $domain = null ): string {
		unset( $domain );

		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

// WordPress's HTML API, loaded from the wordpress-no-content dev dependency.
//
// MediaOptimizer, FontOptimizer and CDN\UrlRewriter all rewrite markup through
// WP_HTML_Tag_Processor, and each returns the input untouched when the class is
// absent. Without this the optimizer tests passed by testing nothing.
$gtperf_html_api = dirname( __DIR__ ) . '/vendor/roots/wordpress-no-content/wp-includes/html-api';
if ( is_dir( $gtperf_html_api ) ) {
	// WP_Token_Map backs the named-character-reference table.
	require_once dirname( $gtperf_html_api ) . '/class-wp-token-map.php';

	// The tag processor calls two helpers that live outside html-api. utf8.php is
	// self-contained; wp_kses_uri_attributes() is a bare list, and requiring kses.php
	// for it would pull in most of WordPress.
	if ( ! function_exists( '_wp_can_use_pcre_u' ) ) {
		function _wp_can_use_pcre_u( $set = null ) {
			unset( $set );

			return (bool) @preg_match( '/^./u', 'a' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
	require_once dirname( $gtperf_html_api ) . '/utf8.php';
	// WordPress 6.9's set_attribute() runs esc_url() over URI attributes, so the
	// rewriter's output is escaped by the processor itself in production too.
	if ( ! function_exists( 'esc_url' ) ) {
		function esc_url( string $url, ?array $protocols = null, string $context = 'display' ): string {
			unset( $protocols, $context );
			$url = str_replace( array( ' ', '"', "'", '<', '>' ), array( '%20', '%22', '%27', '%3C', '%3E' ), trim( $url ) );

			return $url;
		}
	}

	if ( ! function_exists( 'wp_kses_uri_attributes' ) ) {
		/**
		 * @return list<string>
		 */
		function wp_kses_uri_attributes(): array {
			return array(
				'action', 'archive', 'background', 'cite', 'classid', 'codebase', 'data',
				'formaction', 'href', 'icon', 'longdesc', 'manifest', 'poster', 'profile',
				'src', 'usemap', 'xmlns',
			);
		}
	}

	require_once $gtperf_html_api . '/html5-named-character-references.php';
	foreach ( array( 'span', 'text-replacement', 'decoder', 'attribute-token', 'doctype-info', 'tag-processor' ) as $gtperf_html_class ) {
		$gtperf_html_file = $gtperf_html_api . '/class-wp-html-' . $gtperf_html_class . '.php';
		if ( is_file( $gtperf_html_file ) ) {
			require_once $gtperf_html_file;
		}
	}
}

// Transients, backed by a per-process store.
if ( ! function_exists( 'get_transient' ) ) {
	/**
	 * @return mixed
	 */
	function &gtperf_test_transients(): array {
		static $store = array();

		return $store;
	}

	function get_transient( string $transient ): mixed {
		$store = &gtperf_test_transients();

		return $store[ $transient ] ?? false;
	}

	function set_transient( string $transient, mixed $value, int $expiration = 0 ): bool {
		unset( $expiration );
		$store               = &gtperf_test_transients();
		$store[ $transient ] = $value;

		return true;
	}

	function delete_transient( string $transient ): bool {
		$store = &gtperf_test_transients();
		unset( $store[ $transient ] );

		return true;
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( string $type = 'mysql', bool|int $gmt = 0 ): string {
		unset( $gmt );

		return 'timestamp' === $type ? (string) time() : gmdate( 'Y-m-d H:i:s' );
	}
}

// A $wpdb stand-in for the repositories that record generation state. It accepts
// writes and returns nothing, which is what these tests need: the subject is the
// CSS the engine produces, not the row it logs alongside.
if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new class() {
		public string $prefix = 'wp_';

		public string $dbname = 'gtperf_unit';

		public string $options = 'wp_options';

		/**
		 * One process, so advisory locks (settings, schema, runner) are always granted.
		 */
		public function get_var( ?string $query = null ): ?string {
			return null !== $query && str_contains( $query, 'GET_LOCK(' ) ? '1' : null;
		}

		/**
		 * @param array<int, mixed> $arguments Ignored.
		 */
		public function __call( string $name, array $arguments ): mixed {
			unset( $name, $arguments );

			return null;
		}

		public function prepare( string $query, mixed ...$arguments ): string {
			unset( $arguments );

			return $query;
		}
	};
}

// Persistent object cache: set $GLOBALS['gtperf_test_ext_object_cache'] to true.
if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
	function wp_using_ext_object_cache( ?bool $using = null ): bool {
		return (bool) ( $GLOBALS['gtperf_test_ext_object_cache'] ?? false );
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( float|int $number, int $decimals = 0 ): string {
		return number_format( (float) $number, $decimals );
	}
}

if ( ! function_exists( 'size_format' ) ) {
	function size_format( int|float $bytes, int $decimals = 0 ): string {
		foreach ( array( 'GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024 ) as $unit => $size ) {
			if ( $bytes >= $size ) {
				return number_format( $bytes / $size, $decimals ) . ' ' . $unit;
			}
		}

		return number_format( (float) $bytes, $decimals ) . ' B';
	}
}

if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( string $scheme = 'auth' ): string {
		return 'gt-performance-test-salt-' . $scheme;
	}
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( array|string $key, string $value, string $url = '' ): string {
		if ( is_array( $key ) ) {
			// Like core add_query_arg(), new array values must already be encoded.
			$pairs = array();
			foreach ( $key as $name => $item ) {
				$pairs[] = $name . '=' . $item;
			}
			return $value . ( str_contains( $value, '?' ) ? '&' : '?' ) . implode( '&', $pairs );
		}
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
	}
}

if ( ! function_exists( 'remove_query_arg' ) ) {
	/** @param list<string>|string $keys Query keys. */
	function remove_query_arg( array|string $keys, string $url ): string {
		$parts = explode( '?', $url, 2 );
		if ( 1 === count( $parts ) ) {
			return $url;
		}
		parse_str( $parts[1], $query );
		foreach ( (array) $keys as $key ) {
			unset( $query[ $key ] );
		}
		return $parts[0] . ( $query ? '?' . http_build_query( $query ) : '' );
	}
}

// Exercise the real core enqueue and printing behavior, including loader filters.
require_once __DIR__ . '/wordpress-assets.php';

require_once __DIR__ . '/wp-cli-utils.php';

require_once __DIR__ . '/cache-headers.php';
