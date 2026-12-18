<?php
/**
 * Local WebP/AVIF generation and HTML rewriting.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Optimization;

use GTPerformance\Core\Logger;
use GTPerformance\Core\Settings;

final class ImageVariantGenerator {
	public const ENQUEUE_HOOK = 'gt_performance_enqueue_image_variants';
	public const JOB_HOOK     = 'gt_performance_job_generate_image_variants';
	public const JOB_TYPE     = 'generate_image_variants';

	public function __construct(
		private readonly Logger $logger,
	) {
	}

	/**
	 * @param array<string, mixed> $metadata Attachment metadata.
	 * @return array<string, mixed>
	 */
	public function enqueue( array $metadata, int $attachmentId ): array {
		foreach ( $this->plannedSizes( $metadata, $attachmentId ) as $variantKey ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- ENQUEUE_HOOK is the prefixed literal 'gt_performance_enqueue_image_variants'.
			do_action( self::ENQUEUE_HOOK, $attachmentId, $variantKey );
		}

		return $metadata;
	}

	/**
	 * Generate variants for a queued attachment job.
	 *
	 * @param array<string, mixed> $payload Queue payload.
	 */
	public function generateQueued( array $payload ): void {
		$attachmentId = (int) ( $payload['attachment_id'] ?? 0 );
		if ( $attachmentId <= 0 ) {
			throw new \RuntimeException( 'Missing image attachment ID.' );
		}
		if ( ! (bool) Settings::get( 'media.optimize_uploads', false ) ) {
			return;
		}
		if ( 'attachment' !== get_post_type( $attachmentId ) ) {
			return;
		}

		$metadata = wp_get_attachment_metadata( $attachmentId );
		if ( ! is_array( $metadata ) ) {
			throw new \RuntimeException( 'Image attachment metadata is unavailable.' );
		}
		$selected = $this->plannedSizes( $metadata, $attachmentId );
		if ( ! $selected ) {
			return;
		}

		$variantKey = (string) ( $payload['variant_key'] ?? 'full' );
		$source = get_attached_file( $attachmentId );
		if ( ! is_string( $source ) || ! is_readable( $source ) ) {
			$this->logger->log( 'warning', 'Image source unavailable for queued variant generation', array( 'attachment_id' => $attachmentId ) );
			return;
		}

		$file = $this->fileForVariant( $source, $metadata, $variantKey );
		if ( null === $file || ! is_readable( $file ) ) {
			$this->logger->log(
				'warning',
				'Image variant source unavailable for queued generation',
				array(
					'attachment_id' => $attachmentId,
					'variant_key'   => $variantKey,
				)
			);
			return;
		}

		// An older job can name an excluded size that shares a file with a selected size.
		// Match the physical source before deciding to skip the queued conversion.
		if ( ! in_array( $variantKey, $selected, true ) ) {
			$selectedFiles = array_map( fn( string $size ): ?string => $this->fileForVariant( $source, $metadata, $size ), $selected );
			if ( ! in_array( $file, $selectedFiles, true ) ) {
				return;
			}
		}

		$started   = microtime( true );
		$generated = $this->generateFile( $file );

		$this->logger->log(
			'debug',
			'Queued image variant generation completed',
			array(
				'attachment_id' => $attachmentId,
				'variant_key'   => $variantKey,
				'generated'     => $generated ? 1 : 0,
				'duration_ms'   => (int) round( ( microtime( true ) - $started ) * 1000 ),
			)
		);
	}

	public function rewriteHtml( string $html ): string {
		if (
			! (bool) Settings::get( 'media.rewrite_variants', false )
			|| ! (bool) apply_filters( 'gt_performance_rewrite_image_variants', true )
			|| ! class_exists( '\\WP_HTML_Tag_Processor' )
		) {
			return $html;
		}

		$processor = new \WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			$src = (string) $processor->get_attribute( 'src' );
			$new = $this->variantUrl( $src );
			if ( null !== $new ) {
				$processor->set_attribute( 'src', $new );
			}

			$srcset = (string) $processor->get_attribute( 'srcset' );
			if ( '' !== $srcset && false === stripos( $srcset, 'data:' ) && false === strpbrk( $srcset, '?#' ) ) {
				$items   = array();
				$changed = false;
				foreach ( explode( ',', $srcset ) as $item ) {
					$parts   = preg_split( '/\\s+/', trim( $item ), 2 );
					$variant = $this->variantUrl( (string) ( $parts[0] ?? '' ) );
					$changed = $changed || null !== $variant;
					$items[] = ( $variant ?? (string) ( $parts[0] ?? '' ) ) . ( isset( $parts[1] ) ? ' ' . $parts[1] : '' );
				}
				if ( $changed ) {
					$processor->set_attribute( 'srcset', implode( ', ', $items ) );
				}
			}
		}

		return $processor->get_updated_html();
	}

	private function generateFile( string $file ): bool {
		$mime = wp_get_image_mime( $file );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return false;
		}

		$format = (string) Settings::get( 'media.format', 'webp' );
		$mime   = 'avif' === $format ? 'image/avif' : 'image/webp';
		// photo.jpg.webp, not photo.webp: photo.jpg and photo.png in one folder both
		// mapped to photo.webp, so whichever converted first stood in for the other,
		// and an unrelated photo.webp upload stood in for both.
		$target = $file . '.' . ( 'image/avif' === $mime ? 'avif' : 'webp' );
		if ( is_file( $target ) && filesize( $target ) > 0 ) {
			return false;
		}

		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			$this->logger->log( 'warning', 'Image editor unavailable', array( 'error' => $editor->get_error_message() ) );
			return false;
		}

		$editor->set_quality( (int) Settings::get( 'media.compression', 82 ) );
		\GTPerformance\Queue\JobLease::checkpoint();
		$temp = dirname( $target ) . '/.gtperf-' . wp_generate_uuid4() . '.' . ( 'image/avif' === $mime ? 'avif' : 'webp' );
		$saved = $editor->save( $temp, $mime );
		if ( is_wp_error( $saved ) || ! is_file( $temp ) || 0 === filesize( $temp ) || wp_get_image_mime( $temp ) !== $mime ) {
			wp_delete_file( $temp );
			$error = is_wp_error( $saved ) ? $saved->get_error_message() : 'The editor did not produce the requested format.';
			$this->logger->log( 'warning', 'Image variant generation failed', array( 'error' => $error ) );
			return false;
		}

		$published = false;
		try {
			$published = \GTPerformance\Queue\JobLease::publish(
				static function () use ( $temp, $target ): bool {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Publish the complete encoded image atomically.
					return rename( $temp, $target );
				}
			);
			return $published;
		} finally {
			if ( ! $published ) {
				wp_delete_file( $temp );
			}
		}
	}

	/**
	 * Return one queue key per unique source file.
	 *
	 * WordPress can register multiple size names that point to the same physical
	 * file. Deduplicating here avoids duplicate encodes without grouping all
	 * files back into the same long-running request.
	 *
	 * @param array<string, mixed> $metadata Attachment metadata.
	 * @return list<string>
	 */
	public function plannedSizes( array $metadata, int $attachmentId ): array {
		if ( $attachmentId <= 0 || ! Settings::get( 'media.optimize_uploads', false ) || ! apply_filters( 'gt_performance_generate_image_variants', true, $attachmentId, $metadata ) ) {
			return array();
		}
		$excluded = (array) Settings::get( 'media.excluded_variant_sizes', array() );
		$source   = (string) ( $metadata['file'] ?? get_attached_file( $attachmentId ) );
		$keys     = ! in_array( 'full', $excluded, true ) && self::convertible( $source ) ? array( 'full' ) : array();
		$seen     = $keys && ! empty( $metadata['file'] ) ? array( basename( (string) $metadata['file'] ) => true ) : array();

		foreach ( (array) ( $metadata['sizes'] ?? array() ) as $key => $size ) {
			if ( in_array( (string) $key, $excluded, true ) || ! is_array( $size ) || empty( $size['file'] ) ) {
				continue;
			}

			$file = basename( (string) $size['file'] );
			if ( ! self::convertible( $file ) || isset( $seen[ $file ] ) ) {
				continue;
			}

			$seen[ $file ] = true;
			$keys[]        = (string) $key;
		}

		return $keys;
	}

	/**
	 * Resolve a queue key against fresh metadata so renamed or regenerated
	 * attachments never trust a stale absolute path stored in the jobs table.
	 *
	 * @param array<string, mixed> $metadata Attachment metadata.
	 */
	private function fileForVariant( string $source, array $metadata, string $variantKey ): ?string {
		if ( 'full' === $variantKey ) {
			return $source;
		}

		$sizes = (array) ( $metadata['sizes'] ?? array() );
		if ( ! isset( $sizes[ $variantKey ] ) || ! is_array( $sizes[ $variantKey ] ) ) {
			return null;
		}

		$size = $sizes[ $variantKey ];
		if ( empty( $size['file'] ) ) {
			return null;
		}

		return dirname( $source ) . '/' . basename( (string) $size['file'] );
	}

	private static function convertible( string $name ): bool {
		return 1 === preg_match( '/\.(?:jpe?g|png)$/iD', $name );
	}

	private function variantUrl( string $url ): ?string {
		$uploads = wp_get_upload_dir();
		$baseUrl = rtrim( (string) ( $uploads['baseurl'] ?? '' ), '/' );
		$baseDir = (string) ( $uploads['basedir'] ?? '' );
		// Query strings can select a transformation or carry a path-specific signature.
		if ( '' === $baseUrl || '' === $baseDir || ! str_starts_with( $url, $baseUrl . '/' ) || false !== strpbrk( $url, '?#' ) || ! self::convertible( $url ) ) {
			return null;
		}

		$relative  = substr( $url, strlen( $baseUrl ) );
		$extension = 'avif' === (string) Settings::get( 'media.format', 'webp' ) ? 'avif' : 'webp';
		$source    = $baseDir . $relative;
		$sourceAge = is_file( $source ) ? (int) filemtime( $source ) : 0;
		if ( 0 === $sourceAge ) {
			return null;
		}

		if ( self::usableVariant( $source . '.' . $extension, $sourceAge ) ) {
			return $baseUrl . $relative . '.' . $extension;
		}

		// Variants from before 1.4.2 are named photo.webp. One is used only when it can
		// only be this image's: no other JPEG or PNG shares the base name, and it is not
		// older than the source (an earlier, unrelated upload would be).
		$stem   = (string) preg_replace( '/\\.(?:jpe?g|png)$/i', '', $relative );
		$legacy = $baseDir . $stem . '.' . $extension;
		$twins  = array();
		foreach ( array( 'jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG' ) as $ext ) {
			// By inode: on a case-insensitive filesystem photo.JPG is photo.jpg.
			$inode = is_file( $baseDir . $stem . '.' . $ext ) ? fileinode( $baseDir . $stem . '.' . $ext ) : false;
			if ( false !== $inode ) {
				$twins[ $inode ] = true;
			}
		}
		if ( 1 === count( $twins ) && self::usableVariant( $legacy, $sourceAge ) ) {
			return $baseUrl . $stem . '.' . $extension;
		}

		return null;
	}

	private static function usableVariant( string $path, int $sourceAge ): bool {
		return is_file( $path ) && filesize( $path ) > 0 && (int) filemtime( $path ) >= $sourceAge;
	}
}
