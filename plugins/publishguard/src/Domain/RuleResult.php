<?php
/**
 * Result of evaluating one rule.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable rule result.
 *
 * The message is plain text, already translated, and must be escaped by
 * whoever outputs it. Details are a small flat map of scalars, by convention
 * using "expected" and "actual" keys where a comparison helps the user. They
 * never contain post content.
 */
final readonly class RuleResult {

	public const MAX_DETAILS       = 20;
	public const MAX_DETAIL_LENGTH = 200;

	/**
	 * Constructor; use the named factories.
	 *
	 * @param string                                    $rule_id      Rule ID.
	 * @param Outcome                                   $outcome      Outcome.
	 * @param string                                    $message_code Stable dotted code.
	 * @param string                                    $message      Translated plain text.
	 * @param array<string, int|float|string|bool|null> $details Safe details.
	 * @throws \InvalidArgumentException On invalid values.
	 */
	private function __construct(
		public string $rule_id,
		public Outcome $outcome,
		public string $message_code,
		public string $message,
		public array $details,
	) {
		if ( ! Identifier::is_key( $rule_id ) ) {
			throw new \InvalidArgumentException( 'Invalid rule ID.' );
		}

		if ( ! Identifier::is_dotted( $message_code ) ) {
			throw new \InvalidArgumentException( 'Message code must be dotted, for example featured_image.missing.' );
		}

		if ( count( $details ) > self::MAX_DETAILS ) {
			throw new \InvalidArgumentException( 'Too many result details.' );
		}

		foreach ( $details as $key => $value ) {
			$valid_value = null === $value || is_bool( $value ) || is_int( $value )
				|| ( is_float( $value ) && is_finite( $value ) )
				|| ( is_string( $value ) && strlen( $value ) <= self::MAX_DETAIL_LENGTH );

			if ( ! Identifier::is_key( $key ) || ! $valid_value ) {
				throw new \InvalidArgumentException( 'Result details must be a flat map of short scalars.' );
			}
		}
	}

	/**
	 * The rule's requirement is met.
	 *
	 * @param string                                    $rule_id      Rule ID.
	 * @param string                                    $message_code Stable dotted code.
	 * @param string                                    $message      Optional translated text.
	 * @param array<string, int|float|string|bool|null> $details Safe details.
	 * @return self
	 */
	public static function pass( string $rule_id, string $message_code, string $message = '', array $details = array() ): self {
		return new self( $rule_id, Outcome::PASS, $message_code, $message, $details );
	}

	/**
	 * The requirement is not met, including when required data is missing.
	 *
	 * @param string                                    $rule_id      Rule ID.
	 * @param string                                    $message_code Stable dotted code.
	 * @param string                                    $message      Translated text explaining how to fix it.
	 * @param array<string, int|float|string|bool|null> $details Safe details.
	 * @return self
	 */
	public static function fail( string $rule_id, string $message_code, string $message, array $details = array() ): self {
		return new self( $rule_id, Outcome::FAIL, $message_code, $message, $details );
	}

	/**
	 * The rule does not apply to this context (for example, no thumbnail support).
	 *
	 * @param string $rule_id      Rule ID.
	 * @param string $message_code Stable dotted code.
	 * @param string $message      Optional translated text.
	 * @return self
	 */
	public static function not_applicable( string $rule_id, string $message_code, string $message = '' ): self {
		return new self( $rule_id, Outcome::NOT_APPLICABLE, $message_code, $message, array() );
	}

	/**
	 * Facts the rule needs are unknown, so it cannot decide.
	 *
	 * @param string                                    $rule_id      Rule ID.
	 * @param string                                    $message_code Stable dotted code.
	 * @param string                                    $message      Translated text.
	 * @param array<string, int|float|string|bool|null> $details Safe details.
	 * @return self
	 */
	public static function not_evaluated( string $rule_id, string $message_code, string $message, array $details = array() ): self {
		return new self( $rule_id, Outcome::NOT_EVALUATED, $message_code, $message, $details );
	}
}
