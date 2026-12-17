<?php
/**
 * Result of evaluating one rule. Values are stable and stored in audit data.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Result of evaluating one rule. Values are stable and stored in audit data.
 */
enum Outcome: string {
	case PASS           = 'pass';
	case FAIL           = 'fail';
	case NOT_APPLICABLE = 'not_applicable';
	case NOT_EVALUATED  = 'not_evaluated';
}
