<?php
/**
 * How a NOT_EVALUATED result of a blocking rule is treated.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * How a NOT_EVALUATED result is treated.
 *
 * - WARN (default): always a warning, never blocks.
 * - BLOCK: deliberate fail-closed choice. A NOT_EVALUATED result of a rule
 *   whose action is BLOCK blocks; for WARN rules it stays a warning.
 */
enum UnknownPolicy: string {
	case WARN  = 'warn';
	case BLOCK = 'block';
}
