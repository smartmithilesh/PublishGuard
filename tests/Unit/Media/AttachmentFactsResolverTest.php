<?php
/**
 * Tests for AttachmentFactsResolver against real fixture files.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Media;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\Availability;
use PublishGuard\Media\AttachmentFactsResolver;
use PublishGuard\Media\AttachmentStore;
use PublishGuard\Tests\Unit\Support\FakeAttachmentStore;

/**
 * @covers \PublishGuard\Media\AttachmentFactsResolver
 */
final class AttachmentFactsResolverTest extends TestCase {

	private static function fixture( string $name ): string {
		return dirname( __DIR__, 2 ) . '/fixtures/images/' . $name;
	}

	/**
	 * @param array<string, mixed> $attachment Fake attachment.
	 */
	private static function resolve( array $attachment ): \PublishGuard\Domain\AttachmentFacts {
		return ( new AttachmentFactsResolver( new FakeAttachmentStore( array( 7 => $attachment ) ) ) )->resolve( 7 );
	}

	public function test_local_png_reports_file_facts(): void {
		$facts = self::resolve(
			array(
				'mime'     => 'image/png',
				'metadata' => array(
					'width'  => 1,
					'height' => 1,
				),
				'alt'      => 'Chart',
				'state'    => AttachmentStore::FILE_OK,
				'path'     => self::fixture( 'png-1200x630.png' ),
			)
		);

		$this->assertSame( Availability::LOCAL, $facts->availability );
		$this->assertSame( 1200, $facts->width, 'Dimensions come from the file, not metadata.' );
		$this->assertSame( 630, $facts->height );
		$this->assertSame( filesize( self::fixture( 'png-1200x630.png' ) ), $facts->bytes );
		$this->assertSame( 'image/png', $facts->mime );
		$this->assertSame( 'image/png', $facts->file_mime );
		$this->assertSame( 'Chart', $facts->alt );
	}

	/**
	 * @dataProvider provide_size_fixtures
	 */
	public function test_exact_byte_counts( string $file, int $bytes ): void {
		$facts = self::resolve(
			array(
				'mime'  => 'image/jpeg',
				'state' => AttachmentStore::FILE_OK,
				'path'  => self::fixture( $file ),
			)
		);

		$this->assertSame( $bytes, $facts->bytes );
		$this->assertSame( 'image/jpeg', $facts->file_mime );
	}

	/**
	 * @return array<string, array{string, int}>
	 */
	public static function provide_size_fixtures(): array {
		return array(
			'2047' => array( 'jpeg-2047-bytes.jpg', 2047 ),
			'2048' => array( 'jpeg-2048-bytes.jpg', 2048 ),
			'2049' => array( 'jpeg-2049-bytes.jpg', 2049 ),
		);
	}

	public function test_detects_content_type_independently_of_name_and_declared_type(): void {
		$text = self::resolve(
			array(
				'mime'  => 'image/png',
				'state' => AttachmentStore::FILE_OK,
				'path'  => self::fixture( 'text-named-png.png' ),
			)
		);
		$this->assertSame( 'image/png', $text->mime );
		$this->assertSame( 'text/plain', $text->file_mime );
		$this->assertNull( $text->width );

		$webp = self::resolve(
			array(
				'mime'  => 'image/webp',
				'state' => AttachmentStore::FILE_OK,
				'path'  => self::fixture( 'webp-1x1.webp' ),
			)
		);
		$this->assertSame( 'image/webp', $webp->file_mime );
		$this->assertSame( 1, $webp->width );
	}

	public function test_deleted_attachment_is_missing(): void {
		$facts = ( new AttachmentFactsResolver( new FakeAttachmentStore( array() ) ) )->resolve( 7 );

		$this->assertSame( Availability::MISSING, $facts->availability );
		$this->assertNull( $facts->mime );
		$this->assertNull( $facts->alt );
	}

