<?php
/**
 * R06: content required.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\Text;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Content must contain visible text or embedded content (an image, video,
 * audio, iframe, embed or a dynamic block). Empty blocks, empty paragraphs,
 * line breaks, &nbsp; and comments alone count as empty.
 */
final class ContentRule extends TextFieldCheck {

	public const ID = 'content_required';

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
		return __( 'Content is not empty', 'publishguard' );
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
	 * @param ValidationContext              $context    Context.
	 * @param array<string, int|bool|string> $parameters Parameters.
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		$content = $this->text( $context, $context->content, 'editor' );
		if ( $content instanceof RuleResult ) {
			return $content;
		}

		$has_content = Text::has_content( $content );
		if ( null === $has_content ) {
			return self::unreadable( self::ID );
		}

		return $has_content
			? RuleResult::pass( self::ID, 'content_required.ok' )
			: RuleResult::fail( self::ID, 'content_required.missing', __( 'Add some content: the post body is empty.', 'publishguard' ) );
	}
}
