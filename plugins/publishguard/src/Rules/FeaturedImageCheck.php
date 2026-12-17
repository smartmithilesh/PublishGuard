<?php
/**
 * Shared guards for rules that inspect the featured image.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\AttachmentFacts;
use PublishGuard\Domain\Availability;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Base for rules about a property of the featured image (dimensions, size,
 * format, alt text). Whether an image is set at all, or still exists, is the
 * featured_image rule's job, so these rules are NOT_APPLICABLE without one
 * and never report the same problem twice.
 */
abstract class FeaturedImageCheck implements RuleInterface {

	/**
	 * Facts for the featured image, or the result to return instead.
	 *
	 * Codes (prefixed with the rule ID): no_thumbnail_support,
	 * featured_image_unknown, no_featured_image, facts_unavailable,
	 * featured_image_deleted.
	 *
	 * @param ValidationContext $context Proposed post state.
	 * @return AttachmentFacts|RuleResult
	 */
	protected function featured_image( ValidationContext $context ): AttachmentFacts|RuleResult {
		$id = $this->id();

		if ( ! $context->supports( 'thumbnail' ) ) {
			return RuleResult::not_applicable( $id, $id . '.no_thumbnail_support' );
		}

		if ( ! $context->featured_image_id->is_known() ) {
			return RuleResult::not_evaluated(
				$id,
				$id . '.featured_image_unknown',
				__( 'The featured image for this save could not be determined, so it was not checked.', 'publishguard' )
			);
		}

		$attachment_id = $context->featured_image_id->value;
		if ( 0 === $attachment_id ) {
			return RuleResult::not_applicable( $id, $id . '.no_featured_image' );
		}

		$facts = $context->attachment( $attachment_id );
		if ( null === $facts ) {
			return RuleResult::not_evaluated(
				$id,
				$id . '.facts_unavailable',
				__( 'Details of the featured image could not be read, so it was not checked.', 'publishguard' )
			);
		}

		if ( Availability::MISSING === $facts->availability ) {
			return RuleResult::not_applicable( $id, $id . '.featured_image_deleted' );
		}

		return $facts;
	}
}