	/**
	 * A file that is not on disk, or that the store will not open, is offloaded:
	 * metadata is used and the size is unknown.
	 *
	 * @dataProvider provide_offloaded_states
	 */
	public function test_offloaded_file_uses_metadata_and_leaves_size_unknown( string $state ): void {
		$facts = self::resolve(
			array(
				'mime'     => 'image/jpeg',
				'metadata' => array(
					'width'    => 1600,
					'height'   => '900',
					'filesize' => 12345,
				),
				'alt'      => '',
				'state'    => $state,
			)
		);

		$this->assertSame( Availability::OFFLOADED, $facts->availability );
		$this->assertSame( 1600, $facts->width );
		$this->assertSame( 900, $facts->height );
		$this->assertNull( $facts->bytes, 'Metadata filesize is not trusted as the original file size.' );
		$this->assertNull( $facts->file_mime );
		$this->assertSame( '', $facts->alt );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_offloaded_states(): array {
		return array(
			'absent'          => array( AttachmentStore::FILE_ABSENT ),
			'outside uploads' => array( AttachmentStore::FILE_OUTSIDE_UPLOADS ),
		);
	}

	/**
	 * @dataProvider provide_unknown_states
	 */
	public function test_unreadable_or_unrecorded_file_is_unknown( string $state ): void {
		$facts = self::resolve(
			array(
				'mime'  => 'image/jpeg',
				'state' => $state,
			)
		);

		$this->assertSame( Availability::UNKNOWN, $facts->availability );
		$this->assertNull( $facts->bytes );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_unknown_states(): array {
		return array(
			'no record'  => array( AttachmentStore::FILE_NO_RECORD ),
			'unreadable' => array( AttachmentStore::FILE_UNREADABLE ),
			'unexpected' => array( 'something_else' ),
		);
	}

	public function test_file_that_disappears_after_the_store_check_is_unknown(): void {
		$facts = self::resolve(
			array(
				'mime'  => 'image/jpeg',
				'state' => AttachmentStore::FILE_OK,
				'path'  => self::fixture( 'does-not-exist.jpg' ),
			)
		);

		$this->assertSame( Availability::UNKNOWN, $facts->availability );
		$this->assertNull( $facts->bytes );
	}

	public function test_scaled_image_metadata_dimensions_are_not_used_for_the_original(): void {
		$facts = self::resolve(
			array(
				'mime'     => 'image/jpeg',
				'metadata' => array(
					'width'          => 2560,
					'height'         => 1440,
					'original_image' => 'photo.jpg',
				),
				'state'    => AttachmentStore::FILE_ABSENT,
			)
		);

		$this->assertNull( $facts->width, 'Metadata describes the scaled copy, not the original.' );
		$this->assertNull( $facts->height );
	}

	/**
	 * @dataProvider provide_declared_mimes
	 */
	public function test_declared_mime_is_normalized( ?string $declared, string $expected ): void {
		$this->assertSame( $expected, self::resolve( array( 'mime' => $declared ) )->mime );
	}

	/**
	 * @return array<string, array{?string, string}>
	 */
	public static function provide_declared_mimes(): array {
		return array(
			'clean'     => array( 'image/jpeg', 'image/jpeg' ),
			'cased'     => array( ' Image/PNG ', 'image/png' ),
			'extension' => array( 'jpg', 'application/octet-stream' ),
			'empty'     => array( '', 'application/octet-stream' ),
			'null'      => array( null, 'application/octet-stream' ),
			'injection' => array( "image/png\n<script>", 'application/octet-stream' ),
		);
	}

	public function test_invalid_metadata_dimensions_are_ignored(): void {
		$facts = self::resolve(
			array(
				'mime'     => 'image/jpeg',
				'metadata' => array(
					'width'  => -5,
					'height' => '12px',
				),
				'state'    => AttachmentStore::FILE_ABSENT,
			)
		);

		$this->assertNull( $facts->width );
		$this->assertNull( $facts->height );
	}

	public function test_results_are_cached_per_id_and_ids_are_validated(): void {
		$store    = new FakeAttachmentStore( array( 7 => array( 'mime' => 'image/png' ) ) );
		$resolver = new AttachmentFactsResolver( $store );

		$this->assertSame( $resolver->resolve( 7 ), $resolver->resolve( 7 ) );
		$resolver->resolve( 8 );
		$this->assertSame( 2, $store->calls );

		$this->expectException( \InvalidArgumentException::class );
		$resolver->resolve( 0 );
	}

	public function test_inspect_reads_only_existing_regular_files(): void {
		$this->assertNull( AttachmentFactsResolver::inspect( self::fixture( 'missing.png' ) ) );
		$this->assertNull( AttachmentFactsResolver::inspect( dirname( self::fixture( 'x' ) ) ), 'Directories are not files.' );
		$this->assertSame( 'image/gif', AttachmentFactsResolver::inspect( self::fixture( 'gif-1x1.gif' ) )['mime'] ?? null );
	}
}
