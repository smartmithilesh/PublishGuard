<?php
/**
 * Lint every PHP file under the given directories with the PHP binary that
 * runs this script (so `xampp-php scripts/lint.php` lints with XAMPP's PHP).
 *
 * Usage: php scripts/lint.php <dir> [<dir> ...]
 *
 * @package PublishGuard
 */

declare(strict_types=1);

$root  = dirname( __DIR__ );
$skip  = '#/(vendor|node_modules)/#';
$files = array();

foreach ( array_slice( $argv, 1 ) as $dir ) {
	$path = $root . '/' . $dir;
	if ( ! is_dir( $path ) ) {
		continue;
	}
	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $iterator as $file ) {
		if ( 'php' === $file->getExtension() && ! preg_match( $skip, $file->getPathname() ) ) {
			$files[] = $file->getPathname();
		}
	}
}

sort( $files );
$failed = 0;

foreach ( $files as $file ) {
	$output = array();
	exec( escapeshellarg( PHP_BINARY ) . ' -n -l ' . escapeshellarg( $file ) . ' 2>&1', $output, $status );
	if ( 0 !== $status ) {
		++$failed;
		fwrite( STDERR, implode( PHP_EOL, $output ) . PHP_EOL );
	}
}

printf( "Linted %d PHP file(s) with PHP %s (%s): %d failure(s).\n", count( $files ), PHP_VERSION, PHP_BINARY, $failed );
exit( $failed > 0 ? 1 : 0 );
