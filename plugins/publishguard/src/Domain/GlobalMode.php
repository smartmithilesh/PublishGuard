<?php
/**
 * Site-wide override applied at runtime without changing rule configuration.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide override applied at runtime without changing rule configuration.
 */
enum GlobalMode: string {
	case NORMAL        = 'normal';
	case WARNINGS_ONLY = 'warnings_only';
	case OFF           = 'off';
}
