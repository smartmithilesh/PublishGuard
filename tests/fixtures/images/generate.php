<?php
/**
 * Regenerate the image fixtures. Run from the repository root:
 *   scripts/xampp-php tests/fixtures/images/generate.php
 *
 * Fixtures are tiny, safe and committed. Sizes are exact so the KiB
 * boundary tests (2 KiB = 2048 bytes) are deterministic: JPEG allows
 * trailing bytes after the end-of-image marker, so files are padded.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI || ! function_exists( 'imagecreatetruecolor' ) ) {
	fwrite( STDERR, "Needs PHP CLI with GD.\n" );
	exit( 1 );
}

$dir = __DIR__;

$image = static function ( int $width, int $height ) {
	$im = imagecreatetruecolor( $width, $height );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 40, 90, 160 ) );
	return $im;
};

$capture = static function ( callable $writer ): string {
	ob_start();
	$writer();
	return (string) ob_get_clean();
};

imagepng( $image( 1200, 630 ), "{$dir}/png-1200x630.png", 9 );
imagegif( $image( 1, 1 ), "{$dir}/gif-1x1.gif" );

$jpeg = $capture( static fn () => imagejpeg( $image( 1, 1 ), null, 90 ) );
file_put_contents( "{$dir}/jpeg-1x1.jpg", $jpeg );
foreach ( array( 2047, 2048, 2049 ) as $bytes ) {
	file_put_contents( "{$dir}/jpeg-{$bytes}-bytes.jpg", str_pad( $jpeg, $bytes, "\0" ) );
}

// Smallest valid lossless 1x1 WebP; GD in this PHP build cannot write WebP.
file_put_contents( "{$dir}/webp-1x1.webp", base64_decode( 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==' ) );

// Plain text with an image extension: the MIME-mismatch fixture.
file_put_contents( "{$dir}/text-named-png.png", "This is not an image.\n" );

foreach ( glob( "{$dir}/*.{png,jpg,gif,webp}", GLOB_BRACE ) as $file ) {
	$info = @getimagesize( $file );
	printf( "%-24s %6d bytes  %s\n", basename( $file ), filesize( $file ), $info ? "{$info[0]}x{$info[1]} {$info['mime']}" : 'not an image' );
}
