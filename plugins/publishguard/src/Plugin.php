<?php
/**
 * Plugin composition root.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard;

use PublishGuard\Admin\SettingsPage;
use PublishGuard\Settings\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Wires services to WordPress hooks. Loads nothing on the site front end.
 */
final class Plugin {

	/**
	 * Whether hooks are already registered for this request.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Register hooks once per request.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );

		( new SettingsPage( new SettingsRepository() ) )->register();
	}
}
