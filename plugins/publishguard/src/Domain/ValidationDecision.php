<?php
/**
 * Outcome of validating one proposed save.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable decision. allow is derived: a decision allows exactly when it has
 * no blockers, so the two can never disagree.
 *
 * Contract version 1; see docs/EXTENDING.md.
 */
final readonly class ValidationDecision {

	public const CONTRACT_VERSION = 1;

	/**
	 * Whether the save may proceed.
	 *
	 * @var bool
	 */
	public bool $allow;

	/**
	 * Constructor.
	 *
	 * @param bool         $applicable     Whether validation applied at all.
	 * @param string|null  $skip_reason    MessageCode::SKIP_* when not applicable.
	 * @param RuleResult[] $results        Results of every evaluated rule, in evaluation order.
	 * @param RuleResult[] $blockers       Results that block.
	 * @param RuleResult[] $warnings       Results shown as warnings.
	 * @param string       $policy_version Fingerprint of the settings used.
	 * @param GlobalMode   $global_mode    Global mode in effect.
	 * @throws \InvalidArgumentException On inconsistent values.
	 */
	public function __construct(
		public bool $applicable,
		public ?string $skip_reason,
		public array $results,
		public array $blockers,
		public array $warnings,
		public string $policy_version,
		public GlobalMode $global_mode,
	) {
		if ( ( null !== $skip_reason ) === $applicable ) {
			throw new \InvalidArgumentException( 'A skip reason is required exactly when validation did not apply.' );
		}

		foreach ( array( $results, $blockers, $warnings ) as $list ) {
			if ( ! array_is_list( $list ) || array() !== array_filter( $list, static fn ( $item ): bool => ! $item instanceof RuleResult ) ) {
				throw new \InvalidArgumentException( 'Decision lists must be lists of RuleResult.' );
			}
		}

		if ( ! $applicable && array() !== array_merge( $results, $blockers, $warnings ) ) {
			throw new \InvalidArgumentException( 'A skipped decision has no results.' );
		}

		$this->allow = array() === $blockers;
	}

	/**
	 * Decision for a save that is not validated.
	 *
	 * @param string     $reason         MessageCode::SKIP_* value.
	 * @param string     $policy_version Fingerprint of the settings used.
	 * @param GlobalMode $global_mode    Global mode in effect.
	 * @return self
	 */
	public static function skipped( string $reason, string $policy_version, GlobalMode $global_mode ): self {
		return new self( false, $reason, array(), array(), array(), $policy_version, $global_mode );
	}

	/**
	 * Redacted summary for logging and the publishguard_decision_recorded hook.
	 *
	 * Contains IDs, statuses and codes only: no titles, content, messages or
	 * details, which may echo post data.
	 *
	 * @param ValidationContext $context Context the decision was made for.
	 * @return array<string, mixed>
	 */
	public function summary( ValidationContext $context ): array {
		$codes = static fn ( array $results ): array => array_map(
			static fn ( RuleResult $result ): array => array(
				'rule_id'      => $result->rule_id,
				'outcome'      => $result->outcome->value,
				'message_code' => $result->message_code,
			),
			$results
		);

		return array(
			'contract_version' => self::CONTRACT_VERSION,
			'policy_version'   => $this->policy_version,
			'correlation_id'   => $context->correlation_id,
			'source'           => $context->source->value,
			'post_id'          => $context->post_id,
			'post_type'        => $context->post_type,
			'previous_status'  => $context->previous_status,
			'requested_status' => $context->requested_status,
			'actor_id'         => $context->actor_id,
			'global_mode'      => $this->global_mode->value,
			'applicable'       => $this->applicable,
			'skip_reason'      => $this->skip_reason,
			'allow'            => $this->allow,
			'blockers'         => $codes( $this->blockers ),
			'warnings'         => $codes( $this->warnings ),
		);
	}
}
