<?php
/**
 * Real-WordPress checks for the image rules and the attachment-facts resolver.
 *
 * Nothing is written to the database. Attachments are placed in WordPress's
 * in-process object cache only, under IDs far above any existing post, and read
 * back through the real core APIs (get_post, get_post_meta, get_attached_file,
 * wp_get_attachment_metadata, wp_get_upload_dir). Files live in a temporary
 * uploads directory supplied through the upload_dir filter. HTTP is blocked.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

use PublishGuard\Domain\Availability;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\Source;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Engine;
use PublishGuard\Media\AttachmentFactsResolver;
use PublishGuard\Media\AttachmentStore;
use PublishGuard\Media\WordPressAttachmentStore;

/**
 * Media scenarios, reported through the smoke runner's ok() and diag().
 */
final class PublishGuardMediaChecks {

	private const SETTINGS_OPTION = 'publishguard_settings';

	private string $uploads = '';

	private int $base_id = 0;

	/**
	 * IDs seeded into the object cache.
	 *
	 * @var list<int>
	 */
	private array $seeded = array();

	/**
	 * Settings returned by the pre_option_ filter.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = array();

	/**
	 * Constructor.
	 *
	 * @param \Closure $ok       Records a check: ( bool $passed, string $description, string $detail = '' ).
	 * @param \Closure $diag     Prints a diagnostic line.
	 * @param string   $fixtures Directory holding the fixture images.
	 */
	public function __construct( private \Closure $ok, private \Closure $diag, private string $fixtures ) {
	}

	/**
	 * Run every media scenario with all guards in place, then clean up.
	 */
	public function run(): void {
		global $wpdb;

		if ( wp_using_ext_object_cache() ) {
			( $this->ok )( false, 'media: in-process object cache', 'A persistent object cache is active; seeding it would leak test objects. Media checks were not run.' );
			return;
		}

		$this->base_id = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ) + 1000000;
		$this->uploads = sys_get_temp_dir() . '/publishguard-media-smoke-' . bin2hex( random_bytes( 6 ) );

