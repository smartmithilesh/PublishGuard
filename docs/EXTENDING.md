# Extending PublishGuard: rules, contexts and decisions

Status: engine contract version 1 (plugin 0.6.0, sprint 6). The engine runs on every save path described in docs/ENFORCEMENT.md (REST, classic/core, scheduled), so these hooks run during real saves.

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

### `publishguard_enforce` (filter, added in 0.5.0)
```php
add_filter( 'publishguard_enforce', function ( bool $enforce, \PublishGuard\Domain\ValidationContext $context ) {
	// Skip only programmatic saves made while this importer runs.
	if ( 'core' === $context->source->value && did_action( 'acme_import_started' ) && ! did_action( 'acme_import_finished' ) ) {
		return false;
	}
	return $enforce;
}, 10, 2 );
```
Return exactly `true` to enforce this save. Anything else skips validation for this save only, so no decision is recorded and no notice is stored. It is meant for trusted importers that validate in their own way. Keep the condition narrow: returning `false` broadly turns PublishGuard off.

## Editor preview (0.7.0)
`POST publishguard/v1/preview` builds a context with `Source::PREVIEW` from the editor's unsaved fields and the saved post (see docs/ENFORCEMENT.md for parameters). Rules need no changes: they receive the same `ValidationContext` as on a REST save. Preview decisions fire `publishguard_decision_recorded` with `source` = `preview`; filter on it if you only care about real saves. Checklist labels come from each rule's `label()`.

`ValidationContext::$default_category_implicit` (0.7.0, default `true`) is `false` when the request set categories explicitly, so the default category is not added on top of an explicit choice or clear.

## Cooperative programmatic callers (0.5.0)
```php
$decision = \PublishGuard\Publishing\Api::check( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
if ( ! $decision->allow ) {
	// $decision->blockers: list of RuleResult (rule_id, message_code, message).
}
```
`Api::check()` validates exactly what `wp_insert_post( $postarr )` would save, with `post_status` defaulting to `publish`, and writes nothing. It throws `InvalidArgumentException` for an unknown post ID. Use it before calling `wp_publish_post()` directly, which PublishGuard cannot intercept outside the cron event.

REST clients get HTTP 422 with code `publishguard_blocked`, plus a `data.publishguard` object (`allow`, `policy_version`, `blockers[]`, `warnings[]`, each `{rule, outcome, code, message, details}`). Successful responses carry the same object as `publishguard`. Details are in docs/ENFORCEMENT.md.

## Core rules (Free)
Registered before `publishguard_register_rules` fires, so extensions cannot take these IDs. All are disabled until added to `rules` in settings. Every rule checks the post's featured image and is `not_applicable` when the post type has no `thumbnail` support.

| ID | Parameters (default, bounds) | Codes |
|---|---|---|
| `featured_image` | none | `.present`, `.missing` (ID 0, including an explicit clear), `.deleted` (ID no longer an attachment), `.not_image`, `.type_unknown`, `.featured_image_unknown`, `.facts_unavailable`, `.no_thumbnail_support` |
| `image_dimensions` | `min_width` (1200, 1–20000), `min_height` (630, 1–20000) | `.ok`, `.too_small`, `.unknown` |
| `image_file_size` | `max_kib` (1024, 1–1048576); KiB = 1024 bytes | `.ok`, `.too_large`, `.unknown` |
| `image_format` | `allow_jpeg`, `allow_png`, `allow_webp`, `allow_avif` (true), `allow_gif` (false) | `.ok`, `.not_allowed`, `.content_mismatch`, `.file_unverified`, `.type_unknown` |
| `image_alt` | none | `.ok`, `.missing`, `.unknown` |

Thresholds are inclusive. Only `featured_image` reports a missing or deleted image; the four property rules return `not_applicable` (`.no_featured_image`, `.featured_image_deleted`) so one problem gives one message. They share `.no_thumbnail_support`, `.featured_image_unknown` and `.facts_unavailable` with `featured_image`, prefixed with their own ID.

### Attachment facts
Adapters fill `ValidationContext::$attachments` with `PublishGuard\Media\AttachmentFactsResolver` over `WordPressAttachmentStore`. Availability:

| Availability | Meaning | Size | Format check |
|---|---|---|---|
| `local` | original file is a readable regular file inside the uploads directory | from the file | declared type must equal the type detected from content (`file_mime`) |
| `offloaded` | the recorded file is not on this server (absent, a stream wrapper such as `s3://`, or resolves outside uploads) | unknown → `not_evaluated` | declared type trusted |
| `unknown` | no file record, or the file exists but cannot be read | unknown | `not_evaluated` |
| `missing` | the ID is not an attachment (deleted, or another post type) | — | — |

