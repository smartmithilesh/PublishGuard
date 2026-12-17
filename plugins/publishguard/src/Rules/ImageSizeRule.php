<?php
/**
 * R03: featured image file is no larger than a maximum size.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Exact byte comparison against max_kib × 1024 (KiB = 1024 bytes, inclusive).
 * The size of the original upload is used; it is unknown when the file is not
 * on this server, which the unknown-facts policy handles.
 *
 * Codes: image_file_size.ok, .too_large, .unknown, plus FeaturedImageCheck codes.
 */
final class ImageSizeRule extends FeaturedImageCheck {

	public const ID      = 'image_file_size';
	public const MAX_KIB = 1048576;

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
		return __( 'Featured image maximum file size', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		return array(
			'max_kib' => ParameterSpec::integer( 1024, 1, self::MAX_KIB ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ValidationContext              $context    Proposed post state.
	 * @param array<string, int|bool|string> $parameters max_kib.
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		$facts = $this->featured_image( $context );
		if ( $facts instanceof RuleResult ) {
			return $facts;
		}

		$max_kib   = (int) $parameters['max_kib'];
		$max_bytes = $max_kib * 1024;

		if ( null === $facts->bytes ) {
			return RuleResult::not_evaluated(
				self::ID,
				'image_file_size.unknown',
				__( 'The featured image file size could not be checked because the file is not readable on this server (for example, it is stored with a cloud media service).', 'publishguard' ),
				array(
					'expected_bytes' => $max_bytes,
					'availability'   => $facts->availability->value,
				)
			);
		}

		$details = array(
			'expected_bytes' => $max_bytes,
			'actual_bytes'   => $facts->bytes,
		);

		if ( $facts->bytes <= $max_bytes ) {
			return RuleResult::pass( self::ID, 'image_file_size.ok', '', $details );
		}

		return RuleResult::fail(
			self::ID,
			'image_file_size.too_large',
			sprintf(
				/* translators: 1: actual file size in KiB, 2: maximum file size in KiB. */
				__( 'The featured image file is %1$s KiB. Use a file of at most %2$s KiB.', 'publishguard' ),
				self::kib( $facts->bytes ),
				(string) $max_kib
			),
			$details
		);
	}

	/**
	 * Bytes as KiB with at most one decimal, rounded up so that a file over the
	 * limit is never displayed as equal to it.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function kib( int $bytes ): string {
		$tenths = intdiv( $bytes * 10 + 1023, 1024 );

		return 0 === $tenths % 10 ? (string) intdiv( $tenths, 10 ) : sprintf( '%d.%d', intdiv( $tenths, 10 ), $tenths % 10 );
	}
}
