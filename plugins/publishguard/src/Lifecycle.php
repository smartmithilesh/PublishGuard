<?php
/**
 * Activation, deactivation and upgrade lifecycle.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard;

use PublishGuard\Settings\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and upgrades per-site data without destroying anything.
 */
final class Lifecycle {

	/**
	 * Option holding the plugin version whose install routine last ran on this
	 * site. Autoloaded because it is compared on every admin request; it is a
	 * few bytes.
	 */
	public const VERSION_OPTION = 'publishguard_version';

	/**
	 * WP-Cron hooks owned by the plugin, cleared on deactivation. None exist yet;
	 * later sprints add scheduled jobs here.
	 *
	 * @var list<string>
	 */
	public const CRON_HOOKS = array();

	/**
	 * Activation hook. Installs defaults for the current site.
	 *
	 * On network activation only the current site is installed here; every
	 * other site installs itself on its first admin request through
	 * maybe_upgrade(), so activation never loops over a whole network. Until
	 * then the read path returns defaults, so behaviour is identical.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		unset( $network_wide );
		self::install_site();
	}

	/**
	 * Deactivation hook. Stops scheduled work and keeps all settings.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Run the install routine once per plugin version, on admin requests.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}

		self::install_site();
	}

	/**
	 * Install or upgrade the current site. Idempotent.
	 *
	 * @return void
	 */
	private static function install_site(): void {
		$settings = new SettingsRepository();
		$settings->install();
		$settings->maybe_migrate();

		update_option( self::VERSION_OPTION, VERSION, true );
	}
}
