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

// The engine translates its own messages with __(). Unit tests run without
// WordPress, so return the source string unchanged.
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string { // phpcs:ignore -- test shim.
		unset( $domain );
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $number, string $domain = 'default' ): string { // phpcs:ignore -- test shim.
		unset( $domain );
		return 1 === $number ? $single : $plural;
	}
}

require __DIR__ . '/Unit/Support/FakeAttachmentStore.php';
require __DIR__ . '/Unit/Support/FakeRule.php';
require __DIR__ . '/Unit/Support/Fixtures.php';
