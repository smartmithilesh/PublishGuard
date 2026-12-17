<?php
/**
 * The save path or caller that produced a validation context.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * The save path or caller that produced a validation context.
 */
enum Source: string {
	case REST    = 'rest';
	case CLASSIC = 'classic';
	case CORE    = 'core';
	case CRON    = 'cron';
	case PREVIEW = 'preview';
}
