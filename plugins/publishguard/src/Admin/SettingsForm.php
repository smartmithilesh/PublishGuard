<?php
/**
 * Translates the settings form into the canonical settings payload.
 *
 * Pure PHP (only __() for messages), so every input case is unit-tested.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Admin;

use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\ParameterType;
use PublishGuard\Settings\SettingsSchema;

defined( 'ABSPATH' ) || exit;

/**
 * Form fields (all under the option name):
 *
 * - `form` = '1': marks a submission from this screen.
 * - `enabled_post_types[]`: checked post types (absent = none).
 * - `global_mode`, `unknown_policy`: radio values.
 * - `uninstall_delete_data`: '1' when checked (absent = false).
 * - `rules[rule_id][action]` and `rules[rule_id][parameters][name]`.
 *   Booleans are submitted as a hidden '0' followed by a checkbox '1'.
 *
 * Values are converted strictly to each parameter's type. Nothing is clamped,
 * trimmed to fit or silently dropped. A rule or parameter missing from the
 * submission keeps its stored value (or the default); the screen always
 * submits every field, so this only matters for hand-made requests. An invalid value is reported with its
 * field and the whole submission is rejected (the schema write path is atomic).
 */
final class SettingsForm {

	/**
	 * Convert a submitted form to the settings write payload.
	 *
	 * @param mixed                                       $form     Submitted form (unslashed).
	 * @param array<string, array<string, ParameterSpec>> $specs    Registered rule ID => parameter specs.
	 * @param array<string, mixed>                        $previous Current normalized settings.
	 * @return array{input: array<string, mixed>, errors: list<array{field: string, message: string}>}
	 */
	public static function to_input( mixed $form, array $specs, array $previous ): array {
		$errors = array();
		if ( ! is_array( $form ) ) {
			return array(
				'input'  => array(),
				'errors' => array( self::error( 'form', __( 'The submitted form was not readable. Nothing was saved.', 'publishguard' ) ) ),
			);
		}

		$input = array(
			'enabled_post_types'    => array(),
			'global_mode'           => $form['global_mode'] ?? null,
			'unknown_policy'        => $form['unknown_policy'] ?? null,
			'uninstall_delete_data' => isset( $form['uninstall_delete_data'] ) && '1' === $form['uninstall_delete_data'],
		);

		if ( isset( $form['enabled_post_types'] ) ) {
			if ( is_array( $form['enabled_post_types'] ) && array_is_list( $form['enabled_post_types'] ) ) {
				$input['enabled_post_types'] = $form['enabled_post_types'];
			} else {
				$errors[] = self::error( 'enabled_post_types', __( 'The post type selection is not valid.', 'publishguard' ) );
			}
		}

		if ( ! is_string( $input['global_mode'] ) || ! in_array( $input['global_mode'], SettingsSchema::GLOBAL_MODES, true ) ) {
			$errors[] = self::error( 'global_mode', __( 'Choose a global mode.', 'publishguard' ) );
		}
		if ( ! is_string( $input['unknown_policy'] ) || ! in_array( $input['unknown_policy'], SettingsSchema::UNKNOWN_POLICIES, true ) ) {
			$errors[] = self::error( 'unknown_policy', __( 'Choose what happens when a check cannot be evaluated.', 'publishguard' ) );
		}

		// Rules that are not registered now (for example from a deactivated
		// extension) keep their stored settings untouched.
		$rules     = is_array( $previous['rules'] ?? null ) ? $previous['rules'] : array();
		$submitted = isset( $form['rules'] ) && is_array( $form['rules'] ) ? $form['rules'] : array();
		foreach ( array_diff_key( $submitted, $specs ) as $rule_id => $unused ) {
			unset( $unused );
			$errors[] = self::error( 'rules', sprintf( /* translators: %s: rule ID. */ __( 'Unknown rule %s was submitted.', 'publishguard' ), (string) $rule_id ) );
		}

		foreach ( $specs as $rule_id => $parameters ) {
			$before = isset( $rules[ $rule_id ] ) && is_array( $rules[ $rule_id ] ) ? $rules[ $rule_id ] : array();
			if ( ! array_key_exists( $rule_id, $submitted ) ) {
				continue; // Not in this form: the stored entry (or none, meaning disabled) stays.
			}

			$entry  = is_array( $submitted[ $rule_id ] ) ? $submitted[ $rule_id ] : array();
			$action = $entry['action'] ?? ( $before['action'] ?? 'disabled' );
			if ( ! is_string( $action ) || ! in_array( $action, SettingsSchema::RULE_ACTIONS, true ) ) {
				$errors[] = self::error( "rules.{$rule_id}.action", __( 'Choose Disabled, Warn or Block.', 'publishguard' ) );
				continue;
			}

			$values = isset( $entry['parameters'] ) && is_array( $entry['parameters'] ) ? $entry['parameters'] : array();
			$stored = array();
			$kept   = isset( $before['parameters'] ) && is_array( $before['parameters'] ) ? $before['parameters'] : array();
			foreach ( $parameters as $name => $spec ) {
				if ( ! array_key_exists( $name, $values ) ) {
					// Not submitted: keep the stored value when it is still valid, else the default.
					$stored[ $name ] = array_key_exists( $name, $kept ) && $spec->accepts( $kept[ $name ] ) ? $kept[ $name ] : $spec->default_value;
					continue;
				}

				$result = self::convert( $values[ $name ], $spec );
				if ( null !== $result['error'] ) {
					$errors[] = self::error( "rules.{$rule_id}.{$name}", $result['error'] );
					continue;
				}
				$stored[ $name ] = $result['value'];
			}

			$rules[ $rule_id ] = array(
				'action'     => $action,
				'parameters' => $stored,
			);
		}

		$input['rules'] = $rules;

		return array(
			'input'  => $input,
			'errors' => $errors,
		);
	}

