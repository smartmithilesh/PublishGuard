<?php
/**
 * Resolution of stored rule parameters against a rule's specification.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the validator (evaluation time) and, later, the settings screen
 * (save time), so both apply exactly the same rules.
 */
final class Parameters {

	/**
	 * Fill defaults and validate stored values.
	 *
	 * Stored keys the rule does not declare are ignored, so settings written by
	 * a newer version of a rule do not break an older one.
	 *
	 * @param array<string, ParameterSpec> $specs  The rule's specification.
	 * @param array<mixed>                 $stored Stored parameter values.
	 * @return array{values: array<string, int|bool|string>, invalid: list<string>}
	 * @throws \InvalidArgumentException When the specification itself is malformed.
	 */
	public static function resolve( array $specs, array $stored ): array {
		$values  = array();
		$invalid = array();

		foreach ( $specs as $name => $spec ) {
			if ( ! Identifier::is_key( $name ) || ! $spec instanceof ParameterSpec ) {
				throw new \InvalidArgumentException( 'Rule parameter specifications must map keys to ParameterSpec.' );
			}

			if ( ! array_key_exists( $name, $stored ) ) {
				$values[ $name ] = $spec->default_value;
			} elseif ( $spec->accepts( $stored[ $name ] ) ) {
				$values[ $name ] = $stored[ $name ];
			} else {
				$invalid[] = $name;
			}
		}

		return array(
			'values'  => $values,
			'invalid' => $invalid,
		);
	}
}
