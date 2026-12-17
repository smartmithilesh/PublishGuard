<?php
/**
 * PHPUnit bootstrap for the pure unit suite: no WordPress, no database.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

// Plugin files exit unless ABSPATH is defined. Unit tests never load WordPress,
// so point it at a directory that does not exist.
define( 'ABSPATH', sys_get_temp_dir() . '/publishguard-unit-tests-no-wordpress/' );

require dirname( __DIR__ ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/plugins/publishguard/src/Autoloader.php';

\PublishGuard\Autoloader::register( 'PublishGuard\\', dirname( __DIR__ ) . '/plugins/publishguard/src' );
