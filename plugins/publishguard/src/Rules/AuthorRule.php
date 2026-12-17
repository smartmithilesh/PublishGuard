<?php
/**
 * R10: valid author required.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * The author must be a valid user: one that exists and, on multisite, belongs
 * to this site. Applies only to post types that support authors.
 */
final class AuthorRule implements RuleInterface {

	public const ID = 'author_required';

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
		return __( 'Author is a valid user', 'publishguard' );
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
		if ( ! $context->supports( 'author' ) ) {
			return RuleResult::not_applicable( self::ID, 'author_required.no_author_support' );
		}

		if ( ! $context->author_id->is_known() ) {
			return RuleResult::not_evaluated(
				self::ID,
				'author_required.unknown',
				__( 'The author for this save could not be determined, so it was not checked.', 'publishguard' )
			);
		}

		$author_id = (int) $context->author_id->value;
		if ( 0 === $author_id ) {
			return RuleResult::fail( self::ID, 'author_required.missing', __( 'Choose an author.', 'publishguard' ) );
		}

		$valid = $context->is_valid_user( $author_id );
		if ( null === $valid ) {
			return RuleResult::not_evaluated(
				self::ID,
				'author_required.author_unknown',
				__( 'Whether the author account exists could not be checked.', 'publishguard' ),
				array( 'actual' => $author_id )
			);
		}

		return $valid
			? RuleResult::pass( self::ID, 'author_required.ok' )
			: RuleResult::fail(
				self::ID,
				'author_required.invalid',
				__( 'The selected author no longer has an account on this site. Choose another author.', 'publishguard' ),
				array( 'actual' => $author_id )
			);
	}
}
