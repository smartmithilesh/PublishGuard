<?php
/**
 * R05: featured image has alt text.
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
 * Alt text must contain at least one visible character: spaces, non-breaking
 * spaces and invisible format characters (zero-width space, soft hyphen) do
 * not count. Decorative-image exceptions are not implemented: a featured
 * image represents the post, so it is treated as informative.
 *
 * Codes: image_alt.ok, .missing, .unknown, plus FeaturedImageCheck codes.
 */
final class ImageAltRule extends FeaturedImageCheck {

	public const ID = 'image_alt';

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
		return __( 'Featured image alt text', 'publishguard' );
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
		$facts = $this->featured_image( $context );
		if ( $facts instanceof RuleResult ) {
			return $facts;
		}

		if ( null === $facts->alt ) {
			return RuleResult::not_evaluated(
				self::ID,
				'image_alt.unknown',
				__( 'The featured image alt text could not be read, so it was not checked.', 'publishguard' )
			);
		}

		if ( self::has_visible_text( $facts->alt ) ) {
			return RuleResult::pass( self::ID, 'image_alt.ok' );
		}

		return RuleResult::fail(
			self::ID,
			'image_alt.missing',
			__( 'Add alternative text to the featured image in the Media Library, describing what it shows.', 'publishguard' )
		);
	}

	/**
	 * Whether text has a character that is not whitespace, a separator or an
	 * invisible format character. Invalid UTF-8 counts as no visible text.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function has_visible_text( string $text ): bool {
		return Text::has_visible_text( $text );
	}
}
