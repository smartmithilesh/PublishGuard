<?php
/**
 * Plugin Name:       PublishGuard
 * Description:       Checks posts before they are published: featured image, title, word count, terms, excerpt and author. Each check warns or blocks.
 * Version:           0.8.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       publishguard
 * Domain Path:       /languages
 *
 * @package PublishGuard
 */

/*
 * Keep this file parseable by old PHP versions: it must be able to bail out
 * with a notice before any PHP 8.2 code in src/ is loaded.
 */

namespace PublishGuard;

defined( 'ABSPATH' ) || exit;

const VERSION     = '0.8.0';
const MIN_PHP     = '8.2';
const MIN_WP      = '6.7';
const PLUGIN_FILE = __FILE__;

/**
 * Whether the running PHP and WordPress versions meet the declared minimums.
 *
 * WordPress already refuses to activate the plugin on unsupported versions, but
 * an active plugin can end up on an older stack after a host downgrade.
 *
 * @return bool
 */
function requirements_met() {
	return version_compare( PHP_VERSION, MIN_PHP, '>=' )
		&& version_compare( (string) get_bloginfo( 'version' ), MIN_WP, '>=' );
}

/**
 * Show an admin notice explaining why PublishGuard is not running.
 *
 * @return void
 */
function requirements_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: required PHP version, 2: required WordPress version. */
				__( 'PublishGuard is inactive: it requires PHP %1$s or later and WordPress %2$s or later.', 'publishguard' ),
				MIN_PHP,
				MIN_WP
			)
		)
	);
}

if ( ! requirements_met() ) {
	add_action( 'admin_notices', __NAMESPACE__ . '\\requirements_notice' );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Autoloader::register( 'PublishGuard\\', __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
