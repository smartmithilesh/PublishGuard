<?php
/**
 * Unit tests for the plugin autoloader.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PublishGuard\Autoloader;

/**
 * @covers \PublishGuard\Autoloader
 */
final class AutoloaderTest extends TestCase {

	private const SRC = __DIR__ . '/../../plugins/publishguard/src';

	public function test_maps_nested_class_to_psr4_path(): void {
		$this->assertSame(
			'/base/Settings/SettingsSchema.php',
			Autoloader::path_for( 'PublishGuard\\Settings\\SettingsSchema', 'PublishGuard\\', '/base/' )
		);
	}

	/**
	 * @dataProvider provide_rejected_class_names
	 */
	public function test_rejects_foreign_and_unsafe_class_names( string $class_name ): void {
		$this->assertNull( Autoloader::path_for( $class_name, 'PublishGuard\\', '/base' ) );
	}

	/**
	 * Other code can pass arbitrary strings to class_exists(), which reaches
	 * the autoloader; none of these may resolve to a file.
	 *
	 * @return array<string, array{string}>
	 */
	public static function provide_rejected_class_names(): array {
		return array(
			'other vendor'        => array( 'OtherVendor\\Settings' ),
			'prefix only'         => array( 'PublishGuard\\' ),
			'prefix without sep'  => array( 'PublishGuardEvil\\Thing' ),
			'path traversal'      => array( 'PublishGuard\\..\\..\\wp-config' ),
			'slashes'             => array( 'PublishGuard\\../../etc/passwd' ),
			'null byte'           => array( "PublishGuard\\Plugin\0.txt" ),
			'leading digit'       => array( 'PublishGuard\\1Plugin' ),
		);
	}

	/**
	 * Every file under src/ must declare the class its path implies, so the
	 * autoloader can find it.
	 */
	public function test_every_source_file_is_autoloadable(): void {
		$src   = realpath( self::SRC );
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $src, \FilesystemIterator::SKIP_DOTS ) );
		$count = 0;

		foreach ( $files as $file ) {
			$relative   = substr( $file->getPathname(), strlen( $src ) + 1, -4 );
			$class_name = 'PublishGuard\\' . str_replace( '/', '\\', $relative );

			$this->assertTrue( class_exists( $class_name ) || interface_exists( $class_name ) || trait_exists( $class_name ), "{$class_name} is not autoloadable from {$relative}.php" );
			++$count;
		}

		$this->assertGreaterThan( 0, $count );
	}
}
