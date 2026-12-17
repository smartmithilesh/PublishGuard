<?php
/**
 * Turns an attachment ID into AttachmentFacts for the rules.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Media;

use PublishGuard\Domain\AttachmentFacts;
use PublishGuard\Domain\Availability;

defined( 'ABSPATH' ) || exit;

/**
 * Resolution rules:
 * - Not an attachment (deleted, wrong type): MISSING, no facts.
 * - Original file readable inside uploads: LOCAL. Dimensions, size and
 *   content type come from the file itself (header read only).
 * - File absent locally, or the record points outside uploads (stream
 *   wrapper, offload plugin, traversal): OFFLOADED. Nothing is read; size is
 *   unknown; dimensions come from metadata only when the image was not
 *   scaled by WordPress (otherwise metadata describes the scaled copy).
 * - No file record, or file unreadable: UNKNOWN, same metadata fallback.
 * - Declared type empty or malformed: application/octet-stream, so format
 *   checks fail instead of treating invalid data as unknown.
 *
 * Files are never modified, fetched over the network or located from input.
 * Results are cached per attachment for the life of this object (one request).
 */
final class AttachmentFactsResolver {

	public const FALLBACK_MIME = 'application/octet-stream';

	/**
	 * Facts by attachment ID.
	 *
	 * @var array<int, AttachmentFacts>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param AttachmentStore $store Attachment data source.
	 */
	public function __construct( private AttachmentStore $store ) {
	}

	/**
	 * Facts for one attachment.
	 *
	 * @param int $attachment_id Positive attachment ID.
	 * @return AttachmentFacts
	 * @throws \InvalidArgumentException For a non-positive ID.
	 */
	public function resolve( int $attachment_id ): AttachmentFacts {
		if ( $attachment_id <= 0 ) {
			throw new \InvalidArgumentException( 'Attachment ID must be positive.' );
		}

		$this->cache[ $attachment_id ] ??= $this->build( $attachment_id );

		return $this->cache[ $attachment_id ];
	}

	/**
	 * Resolve without caching.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return AttachmentFacts
	 */
	private function build( int $attachment_id ): AttachmentFacts {
		if ( ! $this->store->is_attachment( $attachment_id ) ) {
			return new AttachmentFacts( $attachment_id, Availability::MISSING );
		}

		$mime     = self::normalize_mime( $this->store->declared_mime( $attachment_id ) ) ?? self::FALLBACK_MIME;
		$alt      = $this->store->alt( $attachment_id );
		$metadata = $this->store->metadata( $attachment_id ) ?? array();
		$scaled   = isset( $metadata['original_image'] );
		$width    = $scaled ? null : self::positive_int( $metadata['width'] ?? null );
		$height   = $scaled ? null : self::positive_int( $metadata['height'] ?? null );
		$file     = $this->store->original_file( $attachment_id );

		$availability = match ( $file['state'] ) {
			AttachmentStore::FILE_OK => Availability::LOCAL,
			AttachmentStore::FILE_ABSENT, AttachmentStore::FILE_OUTSIDE_UPLOADS => Availability::OFFLOADED,
			default => Availability::UNKNOWN,
		};

		if ( Availability::LOCAL !== $availability || null === $file['path'] ) {
			return new AttachmentFacts( $attachment_id, $availability, $width, $height, null, $mime, $alt );
		}

		$local = self::inspect( $file['path'] );
		if ( null === $local ) {
			return new AttachmentFacts( $attachment_id, Availability::UNKNOWN, $width, $height, null, $mime, $alt );
		}

		return new AttachmentFacts(
			$attachment_id,
			Availability::LOCAL,
			$local['width'],
			$local['height'],
			$local['bytes'],
			$mime,
			$alt,
			$local['mime']
		);
	}

	/**
	 * Read size, pixel dimensions and content type from a local file.
	 *
	 * Only the image header is parsed; nothing is decoded or written.
	 * Dimensions are null when the content is not a recognised image.
	 *
	 * @param string $path Readable file path inside uploads.
	 * @return array{bytes: int, width: int|null, height: int|null, mime: string}|null Null if unreadable.
	 */
	public static function inspect( string $path ): ?array {
		$bytes = is_file( $path ) && is_readable( $path ) ? filesize( $path ) : false;
		if ( false === $bytes ) {
			return null;
		}

		$image  = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- returns false with a notice for non-images; false is handled.
		$width  = null;
		$height = null;
		$mime   = null;

		if ( is_array( $image ) ) {
			$width  = self::positive_int( $image[0] ?? null );
			$height = self::positive_int( $image[1] ?? null );
			$mime   = self::normalize_mime( is_string( $image['mime'] ?? null ) ? $image['mime'] : null );
		}

		if ( null === $mime && function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( false !== $finfo ) {
				$detected = finfo_file( $finfo, $path );
				$mime     = self::normalize_mime( is_string( $detected ) ? $detected : null );
				finfo_close( $finfo );
			}
		}

		return array(
			'bytes'  => $bytes,
			'width'  => $width,
			'height' => $height,
			'mime'   => $mime ?? self::FALLBACK_MIME,
		);
	}

	/**
	 * Lowercase type/subtype, or null when empty or malformed.
	 *
	 * @param string|null $mime Candidate.
	 * @return string|null
	 */
	public static function normalize_mime( ?string $mime ): ?string {
		$mime = strtolower( trim( (string) $mime ) );

		return 1 === preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $mime ) ? $mime : null;
	}

	/**
	 * A positive integer from metadata, or null.
	 *
	 * @param mixed $value Candidate.
	 * @return int|null
	 */
	private static function positive_int( mixed $value ): ?int {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		}

		return is_int( $value ) && $value > 0 ? $value : null;
	}
}
