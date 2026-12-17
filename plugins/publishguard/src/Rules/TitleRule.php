<?php
/**
 * R06: title required.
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
 * The title must contain visible text once tags are removed and entities
 * decoded; spaces, no-break spaces and zero-width characters do not count.
 */
final class TitleRule extends TextFieldCheck {

	public const ID = 'title_required';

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
		return __( 'Title is set', 'publishguard' );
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
		$title = $this->text( $context, $context->title, 'title' );
		if ( $title instanceof RuleResult ) {
			return $title;
		}

		$plain = Text::plain( $title );
		if ( null === $plain ) {
			return self::unreadable( self::ID );
		}

		return Text::has_visible_text( $plain )
			? RuleResult::pass( self::ID, 'title_required.ok' )
			: RuleResult::fail( self::ID, 'title_required.missing', __( 'Add a title.', 'publishguard' ) );
	}
}
