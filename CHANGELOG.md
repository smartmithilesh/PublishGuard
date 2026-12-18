# Changelog
## 0.8.0: sprint 9 QA (development build, release candidate for owner review, unreleased)
Evidence: docs/QA_REPORT.md. The independent review found no critical issues; every high finding is fixed.
- **Fix (high)**: when a due scheduled post was blocked, WP-Cron moved it to draft with `wp_update_post()`. With no current user, KSES then stripped markup (iframes, scripts, forms) from its content, title and excerpt. It is now a status-only change, as in core's `wp_publish_post()`, and the content stays byte-identical.
- **Fix (high)**: category and tag IDs that do not exist, and category names given through `tax_input` on the core path, counted towards `categories_required`/`tags_required`. Core drops them, so such a post was published with no category. Term lists now follow core.
- **Fix (medium)**: content over about 1 MB inside an HTML comment or a script/style/template block made content rules unevaluable (PCRE backtrack limit). `Domain\Text` now strips with a linear scanner.
- **Fix (medium)**: the block editor serialized the whole post on every keystroke. Content is now read only when a check runs.
- **Fix (low)**:
  - the preview route requires `edit_others_posts` to check as another author, and `read_post` on the featured image;
  - autosave routes are matched exactly;
  - an exception thrown by a `publishguard_validation_context` filter is contained, and the original context is used.
- **Fix**: `uninstall.php` returns early on PHP below 8.2. Before, deleting the inactive plugin on PHP 7.4–8.1 failed with a parse error.
- Tooling:
  - `composer perf` (latency, rolled back, checks `@@in_transaction`);
  - `composer compat:old-php`;
  - `composer build:zip` (reproducible candidate ZIP with SHA-256);
  - `scripts/make-pot.sh`;
  - preview access checks over HTTP in `test:e2e`;
  - every rolled-back suite checks `@@in_transaction` before writing.
- **Fix (tests)**:
  - the smoke and perf runners reported success when WordPress stopped while loading (for example without a database connection), because `wp_die()` exits 0;
  - `compat:old-php` always exited 0.
  
  Both now fail.
- Open for sprint 10: release metadata (review finding 4), Plugin Check, POT in `languages/`.
## Unreleased — sprint 8 SEO adapter design (no plugin change; version stays 0.7.0)
- docs/SEO_ADAPTERS.md: compatibility report for Yoast SEO 29.1, Rank Math 1.0.285 and All in One SEO 5.0.6.2, read from their public ZIPs and **untested at runtime**. Covers where each stores title, description, focus keyword and noindex; explicit versus computed values; and when the editor's values reach the server. In the block editor, by default, all three save in a separate request, so publish-time checks see only the last save. Adapter interface, four planned Pro rules and the Pro backlog.
- `tests/fixtures/seo/contract.json` (21 cases) and `SeoAdapterContractTest` (23 tests): fixture shape, coverage per vendor and a reference normaliser kept in the test. The Pro adapters must pass the same fixtures.

