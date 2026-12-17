# Test plan and release gates
Sprint 1 added a pure PHPUnit unit suite and a smoke/lifecycle runner for the local WordPress; see "Suites and commands" below. The real WordPress integration suite arrives in sprint 5. Use disposable database/fixtures; never run against production. Pin WP test version and dependencies; record actual versions.

| ID | Scenario | Expected |
|---|---|---|
| T01 | Fresh activation/deactivation/uninstall; no rules | No fatal, no unexpected status/data loss; preserve data by default |
| T02 | Each R01–R10 pass/fail/boundary | Correct result, inclusive limits, unknown distinct |
| T03 | Disabled / warning / block / global override | Only enabled blocker rejects public attempt |
| T04 | Missing attachment, offloaded/metadata missing, MIME mismatch | Clear fail/unknown, no arbitrary file/network access |
| T05 | Gutenberg new publish, complete and incomplete | Valid publish; invalid remains nonpublic, clear reason |
| T06 | Gutenberg same request image, category, tags; explicit clears | Validate proposed data, not stale DB |
| T07 | Classic new publish and existing draft publish | Correct status, no success notice on rejection, content preserved where supported |
| T08 | REST create/update/partial payload, application password | Correct actual status and WP_Error; no public side effects on block |
| T09 | Draft/autosave/revision, pending/private/trash | Never blocked by defaults, no duplicate logs |
| T10 | Published edit / unpublish / republish | Existing edit safe; new public transition checked |
| T11 | Future creation and due cron (changed data) | Both checked; no public exposure, no duplicate job; unsupported explicitly marked |
| T12 | Quick/Bulk Edit, WP-CLI, XML-RPC, programmatic, custom controller | Test each or list as unsupported; no blanket coverage claim |
| T13 | Custom post types with/without thumbnail/taxonomy/author support | Applicability correct; defaults only posts |
| T14 | Administrator/editor/author/subscriber/anonymous | Only authorized settings/preview/override; CSRF failure |
| T15 | Invalid options, XSS, SQL, payload/path abuse | Rejected/escaped, no leakage or mutation |
| T16 | SEO plugin missing, active, upgraded, conflicting | Adapter fails safely; no mutation; distinguish computed vs explicit |
| T17 | Pro off, mismatched Free, expires, network down | Free works; installed policy stable; no save-path network |
| T18 | Migrations, multisite, retention/uninstall | Prefix/site isolation; rerun safe; preserve unless opt-in |
| T19 | Reporting CSV malicious strings, cron schedules | Safe export, access control, bounded pruning, deduplicated runs |
| T20 | Payment spoof/replay/mismatch/refund, concurrent activations | No unauthorized fulfillment; accurate cap; idempotent events |
| T21 | License update entitlement, bad URL/hash, expired token | Private download denied appropriately; no unsafe package |
| T22 | 20 rules, realistic posts, offloaded media | Measure latency/queries/heap; no network or frontend scripts |
| T23 | Keyboard/screen reader/RTL/translation, mobile editor | Accessible notices and controls |
| T24 | Backup restore, upgrade/rollback, clean release ZIP | Verified recovery; no dev secrets/tools in package |

Matrix: PHP 8.2/8.3/8.4 with compatible WordPress minimum and latest stable at test time, Gutenberg bundled/current and Classic Editor, default theme plus diverse third-party theme, single and basic multisite, MySQL 8.4 local. Record plugins/versions; avoid claiming combinations not tested. REST tests assert no transition/publish-hook side effects on rejection; scheduled tests run due event and inspect state. Use disposable cron with controlled time. Browser manual checklist: settings save, select modes, invalid/valid publish, intentional warning, media update, post remains nonpublic, no false success, no draft loss.
CI initial checks: composer validate/install, php lint, WPCS, Compose config. Sprint 1 add actual pure tests; sprint 5 add WordPress integration harness; sprint 7 JS lint/build/editor tests; sprint 9 Plugin Check and regression matrix, run local/manual checks not feasible in CI. Fail CI on failures; no skip masquerading as pass. Document lockfiles and action versions.
Release gate: tests T01–T15 for advertised supported paths, T17–T24 as relevant to planned features; no critical/high risks; verified ZIP install/upgrade/uninstall in clean WP; evidence logs and known limitations in release notes. No production-ready label until gates pass.

