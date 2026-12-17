<?php
/**
 * Whether an attachment's underlying facts can be read locally.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Whether an attachment's underlying facts can be read locally.
 *
 * - LOCAL: attachment exists and its file/metadata were read locally.
 * - MISSING: the attachment ID does not exist (deleted or never valid). Rules
 *   that need the attachment FAIL: missing required data is not "unknown".
 * - OFFLOADED / UNKNOWN: the attachment exists but some facts cannot be read
 *   without remote access. Rules needing those facts return NOT_EVALUATED.
 */
enum Availability: string {
	case LOCAL     = 'local';
	case OFFLOADED = 'offloaded';
	case MISSING   = 'missing';
	case UNKNOWN   = 'unknown';
}
