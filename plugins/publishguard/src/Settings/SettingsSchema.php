<?php
/**
 * Versioned settings schema: defaults, migration and validation.
 *
 * Pure PHP with no WordPress calls, so it can be unit-tested in isolation.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Settings;

use PublishGuard\Domain\Identifier;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the shape of the publishguard_settings option.
 *
 * Two entry points with deliberately different failure behaviour:
 * - normalize() is the read path. It never fails: invalid fields fall back to
 *   defaults and invalid rule entries are dropped, which means "disabled", so a
 *   corrupted option can never start blocking publication.
 * - sanitize() is the write path. It is atomic: if any field is invalid the
 *   previous settings are kept unchanged and error codes are returned.
 */
final class SettingsSchema {

	public const SCHEMA_VERSION = 1;

	public const GLOBAL_MODES     = array( 'normal', 'warnings_only', 'off' );
	public const RULE_ACTIONS     = array( 'disabled', 'warn', 'block' );
	public const UNKNOWN_POLICIES = array( 'warn', 'block' );

	public const MAX_POST_TYPES      = 100;
	public const MAX_RULES           = 100;
	public const MAX_RULE_PARAMETERS = 20;
	public const MAX_STRING_LENGTH   = 1024;

	/**
	 * Default settings for a fresh install: every rule disabled, posts only.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'enabled_post_types'    => array( 'post' ),
			'global_mode'           => 'normal',
			'rules'                 => array(),
			'unknown_policy'        => 'warn',
			'uninstall_delete_data' => false,
		);
	}

	/**
	 * Bring a stored value of any schema version up to the current shape.
	 *
	 * Idempotent. Values from a newer schema are passed through unchanged so a
	 * downgrade never rewrites data it does not understand.
	 *
	 * @param array<mixed> $stored Raw stored option.
	 * @return array<mixed>
	 */
	public static function migrate( array $stored ): array {
		$version = self::stored_version( $stored );

		if ( $version > self::SCHEMA_VERSION ) {
			return $stored;
		}

		// Version 0 is an unversioned array from before the schema existed; its
		// keys already match version 1, so stamping the version is the migration.
		$stored['schema_version'] = self::SCHEMA_VERSION;

		return $stored;
	}

	/**
	 * Schema version recorded in a stored value, 0 when absent or invalid.
	 *
	 * @param array<mixed> $stored Raw stored option.
	 * @return int
	 */
	public static function stored_version( array $stored ): int {
		$version = $stored['schema_version'] ?? 0;

		return is_int( $version ) && $version > 0 ? $version : 0;
	}

	/**
	 * Read path: turn whatever is stored into complete, valid settings.
	 *
	 * @param mixed $stored Raw option value; false when the option is missing.
	 * @return array<string, mixed>
	 */
	public static function normalize( mixed $stored ): array {
		$settings = self::defaults();

		if ( ! is_array( $stored ) ) {
			return $settings;
		}

		$stored = self::migrate( $stored );

		foreach ( array( 'enabled_post_types', 'global_mode', 'unknown_policy', 'uninstall_delete_data' ) as $field ) {
			if ( array_key_exists( $field, $stored ) ) {
				$result = self::validate_field( $field, $stored[ $field ] );
				if ( null === $result['error'] ) {
					$settings[ $field ] = $result['value'];
				}
			}
		}

		if ( isset( $stored['rules'] ) && is_array( $stored['rules'] ) ) {
			foreach ( array_slice( $stored['rules'], 0, self::MAX_RULES, true ) as $rule_id => $rule ) {
				$result = self::validate_rule( $rule_id, $rule );
				if ( null === $result['error'] ) {
					$settings['rules'][ $rule_id ] = $result['value'];
				}
			}
		}

		return $settings;
	}

