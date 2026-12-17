<?php
/**
 * R09: explicit excerpt required.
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
 * The hand-written excerpt (post_excerpt) must contain visible text. The
 * summary WordPress generates from the content when the excerpt is empty does
 * not count.
 */
final class ExcerptRule extends TextFieldCheck {

	public const ID = 'excerpt_required';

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
		return __( 'Excerpt is written', 'publishguard' );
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
		$excerpt = $this->text( $context, $context->excerpt, 'excerpt' );
		if ( $excerpt instanceof RuleResult ) {
			return $excerpt;
		}

		$plain = Text::plain( $excerpt );
		if ( null === $plain ) {
			return self::unreadable( self::ID );
		}

		return Text::has_visible_text( $plain )
			? RuleResult::pass( self::ID, 'excerpt_required.ok' )
			: RuleResult::fail( self::ID, 'excerpt_required.missing', __( 'Write an excerpt: a short summary in the Excerpt field. An automatically generated summary does not count.', 'publishguard' ) );
	}
}
