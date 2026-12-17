<?php
/**
 * R02: featured image is at least a minimum width AND height.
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
 * Inclusive limits on the original upload's pixel dimensions.
 *
 * Codes: image_dimensions.ok, .too_small, .unknown, plus FeaturedImageCheck codes.
 */
final class ImageDimensionsRule extends FeaturedImageCheck {

	public const ID      = 'image_dimensions';
	public const MAX_ANY = 20000;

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
		return __( 'Featured image minimum dimensions', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		return array(
			'min_width'  => ParameterSpec::integer( 1200, 1, self::MAX_ANY ),
			'min_height' => ParameterSpec::integer( 630, 1, self::MAX_ANY ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ValidationContext              $context    Proposed post state.
	 * @param array<string, int|bool|string> $parameters min_width, min_height.
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		$facts = $this->featured_image( $context );
		if ( $facts instanceof RuleResult ) {
			return $facts;
		}

		$min_width  = (int) $parameters['min_width'];
		$min_height = (int) $parameters['min_height'];
		$expected   = $min_width . 'x' . $min_height;

		if ( null === $facts->width || null === $facts->height ) {
			return RuleResult::not_evaluated(
				self::ID,
				'image_dimensions.unknown',
				__( 'The featured image dimensions could not be determined, so they were not checked.', 'publishguard' ),
				array( 'expected' => $expected )
			);
		}

		$actual = $facts->width . 'x' . $facts->height;

		if ( $facts->width >= $min_width && $facts->height >= $min_height ) {
			return RuleResult::pass( self::ID, 'image_dimensions.ok', '', array( 'actual' => $actual ) );
		}

		return RuleResult::fail(
			self::ID,
			'image_dimensions.too_small',
			sprintf(
				/* translators: 1: actual width, 2: actual height, 3: minimum width, 4: minimum height (all in pixels). */
				__( 'The featured image is %1$d × %2$d pixels. Use an image at least %3$d × %4$d pixels.', 'publishguard' ),
				$facts->width,
				$facts->height,
				$min_width,
				$min_height
			),
			array(
				'expected' => $expected,
				'actual'   => $actual,
			)
		);
	}
}
