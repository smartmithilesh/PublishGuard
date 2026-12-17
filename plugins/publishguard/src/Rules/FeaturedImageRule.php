<?php
/**
 * R01: a featured image is set, exists and is an image.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\Availability;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Codes: featured_image.present, .missing, .deleted, .not_image,
 * .no_thumbnail_support, .featured_image_unknown, .facts_unavailable,
 * .type_unknown.
 */
final class FeaturedImageRule implements RuleInterface {

	public const ID = 'featured_image';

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
		return __( 'Featured image is set', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ValidationContext              $context    Proposed post state.
	 * @param array<string, int|bool|string> $parameters Unused.
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		if ( ! $context->supports( 'thumbnail' ) ) {
			return RuleResult::not_applicable( self::ID, 'featured_image.no_thumbnail_support' );
		}

		if ( ! $context->featured_image_id->is_known() ) {
			return RuleResult::not_evaluated(
				self::ID,
				'featured_image.featured_image_unknown',
				__( 'The featured image for this save could not be determined, so it was not checked.', 'publishguard' )
			);
		}

		$attachment_id = $context->featured_image_id->value;
		if ( 0 === $attachment_id ) {
			return RuleResult::fail( self::ID, 'featured_image.missing', __( 'Set a featured image.', 'publishguard' ) );
		}

		$facts = $context->attachment( $attachment_id );
		if ( null === $facts ) {
			return RuleResult::not_evaluated(
				self::ID,
				'featured_image.facts_unavailable',
				__( 'Details of the featured image could not be read, so it was not checked.', 'publishguard' )
			);
		}

		if ( Availability::MISSING === $facts->availability ) {
			return RuleResult::fail(
				self::ID,
				'featured_image.deleted',
				__( 'The selected featured image no longer exists in the Media Library. Choose another image.', 'publishguard' ),
				array( 'actual' => $attachment_id )
			);
		}

		if ( null === $facts->mime ) {
			return RuleResult::not_evaluated(
				self::ID,
				'featured_image.type_unknown',
				__( 'The type of the featured image could not be determined.', 'publishguard' )
			);
		}

		if ( ! str_starts_with( $facts->mime, 'image/' ) ) {
			return RuleResult::fail(
				self::ID,
				'featured_image.not_image',
				__( 'The featured image is not an image file. Choose an image.', 'publishguard' ),
				array( 'actual' => $facts->mime )
			);
		}

		return RuleResult::pass( self::ID, 'featured_image.present' );
	}
}
