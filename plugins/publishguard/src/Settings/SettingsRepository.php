<?php
/**
 * Persistence for the publishguard_settings option.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes site-scoped settings through the WordPress Options API.
 *
 * The option is not autoloaded: it is needed on publishing and settings
 * requests, not on every front-end page load.
 */
final class SettingsRepository {

	public const OPTION = 'publishguard_settings';

	/**
	 * Current settings, complete and valid even when nothing is stored.
	 *
	 * @return array<string, mixed>
	 */
	public function get(): array {
		return SettingsSchema::normalize( get_option( self::OPTION, false ) );
	}

	/**
	 * Store defaults when no settings exist. Never overwrites existing data.
	 *
	 * @return void
	 */
	public function install(): void {
		add_option( self::OPTION, SettingsSchema::defaults(), '', false );
	}

	/**
	 * Persist a schema migration when the stored version is older than current.
	 *
	 * Settings from a newer schema (after a plugin downgrade) are left untouched.
	 *
	 * @return bool Whether the option was rewritten.
	 */
	public function maybe_migrate(): bool {
		$stored = get_option( self::OPTION, false );

		if ( ! is_array( $stored ) || SettingsSchema::stored_version( $stored ) >= SettingsSchema::SCHEMA_VERSION ) {
			return false;
		}

		return update_option( self::OPTION, SettingsSchema::normalize( $stored ), false );
	}

	/**
	 * Replace the stored settings with the defaults (every rule disabled).
	 *
	 * @return void
	 */
	public function reset(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, SettingsSchema::defaults(), '', false );
			return;
		}

		update_option( self::OPTION, SettingsSchema::defaults(), false );
	}

	/**
	 * Validate and store submitted settings. Nothing is stored on any error.
	 *
	 * @param mixed $input Submitted payload, already unslashed.
	 * @return list<string> Error codes; empty on success.
	 */
	public function save( mixed $input ): array {
		$result = SettingsSchema::sanitize( $input, $this->get() );

		if ( array() === $result['errors'] ) {
			update_option( self::OPTION, $result['settings'], false );
		}

		return $result['errors'];
	}
}
