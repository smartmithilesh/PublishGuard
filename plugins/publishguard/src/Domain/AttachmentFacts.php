<?php
/**
 * Facts about one attachment, resolved before validation.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable attachment facts. Null means "not known", which rules must treat
 * as NOT_EVALUATED; see Availability for MISSING versus OFFLOADED/UNKNOWN.
 *
 * Dimensions are those of the original upload; bytes is the original file
 * size. mime is the declared type from trusted attachment metadata (set by
 * WordPress at upload); file_mime is the type detected from the local file's
 * content, null when the file is not local or could not be read. Neither ever
 * comes from the file extension alone.
 */
final readonly class AttachmentFacts {

	/**
	 * Constructor.
	 *
	 * @param int          $id           Attachment post ID.
	 * @param Availability $availability Whether facts could be read.
	 * @param int|null     $width        Original width in pixels.
	 * @param int|null     $height       Original height in pixels.
	 * @param int|null     $bytes        Original file size in bytes.
	 * @param string|null  $mime         Declared MIME type, lowercase.
	 * @param string|null  $alt          Alt text as stored (may be '').
	 * @param string|null  $file_mime    MIME type detected from local file content.
	 * @throws \InvalidArgumentException On invalid values.
	 */
	public function __construct(
		public int $id,
		public Availability $availability,
		public ?int $width = null,
		public ?int $height = null,
		public ?int $bytes = null,
		public ?string $mime = null,
		public ?string $alt = null,
		public ?string $file_mime = null,
	) {
		if ( $id <= 0 ) {
			throw new \InvalidArgumentException( 'Attachment ID must be positive.' );
		}

		foreach ( array( $width, $height, $bytes ) as $number ) {
			if ( null !== $number && $number < 0 ) {
				throw new \InvalidArgumentException( 'Attachment dimensions and size cannot be negative.' );
			}
		}

		foreach ( array( $mime, $file_mime ) as $type ) {
			if ( null !== $type && 1 !== preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $type ) ) {
				throw new \InvalidArgumentException( 'Attachment MIME type must be a lowercase type/subtype.' );
			}
		}

		if ( Availability::MISSING === $availability && array( null, null, null, null, null, null ) !== array( $width, $height, $bytes, $mime, $alt, $file_mime ) ) {
			throw new \InvalidArgumentException( 'A missing attachment cannot carry facts.' );
		}
	}
}