The resolver never accepts a path or URL as input, never opens a URL, and never writes or rewrites a file. When WordPress scaled a large upload, the original (from `original_image`) is checked, and metadata dimensions are ignored if that original is not local. `AttachmentFacts::$file_mime` (added in 0.3.0, optional) is the content-detected type; `mime` is the type recorded at upload, normalized, or `application/octet-stream` if invalid.

### Content rules (sprint 4)
| ID | Parameters (default, bounds) | Applies when | Codes |
|---|---|---|---|
| `title_required` | none | post type supports `title` | `.ok`, `.missing`, `.unknown`, `.unreadable`, `.no_title_support` |
| `content_required` | none | supports `editor` | `.ok`, `.missing`, `.unknown`, `.unreadable`, `.no_editor_support` |
| `content_min_words` | `min_words` (300, 1–100000) | supports `editor` | `.ok`, `.too_short`, `.unknown`, `.unreadable`, `.no_editor_support` |
| `categories_required` | `min_count` (1, 1–100), `count_default_category` (false) | `category` is in `terms` | `.ok`, `.too_few`, `.unknown`, `.taxonomy_not_applicable` |
| `tags_required` | `min_count` (1, 1–100) | `post_tag` is in `terms` | `.ok`, `.too_few`, `.unknown`, `.taxonomy_not_applicable` |
| `excerpt_required` | none | supports `excerpt` | `.ok`, `.missing`, `.unknown`, `.unreadable`, `.no_excerpt_support` |
| `author_required` | none | supports `author` | `.ok`, `.missing` (ID 0), `.invalid` (deleted or not on this site), `.author_unknown`, `.unknown`, `.no_author_support` |

Text is analysed by `Domain\Text` from the saved markup only: HTML comments (including block delimiters) are removed, `script`/`style`/`template` elements are removed with their content, every tag becomes a space, entities are decoded. No shortcode is executed, no block rendered, no content filter applied. Invalid UTF-8 or a regex failure gives `.unreadable` (`not_evaluated`).

- **Empty** (title, excerpt, content): no character other than whitespace, Unicode separators (no-break spaces) and format characters (zero-width space, soft hyphen) remains. Content also counts as present when it embeds media (`img`, `video`, `audio`, `iframe`, `embed`, `object`, `svg`, `picture`, `canvas`) or a self-closing (dynamic) block such as `<!-- wp:latest-posts /-->`. A shortcode alone is content.
- **Words**: shortcode tags (`[name …]`, `[/name]`) are removed and their enclosed text kept. A word is a run of letters, marks and digits, optionally joined by `'`, `’`, `-`, `.` or `_`. Each Han, Hiragana and Katakana character is one word. Every tag separates words (`super<b>man</b>` is two), as in WordPress's own editor word counter.
- **Word count limitations**: Thai, Lao, Khmer and Myanmar, written without spaces, count one word per unbroken run (undercounted). Text generated by shortcodes, dynamic or reusable blocks, and image `alt` text are not counted. Bracketed text that looks like a shortcode (`[sic]`, `[Click here]`) is removed. Numbers count as words; punctuation, symbols and emoji do not. Counts can differ slightly from the editor's counter and from other tools.
- **Categories**: when a `post` is saved with no category, WordPress stores the default category. The rule models that through `ValidationContext::$default_category_id` and, unless `count_default_category` is true, does not count the default category, so "Uncategorized" alone fails. Duplicate IDs count once.
- **Explicit empty values**: `Field::proposed('')`, `proposed(0)` and `proposed([])` are explicit clears in the request and are evaluated as empty; the saved value is never used in their place.

### Context facts for content rules
- `terms`: adapters include **every taxonomy registered for the post type** (unresolved ones as `Field::unknown()`); a taxonomy missing from the map does not apply (`has_taxonomy()`). Since 0.5.0 a list may also contain **names of terms the same request creates** (non-empty strings of at most 200 bytes, for example new tags typed in the classic editor). Count rules treat each distinct entry as one term.
- `default_category_id` (added in 0.4.0, default 0): the category WordPress assigns when the post is saved with none; 0 when none applies (core assigns it to `post` only).
- `users` (added in 0.4.0): `user ID => bool`, whether the user is a valid author (exists; on multisite, is a member of the site). Absent means unknown (`is_valid_user()` returns null).
- `Context\SiteFacts` provides these from WordPress: `supports()`, `taxonomies()`, `default_category_id()`, `is_valid_user()`. Each is a cheap core call; none queries posts.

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
