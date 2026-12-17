<?php
/**
 * Uninstall entry point. Data is kept unless the site opted in to deletion.
 *
 * @package PublishGuard
 */

namespace PublishGuard;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Autoloader.php';
Autoloader::register( 'PublishGuard\\', __DIR__ . '/src' );

Uninstaller::run();