## Suites and commands (XAMPP; see README and docs/ENVIRONMENT.md)
| Suite | Command | Scope | Status |
|---|---|---|---|
| Lint | `scripts/xampp-php composer lint` | `php -l` with XAMPP PHP 8.4.21 | sprint 1 |
| Standards | `scripts/xampp-php composer standards` | WPCS 3 on plugin sources | sprint 1 |
| Unit | `scripts/xampp-php composer test` | Pure PHP: settings schema, autoloader, header/readme consistency | sprint 1 |
| Unit: engine | same | Validator gating and action/outcome/unknown-policy matrix, global modes, mixed results, failure containment, caching, redaction; registry; parameters; value objects; stable contract values (`ContractsTest`) | sprint 2 |
| Smoke | `scripts/xampp-php composer smoke` | Real local WP, read-only: installed copy = source, bootstrap, no front-end hooks, settings validity, settings screen capability/render, no PHP errors from plugin files | sprint 1 |
| Engine smoke | part of `composer smoke` | Hooks fire in real WordPress (registration, context extras, decision summary once and redacted, invalid filter ignored); settings supplied in memory via `pre_option_`; asserts zero DB writes | sprint 2 |
| Unit: image rules (T02 R01–R05, T04) | `scripts/xampp-php composer test` | `tests/Unit/Rules`: pass/fail per rule, inclusive boundaries ±1 (1199/1200/1201 px, 629/630 px, 2047/2048/2049 bytes at 2 KiB), KiB formatting, explicit clear, deleted, non-image, GIF off by default, unsupported type, content mismatch, offloaded/unknown, whitespace/NBSP/zero-width/invalid UTF-8 alt, stable IDs and parameters. `tests/Unit/Media`: resolver on real fixture files (`tests/fixtures/images`, generated by `generate.php`, 40 KB total) for every availability state, scaled originals, MIME normalization, caching | sprint 3 |
| Media smoke (T02/T04 in real WP) | `scripts/xampp-php composer smoke:media` | Engine checks plus 27 media scenarios through real core APIs (`get_post`, `get_post_meta`, `get_attached_file`, `wp_get_attachment_metadata`, `wp_get_upload_dir`): attachments exist only in the in-process object cache under IDs far above any post; files in a temporary uploads directory via `upload_dir`; HTTP blocked via `pre_http_request`. Valid/deleted/cleared/non-attachment, boundaries, whitespace alt, GIF, WebP, content mismatch, offloaded size under warn/block policy, traversal/absolute/stream-wrapper/symlink records never read, scaled original, unreadable file, all rules disabled. Asserts zero DB writes, zero HTTP, cleanup. Refuses to run with a persistent object cache. Works with PublishGuard inactive (loads classes only, no hooks) | sprint 3 |
| Unit: content rules (T02 R06–R10) | `scripts/xampp-php composer test` | `tests/Unit/Domain/TextTest`: blank HTML and empty blocks, embedded media and dynamic blocks, 28 word-count samples (Latin, German, Greek, Cyrillic, Arabic, Hebrew, Devanagari, Korean, Chinese, Japanese, Thai, decomposed accents, emoji, entities, shortcodes, script), invalid UTF-8, 100,000-word input. `tests/Unit/Rules/ContentRulesTest`: blank titles/content/excerpt, threshold 299/300/301, multibyte counts and plural messages, parameter ranges, default category counted or not, implicit default on empty categories, explicit empty terms, duplicates, taxonomy not applicable (page), deleted/zero/unknown author, unsupported features, unknown and unreadable values, drafts/pending/private/published edits/trash unaffected, scheduling checked. `CoreRulesTest` pins all 12 rule IDs | sprint 4 |
| Content smoke (T02 in real WP) | `scripts/xampp-php composer smoke:content` | Engine checks plus `SiteFacts` against the real site (supports, taxonomies, default category for posts only incl. an in-memory custom type with categories, existing vs nonexistent user) and engine scenarios built from those facts: complete post passes, default-category-only blocked, empty post with deleted author blocked by all seven, draft and published edit unaffected, page not applicable, 100,000-word post (timing reported). Asserts no DB writes, no HTTP, and that `the_content`, `do_shortcode_tag` and `pre_render_block` never run. Works with PublishGuard inactive | sprint 4 |
| Lifecycle smoke (T01) | `scripts/xampp-php composer smoke:lifecycle` | Deactivate preserves data, activation stores disabled defaults with no output, idempotent reactivation, uninstall keeps data without opt-in and deletes only with opt-in; restores original state | sprint 1 |
| Integration | not yet | WordPress core test library + disposable DB | sprint 5 |

The smoke runner is not a substitute for integration tests. It runs against the owner's development site and only touches PublishGuard's own options and active state.

## Integration test plan (sprint 5) — needs owner approval before setup
- Use the WordPress core PHPUnit test library (`wordpress-develop` tests/phpunit/includes or `wp-phpunit/wp-phpunit`) pinned to the tested WP version, with Yoast PHPUnit Polyfills.
- The library **drops and recreates every table** in its configured database. It must use a dedicated, disposable database (for example `publishguard_tests`) and a dedicated MariaDB user with privileges on that database only. Never `wordpress_theme`, never `wordpress_test` (another site's data), never production.
- Creating that database and user is an owner decision. The sprint 1 instruction was "do not create a new WordPress database", so this is not done yet. Alternative if the owner declines: run integration tests only in CI's ephemeral MySQL service.
- `wp-tests-config.php` stays out of Git (holds local credentials). A guard in the bootstrap refuses to run unless DB_NAME matches an allowlisted disposable name.
- Scope: T05–T13 save paths (REST, classic, core insert, scheduled), each asserting actual persisted status and absence of publish side effects.
