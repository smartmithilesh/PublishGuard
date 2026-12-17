<?php
/**
 * R04: featured image is one of the allowed formats.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\Availability;
use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the declared MIME type (set by WordPress at upload) against the
 * allowlist and, when the file is on this server, that its actual content is
 * the same type. The file extension is never trusted on its own.
 *
 * Codes: image_format.ok, .not_allowed, .content_mismatch, .type_unknown,
 * .file_unverified, plus FeaturedImageCheck codes.
 */
final class ImageFormatRule extends FeaturedImageCheck {

	public const ID = 'image_format';

	/**
	 * Parameter suffix => MIME type.
	 */
	public const FORMATS = array(
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
		'gif'  => 'image/gif',
	);

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Featured image format', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		$parameters = array();
		foreach ( array_keys( self::FORMATS ) as $format ) {
			$parameters[ 'allow_' . $format ] = ParameterSpec::boolean( 'gif' !== $format );
		}

		return $parameters;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ValidationContext              $context    Proposed post state.
	 * @param array<string, int|bool|string> $parameters allow_{format} booleans.
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		$facts = $this->featured_image( $context );
		if ( $facts instanceof RuleResult ) {
			return $facts;
		}

		if ( null === $facts->mime ) {
			return RuleResult::not_evaluated(
				self::ID,
				'image_format.type_unknown',
				__( 'The featured image type could not be determined, so it was not checked.', 'publishguard' )
			);
		}

		$allowed = array();
		foreach ( self::FORMATS as $format => $mime ) {
			if ( true === ( $parameters[ 'allow_' . $format ] ?? false ) ) {
				$allowed[] = $mime;
			}
		}

		if ( ! in_array( $facts->mime, $allowed, true ) ) {
			return RuleResult::fail(
				self::ID,
				'image_format.not_allowed',
				sprintf(
					/* translators: 1: the image's MIME type, 2: comma-separated list of allowed MIME types. */
					__( 'The featured image type %1$s is not allowed. Use one of: %2$s.', 'publishguard' ),
					$facts->mime,
					array() === $allowed ? __( '(no formats are allowed)', 'publishguard' ) : implode( ', ', $allowed )
				),
				array(
					'expected' => implode( ', ', $allowed ),
					'actual'   => $facts->mime,
				)
			);
		}

		if ( Availability::OFFLOADED === $facts->availability ) {
			// The file is not on this server: the type recorded at upload is the best available fact.
			return RuleResult::pass( self::ID, 'image_format.ok', '', array( 'verified' => 'metadata' ) );
		}

		if ( Availability::LOCAL !== $facts->availability || null === $facts->file_mime ) {
			return RuleResult::not_evaluated(
				self::ID,
				'image_format.file_unverified',
				__( 'The featured image file could not be read, so its actual format was not verified.', 'publishguard' ),
				array( 'availability' => $facts->availability->value )
			);
		}

		if ( $facts->file_mime !== $facts->mime ) {
			return RuleResult::fail(
				self::ID,
				'image_format.content_mismatch',
				sprintf(
					/* translators: 1: declared MIME type, 2: MIME type detected from the file content. */
					__( 'The featured image file is labelled %1$s but its content is %2$s. Upload the image again in a supported format.', 'publishguard' ),
					$facts->mime,
					$facts->file_mime
				),
				array(
					'expected' => $facts->mime,
					'actual'   => $facts->file_mime,
				)
			);
		}

		return RuleResult::pass( self::ID, 'image_format.ok', '', array( 'verified' => 'file' ) );
	}
}
