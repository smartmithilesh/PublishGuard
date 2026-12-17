<?php
/**
 * AttachmentStore backed by WordPress attachment APIs.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Uses unfiltered core data so offload plugins cannot redirect reads to remote
 * URLs, and confines every path to the real uploads directory.
 */
final class WordPressAttachmentStore implements AttachmentStore {

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function is_attachment( int $attachment_id ): bool {
		$post = get_post( $attachment_id );

		return $post instanceof \WP_Post && 'attachment' === $post->post_type;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function declared_mime( int $attachment_id ): ?string {
		$mime = get_post_mime_type( $attachment_id );

		return is_string( $mime ) && '' !== $mime ? $mime : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function metadata( int $attachment_id ): ?array {
		$metadata = wp_get_attachment_metadata( $attachment_id, true );

		return is_array( $metadata ) ? $metadata : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function alt( int $attachment_id ): ?string {
		$alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

		return is_string( $alt ) ? $alt : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function original_file( int $attachment_id ): array {
		// Built from unfiltered core data on purpose: wp_get_original_image_path()
		// applies a filter even when unfiltered, and returns false for non-images.
		$record = get_post_meta( $attachment_id, '_wp_attached_file', true );
		$path   = get_attached_file( $attachment_id, true );

		if ( ! is_string( $record ) || '' === $record || ! is_string( $path ) || '' === $path ) {
			return self::state( self::FILE_NO_RECORD );
		}

		// Images larger than the big-image threshold are scaled at upload; the
		// metadata then names the untouched original, which is what rules check.
		$metadata = $this->metadata( $attachment_id );
		if ( is_string( $metadata['original_image'] ?? null ) && '' !== $metadata['original_image'] ) {
			$path = dirname( $path ) . '/' . wp_basename( $metadata['original_image'] );
		}

		// Stream wrappers (s3://, http://) are never opened.
		if ( str_contains( $path, '://' ) ) {
			return self::state( self::FILE_OUTSIDE_UPLOADS );
		}

		$uploads = wp_get_upload_dir();
		$base    = is_string( $uploads['basedir'] ?? null ) ? realpath( $uploads['basedir'] ) : false;
		$real    = realpath( $path );

		if ( false === $real ) {
			return self::state( self::FILE_ABSENT );
		}

		if ( false === $base || ! str_starts_with( $real, rtrim( $base, '/\\' ) . DIRECTORY_SEPARATOR ) ) {
			return self::state( self::FILE_OUTSIDE_UPLOADS );
		}

		if ( ! is_file( $real ) || ! is_readable( $real ) ) {
			return self::state( self::FILE_UNREADABLE );
		}

		return array(
			'state' => self::FILE_OK,
			'path'  => $real,
		);
	}

	/**
	 * A result without a path.
	 *
	 * @param string $state FILE_* constant.
	 * @return array{state: string, path: null}
	 */
	private static function state( string $state ): array {
		return array(
			'state' => $state,
			'path'  => null,
		);
	}
}
