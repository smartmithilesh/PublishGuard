<?php
/**
 * PSR-4 style autoloader for plugin classes.
 *
 * The plugin ships without Composer at runtime, so it carries its own loader.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Maps classes under a namespace prefix to files under a base directory.
 */
final class Autoloader {

	/**
	 * Register a loader for one namespace prefix.
	 *
	 * @param string $prefix   Namespace prefix including the trailing backslash.
	 * @param string $base_dir Directory that holds the prefix's classes.
	 * @return void
	 */
	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $prefix, $base_dir ): void {
				$file = self::path_for( $class_name, $prefix, $base_dir );

				if ( null !== $file && is_file( $file ) ) {
					require_once $file;
				}
			}
		);
	}

	/**
	 * Resolve the file for a class, or null when the class is not ours.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $prefix     Namespace prefix including the trailing backslash.
	 * @param string $base_dir   Directory that holds the prefix's classes.
	 * @return string|null
	 */
	public static function path_for( string $class_name, string $prefix, string $base_dir ): ?string {
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return null;
		}

		$relative = substr( $class_name, strlen( $prefix ) );

		// Class names are identifiers; refuse anything that could walk the filesystem.
		if ( '' === $relative || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative ) ) {
			return null;
		}

		return rtrim( $base_dir, '/' ) . '/' . str_replace( '\\', '/', $relative ) . '.php';
	}
}
