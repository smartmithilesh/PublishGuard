<?php
/**
 * R08: categories required.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * At least min_count categories. When a post is saved with no category,
 * WordPress assigns the default category (normally "Uncategorized"); by
 * default that category does not count, so an editor must choose a real one.
 * Set count_default_category to accept it.
 */
final class CategoriesRule extends TermCountCheck {

	public const ID = 'categories_required';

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
		return __( 'Categories are chosen', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		return parent::parameters() + array(
			'count_default_category' => ParameterSpec::boolean( false ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function taxonomy(): string {
		return 'category';
	}

	/**
	 * WordPress stores the default category when none is selected, unless
	 * the save explicitly clears the categories.
	 *
	 * @param ValidationContext $context Context.
	 * @param int[]             $ids     Selected term IDs.
	 * @return int[]
	 */
	protected function effective_terms( ValidationContext $context, array $ids ): array {
		return array() === $ids && $context->default_category_id > 0 && $context->default_category_implicit ? array( $context->default_category_id ) : $ids;
	}

	/**
	 * The default category, unless it is configured to count.
	 *
	 * @param ValidationContext              $context    Context.
	 * @param array<string, int|bool|string> $parameters Parameters.
	 * @return int[]
	 */
	protected function excluded_terms( ValidationContext $context, array $parameters ): array {
		return true === $parameters['count_default_category'] || 0 === $context->default_category_id
			? array()
			: array( $context->default_category_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int  $minimum          Required count.
	 * @param bool $default_excluded Whether the default category was present but not counted.
	 */
	protected function failure_message( int $minimum, bool $default_excluded ): string {
		if ( $default_excluded ) {
			return sprintf(
				/* translators: %d: minimum number of categories. */
				_n(
					'Choose at least %d category other than the default category.',
					'Choose at least %d categories other than the default category.',
					$minimum,
					'publishguard'
				),
				$minimum
			);
		}

		return sprintf(
			/* translators: %d: minimum number of categories. */
			_n( 'Choose at least %d category.', 'Choose at least %d categories.', $minimum, 'publishguard' ),
			$minimum
		);
	}
}
