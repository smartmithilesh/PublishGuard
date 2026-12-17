<?php
/**
 * Message codes produced by the engine itself.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Stable machine-readable codes. They are part of the public contract
 * (REST responses, audit logs, integrations): never rename one, add new ones.
 *
 * Rule codes follow "{rule_id}.{code}" (featured_image.missing); engine codes
 * use the reserved "engine." prefix, and the result's rule_id still names the
 * rule concerned.
 */
final class MessageCode {

	/** A rule is enabled in settings but no rule with that ID is registered. */
	public const RULE_NOT_REGISTERED = 'engine.rule_not_registered';

	/** A rule's stored parameters do not match its parameter specification. */
	public const INVALID_PARAMETERS = 'engine.invalid_parameters';

	/** A rule threw while being evaluated. */
	public const RULE_EXCEPTION = 'engine.rule_exception';

	/** A rule returned something other than a RuleResult for its own ID. */
	public const INVALID_RESULT = 'engine.invalid_result';

	/** Decision skip reason: global mode is off. */
	public const SKIP_GLOBAL_OFF = 'global_mode_off';

	/** Decision skip reason: the post type is not selected in settings. */
	public const SKIP_POST_TYPE = 'post_type_not_enabled';

	/** Decision skip reason: the status transition is not checked. */
	public const SKIP_TRANSITION = 'transition_not_checked';

	/** Registry rejection: a rule with the same ID is already registered. */
	public const REJECT_DUPLICATE = 'duplicate_id';

	/** Registry rejection: the rule ID is not a valid key. */
	public const REJECT_INVALID_ID = 'invalid_id';

	/** Registry rejection: registration happened after the registry was locked. */
	public const REJECT_LOCKED = 'registry_locked';
}
