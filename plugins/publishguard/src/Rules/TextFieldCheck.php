<?php
/**
 * Shared guards for rules that read one text field of the post.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\Field;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\Text;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a text field to a string, or the result to return instead:
 * not_applicable when the post type lacks the feature, not_evaluated when the
 * value is unknown or not valid UTF-8.
 */
abstract class TextFieldCheck implements RuleInterface {

	/**
	 * The field's text, or the result to return.
	 *
	 * @param ValidationContext $context Context.
	 * @param Field             $field   Field to read.
	 * @param string            $feature post_type_supports() feature that makes the field applicable.
	 */
	protected function text( ValidationContext $context, Field $field, string $feature ): string|RuleResult {
		$id = $this->id();

		if ( ! $context->supports( $feature ) ) {
			return RuleResult::not_applicable( $id, $id . '.no_' . $feature . '_support' );
		}

		if ( ! $field->is_known() || ! is_string( $field->value ) ) {
			return RuleResult::not_evaluated(
				$id,
				$id . '.unknown',
				__( 'This value could not be determined for this save, so it was not checked.', 'publishguard' )
			);
		}

		if ( ! Text::is_utf8( $field->value ) ) {
			return self::unreadable( $id );
		}

		return $field->value;
	}

	/**
	 * Result for text that could not be analysed.
	 *
	 * @param string $id Rule ID.
	 */
	protected static function unreadable( string $id ): RuleResult {
		return RuleResult::not_evaluated(
			$id,
			$id . '.unreadable',
			__( 'This text could not be analysed (invalid characters or unusually complex markup), so it was not checked.', 'publishguard' )
		);
	}
}
