<?php
/**
 * Types a rule parameter can declare.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Types a rule parameter can declare.
 */
enum ParameterType: string {
	case INTEGER = 'integer';
	case BOOLEAN = 'boolean';
	case STRING  = 'string';
	case CHOICE  = 'choice';
}
