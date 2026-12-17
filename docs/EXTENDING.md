# Extending PublishGuard: rules, contexts and decisions

Status: engine contract version 1 (plugin 0.2.0, sprint 2). The engine is not yet called from publishing paths; enforcement arrives in sprint 5. Until then these hooks run only when something calls `PublishGuard\Engine::validate()`.

## Concepts
| Type | What it is |
|---|---|
| `Domain\ValidationContext` | Immutable proposed post state: post type, previous/requested status, source (`rest`, `classic`, `core`, `cron`, `preview`), correlation ID, post/actor IDs, title, content, excerpt, author, featured image, terms per taxonomy, supported features, attachment facts and integration extras. |
| `Domain\Field` | One context value plus its provenance: `proposed` (in the request, including explicit clears such as `''` or `0`), `stored` (not in the request; saved value is effective) or `unknown` (could not be resolved; value `null`). |
| `Domain\AttachmentFacts` | Original width/height/bytes, MIME, alt and availability (`local`, `offloaded`, `missing`, `unknown`). `null` facts are unknown. |
| `Domain\RuleInterface` | `id()`, `label()`, `parameters()`, `evaluate( ValidationContext, array $parameters ): RuleResult`. |
| `Domain\ParameterSpec` | Strictly typed parameter with default: `integer($default, $min, $max)` (inclusive), `boolean`, `string($default, $max_length)`, `choice($choices, $default)`. |
| `Domain\RuleResult` | `rule_id`, outcome (`pass`, `fail`, `not_applicable`, `not_evaluated`), stable dotted `message_code`, translated plain-text `message`, flat `details` (≤20 short scalars; use `expected`/`actual`). |
| `Domain\ValidationDecision` | `allow` (true exactly when there are no blockers), `applicable`, `skip_reason`, `results`, `blockers`, `warnings`, `policy_version` (12-hex fingerprint of the settings), `global_mode`. |

## How a decision is made
1. Global mode `off`: skipped (`global_mode_off`), no rule runs.
2. Post type not in `enabled_post_types` (default: `post` only): skipped (`post_type_not_enabled`).
3. Only a transition **to `publish` or `future` from any status other than `publish`** is checked. Drafts, pending, private, trash, autosaves, revisions and edits of already-published posts are skipped (`transition_not_checked`). Scheduled posts are checked when scheduled and again when due (`future` → `publish`).
4. Each rule whose configured action is not `disabled` runs, in rule ID order. Disabled rules never run.
5. Outcome × action:

| Outcome | `warn` rule | `block` rule, unknown policy `warn` (default) | `block` rule, unknown policy `block` |
|---|---|---|---|
| `pass`, `not_applicable` | – | – | – |
| `fail` | warning | **blocker** | **blocker** |
| `not_evaluated` | warning | warning | **blocker** |

6. Global mode `warnings_only` turns every blocker into a warning. Stored settings are never changed by the override.

Failure containment: an enabled rule ID with no registered rule (`engine.rule_not_registered`), stored parameters that fail the rule's spec (`engine.invalid_parameters`, the rule is not run), a thrown exception (`engine.rule_exception`, only the class name is kept) and a result for another rule ID or of the wrong type (`engine.invalid_result` / `engine.rule_exception`) all become `not_evaluated` and follow the table above. A faulty rule can therefore never fatal-error a save, and blocks only under the deliberate fail-closed policy.

Decisions are cached per request by the complete context and settings, so a different proposed state is never served a cached decision.

## Hooks
### `publishguard_register_rules` (action)
```php
add_action( 'publishguard_register_rules', function ( \PublishGuard\Domain\RuleRegistry $registry ) {
	$registry->register( new Acme_Min_Title_Length_Rule() );
} );
```
Fires once per request, the first time the engine is used; the registry is locked afterwards. `register()` returns `false` instead of throwing; `$registry->rejections()` lists `duplicate_id`, `invalid_id` or `registry_locked`. The first registration of an ID wins. Rule IDs match `^[a-z][a-z0-9_]{0,63}$`; third-party rules should prefix theirs (`acme_title_length`).

