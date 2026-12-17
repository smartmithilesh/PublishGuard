<?php
/**
 * In-memory attachment store for resolver tests.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Support;

use PublishGuard\Media\AttachmentStore;

/**
 * Attachments described as arrays; counts calls so caching can be asserted.
 */
final class FakeAttachmentStore implements AttachmentStore {

	public int $calls = 0;

	/**
	 * @param array<int, array{mime?: ?string, metadata?: ?array<string, mixed>, alt?: ?string, state?: string, path?: ?string}> $attachments Attachments by ID.
	 */
	public function __construct( private array $attachments ) {
	}

	public function is_attachment( int $attachment_id ): bool {
		++$this->calls;
		return isset( $this->attachments[ $attachment_id ] );
	}

	public function declared_mime( int $attachment_id ): ?string {
		return $this->attachments[ $attachment_id ]['mime'] ?? null;
	}

	public function metadata( int $attachment_id ): ?array {
		return $this->attachments[ $attachment_id ]['metadata'] ?? null;
	}

	public function alt( int $attachment_id ): ?string {
		return $this->attachments[ $attachment_id ]['alt'] ?? null;
	}

	public function original_file( int $attachment_id ): array {
		$state = $this->attachments[ $attachment_id ]['state'] ?? self::FILE_NO_RECORD;

		return array(
			'state' => $state,
			'path'  => self::FILE_OK === $state ? ( $this->attachments[ $attachment_id ]['path'] ?? null ) : null,
		);
	}
}