	/**
	 * Convert one submitted value to its parameter type.
	 *
	 * @param mixed         $value Submitted value; null when absent.
	 * @param ParameterSpec $spec  Specification.
	 * @return array{value: int|bool|string|null, error: string|null}
	 */
	public static function convert( mixed $value, ParameterSpec $spec ): array {
		if ( ParameterType::BOOLEAN === $spec->type ) {
			// The hidden field sends '0'; a ticked checkbox after it sends '1'.
			if ( '0' === $value || '1' === $value ) {
				return array(
					'value' => '1' === $value,
					'error' => null,
				);
			}

			return array(
				'value' => null,
				'error' => __( 'This option must be on or off.', 'publishguard' ),
			);
		}

		if ( ParameterType::INTEGER === $spec->type ) {
			$text = is_string( $value ) ? trim( $value ) : null;
			if ( null !== $text && 1 === preg_match( '/^-?[0-9]{1,10}$/', $text ) ) {
				$number = (int) $text;
				if ( $spec->accepts( $number ) ) {
					return array(
						'value' => $number,
						'error' => null,
					);
				}
			}

			return array(
				'value' => null,
				'error' => sprintf(
					/* translators: 1: minimum, 2: maximum. */
					__( 'Enter a whole number from %1$s to %2$s.', 'publishguard' ),
					self::number( $spec->min ?? PHP_INT_MIN ),
					self::number( $spec->max ?? PHP_INT_MAX )
				),
			);
		}

		if ( is_string( $value ) && $spec->accepts( $value ) ) {
			return array(
				'value' => $value,
				'error' => null,
			);
		}

		return array(
			'value' => null,
			'error' => ParameterType::CHOICE === $spec->type
				? __( 'Choose one of the listed options.', 'publishguard' )
				/* translators: %d: maximum length in bytes. */
				: sprintf( __( 'Enter at most %d characters.', 'publishguard' ), $spec->max_length ),
		);
	}

	/**
	 * Locale-aware number formatting when WordPress is loaded, plain otherwise.
	 *
	 * @param int $number Number.
	 */
	private static function number( int $number ): string {
		return function_exists( 'number_format_i18n' ) ? (string) number_format_i18n( $number ) : (string) $number;
	}

	/**
	 * Field error.
	 *
	 * @param string $field   Field path.
	 * @param string $message Message.
	 * @return array{field: string, message: string}
	 */
	private static function error( string $field, string $message ): array {
		return array(
			'field'   => $field,
			'message' => $message,
		);
	}
}
