<?php
/**
 * Where a context field's effective value came from.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Where a context field's effective value came from.
 *
 * - PROPOSED: supplied by the request being validated. Includes explicit
 *   clears ('' title, 0 featured image, [] terms), which must win over any
 *   saved value.
 * - STORED: absent from the request; the saved value is the effective one.
 * - UNKNOWN: could not be determined (for example metadata sent through a
 *   channel that is persisted later). Rules return NOT_EVALUATED, never PASS.
 */
enum Provenance: string {
	case PROPOSED = 'proposed';
	case STORED   = 'stored';
	case UNKNOWN  = 'unknown';
}
