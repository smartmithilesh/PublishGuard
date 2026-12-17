<?php
/**
 * Uninstall entry point. Data is kept unless the site opted in to deletion.
 *
 * @package PublishGuard
 */

namespace PublishGuard;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The classes below need PHP 8.2 (publishguard.php MIN_PHP). On older PHP the
// plugin never ran, or ran before a downgrade: keep any data and let WordPress
// delete the files instead of failing with a parse error.
if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Autoloader::register( 'PublishGuard\\', __DIR__ . '/src' );

Uninstaller::run();
