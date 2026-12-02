<?php
/**
 * RFC 9842 experiment for one explicitly published, self-contained classic script.
 * Only the trusted publication path reads a source into the dictionary store.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Optimization;

use GTPerformance\Core\NamedLock;
use GTPerformance\Core\SafeMode;
use GTPerformance\Core\Settings;

final class DictionaryDelivery {
	public const META = 'gtperf_dictionary_descriptor';
	public const DATA = 'gtperf_dictionary_bundle';
	private const LIMIT = 262144;
	private const ROUTE = 'gt-performance/v1/bundle/';
	private const MAGIC = "\x5e\x2a\x4d\x18\x20\x00\x00\x00";

	public function register(): void {
		// Old HTML may still reference an endpoint after delivery is disabled.
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		if ( Settings::get( 'delivery.dictionary', false ) ) {
			add_filter( 'script_loader_tag', array( $this, 'rewrite' ), 40, 2 );
		}
	}

	private static function family( string $source ): string {
		$id = rtrim( strtr( base64_encode( $source ), '+/', '-_' ), '=' );
		return $id . '.' . substr( hash_hmac( 'sha256', 'bundle|' . get_current_blog_id() . '|' . $id, wp_salt( 'auth' ) ), 0, 24 );
	}

	/** @return array{file:string,url:string}|null */
	private static function source( string $path ): ?array {
		if ( strlen( $path ) > 260 || ! preg_match( '~^(content/(?:themes|plugins)|includes/js)/[a-zA-Z0-9_./-]+\.js$~D', $path ) || preg_match( '~(?:^|/)\.~', $path ) ) {
			return null;
		}
		$content = str_starts_with( $path, 'content/' );
		$relative = substr( $path, $content ? 8 : 9 );
		$root = $content ? WP_CONTENT_DIR : ABSPATH . WPINC;
		$url = $content ? content_url( '/' . $relative ) : includes_url( $relative );
		$home = wp_parse_url( home_url() );
		$parts = wp_parse_url( $url );
		foreach ( array( 'scheme', 'host', 'port' ) as $key ) {
			if ( ( $home[ $key ] ?? null ) !== ( $parts[ $key ] ?? null ) ) {
				return null;
			}
		}
		return array(
			'file' => $root . '/' . $relative,
			'url' => $url,
		);
	}

	public function rewrite( string $tag, string $handle ): string {
		if ( is_admin() || is_user_logged_in() || SafeMode::active() || ! get_option( 'permalink_structure' ) || ( ! is_ssl() && ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) ) {
			return $tag;
		}
		$meta = get_option( self::META, array() );
		if ( ( $meta['handle'] ?? null ) !== $handle ) {
			return $tag;
		}
		if ( ! apply_filters( 'gt_performance_optimize_stage', true, 'javascript' ) || 'off' === PageOverrides::javascript() ) {
			return $tag;
		}
		$src = self::source( $meta['source'] );
		$p = new \WP_HTML_Tag_Processor( $tag );
		if ( ! $src || ! $p->next_tag( array( 'tag_name' => 'SCRIPT' ) ) || ! in_array( strtolower( (string) $p->get_attribute( 'type' ) ), array( '', 'application/javascript', 'text/javascript' ), true ) ) {
			return $tag;
		}
		$url = (string) $p->get_attribute( 'src' );
		if ( remove_query_arg( 'ver', $url ) !== $src['url'] || ! is_readable( $src['file'] ) || filesize( $src['file'] ) > self::LIMIT
			|| hash_file( 'sha256', $src['file'] ) !== $meta['version'] ) {
			return $tag;
		}
		$route = rest_url( self::ROUTE . self::family( $meta['source'] ) . '/' . $meta['version'] );
		if ( wp_parse_url( $route, PHP_URL_QUERY ) || wp_parse_url( $route, PHP_URL_HOST ) !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $tag;
		}
		$p->set_attribute( 'src', add_query_arg( 'gtperf_bundle', '1', $route ) );
		return $p->get_updated_html();
	}

	/** @return array<string,mixed>|\WP_Error */
	public static function publish( string $handle, string $path, string $pack = '' ): array|\WP_Error {
		$source = self::source( $path );
		if ( ! $handle || sanitize_key( $handle ) !== $handle || ! $source || ! is_file( $source['file'] ) || filesize( $source['file'] ) > self::LIMIT ) {
			return new \WP_Error( 'bundle_source', 'Choose a same-origin public classic JS file under content/themes, content/plugins or includes/js (up to 256 KiB).' );
		}
		$parts = explode( '/', $path );
		$publicDir = 'includes' === $parts[0] ? ABSPATH . WPINC . '/js' : WP_CONTENT_DIR . '/' . $parts[1];
		if ( 'content' === $parts[0] && count( $parts ) > 3 ) {
			$publicDir .= '/' . $parts[2]; // WordPress also supports symlinked plugin and theme directories.
		}
		$realFile = realpath( $source['file'] );
		$realDir = realpath( $publicDir );
		if ( ! $realFile || ! $realDir || ! str_starts_with( $realFile, $realDir . DIRECTORY_SEPARATOR ) ) {
			return new \WP_Error( 'bundle_location', 'Choose a source inside its public plugin, theme or core script directory.' );
		}
		if ( ! NamedLock::acquire( 'dictionary_publish', 60, 2 ) ) {
			return new \WP_Error( 'bundle_busy', 'Another bundle is being published.' );
		}
		try {
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( self::DATA, 'options' );
			$old = (array) get_option( self::DATA, array() );
			$body = file_get_contents( $source['file'], false, null, 0, self::LIMIT + 1 );
			if ( ! is_string( $body ) || '' === $body || strlen( $body ) > self::LIMIT ) {
				return new \WP_Error( 'bundle_read', 'Could not read a bounded script.' );
			}
			$version = hash( 'sha256', $body );
			$meta = array(
				'source' => $path,
				'handle' => $handle,
				'version' => $version,
			);
			if ( ( $old['source'] ?? '' ) !== $path ) {
				$old = array();
			}
			$previous = ( $old['version'] ?? '' ) === $version ? ( $old['previous'] ?? '' ) : ( $old['version'] ?? '' );
			$raw = '';
			if ( '' !== $pack ) {
				$p = json_decode( $pack, true );
				if ( ! $previous || ( $p['from'] ?? null ) !== $previous || ( $p['to'] ?? null ) !== $version || ! is_string( $p['frame'] ?? null ) ) {
					return new \WP_Error( 'bundle_mismatch', 'The pack must match the published predecessor and the exact current source.' );
				}
				$raw = base64_decode( $p['frame'], true );
				if ( ! is_string( $raw ) || strlen( $raw ) > self::LIMIT || ! str_starts_with( $raw, "\x28\xb5\x2f\xfd" ) || hash( 'sha256', $raw ) !== ( $p['frame_sha256'] ?? '' ) ) {
					return new \WP_Error( 'bundle_frame', 'Invalid Zstandard frame or checksum.' );
				}
			} elseif ( $previous && ( $old['version'] ?? '' ) !== $version && function_exists( 'zstd_compress_dict' ) ) {
				$raw = zstd_compress_dict( $body, $old['body'] );
				if ( ! is_string( $raw ) ) {
					return new \WP_Error( 'bundle_encoder', 'The Zstandard encoder failed.' );
				}
			} elseif ( ( $old['version'] ?? '' ) === $version ) {
				$raw = (string) base64_decode( $old['frame'] ?? '', true );
			}
			if ( $raw && function_exists( 'zstd_uncompress_dict' ) ) {
				$base = ( $old['version'] ?? '' ) === $version ? $old['old_body'] : $old['body'];
				if ( zstd_uncompress_dict( $raw, $base ) !== $body ) {
					return new \WP_Error( 'bundle_decode', 'The dictionary frame did not reproduce the current source.' );
				}
			}
			$gzip = function_exists( 'gzencode' ) ? gzencode( $body, 6 ) : false;
			$gzip = is_string( $gzip ) ? $gzip : '';
			if ( $raw && strlen( $raw ) + 40 >= min( strlen( $body ), $gzip ? strlen( $gzip ) : PHP_INT_MAX ) ) {
				$raw = '';
			}
			$data = $meta + array(
				'body' => $body,
				'gzip' => base64_encode( $gzip ),
				'frame' => base64_encode( $raw ),
				'previous' => $previous,
				'old_body' => ( $old['version'] ?? '' ) === $version ? ( $old['old_body'] ?? '' ) : ( $old['body'] ?? '' ),
			);
			$meta += array(
				'bytes' => strlen( $body ),
				'gzip_bytes' => strlen( $gzip ),
				'dcz_bytes' => $raw ? strlen( $raw ) + 40 : 0,
				'previous' => $previous,
			);
			if ( ! update_option( self::DATA, $data, false ) && get_option( self::DATA ) !== $data ) {
				return new \WP_Error( 'bundle_storage', 'WordPress could not save the bundle.' );
			}
			if ( ! update_option( self::META, $meta, false ) && get_option( self::META ) !== $meta ) {
				return new \WP_Error( 'bundle_storage', 'WordPress could not save the bundle descriptor. Retry publication.' );
			}
			return $meta;
		} finally {
			NamedLock::release( 'dictionary_publish' );
		}
	}

	public function routes(): void {
		register_rest_route(
			'gt-performance/v1',
			'/bundle/(?P<family>[A-Za-z0-9_-]{1,350}\.[a-f0-9]{24})/(?P<version>[a-f0-9]{64})',
			array(
				'methods' => array( 'GET', 'HEAD' ),
				'callback' => array( $this, 'respond' ),
				'permission_callback' => '__return_true',
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'serveBytes' ), 10, 3 );
	}

	public function respond( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_url_params();
		$family = $params['family'];
		$path = base64_decode( strtr( explode( '.', $family )[0], '-_', '+/' ), true );
		$source = is_string( $path ) && hash_equals( self::family( $path ), $family ) ? self::source( $path ) : null;
		$headers = array(
			'Cache-Control' => 'private, no-store',
			'CDN-Cache-Control' => 'no-store',
			'Cloudflare-CDN-Cache-Control' => 'no-store',
			'X-LiteSpeed-Cache-Control' => 'no-cache',
			'Content-Type' => 'application/javascript; charset=UTF-8',
			'X-Content-Type-Options' => 'nosniff',
		);
		if ( ! $source ) {
			return new \WP_REST_Response( '', 404, $headers );
		}
		$data = Settings::get( 'delivery.dictionary', false ) && ! SafeMode::active() ? (array) get_option( self::DATA, array() ) : array();
		$current = ( $data['version'] ?? '' ) === $params['version'];
		if ( ( $data['source'] ?? '' ) !== $path || ( ! $current && ( $data['previous'] ?? '' ) !== $params['version'] ) ) {
			return new \WP_REST_Response( '', 302, $headers + array( 'Location' => add_query_arg( 'ver', $params['version'], $source['url'] ) ) );
		}
		$body = $current ? $data['body'] : $data['old_body'];
		$headers['Cache-Control'] = 'private, max-age=604800, immutable, no-transform';
		$headers['Vary'] = 'Accept-Encoding, Available-Dictionary, Sec-Fetch-Site';
		$pattern = wp_parse_url( rest_url( self::ROUTE . $family . '/' ), PHP_URL_PATH ) . '*';
		$headers['Use-As-Dictionary'] = 'match="' . $pattern . '", match-dest=("script")';
		$enc = self::encodings( (string) $request->get_header( 'accept_encoding' ) );
		$gzip = $enc['gzip'] ?? $enc['*'] ?? 0;
		$identity = $enc['identity'] ?? ( isset( $enc['*'] ) && 0.0 === $enc['*'] ? 0 : 0.001 );
		$dcz = $enc['dcz'] ?? 0;
		$previous = $data['previous'];
		if ( $current && $previous && $data['frame'] && $dcz > 0 && $dcz >= max( $gzip, $identity ) && 'same-origin' === $request->get_header( 'sec_fetch_site' )
			&& ':' . base64_encode( (string) hex2bin( $previous ) ) . ':' === $request->get_header( 'available_dictionary' ) ) {
			$headers['Content-Encoding'] = 'dcz';
			$body = self::MAGIC . hex2bin( $previous ) . base64_decode( $data['frame'] );
		} elseif ( $gzip > 0 && $gzip >= $identity && function_exists( 'gzencode' ) ) {
			$compressed = $current ? base64_decode( $data['gzip'] ) : gzencode( $body, 6 );
			if ( is_string( $compressed ) && '' !== $compressed ) {
				$headers['Content-Encoding'] = 'gzip';
				$body = $compressed;
			}
		}
		if ( ! isset( $headers['Content-Encoding'] ) && $identity <= 0 ) {
			return new \WP_REST_Response(
				'',
				406,
				array(
					'Cache-Control' => 'no-store',
					'Vary' => $headers['Vary'],
				)
			);
		}
		$headers['Content-Length'] = (string) strlen( $body );
		return new \WP_REST_Response( 'HEAD' === $request->get_method() ? '' : $body, 200, $headers );
	}

	/** @return array<string,float> */
	private static function encodings( string $header ): array {
		$out = array();
		foreach ( explode( ',', strtolower( $header ) ) as $item ) {
			if ( preg_match( '/^\s*(gzip|dcz|identity|\*)\s*(?:;\s*q=(0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?))?\s*$/D', $item, $m ) ) {
				$out[ $m[1] ] = isset( $m[2] ) ? (float) $m[2] : 1.0;
			}
		}
		return $out;
	}

	public function serveBytes( bool $served, \WP_REST_Response $response, \WP_REST_Request $request ): bool {
		if ( $served || ! str_starts_with( $request->get_route(), '/' . self::ROUTE ) || ! is_string( $response->get_data() ) ) {
			return $served;
		}
		echo $response->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Approved public JS or negotiated binary representation, never HTML.
		return true;
	}
}
