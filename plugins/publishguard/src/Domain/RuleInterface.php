<?php
/**
 * Contract every publishing rule implements.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * A publishing rule. Contract version 1; see docs/EXTENDING.md.
 *
 * Rules are pure checks: they read the context and their parameters and return
 * a result. They must not write data, change post status, send output, query
 * remote services or depend on the request's global state.
 */
interface RuleInterface {

	/**
	 * Stable rule ID (Identifier::is_key). Stored in settings and audit data.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Short translated name for settings screens.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Parameter specifications keyed by parameter name. Empty if none.
	 *
	 * @return array<string, ParameterSpec>
	 */
	public function parameters(): array;

	/**
	 * Evaluate the rule.
	 *
	 * Return NOT_APPLICABLE when the rule does not apply to the context, FAIL
	 * when required data is missing or wrong, NOT_EVALUATED when a fact it
	 * needs is unknown (Field::is_known() false, offloaded media), PASS
	 * otherwise. The result's rule_id must be this rule's ID.
	 *
	 * @param ValidationContext              $context    Proposed post state.
	 * @param array<string, int|bool|string> $parameters Validated parameters, defaults filled.
	 * @return RuleResult
	 */
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult;
}