		$writes  = array();
		$capture = static function ( string $query ) use ( &$writes ): string {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|START|BEGIN|COMMIT)\b/i', $query ) ) {
				$writes[] = $query;
			}
			return $query;
		};

		$http       = array();
		$block_http = static function ( $preempt, $args, $url ) use ( &$http ) {
			$http[] = $url;
			return new WP_Error( 'publishguard_smoke_offline', 'HTTP is blocked during media checks.' );
		};

		$uploads    = $this->uploads;
		$upload_dir = static function ( array $dirs ) use ( $uploads ): array {
			$dirs['basedir'] = $uploads;
			$dirs['baseurl'] = 'http://localhost/publishguard-media-smoke';
			$dirs['path']    = $uploads;
			$dirs['url']     = $dirs['baseurl'];
			$dirs['subdir']  = '';
			$dirs['error']   = false;
			return $dirs;
		};

		$settings = fn (): array => $this->settings;

		add_filter( 'query', $capture );
		add_filter( 'pre_http_request', $block_http, PHP_INT_MAX, 3 );
		add_filter( 'upload_dir', $upload_dir, PHP_INT_MAX );
		add_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );

		try {
			$this->prepare_uploads();
			Engine::reset();
			$this->scenarios();
		} catch ( Throwable $throwable ) {
			( $this->ok )( false, 'media: checks completed without exceptions', get_class( $throwable ) . ': ' . $throwable->getMessage() );
		} finally {
			foreach ( $this->seeded as $id ) {
				wp_cache_delete( $id, 'posts' );
				wp_cache_delete( $id, 'post_meta' );
			}
			remove_filter( 'query', $capture );
			remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
			remove_filter( 'upload_dir', $upload_dir, PHP_INT_MAX );
			remove_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );
			Engine::reset();
			$this->remove_uploads();
		}

		$leftover = array_filter( $this->seeded, static fn ( int $id ): bool => null !== get_post( $id ) );
		( $this->ok )( array() === $leftover, 'media: seeded attachments are gone after cleanup', implode( ', ', $leftover ) );
		( $this->ok )( ! file_exists( $this->uploads ), 'media: temporary uploads directory removed', $this->uploads );
		( $this->ok )( array() === $http, 'media: no HTTP requests attempted', implode( "\n", $http ) );
		( $this->ok )( array() === $writes, 'media: no database writes', implode( "\n", $writes ) );
		( $this->ok )( '' !== $this->uploads && ! str_starts_with( $this->uploads, ABSPATH ), 'media: real uploads directory untouched (temporary directory is outside WordPress)' );
	}

	/**
	 * The scenarios. Each resolves facts through the real WordPress store.
	 */
	private function scenarios(): void {
		$ok = $this->ok;

		$all_block = array(
			'featured_image'   => 'block',
			'image_dimensions' => 'block',
			'image_file_size'  => 'block',
			'image_format'     => 'block',
			'image_alt'        => 'block',
		);

		// Valid PNG, every rule enabled.
		$png      = $this->attachment( 1, 'image/png', 'png-1200x630.png', 'Smoke test chart' );
		$facts    = $this->resolve( $png );
		$decision = $this->validate( $png, $all_block );
		$ok(
			Availability::LOCAL === $facts->availability && 1200 === $facts->width && 630 === $facts->height
				&& filesize( $this->fixture( 'png-1200x630.png' ) ) === $facts->bytes && 'image/png' === $facts->file_mime,
			'media: valid PNG resolves to local file facts (1200x630, exact bytes, detected image/png)',
			$this->describe( $facts )
		);
		$ok( $decision->allow && array() === $decision->blockers && array() === $decision->warnings && 5 === count( $decision->results ), 'media: valid image passes all five core rules', $this->codes( $decision ) );

		// Dimension boundaries, by moving the minimum around the real 1200x630 image.
		foreach ( array( 1199 => true, 1200 => true, 1201 => false ) as $min_width => $passes ) {
			$decision = $this->validate( $png, array( 'image_dimensions' => array( 'action' => 'block', 'parameters' => array( 'min_width' => $min_width ) ) ) );
			$ok( $passes === $decision->allow, "media: 1200 px wide image against min_width {$min_width} " . ( $passes ? 'passes' : 'is blocked' ), $this->codes( $decision ) );
		}
		$decision = $this->validate( $png, array( 'image_dimensions' => array( 'action' => 'block', 'parameters' => array( 'min_height' => 631 ) ) ) );
		$ok( $this->has( $decision->blockers, 'image_dimensions.too_small' ), 'media: 630 px high image against min_height 631 is blocked', $this->codes( $decision ) );

		// Byte boundaries with real files and max_kib = 2 (2048 bytes).
		foreach ( array( 2047 => true, 2048 => true, 2049 => false ) as $bytes => $passes ) {
			$id       = $this->attachment( 10 + $bytes - 2047, 'image/jpeg', "jpeg-{$bytes}-bytes.jpg", 'Pixel' );
			$decision = $this->validate( $id, array( 'image_file_size' => array( 'action' => 'block', 'parameters' => array( 'max_kib' => 2 ) ) ) );
			$ok(
				$passes === $decision->allow && $bytes === $this->resolve( $id )->bytes,
				"media: {$bytes}-byte file against 2 KiB " . ( $passes ? 'passes' : 'is blocked' ),
				$this->codes( $decision )
			);
		}

		// Alt text made only of whitespace and non-breaking spaces.
		$blank    = $this->attachment( 20, 'image/png', 'png-1200x630.png', " \t\u{00A0}\u{00A0} " );
		$decision = $this->validate( $blank, array( 'image_alt' => 'block' ) );
		$ok( $this->has( $decision->blockers, 'image_alt.missing' ), 'media: whitespace and NBSP alt text is blocked', $this->codes( $decision ) );

		// Unsupported type: GIF is off by default, allowed when enabled.
		$gif      = $this->attachment( 21, 'image/gif', 'gif-1x1.gif', 'Animation' );
		$decision = $this->validate( $gif, array( 'image_format' => 'block' ) );
		$ok( $this->has( $decision->blockers, 'image_format.not_allowed' ), 'media: GIF is blocked by the default allowlist', $this->codes( $decision ) );
		$decision = $this->validate( $gif, array( 'image_format' => array( 'action' => 'block', 'parameters' => array( 'allow_gif' => true ) ) ) );
		$ok( $decision->allow, 'media: GIF passes when allow_gif is enabled', $this->codes( $decision ) );

		$webp     = $this->attachment( 22, 'image/webp', 'webp-1x1.webp', 'Pixel' );
		$decision = $this->validate( $webp, array( 'image_format' => 'block' ) );
		$ok( $decision->allow && 'image/webp' === $this->resolve( $webp )->file_mime, 'media: WebP is detected from content and allowed', $this->codes( $decision ) );

		// A text file named .png and recorded as image/png.
		$fake     = $this->attachment( 23, 'image/png', 'text-named-png.png', 'Fake' );
		$decision = $this->validate( $fake, array( 'image_format' => 'block' ) );
		$ok( $this->has( $decision->blockers, 'image_format.content_mismatch' ), 'media: text file labelled image/png is blocked as a content mismatch', $this->codes( $decision ) );

		// Deleted attachment: the ID no longer exists. Non-attachment post: same.
		$gone     = $this->base_id + 999;
		$decision = $this->validate( $gone, $all_block );
		$ok(
			Availability::MISSING === $this->resolve( $gone )->availability && $this->has( $decision->blockers, 'featured_image.deleted' ) && 1 === count( $decision->blockers ) && array() === $decision->warnings,
			'media: deleted attachment is blocked once by featured_image; property rules stand aside',
			$this->codes( $decision )
		);
		$post = $this->seed( 30, 'post', '', array() );
		$ok( Availability::MISSING === $this->resolve( $post )->availability, 'media: a featured image ID pointing at a non-attachment post counts as deleted' );

		// Explicit clear in this save.
		$decision = $this->validate( 0, $all_block );
		$ok( $this->has( $decision->blockers, 'featured_image.missing' ) && 1 === count( $decision->blockers ), 'media: explicitly cleared featured image is blocked by featured_image only', $this->codes( $decision ) );

		// Offloaded: recorded file is not on this server; metadata still describes it.
		$cloud = $this->seed(
			40,
			'attachment',
			'image/jpeg',
			array(
				'_wp_attached_file'          => '2026/12/offloaded.jpg',
				'_wp_attachment_image_alt'   => 'Harbour at dawn',
				'_wp_attachment_metadata'    => array(
					'width'    => 1600,
					'height'   => 900,
					'file'     => '2026/12/offloaded.jpg',
					'filesize' => 999999999,
				),
			)
		);
		$facts = $this->resolve( $cloud );
		$ok( Availability::OFFLOADED === $facts->availability && null === $facts->bytes && 1600 === $facts->width, 'media: offloaded file is reported as offloaded with unknown size and metadata dimensions', $this->describe( $facts ) );
		$decision = $this->validate( $cloud, $all_block );
		$ok( $decision->allow && $this->has( $decision->warnings, 'image_file_size.unknown' ) && 1 === count( $decision->warnings ), 'media: unknown offloaded size is a warning under unknown_policy=warn', $this->codes( $decision ) );
		$decision = $this->validate( $cloud, $all_block, 'block' );
		$ok( ! $decision->allow && $this->has( $decision->blockers, 'image_file_size.unknown' ), 'media: unknown offloaded size blocks under unknown_policy=block', $this->codes( $decision ) );

		// Records that point outside the uploads directory are never opened.
		$escapes = array(
			'traversal'       => str_repeat( '../', substr_count( trim( $this->uploads, '/' ), '/' ) + 1 ) . ltrim( ABSPATH, '/' ) . 'wp-config.php',
			'absolute path'   => ABSPATH . 'wp-config.php',
			'stream wrapper'  => 'http://127.0.0.1/publishguard-smoke.jpg',
			'symlink outside' => 'link-outside.png',
		);
		$n       = 50;
		foreach ( $escapes as $label => $record ) {
			$id    = $this->seed(
				$n++,
				'attachment',
				'image/png',
				array(
					'_wp_attached_file'        => $record,
					'_wp_attachment_image_alt' => 'x',
				)
			);
			$state = ( new WordPressAttachmentStore() )->original_file( $id );
			$facts = $this->resolve( $id );
			$ok(
				AttachmentStore::FILE_OUTSIDE_UPLOADS === $state['state'] && null === $state['path'] && null === $facts->bytes && null === $facts->file_mime,
				"media: {$label} record is not read (state {$state['state']})",
				$this->describe( $facts )
			);
		}

		// Scaled upload: the attached file is the -scaled copy; rules read the original.
		$scaled = $this->seed(
			60,
			'attachment',
			'image/png',
			array(
				'_wp_attached_file'        => 'png-1200x630-scaled.png',
				'_wp_attachment_image_alt' => 'Chart',
				'_wp_attachment_metadata'  => array(
					'width'          => 640,
					'height'         => 336,
					'file'           => 'png-1200x630-scaled.png',
					'original_image' => 'png-1200x630.png',
				),
			)
		);
		$facts  = $this->resolve( $scaled );
		$ok( Availability::LOCAL === $facts->availability && 1200 === $facts->width, 'media: scaled upload is checked against its original file', $this->describe( $facts ) );

		// Unreadable file inside uploads.
		$locked = $this->attachment( 61, 'image/png', 'locked.png', 'Locked' );
		chmod( $this->uploads . '/locked.png', 0000 );
		clearstatcache();
		if ( is_readable( $this->uploads . '/locked.png' ) ) {
			( $this->diag )( 'skipped unreadable-file scenario: this user can read mode 0000 files (running as root?)' );
		} else {
			$facts = $this->resolve( $locked );
			$ok( Availability::UNKNOWN === $facts->availability && null === $facts->bytes, 'media: unreadable file is unknown, not offloaded', $this->describe( $facts ) );
		}
		chmod( $this->uploads . '/locked.png', 0600 );

		// All rules disabled.
		$decision = $this->validate( $gone, array() );
		$ok( $decision->allow && array() === $decision->results, 'media: with every image rule disabled nothing is evaluated', $this->codes( $decision ) );
	}

	/**
	 * Copy the fixtures into the temporary uploads directory.
	 */
	private function prepare_uploads(): void {
		if ( ! mkdir( $this->uploads, 0700 ) ) {
			throw new RuntimeException( 'Cannot create temporary uploads directory.' );
		}

		foreach ( glob( $this->fixtures . '/*.{png,jpg,gif,webp}', GLOB_BRACE ) as $file ) {
			copy( $file, $this->uploads . '/' . basename( $file ) );
		}

		copy( $this->fixture( 'png-1200x630.png' ), $this->uploads . '/locked.png' );
		symlink( $this->fixture( 'png-1200x630.png' ), $this->uploads . '/link-outside.png' );
	}

	/**
	 * Remove the temporary uploads directory (files only; no recursion needed).
	 */
	private function remove_uploads(): void {
		if ( '' === $this->uploads || ! is_dir( $this->uploads ) ) {
			return;
		}

		foreach ( scandir( $this->uploads ) as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				unlink( $this->uploads . '/' . $entry );
			}
		}
		rmdir( $this->uploads );
	}

	/**
	 * Seed an attachment whose file is a fixture copied into uploads.
	 *
	 * @param int    $offset ID offset.
	 * @param string $mime   Declared MIME type.
	 * @param string $file   File name under uploads.
	 * @param string $alt    Alt text.
	 */
	private function attachment( int $offset, string $mime, string $file, string $alt ): int {
		$size = @getimagesize( $this->uploads . '/' . $file ); // phpcs:ignore -- metadata as core would record it; false for non-images.

		return $this->seed(
			$offset,
			'attachment',
			$mime,
			array(
				'_wp_attached_file'        => $file,
				'_wp_attachment_image_alt' => $alt,
				'_wp_attachment_metadata'  => is_array( $size ) ? array(
					'width'  => $size[0],
					'height' => $size[1],
					'file'   => $file,
				) : array(),
			)
		);
	}

	/**
	 * Put a post and its meta into the in-process object cache.
	 *
	 * @param int                  $offset    ID offset.
	 * @param string               $post_type Post type.
	 * @param string               $mime      post_mime_type.
	 * @param array<string, mixed> $meta      Meta values.
	 */
	private function seed( int $offset, string $post_type, string $mime, array $meta ): int {
		$id = $this->base_id + $offset;

		$post = (object) array(
			'ID'             => $id,
			'post_type'      => $post_type,
			'post_status'    => 'attachment' === $post_type ? 'inherit' : 'draft',
			'post_mime_type' => $mime,
			'post_title'     => 'PublishGuard media smoke ' . $offset,
			'post_parent'    => 0,
			'filter'         => 'raw',
		);

		wp_cache_set( $id, $post, 'posts' );
		wp_cache_set( $id, array_map( static fn ( $value ): array => array( maybe_serialize( $value ) ), $meta ), 'post_meta' );
		$this->seeded[] = $id;

		return $id;
	}

	/**
	 * Resolve facts with a fresh resolver (no cross-scenario cache).
	 *
	 * @param int $id Attachment ID.
	 */
	private function resolve( int $id ): \PublishGuard\Domain\AttachmentFacts {
		return ( new AttachmentFactsResolver( new WordPressAttachmentStore() ) )->resolve( $id );
	}

	/**
	 * Validate a post whose featured image is the given ID.
	 *
	 * @param int                                    $id             Featured image ID (0 = cleared).
	 * @param array<string, string|array<string, mixed>> $rules          Rule settings.
	 * @param string                                 $unknown_policy warn|block.
	 */
	private function validate( int $id, array $rules, string $unknown_policy = 'warn' ): ValidationDecision {
		$this->settings = array(
			'schema_version'        => 1,
			'enabled_post_types'    => array( 'post' ),
			'global_mode'           => 'normal',
			'unknown_policy'        => $unknown_policy,
			'uninstall_delete_data' => false,
			'rules'                 => array_map(
				static fn ( string|array $rule ): array => is_string( $rule )
					? array(
						'action'     => $rule,
						'parameters' => array(),
					)
					: $rule + array( 'parameters' => array() ),
				$rules
			),
		);

		$context = new ValidationContext(
			post_type: 'post',
			previous_status: 'draft',
			requested_status: 'publish',
			source: Source::PREVIEW,
			correlation_id: 'media-' . bin2hex( random_bytes( 6 ) ),
			featured_image_id: Field::proposed( $id ),
			supports: array( 'title', 'editor', 'thumbnail' ),
			attachments: $id > 0 ? array( $id => $this->resolve( $id ) ) : array(),
		);

		return Engine::validate( $context );
	}

	/**
	 * Whether a result list contains a message code.
	 *
	 * @param array<int, \PublishGuard\Domain\RuleResult> $results Results.
	 * @param string                                       $code    Message code.
	 */
	private function has( array $results, string $code ): bool {
		foreach ( $results as $result ) {
			if ( $code === $result->message_code ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Message codes of a decision, for failure output.
	 *
	 * @param ValidationDecision $decision Decision.
	 */
	private function codes( ValidationDecision $decision ): string {
		$line = static fn ( array $results ): string => implode( ', ', array_map( static fn ( $result ): string => $result->message_code, $results ) );

		return sprintf( 'allow=%s blockers=[%s] warnings=[%s] all=[%s]', $decision->allow ? 'yes' : 'no', $line( $decision->blockers ), $line( $decision->warnings ), $line( $decision->results ) );
	}

	/**
	 * Facts as text, for failure output.
	 *
	 * @param \PublishGuard\Domain\AttachmentFacts $facts Facts.
	 */
	private function describe( \PublishGuard\Domain\AttachmentFacts $facts ): string {
		return (string) wp_json_encode( get_object_vars( $facts ) );
	}

	/**
	 * Path of a fixture in the repository.
	 *
	 * @param string $name File name.
	 */
	private function fixture( string $name ): string {
		return $this->fixtures . '/' . $name;
	}
}
