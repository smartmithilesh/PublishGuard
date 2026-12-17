<?php
/**
 * Shared logic for rules that require terms in one taxonomy.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

defined( 'ABSPATH' ) || exit;

/**
 * Counts distinct selected terms. An explicit empty selection in the request
 * counts as empty; saved terms are never used in its place (that is the
 * adapter's job through Field provenance).
 */
abstract class TermCountCheck implements RuleInterface {

	public const MAX_COUNT = 100;

	/**
	 * Taxonomy key.
	 */
	abstract protected function taxonomy(): string;

	/**
	 * Failure message.
	 *
	 * @param int  $minimum          Required count.
	 * @param bool $default_excluded Whether the default category was present but not counted.
	 */
	abstract protected function failure_message( int $minimum, bool $default_excluded ): string;

	/**
	 * {@inheritDoc}
	 */
	public function parameters(): array {
		return array(
			'min_count' => ParameterSpec::integer( 1, 1, self::MAX_COUNT ),
		);
	}

	/**
	 * Term IDs WordPress will store, before any exclusion.
	 *
	 * @param ValidationContext $context Context.
	 * @param int[]             $ids     Selected term IDs.
	 * @return int[]
	 */
	protected function effective_terms( ValidationContext $context, array $ids ): array {
		unset( $context );
		return $ids;
	}

	/**
	 * IDs that do not count towards the minimum.
	 *
	 * @param ValidationContext              $context    Context.
	 * @param array<string, int|bool|string> $parameters Parameters.
	 * @return int[]
	 */
	protected function excluded_terms( ValidationContext $context, array $parameters ): array {
		unset( $context, $parameters );
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ValidationContext              $context    Context.
	 * @param array<string, int|bool|string> $parameters Parameters.
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		$id       = $this->id();
		$taxonomy = $this->taxonomy();

		if ( ! $context->has_taxonomy( $taxonomy ) ) {
			return RuleResult::not_applicable( $id, $id . '.taxonomy_not_applicable' );
		}

		$field = $context->terms_for( $taxonomy );
		if ( ! $field->is_known() ) {
			return RuleResult::not_evaluated(
				$id,
				$id . '.unknown',
				__( 'The selected terms could not be determined for this save, so they were not checked.', 'publishguard' )
			);
		}

		$terms    = $this->effective_terms( $context, array_values( array_unique( $field->value ) ) );
		$excluded = array_values( array_intersect( $terms, $this->excluded_terms( $context, $parameters ) ) );
		$count    = count( $terms ) - count( $excluded );
		$minimum  = (int) $parameters['min_count'];
		$details  = array(
			'expected' => $minimum,
			'actual'   => $count,
		);

		if ( $count >= $minimum ) {
			return RuleResult::pass( $id, $id . '.ok', '', $details );
		}

		return RuleResult::fail( $id, $id . '.too_few', $this->failure_message( $minimum, array() !== $excluded ), $details );
	}
}
