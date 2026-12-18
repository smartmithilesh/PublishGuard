<?php
/**
 * Smoke checks against a real local WordPress install (CLI only).
 *
 *   scripts/xampp-php tests/wordpress/smoke.php              # read-only checks
 *   scripts/xampp-php tests/wordpress/smoke.php --lifecycle  # + deactivate/activate/uninstall cycle
 *   scripts/xampp-php tests/wordpress/smoke.php --media      # + image rule scenarios (no DB writes, HTTP blocked)
 *   scripts/xampp-php tests/wordpress/smoke.php --content    # + content rule scenarios (read-only, HTTP blocked)
 *   scripts/xampp-php tests/wordpress/smoke.php --publishing # + real saves via REST, classic, core and cron, rolled back
 *   scripts/xampp-php tests/wordpress/smoke.php --admin      # + settings screen: roles, CSRF, invalid input, reset, rolled back
 *
 * PUBLISHGUARD_WP_PATH sets the WordPress root (default /opt/lampp/htdocs/wordpress).
 *
 * What this touches:
 * - Read-only mode writes nothing.
 * - --lifecycle deactivates and reactivates PublishGuard, runs its uninstall
 *   routine, and writes/deletes PublishGuard's own options. In a finally block it
 *   restores PublishGuard's original active state and option values. No other
 *   plugin, theme, post or option is written.
 *
 * Never run this against a production site.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$publishguard_lifecycle = in_array( '--lifecycle', $argv, true );
$publishguard_media     = in_array( '--media', $argv, true );
$publishguard_content   = in_array( '--content', $argv, true );
$publishguard_publish   = in_array( '--publishing', $argv, true );
$publishguard_admin     = in_array( '--admin', $argv, true );
$publishguard_wp_path   = rtrim( (string) ( getenv( 'PUBLISHGUARD_WP_PATH' ) ?: '/opt/lampp/htdocs/wordpress' ), '/' );
$publishguard_kit_dir   = dirname( __DIR__, 2 ) . '/plugins/publishguard';

if ( ! is_file( $publishguard_wp_path . '/wp-load.php' ) ) {
	fwrite( STDERR, "Not a WordPress root: {$publishguard_wp_path} (set PUBLISHGUARD_WP_PATH)\n" );
	exit( 2 );
}

require __DIR__ . '/SmokeRunner.php';
require __DIR__ . '/MediaChecks.php';
require __DIR__ . '/ContentChecks.php';
require __DIR__ . '/PublishingChecks.php';
require __DIR__ . '/AdminChecks.php';

// Report every PHP error raised from PublishGuard's files, whatever WP_DEBUG says.
set_error_handler(
	static function ( int $errno, string $message, string $file, int $line ): bool {
		if ( str_contains( $file, '/plugins/publishguard/' ) ) {
			PublishGuardSmokeRunner::$php_errors[] = "PHP error {$errno}: {$message} at {$file}:{$line}";
		}
		return false;
	}
);

// Set once the runner has returned. wp_die() (for example "Error establishing a
// database connection" while loading WordPress) exits with status 0, which would
// otherwise report a run in which no check executed as a pass.
$GLOBALS['publishguard_smoke_finished'] = false;

register_shutdown_function(
	static function (): void {
		$error = error_get_last();
		if ( null !== $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			fwrite( STDOUT, "not ok - fatal error: {$error['message']} at {$error['file']}:{$error['line']}\n" );
		}
		if ( true !== $GLOBALS['publishguard_smoke_finished'] ) {
			fwrite( STDOUT, "not ok - the run stopped before the checks finished (WordPress exited early, for example without a database connection)\n" );
			exit( 1 );
		}
	}
);

// Behave like a plain front-end request without side effects on the site:
// no WP-Cron spawn from this process.
define( 'DISABLE_WP_CRON', true );
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';

// wp-config.php relies on global scope, so WordPress is loaded here, not in a function.
require $publishguard_wp_path . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$publishguard_exit = ( new PublishGuardSmokeRunner( $publishguard_kit_dir ) )->run( $publishguard_lifecycle, $publishguard_media, $publishguard_content, $publishguard_publish, $publishguard_admin );

$GLOBALS['publishguard_smoke_finished'] = true;
exit( $publishguard_exit );