	/**
	 * Write path: validate a submitted payload against the previous settings.
	 *
	 * Fields missing from the input keep their previous value. Any invalid
	 * field rejects the whole submission.
	 *
	 * @param mixed                $input    Submitted payload, already unslashed.
	 * @param array<string, mixed> $previous Current valid settings.
	 * @return array{settings: array<string, mixed>, errors: list<string>}
	 */
	public static function sanitize( mixed $input, array $previous ): array {
		$previous = self::normalize( $previous );

		if ( ! is_array( $input ) ) {
			return array(
				'settings' => $previous,
				'errors'   => array( 'invalid_payload' ),
			);
		}

		$settings = $previous;
		$errors   = array();

		foreach ( array( 'enabled_post_types', 'global_mode', 'unknown_policy', 'uninstall_delete_data' ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$result = self::validate_field( $field, $input[ $field ] );
				if ( null === $result['error'] ) {
					$settings[ $field ] = $result['value'];
				} else {
					$errors[] = $result['error'];
				}
			}
		}

		if ( array_key_exists( 'rules', $input ) ) {
			$result = self::validate_rules( $input['rules'] );
			if ( null === $result['error'] ) {
				$settings['rules'] = $result['value'];
			} else {
				$errors[] = $result['error'];
			}
		}

		if ( array() !== $errors ) {
			return array(
				'settings' => $previous,
				'errors'   => array_values( array_unique( $errors ) ),
			);
		}

		$settings['schema_version'] = self::SCHEMA_VERSION;

		return array(
			'settings' => $settings,
			'errors'   => array(),
		);
	}

	/**
	 * Whether uninstall should delete data. Only an explicit boolean true opts in.
	 *
	 * @param mixed $stored Raw stored option.
	 * @return bool
	 */
	public static function should_delete_data_on_uninstall( mixed $stored ): bool {
		return is_array( $stored ) && true === ( $stored['uninstall_delete_data'] ?? false );
	}

	/**
	 * Validate one scalar top-level field.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Candidate value.
	 * @return array{value: mixed, error: string|null}
	 */
	private static function validate_field( string $field, mixed $value ): array {
		return match ( $field ) {
			'enabled_post_types'    => self::validate_post_types( $value ),
			'global_mode'           => self::validate_enum( $value, self::GLOBAL_MODES, 'invalid_global_mode' ),
			'unknown_policy'        => self::validate_enum( $value, self::UNKNOWN_POLICIES, 'invalid_unknown_policy' ),
			'uninstall_delete_data' => self::validate_bool( $value, 'invalid_uninstall_delete_data' ),
		};
	}

	/**
	 * Validate a value against an allowlist.
	 *
	 * @param mixed         $value   Candidate value.
	 * @param array<string> $allowed Allowed values.
	 * @param string        $error   Error code on failure.
	 * @return array{value: mixed, error: string|null}
	 */
	private static function validate_enum( mixed $value, array $allowed, string $error ): array {
		if ( is_string( $value ) && in_array( $value, $allowed, true ) ) {
			return array(
				'value' => $value,
				'error' => null,
			);
		}

		return array(
			'value' => null,
			'error' => $error,
		);
	}

	/**
	 * Validate a boolean, accepting the values an HTML checkbox can submit.
	 *
	 * @param mixed  $value Candidate value.
	 * @param string $error Error code on failure.
	 * @return array{value: mixed, error: string|null}
	 */
	private static function validate_bool( mixed $value, string $error ): array {
		$map = array(
			'1' => true,
			'0' => false,
		);

		if ( is_bool( $value ) ) {
			return array(
				'value' => $value,
				'error' => null,
			);
		}

		if ( ( is_int( $value ) || is_string( $value ) ) && array_key_exists( (string) $value, $map ) ) {
			return array(
				'value' => $map[ (string) $value ],
				'error' => null,
			);
		}

		return array(
			'value' => null,
			'error' => $error,
		);
	}

