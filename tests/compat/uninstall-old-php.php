<?php
/**
 * Runs the installed plugin's uninstall.php the way WordPress does, under
 * whatever PHP runs this file, inside a transaction that is always rolled
 * back. Used by scripts/old-php-check.sh for PHP versions below MIN_PHP.
 *
 * Usage: php tests/compat/uninstall-old-php.php /path/to/wordpress [optin]
 *
 * With "optin" the settings are replaced in memory (pre_option filter) by
 * ones that opted in to data removal; nothing is written to the option.
 *
 * @package PublishGuard
 */

// phpcs:disable -- development check run under old PHP versions, not plugin code.

$root = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
if ( '' === $root || ! is_file( $root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php uninstall-old-php.php /path/to/wordpress [optin]\n" );
	exit( 2 );
}

define( 'WP_USE_THEMES', false );
require $root . '/wp-load.php';

global $wpdb;
if ( class_exists( 'PublishGuard\\Plugin', false ) ) {
	fwrite( STDERR, "PublishGuard classes are loaded: this PHP meets the requirement, nothing to check.\n" );
	exit( 2 );
}
if ( isset( $argv[2] ) && 'optin' === $argv[2] ) {
	add_filter(
		'pre_option_publishguard_settings',
		function () {
			return array(
				'schema_version'        => 1,
				'uninstall_delete_data' => true,
				'enabled_post_types'    => array( 'post' ),
				'global_mode'           => 'normal',
				'unknown_policy'        => 'warn',
				'rules'                 => array(),
			);
		}
	);
}

$before = $wpdb->get_var( "SELECT MD5(option_value) FROM {$wpdb->options} WHERE option_name = 'publishguard_settings'" );
$wpdb->query( 'START TRANSACTION' );
register_shutdown_function(
	function () use ( $wpdb, $before ) {
		$wpdb->query( 'ROLLBACK' );
		$error = error_get_last();
		$fatal = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true );
		$after = $wpdb->get_var( "SELECT MD5(option_value) FROM {$wpdb->options} WHERE option_name = 'publishguard_settings'" );
		echo 'PHP ' . PHP_VERSION . ': ' . ( $fatal ? 'FATAL ' . $error['message'] : 'no fatal' ) . '; settings ' . ( $before === $after ? 'unchanged' : 'CHANGED' ) . "\n";
		if ( $fatal || $before !== $after ) {
			exit( 1 );
		}
	}
);

define( 'WP_UNINSTALL_PLUGIN', 'publishguard/publishguard.php' );
include WP_PLUGIN_DIR . '/publishguard/uninstall.php';