## 0.7.0 — sprint 7 editor (development build, unreleased)
- Advisory preview route `POST /publishguard/v1/preview` (`Rest\PreviewController`): validates the editor's unsaved state (title, content, excerpt, author, `featured_media`, terms by REST base, status `publish`/`future`) against the saved post, with `Source::PREVIEW`. Writes nothing; it fires `publishguard_decision_recorded` like any other decision. It needs `edit_post` on that post and the REST nonce (cookie authentication). A missing post gets the same 401/403 as a forbidden one, and an unknown taxonomy base or non-integer term ID gets 400.
- `Publishing\Checklist`: decision to sorted checklist items (`block`, `warn`, `pass`, `skip`) with labels, messages and safe details, plus counts.
- Block editor (`assets/src`, built to `assets/build` with `@wordpress/scripts` 35.0.0): a "PublishGuard checks" panel in the document sidebar and a pre-publish panel. It re-checks 1.2 s after edits stop, cancels the request in flight, ignores stale answers, announces results with `wp.a11y.speak()` and has a keyboard-operable "Check again" button. It loads only on post edit screens of enabled post types when the mode is not Off. Saving is never blocked by the script; the server check on Publish stays authoritative.
- Classic editor: a "PublishGuard checks" meta box for the last saved version, in words ("Blocks publishing —", "Warning —"), hidden from the block editor (`__back_compat_meta_box`).
- **Fix (since 0.5.0)**: on an existing post the default category counted towards `categories_required` (the REST and core adapters passed no default category ID). `ValidationContext` gains `default_category_implicit` (default `true`): the default category is added only when the request did not set categories explicitly.
- Tooling: `package.json` (`npm run build`, `lint:js`, `test:js`, `test:e2e`), ESLint flat config, Jest tests for the request/state logic, and a browser test (`tests/e2e`, playwright-core with the system Chromium) on the local site that removes everything it creates.
- Tests: 380 unit tests; `smoke:publishing` 81 checks (preview, roles, editor loading, meta box); `npm run test:js` 10; `npm run test:e2e` 12; 13/13 hand-made mutants of the new PHP killed.

## 0.6.0 — sprint 6 admin (development build, unreleased)
- Settings > PublishGuard is now editable through the Settings API (`register_setting`, options.php): post types (registered types with an admin UI; stored types that are no longer registered stay listed), global mode, unknown-fact policy, per-rule Disabled/Warn/Block with typed parameters and units, data removal on uninstall, current-policy summary, contextual help tabs.
- `Admin\SettingsForm` converts the form strictly to each parameter's type. Nothing is clamped or silently dropped, and every problem is reported with the rule and field named. Any invalid value rejects the whole submission and keeps the stored settings. Rules that are not registered now keep their stored settings.
- The sanitize callback repeats options.php's capability and nonce checks (defence in depth) and passes non-form `update_option()` calls through unchanged.
- Reset to defaults via admin-post.php with its own nonce and a required confirmation checkbox (`SettingsRepository::reset()`).
- No scripts or styles. Every control is labelled; errors are text, not colour.
- Tests:
  - 379 unit tests (`SettingsFormTest`: strict integers, booleans, choices, hostile strings, collected errors, preserved unknown rules).
  - `composer smoke:admin` (53 checks): every role and anonymous refused; forged and wrong-action nonces refused; hostile and invalid payloads rejected atomically; round trip of the rendered form; reset confirmation; label coverage; escaping of a hostile third-party rule. Runs inside one rolled-back transaction.

## 0.5.0 — sprint 5 enforcement (development build, unreleased)
- Enforcement on save paths (`src/Publishing`), documented in docs/ENFORCEMENT.md:
  - **REST** (`rest_pre_insert_{type}`) validates the effective proposed state: request fields, `featured_media` and terms, with explicit clears respected. It refuses a blocked publish with `WP_Error` 422 `publishguard_blocked` and structured blockers before anything is written.
  - **Core** (`wp_insert_post_data`: classic editor, Quick/Bulk Edit, `wp_insert_post`/`wp_update_post`, XML-RPC, WP-CLI) saves a blocked publish with its previous draft, pending or private status, otherwise draft. Content is kept and draft date/slug behaviour is preserved.
  - **Scheduled** (`publish_future_post`, priority 5) moves a due post that became invalid to draft. Core's publisher is skipped for that event only.
  - Each save is validated once. Autosaves, revisions and published edits are untouched.
- Editor notices stored in `_publishguard_notice` post meta, shown on the edit screen and removed on uninstall. REST responses carry a `publishguard` decision object.
- Public API: `Publishing\Api::check()` (no writes) and filter `publishguard_enforce`. Term lists in `ValidationContext` may contain names of terms created in the same request.
- Known gaps: direct `wp_publish_post()` outside cron and direct SQL are not checked.
- Tests: 348 unit tests. `composer smoke:publishing` makes real saves through REST, classic, core, cron, autosave and revisions on the existing site inside one rolled-back transaction (69 checks); 21/21 hand-made mutants killed.

