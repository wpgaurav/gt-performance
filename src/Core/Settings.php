<?php
/**
 * Versioned plugin settings.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Core;

use GTPerformance\Cache\ConfigFile;

final class Settings {
	public const OPTION = 'gt_performance_settings';
	public const CONFIG_ERROR = 'gt_performance_runtime_config_error';
	private static bool $saving = false;

	public static function isSaving(): bool {
		return self::$saving;
	}

	public static function configurationError(): string {
		return __( 'Settings could not be applied to the runtime cache. Previous settings were retained and may still be active. Check cache directory permissions and PHP OpenSSL, then save again.', 'gt-performance' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'generation' => 1,
			'cache'      => array(
				'enabled'              => true,
				'mode'                 => 'store',
				'post_publish_purge'   => 'related',
				'fresh_ttl'            => 3600,
				'stale_ttl'            => 86400,
				'browser_ttl'          => 300,
				'stale_if_error'       => 86400,
				'ignored_query_params' => array(
					'fbclid',
					'gclid',
					'gbraid',
					'msclkid',
					'utm_campaign',
					'utm_content',
					'utm_medium',
					'utm_source',
					'utm_term',
				),
				'bypass_query_params'  => array(
					'add-to-cart',
					'customize_changeset_uuid',
					'elementor-preview',
					'fluent-cart',
					'preview',
					's',
					'wc-ajax',
					'gtperf_verify',
					'gtperf_safe_mode',
					'gtperf_css_preview',
					'gtperf_css_build',
					'gtperf_js',
				),
				'vary_query_params'    => array(),
				'bypass_paths'         => array(
					'/wp-admin/',
					'/wp-login.php',
					'/wp-cron.php',
					'/wp-json/',
					'/xmlrpc.php',
				),
				'bypass_cookies'       => array(
					'comment_author_',
					'wordpress_logged_in_',
					'wordpress_no_cache',
					'wp-postpass_',
				),
				'separate_mobile'      => false,
				// Store gzip, and Brotli where PHP has the extension, beside each page.
				'precompress'          => true,
				// Keep a copy the web server can serve without PHP, through the server
				// rules a site owner adds from the Cache screen.
				'static'               => false,
				// Let LiteSpeed's own cache answer hits, driven by response headers.
				'litespeed'            => false,
				'entry_budget'         => 5000,
				'preload'              => true,
				'preload_max_urls'     => 200,
				'preload_sitemaps'     => array(),
			),
			'cloudflare' => array(
				'enabled'            => false,
				'auth_mode'          => 'token',
				'zone_id'            => '',
				'domain'             => '',
				'api_token'          => '',
				'global_api_key'     => '',
				'email'              => '',
				'edge_ttl'           => 0,
				'drift_hash'         => '',
			),
			'xcloud'     => array(
				'enabled'                  => false,
				'domain'                   => '',
				'site_uuid'                => '',
				'server_id'                => 0,
				'site_id'                  => 0,
				'api_token'                => '',
				'dashboard_url'             => '',
				'stack'                     => '',
				'page_cache_enabled'        => false,
				'page_cache_source'         => '',
				'redis_enabled'             => false,
				'object_cache_pro'          => false,
				'free_edge_cache_enabled'   => false,
				'enterprise_available'      => false,
				'enterprise_requests'       => 0,
				'enterprise_edge_requests'  => 0,
				'enterprise_hit_percent'    => 0.0,
				'checked_at'                => '',
			),
			'cdn'        => array(
				'enabled'    => false,
				'url'        => '',
				'file_types' => array(
					'css',
					'js',
					'mjs',
					'jpg',
					'jpeg',
					'png',
					'gif',
					'webp',
					'avif',
					'svg',
					'ico',
					'woff',
					'woff2',
					'ttf',
					'otf',
					'eot',
				),
			),
			'css'        => array(
				'enabled'              => false,
				'mode'                 => 'file',
				'critical_budget'      => 14336,
				'keep_dynamic_states'  => true,
				'rollout_percent'       => 100,
				'safelist'             => array(),
				'excluded_stylesheets' => array(),
			),
			'javascript' => array(
				'minify'         => false,
				'defer'          => false,
				'delay'          => false,
				'staged'         => false,
				'ready_handles'  => array(),
				'delay_patterns' => array(
					'clarity.ms',
					'connect.facebook.net',
					'google-analytics.com',
					'googletagmanager.com',
					'hotjar.com',
				),
				'exclusions'     => array(),
			),
			'media'      => array(
				'lazy_load'             => true,
				'add_dimensions'        => true,
				'critical_images'       => 2,
				'optimize_uploads'      => false,
				'excluded_variant_sizes' => array(),
				'rewrite_variants'      => false,
				'format'                => 'webp',
				'compression'           => 82,
				'youtube_previews'      => false,
				'lazy_render_selectors' => array(),
				'hero_rules'            => array(),
				'browser_processing'    => 'default',
				'cap_bit_depth'         => false,
			),
			'fonts'      => array(
				'self_host_google' => false,
				'font_display'     => 'swap',
			),
			'database'   => array(
				'enabled'          => false,
				'schedule'         => 'weekly',
				'retain_revisions' => 5,
				'tasks'            => array(
					'revisions',
					'auto_drafts',
					'spam_comments',
					'trashed_posts',
					'trashed_comments',
					'expired_transients',
					'optimize_tables',
				),
			),
			'bloat'      => array(
				'disable_emojis'                 => false,
				'disable_dashicons'              => false,
				'disable_embeds'                 => false,
				'disable_xmlrpc'                 => false,
				'remove_rsd_link'                => false,
				'remove_jquery_migrate'          => false,
				'hide_wp_version'                => false,
				'remove_shortlink'               => false,
				'disable_rss_feeds'              => false,
				'disable_secondary_feeds'        => false,
				'remove_feed_links'              => false,
				'remove_secondary_feed_links'    => false,
				'disable_self_pingbacks'         => false,
				'disable_rest_api'               => 'default',
				'remove_rest_api_links'          => false,
				'disable_google_maps'            => false,
				'google_maps_exclusions'         => array(),
				'disable_password_strength_meter' => false,
				'disable_comments'               => false,
				'remove_comment_urls'            => false,
				'blank_favicon'                  => false,
				'remove_global_styles'           => false,
				'separate_block_styles'          => false,
				'heartbeat_mode'                 => 'reduce',
				'heartbeat_seconds'              => 60,
				'autosave_interval'              => 60,
				'random_content'                 => 'default',
				'disable_admin_prefetch'         => false,
			),
			'redis'      => array(
				'enabled'            => false,
				'host'               => '127.0.0.1',
				'port'               => 6379,
				'database'           => 0,
				'username'           => '',
				'password'           => '',
				'tls'                => false,
				'persistent'         => true,
				'prefix'             => '',
				'connection_timeout' => 0.5,
				'read_timeout'       => 0.5,
			),
			'commerce'   => array(
				'fluentcart'  => true,
				'edd'         => true,
				'woocommerce' => true,
			),
			'integrations' => array(
				'auto_protection'   => true,
				'perfmatters_owner' => 'automatic',
				'akismet'           => true,
				'jetpack'           => true,
			),
			'agents'     => array(
				'mode' => 'off',
			),
			'delivery'   => array(
				'mode'       => 'off',
				'target'     => '',
				'font'       => '',
				'dictionary' => false,
			),
			'speculation' => array(
				'mode' => 'core',
			),
			'advisor'    => array(
				'enabled'  => false,
				'provider' => '',
			),
			'debug'      => false,
			'remove_data_on_uninstall' => false,
		);

		// A network site that never saved its own settings inherits the network's.
		return is_multisite() ? self::merge( $defaults, Network::defaults() ) : $defaults;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return self::merged( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * A saved option value completed with current defaults.
	 *
	 * @param array<string, mixed> $saved Raw option value.
	 * @return array<string, mixed>
	 */
	public static function merged( array $saved ): array {
		return self::merge( self::defaults(), $saved );
	}

	public static function get( string $path, mixed $fallback = null ): mixed {
		$value = self::all();

		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $fallback;
			}

			$value = $value[ $segment ];
		}

		return $value;
	}

	/**
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$defaults = self::defaults();
		$current  = self::all();
		$merged   = self::merge( $current, $input );

		$merged['generation'] = max( 1, (int) $current['generation'] );
		$merged['debug']     = (bool) ( $merged['debug'] ?? false );
		$merged['remove_data_on_uninstall'] = (bool) ( $merged['remove_data_on_uninstall'] ?? false );

		$merged['cache']['entry_budget'] = max( 0, min( 200000, (int) ( $merged['cache']['entry_budget'] ?? 5000 ) ) );

		foreach ( array( 'fresh_ttl', 'stale_ttl', 'browser_ttl', 'stale_if_error' ) as $key ) {
			$merged['cache'][ $key ] = max( 0, (int) ( $merged['cache'][ $key ] ?? $defaults['cache'][ $key ] ) );
		}

		$merged['cache']['enabled']          = (bool) ( $merged['cache']['enabled'] ?? false );
		$merged['cache']['mode']             = 'optimize' === ( $merged['cache']['mode'] ?? 'store' ) ? 'optimize' : 'store';
		$merged['cache']['separate_mobile']  = (bool) ( $merged['cache']['separate_mobile'] ?? false );
		$merged['cache']['precompress']      = (bool) ( $merged['cache']['precompress'] ?? true );
		$merged['cache']['static']           = (bool) ( $merged['cache']['static'] ?? false );
		$merged['cache']['litespeed']        = (bool) ( $merged['cache']['litespeed'] ?? false );
		$merged['cache']['preload']          = (bool) ( $merged['cache']['preload'] ?? true );
		$merged['cache']['preload_max_urls'] = max( 0, min( 2000, (int) ( $merged['cache']['preload_max_urls'] ?? 200 ) ) );
		$merged['cache']['preload_sitemaps'] = self::sanitizeSitemaps( $merged['cache']['preload_sitemaps'] ?? array() );
		$merged['advisor']['enabled']        = (bool) ( $merged['advisor']['enabled'] ?? false );
		$merged['advisor']['provider']       = sanitize_key( (string) ( $merged['advisor']['provider'] ?? '' ) );
		$mode = $merged['delivery']['mode'] ?? '';
		$merged['delivery']['mode'] = in_array( $mode, array( 'observe', 'trial', 'apply', 'omit' ), true ) ? $mode : 'off';
		$target = $merged['delivery']['target'] ?? '';
		$merged['delivery']['target'] = is_string( $target ) && preg_match( '/^[a-z0-9_-]{1,64}\|(mobile|desktop)\|(text|img-(?:[0-9]|1[01]))$/D', $target ) ? $target : '';
		$font = $merged['delivery']['font'] ?? '';
		$merged['delivery']['font'] = is_string( $font ) && preg_match( '~^/(?!/)[a-zA-Z0-9_./%-]+\.woff2$~iD', $font ) ? $font : '';
		$merged['speculation']['mode']       = in_array( $merged['speculation']['mode'] ?? 'core', \GTPerformance\Optimization\SpeculationPolicy::MODES, true ) ? (string) $merged['speculation']['mode'] : 'core';
		$merged['agents']['mode']            = in_array( $merged['agents']['mode'] ?? 'off', \GTPerformance\Abilities\Permissions::MODES, true ) ? (string) $merged['agents']['mode'] : 'off';
		$merged['cache']['post_publish_purge'] = ( new \GTPerformance\Cache\PostPublishPurgePolicy() )->sanitize(
			(string) ( $merged['cache']['post_publish_purge'] ?? 'related' )
		);

		$authMode                         = (string) ( $merged['cloudflare']['auth_mode'] ?? 'token' );
		$merged['cloudflare']['auth_mode'] = in_array( $authMode, array( 'token', 'global' ), true ) ? $authMode : 'token';
		$merged['cloudflare']['email']     = sanitize_email( (string) ( $merged['cloudflare']['email'] ?? '' ) );
		$merged['cloudflare']['domain']    = self::sanitizeDomain( (string) ( $merged['cloudflare']['domain'] ?? '' ) );
		$merged['cloudflare']['zone_id']   = sanitize_text_field( (string) ( $merged['cloudflare']['zone_id'] ?? '' ) );
		$merged['cloudflare']['edge_ttl']  = max( 0, min( 31536000, (int) ( $merged['cloudflare']['edge_ttl'] ?? 0 ) ) );
		$merged['xcloud']['domain']         = self::sanitizeDomain( (string) ( $merged['xcloud']['domain'] ?? '' ) );
		$siteUuid                           = strtolower( sanitize_text_field( (string) ( $merged['xcloud']['site_uuid'] ?? '' ) ) );
		$merged['xcloud']['site_uuid']      = preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $siteUuid ) ? $siteUuid : '';
		$merged['xcloud']['server_id']      = max( 0, (int) ( $merged['xcloud']['server_id'] ?? 0 ) );
		$merged['xcloud']['site_id']        = max( 0, (int) ( $merged['xcloud']['site_id'] ?? 0 ) );
		$merged['xcloud']['dashboard_url']  = self::sanitizeXcloudDashboardUrl( (string) ( $merged['xcloud']['dashboard_url'] ?? '' ) );
		$merged['xcloud']['stack']          = sanitize_key( (string) ( $merged['xcloud']['stack'] ?? '' ) );
		$merged['xcloud']['page_cache_source'] = sanitize_text_field( (string) ( $merged['xcloud']['page_cache_source'] ?? '' ) );
		$merged['xcloud']['enterprise_requests'] = max( 0, (int) ( $merged['xcloud']['enterprise_requests'] ?? 0 ) );
		$merged['xcloud']['enterprise_edge_requests'] = max( 0, (int) ( $merged['xcloud']['enterprise_edge_requests'] ?? 0 ) );
		$merged['xcloud']['enterprise_hit_percent'] = max( 0.0, min( 100.0, (float) ( $merged['xcloud']['enterprise_hit_percent'] ?? 0.0 ) ) );
		$merged['xcloud']['checked_at']     = sanitize_text_field( (string) ( $merged['xcloud']['checked_at'] ?? '' ) );
		$merged['cdn']['url']               = self::sanitizeCdnUrl( (string) ( $merged['cdn']['url'] ?? '' ) );
		$merged['cdn']['file_types']        = array_values(
			array_intersect(
				array_map(
					static fn( string $type ): string => strtolower( ltrim( $type, '.' ) ),
					self::sanitizeList( $merged['cdn']['file_types'] ?? array() )
				),
				self::allowedCdnFileTypes()
			)
		);

		foreach ( array( 'ignored_query_params', 'bypass_query_params', 'vary_query_params', 'bypass_paths', 'bypass_cookies' ) as $key ) {
			$merged['cache'][ $key ] = self::sanitizeList( $merged['cache'][ $key ] ?? array() );
		}

		$mode                             = (string) ( $merged['css']['mode'] ?? 'file' );
		$merged['css']['mode']            = in_array( $mode, array( 'file', 'inline', 'hybrid' ), true ) ? $mode : 'file';
		$merged['css']['critical_budget'] = max( 2048, min( 51200, (int) ( $merged['css']['critical_budget'] ?? 14336 ) ) );
		$rollout                           = (int) ( $merged['css']['rollout_percent'] ?? 100 );
		$merged['css']['rollout_percent'] = in_array( $rollout, array( 0, 10, 25, 50, 100 ), true ) ? $rollout : 100;

		$format                     = (string) ( $merged['media']['format'] ?? 'webp' );
		$merged['media']['format'] = in_array( $format, array( 'webp', 'avif' ), true ) ? $format : 'webp';

		$fontDisplay                     = (string) ( $merged['fonts']['font_display'] ?? 'swap' );
		$merged['fonts']['font_display'] = in_array( $fontDisplay, array( 'swap', 'fallback', 'optional', 'block' ), true ) ? $fontDisplay : 'swap';

		$schedule                        = (string) ( $merged['database']['schedule'] ?? 'weekly' );
		$merged['database']['schedule'] = in_array( $schedule, array( 'daily', 'weekly', 'monthly' ), true ) ? $schedule : 'weekly';
		$merged['database']['tasks']    = array_values(
			array_intersect(
				self::sanitizeList( $merged['database']['tasks'] ?? array() ),
				array(
					'revisions',
					'auto_drafts',
					'spam_comments',
					'trashed_posts',
					'trashed_comments',
					'expired_transients',
					'all_transients',
					'optimize_tables',
				)
			)
		);

		$restMode                            = (string) ( $merged['bloat']['disable_rest_api'] ?? 'default' );
		$merged['bloat']['disable_rest_api'] = in_array( $restMode, array( 'default', 'non_admin', 'disabled' ), true ) ? $restMode : 'default';
		$heartbeatMode                       = (string) ( $merged['bloat']['heartbeat_mode'] ?? 'reduce' );
		$merged['bloat']['heartbeat_mode']   = in_array( $heartbeatMode, array( 'default', 'reduce', 'disable_dashboard', 'disabled' ), true ) ? $heartbeatMode : 'reduce';
		$randomMode                           = (string) ( $merged['bloat']['random_content'] ?? 'default' );
		$merged['bloat']['random_content']    = in_array( $randomMode, \GTPerformance\Database\CoreFeatureControls::RANDOM_MODES, true ) ? $randomMode : 'default';
		$browserMode                          = (string) ( $merged['media']['browser_processing'] ?? 'default' );
		$merged['media']['browser_processing'] = in_array( $browserMode, \GTPerformance\Database\CoreFeatureControls::BROWSER_PROCESSING_MODES, true ) ? $browserMode : 'default';
		$perfmattersOwner                     = (string) ( $merged['integrations']['perfmatters_owner'] ?? 'automatic' );
		$merged['integrations']['perfmatters_owner'] = in_array( $perfmattersOwner, array( 'automatic', 'gt_performance', 'perfmatters' ), true )
			? $perfmattersOwner
			: 'automatic';

		$booleanPaths = array(
			array( 'cloudflare', 'enabled' ),
			array( 'xcloud', 'enabled' ),
			array( 'xcloud', 'page_cache_enabled' ),
			array( 'xcloud', 'redis_enabled' ),
			array( 'xcloud', 'object_cache_pro' ),
			array( 'xcloud', 'free_edge_cache_enabled' ),
			array( 'xcloud', 'enterprise_available' ),
			array( 'cdn', 'enabled' ),
			array( 'css', 'enabled' ),
			array( 'css', 'keep_dynamic_states' ),
			array( 'javascript', 'minify' ),
			array( 'javascript', 'defer' ),
			array( 'javascript', 'delay' ),
			array( 'javascript', 'staged' ),
			array( 'delivery', 'dictionary' ),
			array( 'media', 'lazy_load' ),
			array( 'media', 'add_dimensions' ),
			array( 'media', 'optimize_uploads' ),
			array( 'media', 'rewrite_variants' ),
			array( 'media', 'youtube_previews' ),
			array( 'media', 'cap_bit_depth' ),
			array( 'fonts', 'self_host_google' ),
			array( 'database', 'enabled' ),
			array( 'bloat', 'disable_emojis' ),
			array( 'bloat', 'disable_dashicons' ),
			array( 'bloat', 'disable_embeds' ),
			array( 'bloat', 'disable_xmlrpc' ),
			array( 'bloat', 'remove_rsd_link' ),
			array( 'bloat', 'remove_jquery_migrate' ),
			array( 'bloat', 'hide_wp_version' ),
			array( 'bloat', 'remove_shortlink' ),
			array( 'bloat', 'disable_rss_feeds' ),
			array( 'bloat', 'disable_secondary_feeds' ),
			array( 'bloat', 'remove_feed_links' ),
			array( 'bloat', 'remove_secondary_feed_links' ),
			array( 'bloat', 'disable_self_pingbacks' ),
			array( 'bloat', 'remove_rest_api_links' ),
			array( 'bloat', 'disable_google_maps' ),
			array( 'bloat', 'disable_password_strength_meter' ),
			array( 'bloat', 'disable_comments' ),
			array( 'bloat', 'remove_comment_urls' ),
			array( 'bloat', 'blank_favicon' ),
			array( 'bloat', 'remove_global_styles' ),
			array( 'bloat', 'separate_block_styles' ),
			array( 'bloat', 'disable_admin_prefetch' ),
			array( 'redis', 'enabled' ),
			array( 'redis', 'tls' ),
			array( 'redis', 'persistent' ),
			array( 'commerce', 'fluentcart' ),
			array( 'commerce', 'edd' ),
			array( 'commerce', 'woocommerce' ),
			array( 'integrations', 'auto_protection' ),
			array( 'integrations', 'akismet' ),
			array( 'integrations', 'jetpack' ),
		);
		foreach ( $booleanPaths as $path ) {
			$merged[ $path[0] ][ $path[1] ] = (bool) ( $merged[ $path[0] ][ $path[1] ] ?? false );
		}

		$merged['media']['compression']           = max( 30, min( 100, (int) ( $merged['media']['compression'] ?? 82 ) ) );
		$merged['media']['critical_images']       = max( 0, min( 10, (int) ( $merged['media']['critical_images'] ?? 2 ) ) );
		$merged['media']['hero_rules']            = array_values(
			array_filter(
				self::sanitizeList( $merged['media']['hero_rules'] ?? array() ),
				static fn ( string $line ): bool => null !== \GTPerformance\Optimization\HeroRules::parseLine( $line )
			)
		);
		$merged['database']['retain_revisions']   = max( 0, min( 100, (int) ( $merged['database']['retain_revisions'] ?? 5 ) ) );
		$merged['bloat']['heartbeat_seconds']     = max( 15, min( 120, (int) ( $merged['bloat']['heartbeat_seconds'] ?? 60 ) ) );
		$merged['bloat']['autosave_interval']      = max( 15, min( 3600, (int) ( $merged['bloat']['autosave_interval'] ?? 60 ) ) );
		$merged['redis']['host']                   = self::sanitizeRedisHost( (string) ( $merged['redis']['host'] ?? '127.0.0.1' ) );
		$merged['redis']['port']                   = max( 0, min( 65535, (int) ( $merged['redis']['port'] ?? 6379 ) ) );
		$merged['redis']['database']               = max( 0, min( 255, (int) ( $merged['redis']['database'] ?? 0 ) ) );
		$merged['redis']['username']               = sanitize_text_field( (string) ( $merged['redis']['username'] ?? '' ) );
		$merged['redis']['password']               = (string) ( $merged['redis']['password'] ?? '' );
		$merged['redis']['prefix']                 = preg_replace( '/[^a-zA-Z0-9:_-]/', '', (string) ( $merged['redis']['prefix'] ?? '' ) ) ?? '';
		$merged['redis']['connection_timeout']     = max( 0.1, min( 10.0, (float) ( $merged['redis']['connection_timeout'] ?? 0.5 ) ) );
		$merged['redis']['read_timeout']           = max( 0.1, min( 10.0, (float) ( $merged['redis']['read_timeout'] ?? 0.5 ) ) );
		$merged['bloat']['google_maps_exclusions'] = self::sanitizeList( $merged['bloat']['google_maps_exclusions'] ?? array() );
		$merged['media']['excluded_variant_sizes'] = self::sanitizeList( $merged['media']['excluded_variant_sizes'] ?? array() );
		$merged['media']['lazy_render_selectors'] = self::sanitizeList( $merged['media']['lazy_render_selectors'] ?? array() );
		$merged['javascript']['exclusions']       = self::sanitizeList( $merged['javascript']['exclusions'] ?? array() );
		$merged['javascript']['ready_handles'] = array_values( array_filter( array_map( 'sanitize_key', self::sanitizeList( $merged['javascript']['ready_handles'] ?? array() ) ) ) );
		$merged['javascript']['delay_patterns']   = self::sanitizeList( $merged['javascript']['delay_patterns'] ?? array() );
		$safelist                                  = \GTPerformance\Optimization\Css\SelectorSafelist::split( $merged['css']['safelist'] ?? array() );
		$safelist                                  = array_map( 'sanitize_text_field', $safelist );
		$merged['css']['safelist']                 = ( new \GTPerformance\Optimization\Css\SelectorSafelist() )->validate( $safelist )['valid'];
		$merged['css']['excluded_stylesheets']    = self::sanitizeList( $merged['css']['excluded_stylesheets'] ?? array() );
		$clean = self::merge( $defaults, $merged );

		// `generation` is part of every cache key, so advancing it retires every stored
		// page and purges the origin and the edge. Only a change to what a visitor is
		// served, or to which request gets which copy, is worth that.
		if ( self::affectsCachedPages( $current, $clean ) ) {
			$clean['generation'] = $clean['generation'] + 1;
		}

		return $clean;
	}

	/**
	 * Settings that never change a stored page, its headers, or which request it
	 * answers: credentials, connection status, background work, and admin-only
	 * behavior. Anything not listed here counts as cache-relevant, so a new setting
	 * purges until someone decides it does not need to.
	 */
	private const OUTPUT_NEUTRAL = array(
		'cache.post_publish_purge',
		'cache.precompress',
		'cache.static',
		'cache.litespeed',
		'cache.entry_budget',
		'cache.preload',
		'cache.preload_max_urls',
		'cache.preload_sitemaps',
		'cloudflare.auth_mode',
		'cloudflare.zone_id',
		'cloudflare.domain',
		'cloudflare.api_token',
		'cloudflare.global_api_key',
		'cloudflare.email',
		'cloudflare.drift_hash',
		'xcloud',
		'media.optimize_uploads',
		'media.excluded_variant_sizes',
		'media.compression',
		'media.browser_processing',
		'media.cap_bit_depth',
		'database',
		'bloat.heartbeat_mode',
		'bloat.heartbeat_seconds',
		'bloat.autosave_interval',
		// Random redirects are never cached, nor are the 404s that replace them.
		'bloat.random_content',
		'bloat.disable_admin_prefetch',
		'redis',
		'agents',
		'advisor',
		'remove_data_on_uninstall',
	);

	/**
	 * Whether moving from one complete settings array to another changes what the
	 * page cache stores or serves.
	 *
	 * @param array<string, mixed> $from Settings before.
	 * @param array<string, mixed> $to   Settings after.
	 */
	public static function affectsCachedPages( array $from, array $to ): bool {
		$strip = static function ( array $settings ): array {
			unset( $settings['generation'] );
			foreach ( self::OUTPUT_NEUTRAL as $path ) {
				$parts = explode( '.', $path, 2 );
				if ( 1 === count( $parts ) ) {
					unset( $settings[ $parts[0] ] );
				} elseif ( is_array( $settings[ $parts[0] ] ?? null ) ) {
					unset( $settings[ $parts[0] ][ $parts[1] ] );
				}
			}
			return self::sortKeys( $settings );
		};

		return $strip( self::merge( self::defaults(), $from ) ) !== $strip( self::merge( self::defaults(), $to ) );
	}

	/**
	 * Key order differs between a stored option and a fresh merge; lists keep theirs.
	 *
	 * @param array<mixed> $value Settings subtree.
	 * @return array<mixed>
	 */
	private static function sortKeys( array $value ): array {
		foreach ( $value as $key => $child ) {
			if ( is_array( $child ) ) {
				$value[ $key ] = self::sortKeys( $child );
			}
		}
		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $settings Settings to persist.
	 */
	public static function save( array $settings ): bool {
		if ( ! \GTPerformance\Configuration\SettingsLock::acquire() ) {
			return false;
		}
		try {
			$clean = self::sanitize( $settings );
			if ( ! self::compile( $clean ) ) {
				return false;
			}
			self::$saving = true;
			try {
				$saved = update_option( self::OPTION, $clean, false );
			} finally {
				self::$saving = false;
			}
			if ( $saved || get_option( self::OPTION ) === $clean ) {
				return true;
			}
			// A database failure must not leave the runtime on uncommitted settings.
			self::compile();
			update_option( self::CONFIG_ERROR, true, false );
			return false;
		} finally {
			\GTPerformance\Configuration\SettingsLock::release();
		}
	}

	/**
	 * Save only what a caller changed, on top of settings read under the lock.
	 *
	 * Callers that read settings, make a slow remote call, and then save would
	 * otherwise overwrite anything another administrator saved in between.
	 *
	 * @param array<string, mixed> $before Settings as the caller read them.
	 * @param array<string, mixed> $after  The caller's modified copy.
	 */
	public static function saveChanges( array $before, array $after ): bool {
		if ( ! \GTPerformance\Configuration\SettingsLock::acquire() ) {
			return false;
		}
		try {
			$current = self::all();
			foreach ( $after as $section => $values ) {
				if ( is_array( $values ) && ! array_is_list( $values ) && is_array( $before[ $section ] ?? null ) ) {
					foreach ( $values as $key => $value ) {
						if ( ! array_key_exists( $key, $before[ $section ] ) || $before[ $section ][ $key ] !== $value ) {
							$current[ $section ][ $key ] = $value;
						}
					}
				} elseif ( ! array_key_exists( $section, $before ) || $before[ $section ] !== $values ) {
					$current[ $section ] = $values;
				}
			}

			return self::save( $current );
		} finally {
			\GTPerformance\Configuration\SettingsLock::release();
		}
	}

	/**
	 * @param array<string, mixed>|null $settings Settings to compile.
	 */
	public static function compile( ?array $settings = null ): bool {
		if ( self::publishConfiguration( $settings ) ) {
			delete_option( self::CONFIG_ERROR );
			return true;
		}
		// Missing configuration makes both early readers fall back to WordPress.
		// If a read-only directory also prevents invalidation, callers retain the
		// old database settings and explicitly report that they may remain active.
		if ( Paths::cacheRootIsSafe() ) {
			foreach ( self::ownsRedisConfig() ? array( Paths::config(), Paths::redisConfig() ) : array( Paths::config() ) as $file ) {
				if ( is_file( $file ) || is_link( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}
		update_option( self::CONFIG_ERROR, true, false );
		return false;
	}

	/** @param array<string, mixed>|null $settings Settings to compile. */
	private static function publishConfiguration( ?array $settings ): bool {
		if ( ! Paths::cacheRootIsSafe() ) {
			return false;
		}
		$settings = $settings ?? self::all();
		$config   = array(
			'generation' => (int) $settings['generation'],
			// The host allowlist lives inside the cache policy because that is the only
			// slice advanced-cache.php receives, and the drop-in and the runtime must
			// decide from a byte-identical policy or they disagree about what is cached.
			'cache'      => self::compiledCache( (array) $settings['cache'] ),
			'debug'      => (bool) $settings['debug'],
			// The bundled advanced-cache.php drop-in carries no hard-coded paths.
			// It reads this value to locate the runtime classes it loads, so the
			// plugin keeps working from a renamed or relocated plugin directory.
			'plugin_dir' => GTPERF_DIR,
		);
		$static = self::staticCopies( $settings );
		if ( $static ) {
			// What ServerRules needs to build this site's block from the compiled file
			// alone, without this site's plugins or options.
			$config['static'] = array(
				'scheme' => 'http' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ) ? 'http' : 'https',
				'root'   => ( new \GTPerformance\Cache\StaticStore() )->root(),
			);
		}
		if ( \GTPerformance\Cache\LiteSpeedCache::enabled( $settings ) ) {
			// The drop-in marks its own hits for LiteSpeed with these.
			$config['litespeed'] = array(
				'prefix'        => \GTPerformance\Cache\LiteSpeedCache::prefix(),
				'max_age'       => max( 0, (int) ( $settings['cache']['fresh_ttl'] ?? 3600 ) ),
				// The drop-in clears the vary cookie and must name the domain it was set on.
				'cookie_domain' => defined( 'COOKIE_DOMAIN' ) ? (string) constant( 'COOKIE_DOMAIN' ) : '',
			);
		}
		$config   = apply_filters( 'gt_performance_compiled_config', $config, $settings );
		// A compile that ran before the commerce rules were registered left them out.
		// Forget the compiled policy, so the site compiles again on its next request.
		if ( ! \GTPerformance\Commerce\CommerceModule::registered() ) {
			delete_option( \GTPerformance\Commerce\CommerceModule::POLICY_HASH_OPTION );
		}

		foreach ( Paths::writableDirectories() as $directory ) {
			if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
				return false;
			}
		}

		Paths::harden();

		if ( ! self::writeConfig( Paths::config(), $config ) ) {
			return false;
		}

		if ( self::ownsRedisConfig() ) {
			$redis = ( new \GTPerformance\Redis\Configuration() )->runtime( (array) ( $settings['redis'] ?? array() ) );

			if ( ! self::writeConfig( Paths::redisConfig(), $redis ) ) {
				return false;
			}
		}
		// The drop-in cannot find any site's configuration without the site map.
		if ( is_multisite() && ! is_file( Paths::siteMap() ) ) {
			Network::writeSiteMap();
		}

		// Copies the web server serves on its own must follow the configuration the
		// drop-in now reads: none when switched off, none from an older generation,
		// and rules that name this site's current bypass cookies.
		$store = new \GTPerformance\Cache\StaticStore();
		$store->sync( $static, (int) $settings['generation'] );
		if ( $static ) {
			$store->harden( max( 0, (int) ( $settings['cache']['browser_ttl'] ?? 300 ) ), (bool) ( $settings['cache']['separate_mobile'] ?? false ) );
		}
		\GTPerformance\Cache\ServerRules::sync();
		// Retire only known legacy configuration files after both replacements exist.
		foreach ( array( 'config.php', 'config.json.php', 'redis-config.json.php' ) as $legacy ) {
			$file = Paths::cacheRoot() . '/' . $legacy;
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		return true;
	}

	/**
	 * Whether these settings keep copies for the web server to serve.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	public static function staticCopies( array $settings ): bool {
		$cache = (array) ( $settings['cache'] ?? array() );

		return (bool) ( $cache['static'] ?? false )
			&& (bool) ( $cache['enabled'] ?? false )
			&& 'store' === ( $cache['mode'] ?? 'store' )
			&& ! \GTPerformance\Cache\DropinRuntime::servingDisabled();
	}

	/**
	 * There is one object-cache.php per install. On a network the main site owns
	 * its configuration, so one subsite's save cannot repoint the whole network.
	 */
	public static function ownsRedisConfig(): bool {
		return ! is_multisite() || is_main_site();
	}

	/**
	 * The cache slice advanced-cache.php receives.
	 *
	 * In optimize-only mode the host's own cache serves pages, so the drop-in must
	 * never answer a request from an entry left over from store mode.
	 *
	 * @param array<string, mixed> $cache Cache settings.
	 * @return array<string, mixed>
	 */
	private static function compiledCache( array $cache ): array {
		if ( 'optimize' === ( $cache['mode'] ?? 'store' ) ) {
			$cache['enabled'] = false;
		}

		return Network::scopePolicy(
			array(
				'hosts' => self::canonicalHosts(),
				'ports' => self::canonicalPorts(),
			) + $cache
		);
	}

	/**
	 * Whether GT Performance optimizes pages that the host's own cache stores.
	 */
	public static function optimizeOnly(): bool {
		return (bool) self::get( 'cache.enabled', true ) && 'optimize' === self::get( 'cache.mode', 'store' );
	}

	/**
	 * Explicit ports in the home and site URLs, as strings; empty for default ports.
	 *
	 * @return list<string>
	 */
	public static function canonicalPorts(): array {
		$ports = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $url ) {
			$port = wp_parse_url( (string) $url, PHP_URL_PORT );
			if ( is_int( $port ) && $port > 0 ) {
				$ports[] = (string) $port;
			}
		}

		return array_values( array_unique( $ports ) );
	}

	/**
	 * Hostnames this installation legitimately answers to.
	 *
	 * @return list<string>
	 */
	public static function canonicalHosts(): array {
		$hosts = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $url ) {
			$host = wp_parse_url( (string) $url, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = strtolower( $host );
			}
		}

		/**
		 * Additional hostnames that serve this site, such as a staging alias or a
		 * second domain mapped to the same install.
		 *
		 * @param list<string> $hosts Lowercase hostnames, without a port.
		 */
		$hosts = array_map( 'strval', (array) apply_filters( 'gt_performance_canonical_hosts', $hosts ) );
		$hosts = array_map( static fn ( string $host ): string => strtolower( trim( $host ) ), $hosts );

		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * @param array<string, mixed> $defaults Defaults.
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	private static function merge( array $defaults, array $values ): array {
		foreach ( $values as $key => $value ) {
			// Ignore obsolete or foreign keys. Keeping only the declared schema stops
			// removed controls from surviving forever in the saved option and prevents
			// unsupported settings from being imported.
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}

			// Deep-merge associative maps (settings sections). List arrays such as
			// bypass lists and database.tasks are replaced wholesale: index-by-index
			// merging would resurrect the tail of a longer saved list whenever a
			// shorter selection is submitted, silently re-enabling deselected items.
			if (
				is_array( $defaults[ $key ] )
				&& is_array( $value )
				&& ! array_is_list( $defaults[ $key ] )
				&& ! array_is_list( $value )
			) {
				$defaults[ $key ] = self::merge( $defaults[ $key ], $value );
				continue;
			}

			$defaults[ $key ] = $value;
		}

		return $defaults;
	}

	/**
	 * @param mixed $value Raw list.
	 * @return list<string>
	 */
	private static function sanitizeList( mixed $value ): array {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/[\\r\\n,]+/', $value );
			$value = false === $parts ? array() : $parts;
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();
		foreach ( $value as $item ) {
			$item = trim( sanitize_text_field( (string) $item ) );
			if ( '' !== $item ) {
				$clean[] = $item;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sitemap sources for cache warming: this site's own http(s) URLs only.
	 *
	 * @return list<string>
	 */
	private static function sanitizeSitemaps( mixed $value ): array {
		$home    = wp_parse_url( home_url( '/' ) );
		$sources = array();
		foreach ( self::sanitizeList( $value ) as $item ) {
			$url   = esc_url_raw( $item, array( 'http', 'https' ) );
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || ! is_array( $home ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
				continue;
			}
			$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
			$port   = 'https' === $scheme ? 443 : 80;
			if ( strtolower( (string) ( $home['scheme'] ?? '' ) ) === $scheme
				&& in_array( strtolower( (string) ( $parts['host'] ?? '' ) ), self::canonicalHosts(), true )
				&& (int) ( $parts['port'] ?? $port ) === (int) ( $home['port'] ?? $port ) ) {
				$sources[] = $url;
			}
		}

		return array_slice( array_values( array_unique( $sources ) ), 0, \GTPerformance\Cache\CacheWarmer::MAX_SOURCES );
	}

	private static function sanitizeDomain( string $value ): string {
		$value = trim( strtolower( sanitize_text_field( $value ) ) );
		if ( '' === $value ) {
			return '';
		}

		$url  = str_contains( $value, '://' ) ? $value : 'https://' . $value;
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return trim( strtolower( is_string( $host ) ? $host : '' ), ". \t\n\r\0\x0B" );
	}

	private static function sanitizeXcloudDashboardUrl( string $value ): string {
		$value = esc_url_raw( trim( $value ) );
		$host  = strtolower( (string) wp_parse_url( $value, PHP_URL_HOST ) );
		$scheme = strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );

		return 'https' === $scheme && 'app.xcloud.host' === $host ? $value : '';
	}

	private static function sanitizeRedisHost( string $value ): string {
		$value = trim( sanitize_text_field( $value ) );
		if ( str_starts_with( $value, '/' ) ) {
			return $value;
		}

		$value = preg_replace( '#^(?:redis|tls)://#i', '', $value ) ?? $value;

		return preg_replace( '/[^a-zA-Z0-9._:-]/', '', $value ) ?? '127.0.0.1';
	}

	/**
	 * @return list<string>
	 */
	public static function allowedCdnFileTypes(): array {
		return array(
			'css',
			'js',
			'mjs',
			'jpg',
			'jpeg',
			'png',
			'gif',
			'webp',
			'avif',
			'svg',
			'ico',
			'woff',
			'woff2',
			'ttf',
			'otf',
			'eot',
			'mp4',
			'webm',
			'mp3',
			'ogg',
			'wav',
			'pdf',
			'zip',
		);
	}

	private static function sanitizeCdnUrl( string $value ): string {
		$value = trim( esc_url_raw( $value, array( 'https' ) ) );
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) ) {
			return '';
		}

		$url = 'https://' . strtolower( (string) $parts['host'] );
		if ( isset( $parts['port'] ) ) {
			$url .= ':' . (int) $parts['port'];
		}
		$path = trim( (string) ( $parts['path'] ?? '' ), '/' );

		return $url . ( '' !== $path ? '/' . $path : '' );
	}

	/**
	 * Publish a runtime configuration file atomically.
	 *
	 * The file is authenticated encrypted JSON, read by the drop-ins on every
	 * request and never executed. See ConfigFile for the format.
	 *
	 * @param array<string, mixed> $config Configuration values.
	 */
	private static function writeConfig( string $path, array $config ): bool {
		return ConfigFile::write( $path, $config );
	}
}
