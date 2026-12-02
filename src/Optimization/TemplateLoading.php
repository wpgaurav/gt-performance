<?php
/**
 * Field-guided loading experiments on cache-eligible HTML. Cohorts are selected
 * in the browser so HTML cached at the origin or edge stays identical.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Optimization;

use GTPerformance\Core\SafeMode;
use GTPerformance\Core\Settings;

final class TemplateLoading {
	public function transform( string $html ): string {
		$mode = Settings::get( 'delivery.mode', 'off' );
		if ( 'off' === $mode || str_contains( $html, 'data-gtperf-loading=' ) || SafeMode::active() || is_user_logged_in() || is_preview() || is_search() || is_404() || PageOverrides::noCache()
			|| ! apply_filters( 'gt_performance_optimize_stage', true, 'media' ) || ! apply_filters( 'gt_performance_loading_experiment', true ) ) {
			return $html;
		}
		if ( ! preg_match( '/<head(?:\s[^>]*)?>(?:\s*(?:<meta\b[^>]*>|<base\b[^>]*>|<!--.*?-->))*/is', $html, $head, PREG_OFFSET_CAPTURE ) || false === stripos( $html, '</head>' ) ) {
			return $html;
		}
		$context = PageOverrides::context();
		$type = sanitize_key( $context['post_type'] );
		if ( is_front_page() ) {
			$template = 'front';
		} elseif ( is_home() ) {
			$template = 'posts';
		} elseif ( is_singular() ) {
			$template = 'single-' . $type;
		} elseif ( is_archive() ) {
			$obj = get_queried_object();
			$template = 'archive-' . sanitize_key( $obj->taxonomy ?? $obj->name ?? 'date' );
			if ( is_author() ) {
				$template = 'archive-author';
			}
		} else {
			return $html;
		}
		if ( '' !== $context['template'] ) {
			$template .= '-' . sanitize_key( basename( $context['template'], '.php' ) );
		}
		$template = substr( $template, 0, 64 );
		$epoch = LoadingMetrics::epoch();
		$target = array_pad( explode( '|', (string) Settings::get( 'delivery.target', '' ) ), 3, '' );
		$testing = 'observe' !== $mode && $target[0] === $template;
		$font = (string) Settings::get( 'delivery.font', '' );
		$origin = wp_parse_url( home_url() );
		$origin = $origin['scheme'] . '://' . $origin['host'] . ( isset( $origin['port'] ) ? ':' . $origin['port'] : '' );
		$font = $font ? $origin . $font : '';
		$imageOrigins = array( $origin );
		$uploads = wp_get_upload_dir();
		foreach ( array( $uploads['baseurl'] ?? '', Settings::get( 'cdn.url', '' ) ) as $assetBase ) {
			$parts = wp_parse_url( (string) $assetBase );
			if ( is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' ) && ! empty( $parts['host'] ) ) {
				$imageOrigins[] = 'https://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
			}
		}
		$processor = new \WP_HTML_Tag_Processor( $html );
		$slot = 0;
		$picture = false;
		$imagePreload = false;
		$fontLinks = 0;
		$fontConflict = false;
		$hint = null;
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $processor->get_tag();
			if ( 'PICTURE' === $tag ) {
				$picture = ! $processor->is_tag_closer();
			}
			if ( $processor->is_tag_closer() ) {
				continue;
			}
			if ( 'LINK' === $tag && 'preload' === strtolower( (string) $processor->get_attribute( 'rel' ) ) ) {
				$as = strtolower( (string) $processor->get_attribute( 'as' ) );
				$imagePreload = $imagePreload || 'image' === $as;
				if ( 'font' === $as && $font && self::absolute( (string) $processor->get_attribute( 'href' ), $origin ) === $font ) {
					++$fontLinks;
					$fontConflict = $fontConflict || null !== $processor->get_attribute( 'media' ) || null !== $processor->get_attribute( 'integrity' )
						|| 'use-credentials' === $processor->get_attribute( 'crossorigin' ) || null !== $processor->get_attribute( 'fetchpriority' );
				}
			}
			if ( 'IMG' !== $tag || $slot >= 12 ) {
				continue;
			}
			$current = $slot++;
			if ( $picture ) {
				continue;
			}
			$src = self::imageUrl( (string) $processor->get_attribute( 'src' ), $imageOrigins );
			if ( '' === $src || null !== $processor->get_attribute( 'crossorigin' ) ) {
				continue;
			}
			$processor->set_attribute( 'data-gtp-lcp-slot', (string) $current );
			if ( $testing && 'img-' . $current === $target[2] ) {
				$srcset = (string) $processor->get_attribute( 'srcset' );
				$valid = true;
				foreach ( array_filter( explode( ',', $srcset ) ) as $part ) {
					$pieces = preg_split( '/\s+/', trim( $part ) );
					if ( ! $pieces || ! self::imageUrl( $pieces[0], $imageOrigins ) ) {
						$valid = false;
						break;
					}
				}
				if ( $valid ) {
					$hint = array(
						'as' => 'image',
						'href' => $src,
						'srcset' => $srcset,
						'sizes' => (string) $processor->get_attribute( 'sizes' ),
					);
				}
			}
		}
		$output = $processor->get_updated_html();
		if ( $imagePreload || 'omit' === $mode || PageOverrides::hero() || HeroRules::match( HeroRules::parse( (array) Settings::get( 'media.hero_rules', array() ) ), $context ) ) {
			$hint = null;
		}
		$existing = false;
		$fallback = '';
		if ( $testing && 'text' === $target[2] && $font && ! $fontConflict && $fontLinks <= 1 ) {
			$hint = array(
				'as' => 'font',
				'href' => $font,
			);
			if ( 1 === $fontLinks ) {
				$existing = true;
				$links = new \WP_HTML_Tag_Processor( $output );
				while ( $links->next_tag( array( 'tag_name' => 'LINK' ) ) ) {
					if ( 'preload' === strtolower( (string) $links->get_attribute( 'rel' ) ) && 'font' === strtolower( (string) $links->get_attribute( 'as' ) )
						&& self::absolute( (string) $links->get_attribute( 'href' ), $origin ) === $font ) {
						$links->set_attribute( 'rel', 'gtperf-font-experiment' );
						break;
					}
				}
				$output = $links->get_updated_html();
				$fallback = '<noscript><link rel="preload" as="font" type="font/woff2" crossorigin href="' . esc_url( $font ) . '"></noscript>';
			}
		}
		$config = array(
			'mode' => $mode,
			'template' => $template,
			'viewport' => $target[1],
			'hint' => $hint,
			'existing' => $existing,
			'rate' => 0.05,
			'epoch' => $epoch,
			'token' => LoadingMetrics::token( $template, $epoch ),
			'endpoint' => rest_url( 'gt-performance/v1/loading-sample' ),
			'collector' => add_query_arg( 'ver', GTPERF_VERSION, plugins_url( 'assets/loading-metrics.js', GTPERF_FILE ) ),
		);
		$boot = file_get_contents( GTPERF_DIR . ( $hint ? '/assets/loading-head.js' : '/assets/loading-observe.js' ) );
		if ( ! is_string( $boot ) ) {
			return $html;
		}
		$tag = wp_get_inline_script_tag(
			$boot,
			array(
				'data-gtperf-loading' => wp_json_encode( $config ),
				'data-gt-performance' => 'loading',
			)
		);
		$offset = $head[0][1] + strlen( $head[0][0] );
		return substr_replace( $output, $tag . $fallback, $offset, 0 );
	}

	/** @param list<string> $origins Site, upload and configured CDN origins, with the site first. */
	private static function imageUrl( string $url, array $origins ): string {
		if ( str_starts_with( $url, '/' ) ) {
			return self::absolute( $url, $origins[0] );
		}
		foreach ( $origins as $origin ) {
			if ( self::absolute( $url, $origin ) ) {
				return $url;
			}
		}
		return '';
	}

	private static function absolute( string $url, string $origin ): string {
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			$url = $origin . $url;
		}
		return str_starts_with( $url, $origin . '/' ) && false === strpbrk( $url, "?#\\\r\n" ) ? $url : '';
	}
}
