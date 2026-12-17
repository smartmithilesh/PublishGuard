<?php
/**
 * Read access to attachment records, separated for testing.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Raw attachment data. Implementations never fetch URLs and only ever return
 * paths of existing, readable files inside the uploads directory.
 */
interface AttachmentStore {

	public const FILE_OK              = 'ok';
	public const FILE_NO_RECORD       = 'no_record';
	public const FILE_ABSENT          = 'absent';
	public const FILE_OUTSIDE_UPLOADS = 'outside_uploads';
	public const FILE_UNREADABLE      = 'unreadable';

	/**
	 * Whether the ID is an existing attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function is_attachment( int $attachment_id ): bool;

	/**
	 * Stored MIME type (post_mime_type), unvalidated; null if empty.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|null
	 */
	public function declared_mime( int $attachment_id ): ?string;

	/**
	 * Unfiltered attachment metadata, or null.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<mixed>|null
	 */
	public function metadata( int $attachment_id ): ?array;

	/**
	 * Stored alt text ('' when none), or null if it cannot be read.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|null
	 */
	public function alt( int $attachment_id ): ?string;

	/**
	 * Locate the original (pre-scaling) upload on this server.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{state: string, path: string|null} state is a FILE_* constant; path only for FILE_OK.
	 */
	public function original_file( int $attachment_id ): array;
}
