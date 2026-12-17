<?php
/**
 * R07: minimum word count.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\Text;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Content must have at least min_words words (inclusive), counted by
 * Text::count_words() on the saved markup: shortcodes are not executed and
 * dynamic blocks are not rendered.
 */
final class WordCountRule extends TextFieldCheck {

	public const ID        = 'content_min_words';
	public const MAX_WORDS = 100000;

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
		return __( 'Content minimum word count', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		return array(
			'min_words' => ParameterSpec::integer( 300, 1, self::MAX_WORDS ),
		);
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

		$words = Text::count_words( $content );
		if ( null === $words ) {
			return self::unreadable( self::ID );
		}

		$minimum = (int) $parameters['min_words'];
		$details = array(
			'expected' => $minimum,
			'actual'   => $words,
		);

		if ( $words >= $minimum ) {
			return RuleResult::pass( self::ID, 'content_min_words.ok', '', $details );
		}

		return RuleResult::fail(
			self::ID,
			'content_min_words.too_short',
			sprintf(
				/* translators: 1: number of words in the content, 2: minimum number of words. */
				_n(
					'The content has %1$d word. Write at least %2$d words.',
					'The content has %1$d words. Write at least %2$d words.',
					$words,
					'publishguard'
				),
				$words,
				$minimum
			),
			$details
		);
	}
}
