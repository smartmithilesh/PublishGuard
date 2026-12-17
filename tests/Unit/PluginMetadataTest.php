<?php
/**
 * Consistency checks between the plugin header, constants and readme.txt.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The main plugin file calls WordPress functions, so it is read as text
 * rather than included.
 *
 * @coversNothing
 */
final class PluginMetadataTest extends TestCase {

	private const PLUGIN_DIR = __DIR__ . '/../../plugins/publishguard';

	private static string $main;
	private static string $readme;

	public static function setUpBeforeClass(): void {
		self::$main   = (string) file_get_contents( self::PLUGIN_DIR . '/publishguard.php' );
		self::$readme = (string) file_get_contents( self::PLUGIN_DIR . '/readme.txt' );
	}

	public function test_version_matches_across_header_constant_and_readme(): void {
		$header = $this->header( self::$main, 'Version' );

		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $header );
		$this->assertSame( $header, $this->constant( 'VERSION' ) );
		$this->assertSame( $header, $this->header( self::$readme, 'Stable tag' ) );
		$this->assertMatchesRegularExpression(
			'/== Changelog ==\s*= ' . preg_quote( $header, '/' ) . ' =/',
			self::$readme,
			'The newest readme changelog entry must be the current version.'
		);
	}

	public function test_minimum_versions_match_across_header_constant_and_readme(): void {
		$this->assertSame( '8.2', $this->header( self::$main, 'Requires PHP' ) );
		$this->assertSame( '8.2', $this->constant( 'MIN_PHP' ) );
		$this->assertSame( '8.2', $this->header( self::$readme, 'Requires PHP' ) );

		$this->assertSame( '6.7', $this->header( self::$main, 'Requires at least' ) );
		$this->assertSame( '6.7', $this->constant( 'MIN_WP' ) );
		$this->assertSame( '6.7', $this->header( self::$readme, 'Requires at least' ) );
	}

	public function test_text_domain_matches_plugin_slug(): void {
		$this->assertSame( 'publishguard', $this->header( self::$main, 'Text Domain' ) );
	}

	public function test_files_exit_when_loaded_outside_wordpress(): void {
		$dir   = realpath( self::PLUGIN_DIR );
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}

			$guard = 'uninstall.php' === $file->getFilename()
				? "defined( 'WP_UNINSTALL_PLUGIN' ) || exit;"
				: "defined( 'ABSPATH' ) || exit;";

			$this->assertStringContainsString( $guard, (string) file_get_contents( $file->getPathname() ), $file->getPathname() );
		}
	}

	private function header( string $contents, string $name ): string {
		$found = preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':[ \t]*(.+)$/mi', $contents, $match );
		$this->assertSame( 1, $found, "Header {$name} not found." );

		return trim( $match[1] );
	}

	private function constant( string $name ): string {
		$found = preg_match( '/^const ' . $name . '\s*=\s*\'([^\']+)\';/m', self::$main, $match );
		$this->assertSame( 1, $found, "Constant {$name} not found." );

		return $match[1];
	}
}
