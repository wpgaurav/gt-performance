<?php
/**
 * Switches for features WordPress 7.2 turns on with no setting of its own:
 * random content redirects, admin asset prefetching, and browser-side image
 * processing in the Media Library.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Database;

use GTPerformance\Contracts\Module;
use GTPerformance\Core\Settings;

final class CoreFeatureControls implements Module {
	public const RANDOM_MODES = array( 'default', 'posts_only', 'disabled' );

	public const BROWSER_PROCESSING_MODES = array( 'default', 'static_only', 'disabled' );

	public function register(): void {
		// Each filter only exists on WordPress 7.1 or 7.2; on older versions they are never applied.
		add_filter( 'wp_enable_random_content_redirect', array( $this, 'randomRedirectEnabled' ), 20 );
		add_filter( 'register_post_type_args', array( $this, 'postTypeArgs' ), 20, 2 );
		add_filter( 'wp_prefetch_admin_assets', array( $this, 'adminPrefetch' ), 20 );
		add_filter( 'wp_client_side_media_processing_enabled', array( $this, 'browserProcessing' ), 20 );
		add_filter( 'wp_generate_animated_image_subsizes', array( $this, 'animatedSubsizes' ), 20 );
		add_filter( 'image_max_bit_depth', array( $this, 'maxBitDepth' ), 20 );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'settingsUpdated' ), 20, 2 );
	}

	/** Whether the running WordPress has random content redirects (7.2+). */
	public static function randomAvailable(): bool {
		return function_exists( 'wp_is_random_content_redirect_enabled' );
	}

	/** Whether the running WordPress prefetches editor assets from the Dashboard (7.2+). */
	public static function prefetchAvailable(): bool {
		return function_exists( 'wp_prefetch_admin_assets' );
	}

	/** Whether the running WordPress can resize uploads in the browser (7.1+). */
	public static function browserProcessingAvailable(): bool {
		return function_exists( 'wp_is_client_side_media_processing_enabled' );
	}

	public static function randomMode(): string {
		$mode = (string) Settings::get( 'bloat.random_content', 'default' );

		return in_array( $mode, self::RANDOM_MODES, true ) ? $mode : 'default';
	}

	public static function browserProcessingMode(): string {
		$mode = (string) Settings::get( 'media.browser_processing', 'default' );

		return in_array( $mode, self::BROWSER_PROCESSING_MODES, true ) ? $mode : 'default';
	}

	public function randomRedirectEnabled( mixed $enabled ): bool {
		return 'disabled' !== self::randomMode() && (bool) $enabled;
	}

	/**
	 * Posts only: every other post type (WooCommerce products, EDD downloads,
	 * custom post types) stops being picked, so /random/shop/ and the like no
	 * longer send visitors to a random item.
	 *
	 * @param array<string, mixed> $args     Post type arguments.
	 * @param string               $postType Post type key.
	 * @return array<string, mixed>
	 */
	public function postTypeArgs( mixed $args, mixed $postType = '' ): mixed {
		if ( ! is_array( $args ) || 'post' === $postType || 'posts_only' !== self::randomMode() ) {
			return $args;
		}
		$args['randomable'] = false;

		return $args;
	}

	public function adminPrefetch( mixed $resources ): mixed {
		return (bool) Settings::get( 'bloat.disable_admin_prefetch', false ) ? array() : $resources;
	}

	/**
	 * Off sends uploads back to the server's image editor, so every browser
	 * produces the same files and GT Performance's own variant generation sees
	 * every upload.
	 */
	public function browserProcessing( mixed $enabled ): bool {
		return 'disabled' !== self::browserProcessingMode() && (bool) $enabled;
	}

	/** Static only keeps browser resizing but stops animated GIF and WebP sub-sizes. */
	public function animatedSubsizes( mixed $enabled ): bool {
		return 'default' === self::browserProcessingMode() && (bool) $enabled;
	}

	/** Cap 16-bit PNGs at 8 bits per channel, in the browser and in Imagick. */
	public function maxBitDepth( mixed $depth ): int {
		$depth = max( 0, (int) $depth );

		return (bool) Settings::get( 'media.cap_bit_depth', false ) && $depth > 8 ? 8 : $depth;
	}

	/**
	 * Random content redirects live in the rewrite rules, so a change to the mode
	 * only takes effect once they are rebuilt. Deleting the stored rules makes
	 * WordPress rebuild them on the next request, after the new mode is saved.
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new New settings.
	 */
	public function settingsUpdated( mixed $old, mixed $new ): void {
		$before = is_array( $old ) ? (string) ( $old['bloat']['random_content'] ?? 'default' ) : 'default';
		$after  = is_array( $new ) ? (string) ( $new['bloat']['random_content'] ?? 'default' ) : 'default';
		if ( $before !== $after ) {
			delete_option( 'rewrite_rules' );
		}
	}
}
