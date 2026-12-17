<?php
/**
 * WordPress entry point to the validation engine.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard;

use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Domain\Validator;
use PublishGuard\Rules\CoreRules;
use PublishGuard\Settings\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the pure engine to WordPress hooks and settings, once per request.
 *
 * Extension hooks (docs/EXTENDING.md):
 * - action publishguard_register_rules( RuleRegistry $registry ): register rules;
 *   fires once, on first use; the registry is locked afterwards.
 * - filter publishguard_validation_context( ValidationContext $context ): may only
 *   add facts with $context->with_extra(); any other change is ignored.
 * - action publishguard_decision_recorded( array $summary ): redacted summary of
 *   each new decision (codes and IDs only, no post content).
 *
 * Core rules (src/Rules) are registered before the action fires.
 *
 * Save paths do not call this yet: enforcement is sprint 5.
 */
final class Engine {

	/**
	 * Request-scoped validator.
	 *
	 * @var Validator|null
	 */
	private static ?Validator $validator = null;

	/**
	 * Request-scoped registry.
	 *
	 * @var RuleRegistry|null
	 */
	private static ?RuleRegistry $registry = null;

	/**
	 * Decisions already announced through publishguard_decision_recorded.
	 *
	 * @var \WeakMap<ValidationDecision, true>|null
	 */
	private static ?\WeakMap $recorded = null;

	/**
	 * The rule registry, built and locked on first use.
	 *
	 * @return RuleRegistry
	 */
	public static function registry(): RuleRegistry {
		if ( null === self::$registry ) {
			$registry = new RuleRegistry();

			// Core rules first, so extensions cannot take their IDs.
			foreach ( CoreRules::all() as $rule ) {
				$registry->register( $rule );
			}

			/**
			 * Register PublishGuard rules.
			 *
			 * @since 0.2.0
			 *
			 * @param RuleRegistry $registry Registry; call $registry->register( $rule ).
			 */
			do_action( 'publishguard_register_rules', $registry );

			$registry->lock();
			self::$registry = $registry;
		}

		return self::$registry;
	}

	/**
	 * Validate a proposed save with the current site settings.
	 *
	 * @param ValidationContext $context Proposed post state.
	 * @return ValidationDecision
	 */
	public static function validate( ValidationContext $context ): ValidationDecision {
		$context  = self::filter_context( $context );
		$decision = self::validator()->validate( $context, ( new SettingsRepository() )->get() );

		self::$recorded ??= new \WeakMap();
		if ( ! isset( self::$recorded[ $decision ] ) ) {
			self::$recorded[ $decision ] = true;

			/**
			 * A new validation decision was made. Cached repeats do not fire again.
			 *
			 * @since 0.2.0
			 *
			 * @param array<string, mixed> $summary Redacted summary; see ValidationDecision::summary().
			 */
			do_action( 'publishguard_decision_recorded', $decision->summary( $context ) );
		}

		return $decision;
	}

	/**
	 * Forget request-scoped state. For tests and long-running CLI processes.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$validator = null;
		self::$registry  = null;
		self::$recorded  = null;
	}

	/**
	 * Request-scoped validator.
	 *
	 * @return Validator
	 */
	private static function validator(): Validator {
		self::$validator ??= new Validator( self::registry() );

		return self::$validator;
	}

	/**
	 * Let integrations add facts; reject anything that changes core fields.
	 *
	 * @param ValidationContext $context Context from the save path.
	 * @return ValidationContext
	 */
	private static function filter_context( ValidationContext $context ): ValidationContext {
		/**
		 * Add integration facts to a validation context.
		 *
		 * Return $context->with_extra( 'vendor.key', Field::... ). Returning
		 * anything else, or a context whose core fields differ, is ignored.
		 *
		 * @since 0.2.0
		 *
		 * @param ValidationContext $context Context.
		 */
		try {
			$filtered = apply_filters( 'publishguard_validation_context', $context );
		} catch ( \Throwable $e ) {
			// A faulty integration must not break saving: ignore its change.
			_doing_it_wrong(
				'publishguard_validation_context',
				esc_html__( 'A filter callback threw an exception; its change was ignored.', 'publishguard' ),
				'0.7.0'
			);
			return $context;
		}

		if ( $filtered === $context ) {
			return $context;
		}

		if ( $filtered instanceof ValidationContext && $filtered->without_extras() == $context->without_extras() ) { // phpcs:ignore Universal.Operators.StrictComparisons -- compares value objects by value.
			return $filtered;
		}

		_doing_it_wrong(
			'publishguard_validation_context',
			esc_html__( 'The filter may only add extras with ValidationContext::with_extra(); the change was ignored.', 'publishguard' ),
			'0.2.0'
		);

		return $context;
	}
}