### `publishguard_validation_context` (filter)
```php
add_filter( 'publishguard_validation_context', function ( \PublishGuard\Domain\ValidationContext $context ) {
	$value = get_post_meta( (int) $context->post_id, '_acme_seo_title', true );
	return $context->with_extra( 'acme.seo_title', is_string( $value ) ? \PublishGuard\Domain\Field::stored( $value ) : \PublishGuard\Domain\Field::unknown() );
} );
```
May only add facts with `with_extra()` (keys are dotted, namespaced: `vendor.key`; values are scalars or lists of scalars). Returning anything else, or a context whose core fields differ, is ignored and reported with `_doing_it_wrong()`. Mark stored values `stored` and request values `proposed`; never pass off a saved value as the proposed one when the request may change it.

### `publishguard_decision_recorded` (action)
```php
add_action( 'publishguard_decision_recorded', function ( array $summary ) {
	// contract_version, policy_version, correlation_id, source, post_id, post_type,
	// previous_status, requested_status, actor_id, global_mode, applicable,
	// skip_reason, allow, blockers[], warnings[] ({rule_id, outcome, message_code}).
} );
```
Fires once per new decision (a cached repeat in the same request does not fire again). The summary is redacted: no titles, content, messages or details.

## Writing a rule
```php
use PublishGuard\Domain\{ParameterSpec, RuleInterface, RuleResult, ValidationContext};

final class Acme_Min_Title_Length_Rule implements RuleInterface {
	public function id(): string { return 'acme_title_length'; }
	public function label(): string { return __( 'Minimum title length', 'acme' ); }
	public function parameters(): array {
		return array( 'minimum' => ParameterSpec::integer( 20, 1, 200 ) );
	}
	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		if ( ! $context->supports( 'title' ) ) {
			return RuleResult::not_applicable( $this->id(), 'acme_title_length.no_title_support' );
		}
		if ( ! $context->title->is_known() ) {
			return RuleResult::not_evaluated( $this->id(), 'acme_title_length.unknown', __( 'The title could not be checked.', 'acme' ) );
		}
		$length = mb_strlen( trim( $context->title->value ) );
		return $length >= $parameters['minimum']
			? RuleResult::pass( $this->id(), 'acme_title_length.ok' )
			: RuleResult::fail(
				$this->id(),
				'acme_title_length.too_short',
				sprintf( __( 'Use a title of at least %d characters.', 'acme' ), $parameters['minimum'] ),
				array( 'expected' => $parameters['minimum'], 'actual' => $length )
			);
	}
}
```
Rules must be pure: no writes, no status changes, no output, no remote requests, no reliance on globals such as `$_POST` or `get_post()` for proposed data (use the context). Missing required data is `fail`; unknown data is `not_evaluated`; inapplicable is `not_applicable`.

## Settings (schema version 1)
Option `publishguard_settings` (not autoloaded):
```php
array(
	'schema_version'        => 1,
	'enabled_post_types'    => array( 'post' ),
	'global_mode'           => 'normal',        // normal | warnings_only | off
	'unknown_policy'        => 'warn',          // warn | block
	'uninstall_delete_data' => false,
	'rules'                 => array(
		'acme_title_length' => array( 'action' => 'block', 'parameters' => array( 'minimum' => 30 ) ),
	),
)
```
Rules absent from `rules` are disabled. Unknown parameter keys are ignored (forward compatibility); invalid values make the rule `not_evaluated` without running it.

## Stability
Enum values, `MessageCode` constants, hook names and summary keys are public contracts pinned by `tests/Unit/Domain/ContractsTest.php`. Add new values; never rename or reuse old ones. A breaking change increments `ValidationContext::CONTRACT_VERSION` / `ValidationDecision::CONTRACT_VERSION`.
