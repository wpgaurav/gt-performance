<?php
/**
 * FluentCart cache-safety adapter.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Commerce;

final class FluentCartAdapter extends AbstractAdapter {
	public function id(): string {
		return 'fluentcart';
	}

	public function active(): bool {
		return defined( 'FLUENTCART_VERSION' )
			|| class_exists( '\\FluentCart\\App\\App' )
			|| class_exists( '\\FluentCart\\App\\Models\\Cart' );
	}

	public function bypassPaths(): array {
		$defaults = array( '/cart/', '/checkout/', '/account/', '/receipt/' );

		return array_values(
			array_unique(
				array_merge(
					$defaults,
					$this->pathsFromPageIds( self::privatePageIds() ),
					array( '/wp-json/fluent-cart/' )
				)
			)
		);
	}

	/**
	 * Page IDs FluentCart renders per visitor.
	 *
	 * FluentCart keeps its pages in `fluent_cart_store_settings`; `fluent_cart_settings`
	 * is only its admin menu slug, so reading that option found no page and a renamed
	 * cart, checkout or account page, and every page without a default slug (order
	 * review, custom payment, login, registration), was cached. Every `*_page_id` is
	 * private except the shop, which lists products the same way for everyone.
	 *
	 * @return list<int>
	 */
	public static function privatePageIds(): array {
		$public  = array( 'shop_page_id' );
		$pageIds = array();

		foreach ( array( 'fluent_cart_store_settings', 'fluent_cart_settings' ) as $option ) {
			$settings = get_option( $option, array() );
			if ( ! is_array( $settings ) ) {
				continue;
			}
			foreach ( $settings as $key => $value ) {
				if ( is_string( $key ) && str_ends_with( $key, '_page_id' ) && ! in_array( $key, $public, true ) && is_numeric( $value ) && (int) $value > 0 ) {
					$pageIds[] = (int) $value;
				}
			}
		}

		return array_values( array_unique( $pageIds ) );
	}

	public function bypassCookies(): array {
		return array( 'fct_', 'fct_cart_hash' );
	}

	public function bypassQueryParameters(): array {
		return array( 'fluent-cart', 'fct', 'coupons' );
	}

	public function isProduct( int $postId, \WP_Post $post ): bool {
		return in_array( $post->post_type, array( 'fluent-products', 'fluent-product', 'fct_product' ), true );
	}

	public function relatedUrls( int $postId ): array {
		return $this->commonRelatedUrls( $postId, (string) get_post_type( $postId ) );
	}
}