## 0.4.0 — sprint 4 content (development build, unreleased)
- Rules R06–R10 as core rules, all disabled by default: `title_required`, `content_required` (empty blocks, `&nbsp;`, breaks and comments are empty; media and dynamic blocks are content), `content_min_words` (inclusive, default 300, 1–100000), `categories_required` (default category does not count unless `count_default_category`; empty selection on posts is treated as the default WordPress will assign), `tags_required`, `excerpt_required` (hand-written excerpt only), `author_required` (existing user, member of the site on multisite).
- `Domain\Text`: markup to plain text and Unicode word counting without executing shortcodes, rendering blocks or applying filters; limitations documented.
- `ValidationContext` gains optional `default_category_id` and `users` (contract version unchanged); `has_taxonomy()`, `is_valid_user()`. `Context\SiteFacts` reads these from WordPress.
- Tests: 341 unit tests; `composer smoke:content` checks the rules against the real site's facts with no writes, no HTTP and no content filters.

## 0.3.0 — sprint 3 images (development build, unreleased)
- Rules R01–R05 as core rules, all disabled by default: `featured_image` (set, exists, is an image; explicit clear and deleted attachments fail), `image_dimensions` (inclusive minimum width and height, default 1200 × 630), `image_file_size` (inclusive maximum in KiB = 1024 bytes, default 1024), `image_format` (allowlist JPEG/PNG/WebP/AVIF, GIF opt-in; local files must match by content), `image_alt` (visible text required; whitespace, NBSP and zero-width characters do not count).
- Attachment facts resolver (`src/Media`): distinguishes local, offloaded, unknown and deleted attachments; checks the unscaled original; never accepts paths or URLs, never opens files outside uploads or stream wrappers, never modifies files, no network access. `AttachmentFacts` gains optional `file_mime`.
- Tests: rule and resolver unit suites with small fixture images (249 tests total); `composer smoke:media` runs 27 image scenarios in the local WordPress with no database writes and HTTP blocked. Engine still not called from save paths; publishing behaviour unchanged.

## 0.2.0 — sprint 2 engine (development build, unreleased)
- Engine (`src/Domain`): immutable `ValidationContext` with proposed/stored/unknown field provenance and attachment facts; `RuleResult` with stable dotted message codes and safe details; `RuleInterface` with typed `ParameterSpec`s; `RuleRegistry` that rejects duplicate/invalid IDs without throwing and locks after registration; `Validator` with post-type and publish/future transition gating, action × outcome × unknown-policy mapping, global mode override, failure containment and request-scoped caching; `ValidationDecision` with derived `allow`, policy fingerprint and redacted summary.
- `Engine` WordPress glue with hooks `publishguard_register_rules`, `publishguard_validation_context`, `publishguard_decision_recorded`. Not yet called from save paths; publishing behaviour unchanged.
- Tests: engine unit suite (185 tests total), stable-contract tests, engine smoke checks in WordPress. Docs: docs/EXTENDING.md.

## 0.1.0 — sprint 1 foundation (development build, unreleased)
- Plugin: PHP/WP requirement guard with admin notice; namespaced autoloader; activation/deactivation/upgrade lifecycle; versioned settings schema v1 with every rule disabled by default (read path fails open, write path atomic); read-only Settings > PublishGuard status screen and Plugins-screen Settings link; opt-in-only uninstall, multisite-aware.
- Tests: PHPUnit unit suite (settings schema, autoloader, header/readme consistency); WordPress smoke and lifecycle runner for the local install.
- Tooling: XAMPP PHP runner (`scripts/xampp-php`), plugin sync script, PHP-binary-aware lint, WPCS ruleset with prefixes/text domain, `composer check`, composer.lock; CI runs audit and unit tests.
- Environment: development moved to the existing XAMPP WordPress (docs/ENVIRONMENT.md); repository root denies HTTP access.

## 0.0.1 — starter kit
- Development scaffold, planning docs, prompts and initial tooling.
- No functional publishing validation or commerce implemented.
