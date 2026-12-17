<?php
/**
 * What an enabled rule does when it fails. Matches the stored settings values.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * What an enabled rule does when it fails. Matches the stored settings values.
 */
enum Action: string {
	case DISABLED = 'disabled';
	case WARN     = 'warn';
	case BLOCK    = 'block';
}
