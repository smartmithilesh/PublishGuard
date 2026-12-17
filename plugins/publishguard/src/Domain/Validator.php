<?php
/**
 * Policy evaluation: runs enabled rules and turns results into a decision.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

use PublishGuard\Settings\SettingsSchema;

defined( 'ABSPATH' ) || exit;

/**
 * Pure policy engine. No WordPress persistence, UI, output or remote calls.
 *
 * Order of evaluation:
 * 1. global mode OFF: skipped, no rule runs;
 * 2. post type not enabled: skipped;
 * 3. not a transition to publish/future from a non-published status
 *    (drafts, pending, private, trash, autosaves and edits of published posts):
 *    skipped;
 * 4. every rule whose action is not DISABLED runs, in rule ID order;
 * 5. FAIL becomes a blocker (BLOCK) or warning (WARN); NOT_EVALUATED becomes a
 *    blocker only for a BLOCK rule under the BLOCK unknown policy, else a
 *    warning; PASS and NOT_APPLICABLE never act;
 * 6. global mode WARNINGS_ONLY turns every blocker into a warning.
 *
 * Settings are never modified. Any rule failure (unregistered rule, invalid
 * parameters, exception, malformed result) becomes NOT_EVALUATED with an
 * engine.* code, so a faulty rule cannot break saving.
 *
 * Decisions are cached for the lifetime of this object (one request) by the
 * full context and settings, so different proposed states never share one.
 */
final class Validator {

	private const CACHE_LIMIT = 32;

	/**
	 * Decisions keyed by context and settings fingerprint.
	 *
	 * @var array<string, ValidationDecision>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param RuleRegistry $registry Available rules.
	 */
	public function __construct( private RuleRegistry $registry ) {
	}

	/**
	 * Decide whether a proposed save may proceed.
	 *
	 * @param ValidationContext $context  Proposed post state.
	 * @param mixed             $settings Settings in any state; normalized here.
	 * @return ValidationDecision
	 */
	public function validate( ValidationContext $context, mixed $settings ): ValidationDecision {
		$settings = SettingsSchema::normalize( $settings );
		$key      = hash( 'sha256', serialize( array( $context, $settings ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- in-memory cache key only, never stored or unserialized.

		if ( isset( $this->cache[ $key ] ) ) {
			return $this->cache[ $key ];
		}

		if ( count( $this->cache ) >= self::CACHE_LIMIT ) {
			unset( $this->cache[ array_key_first( $this->cache ) ] );
		}

		$this->cache[ $key ] = $this->decide( $context, $settings );

		return $this->cache[ $key ];
	}

	/**
	 * Short fingerprint of the effective settings, recorded in decisions.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return string
	 */
	public static function policy_version( array $settings ): string {
		ksort( $settings );
		if ( isset( $settings['rules'] ) && is_array( $settings['rules'] ) ) {
			ksort( $settings['rules'] );
		}

		return substr( hash( 'sha256', serialize( $settings ) ), 0, 12 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- hashed only, never stored or unserialized.
	}

	/**
	 * Evaluate without caching.
	 *
	 * @param ValidationContext    $context  Proposed post state.
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return ValidationDecision
	 */
	private function decide( ValidationContext $context, array $settings ): ValidationDecision {
		$mode    = GlobalMode::from( $settings['global_mode'] );
		$unknown = UnknownPolicy::from( $settings['unknown_policy'] );
		$version = self::policy_version( $settings );

		if ( GlobalMode::OFF === $mode ) {
			return ValidationDecision::skipped( MessageCode::SKIP_GLOBAL_OFF, $version, $mode );
		}

		if ( ! in_array( $context->post_type, $settings['enabled_post_types'], true ) ) {
			return ValidationDecision::skipped( MessageCode::SKIP_POST_TYPE, $version, $mode );
		}

		if ( ! $context->is_transition_to_public() ) {
			return ValidationDecision::skipped( MessageCode::SKIP_TRANSITION, $version, $mode );
		}

		$rules = $settings['rules'];
		ksort( $rules );

		$results  = array();
		$blockers = array();
		$warnings = array();

		foreach ( $rules as $rule_id => $rule_settings ) {
			$action = Action::from( $rule_settings['action'] );
			if ( Action::DISABLED === $action ) {
				continue;
			}

			$result    = $this->evaluate_rule( (string) $rule_id, $rule_settings['parameters'], $context );
			$results[] = $result;
			$blocks    = match ( $result->outcome ) {
				Outcome::FAIL          => Action::BLOCK === $action,
				Outcome::NOT_EVALUATED => Action::BLOCK === $action && UnknownPolicy::BLOCK === $unknown,
				default                => null,
			};

			if ( null === $blocks ) {
				continue;
			}

			if ( $blocks && GlobalMode::WARNINGS_ONLY !== $mode ) {
				$blockers[] = $result;
			} else {
				$warnings[] = $result;
			}
		}

		return new ValidationDecision( true, null, $results, $blockers, $warnings, $version, $mode );
	}

	/**
	 * Run one rule, converting every failure mode into NOT_EVALUATED.
	 *
	 * @param string            $rule_id    Rule ID from settings.
	 * @param array<mixed>      $parameters Stored parameters.
	 * @param ValidationContext $context    Proposed post state.
	 * @return RuleResult
	 */
	private function evaluate_rule( string $rule_id, array $parameters, ValidationContext $context ): RuleResult {
		$rule = $this->registry->get( $rule_id );

		if ( null === $rule ) {
			return RuleResult::not_evaluated(
				$rule_id,
				MessageCode::RULE_NOT_REGISTERED,
				__( 'This check is enabled but not available. The plugin that provides it may be inactive.', 'publishguard' )
			);
		}

		try {
			$resolved = Parameters::resolve( $rule->parameters(), $parameters );

			if ( array() !== $resolved['invalid'] ) {
				return RuleResult::not_evaluated(
					$rule_id,
					MessageCode::INVALID_PARAMETERS,
					__( 'This check could not run because its settings are invalid. Review it in Settings > PublishGuard.', 'publishguard' ),
					array( 'invalid' => implode( ',', $resolved['invalid'] ) )
				);
			}

			$result = $rule->evaluate( $context, $resolved['values'] );
		} catch ( \Throwable $throwable ) {
			return RuleResult::not_evaluated(
				$rule_id,
				MessageCode::RULE_EXCEPTION,
				__( 'This check could not run because of an internal error.', 'publishguard' ),
				array( 'error' => substr( get_class( $throwable ), 0, RuleResult::MAX_DETAIL_LENGTH ) )
			);
		}

		if ( ! $result instanceof RuleResult || $result->rule_id !== $rule_id ) {
			return RuleResult::not_evaluated(
				$rule_id,
				MessageCode::INVALID_RESULT,
				__( 'This check could not run because it returned an invalid result.', 'publishguard' )
			);
		}

		return $result;
	}
}
