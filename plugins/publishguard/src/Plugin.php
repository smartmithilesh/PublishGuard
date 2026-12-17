<?php
/**
 * Plugin composition root.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard;

use PublishGuard\Admin\EditorIntegration;
use PublishGuard\Admin\SettingsPage;
use PublishGuard\Publishing\Enforcer;
use PublishGuard\Publishing\Notices;
use PublishGuard\Rest\PreviewController;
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

		// Save paths run in every context (REST, admin, cron, CLI). These hooks
		// only act on publish/future saves and print nothing on the front end.
		Enforcer::register();
		PreviewController::register();

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );
		add_action( 'admin_notices', array( Notices::class, 'render' ) );

		( new SettingsPage( new SettingsRepository() ) )->register();
		EditorIntegration::register();
	}
}