	/**
	 * Validate the list of post types the policy applies to.
	 *
	 * Post type keys are canonicalized to lowercase and must otherwise already
	 * be valid keys: nothing is silently stripped. Whether each type exists is
	 * checked by the WordPress layer, not here.
	 *
	 * @param mixed $value Candidate value.
	 * @return array{value: mixed, error: string|null}
	 */
	private static function validate_post_types( mixed $value ): array {
		$fail = array(
			'value' => null,
			'error' => 'invalid_post_types',
		);

		if ( ! is_array( $value ) || count( $value ) > self::MAX_POST_TYPES ) {
			return $fail;
		}

		$types = array();
		foreach ( $value as $type ) {
			if ( ! is_string( $type ) ) {
				return $fail;
			}

			$type = strtolower( trim( $type ) );

			// WordPress post type keys: at most 20 characters of a-z, 0-9, _ and -.
			if ( ! preg_match( '/^[a-z0-9_-]{1,20}$/', $type ) ) {
				return $fail;
			}

			$types[ $type ] = true;
		}

		return array(
			'value' => array_keys( $types ),
			'error' => null,
		);
	}

	/**
	 * Validate the whole rules map for the write path.
	 *
	 * @param mixed $value Candidate value.
	 * @return array{value: mixed, error: string|null}
	 */
	private static function validate_rules( mixed $value ): array {
		$fail = array(
			'value' => null,
			'error' => 'invalid_rules',
		);

		if ( ! is_array( $value ) || count( $value ) > self::MAX_RULES ) {
			return $fail;
		}

		$rules = array();
		foreach ( $value as $rule_id => $rule ) {
			$result = self::validate_rule( $rule_id, $rule );
			if ( null !== $result['error'] ) {
				return $fail;
			}
			$rules[ $rule_id ] = $result['value'];
		}

		return array(
			'value' => $rules,
			'error' => null,
		);
	}

	/**
	 * Validate one rule entry: a stable ID mapped to an action and parameters.
	 *
	 * Rule-specific parameter meaning is validated by each rule (sprint 2+);
	 * here parameters are limited to a small flat map of bounded scalars.
	 *
	 * @param int|string $rule_id Rule ID.
	 * @param mixed      $rule    Candidate rule entry.
	 * @return array{value: mixed, error: string|null}
	 */
	private static function validate_rule( int|string $rule_id, mixed $rule ): array {
		$fail = array(
			'value' => null,
			'error' => 'invalid_rule',
		);

		if ( ! is_string( $rule_id ) || ! self::is_identifier( $rule_id ) || ! is_array( $rule ) ) {
			return $fail;
		}

		$action = $rule['action'] ?? null;
		if ( ! is_string( $action ) || ! in_array( $action, self::RULE_ACTIONS, true ) ) {
			return $fail;
		}

		$parameters = $rule['parameters'] ?? array();
		if ( ! is_array( $parameters ) || count( $parameters ) > self::MAX_RULE_PARAMETERS ) {
			return $fail;
		}

		foreach ( $parameters as $name => $parameter ) {
			if ( ! is_string( $name ) || ! self::is_identifier( $name ) || ! self::is_bounded_scalar( $parameter ) ) {
				return $fail;
			}
		}

		return array(
			'value' => array(
				'action'     => $action,
				'parameters' => $parameters,
			),
			'error' => null,
		);
	}

	/**
	 * Whether a string is a stable machine identifier such as a rule ID.
	 *
	 * @param string $value Candidate identifier.
	 * @return bool
	 */
	private static function is_identifier( string $value ): bool {
		return Identifier::is_key( $value );
	}

	/**
	 * Whether a parameter value is a scalar small enough to store.
	 *
	 * @param mixed $value Candidate value.
	 * @return bool
	 */
	private static function is_bounded_scalar( mixed $value ): bool {
		if ( is_bool( $value ) || is_int( $value ) ) {
			return true;
		}

		if ( is_float( $value ) ) {
			return is_finite( $value );
		}

		return is_string( $value ) && strlen( $value ) <= self::MAX_STRING_LENGTH;
	}
}
