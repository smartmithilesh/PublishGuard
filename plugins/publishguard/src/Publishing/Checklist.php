<?php
/**
 * Checklist view of a decision, shared by the editor preview and the classic meta box.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Publishing;

use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationDecision;

defined( 'ABSPATH' ) || exit;

/**
 * One item per enabled rule, in rule ID order:
 * `{rule, label, status, outcome, code, message, details}` where status is
 * `block` (stops publishing), `warn`, `pass` or `skip` (does not apply).
 */
final class Checklist {

	public const STATUSES = array( 'block', 'warn', 'pass', 'skip' );

	/**
	 * Checklist items for a decision.
	 *
	 * @param ValidationDecision       $decision Decision.
	 * @param callable(string): string $label    Rule ID => human label.
	 * @return list<array{rule: string, label: string, status: string, outcome: string, code: string, message: string, details: array<string, int|float|string|bool>}>
	 */
	public static function items( ValidationDecision $decision, callable $label ): array {
		$blocking = array_map( static fn ( RuleResult $r ): string => $r->rule_id, $decision->blockers );
		$warning  = array_map( static fn ( RuleResult $r ): string => $r->rule_id, $decision->warnings );

		$items = array();
		foreach ( $decision->results as $result ) {
			$status = match ( true ) {
				in_array( $result->rule_id, $blocking, true ) => 'block',
				in_array( $result->rule_id, $warning, true )  => 'warn',
				Outcome::PASS === $result->outcome            => 'pass',
				default                                       => 'skip',
			};

			$items[] = array(
				'rule'    => $result->rule_id,
				'label'   => (string) $label( $result->rule_id ),
				'status'  => $status,
				'outcome' => $result->outcome->value,
				'code'    => $result->message_code,
				'message' => 'pass' === $status && '' === $result->message ? '' : Notices::message( $result ),
				'details' => $result->details,
			);
		}

		usort( $items, static fn ( array $a, array $b ): int => strcmp( $a['rule'], $b['rule'] ) );

		return $items;
	}

	/**
	 * Counts per status.
	 *
	 * @param list<array{status: string}> $items Items.
	 * @return array{block: int, warn: int, pass: int, skip: int}
	 */
	public static function counts( array $items ): array {
		$counts = array_fill_keys( self::STATUSES, 0 );
		foreach ( $items as $item ) {
			++$counts[ $item['status'] ];
		}

		return $counts;
	}
}
