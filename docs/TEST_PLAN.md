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
| Admin (T14/T15) | `scripts/xampp-php composer smoke:admin` | Real Settings API sanitize callback, reset handler and rendered screen inside one rolled-back transaction. Covers: temporary editor, author, contributor and subscriber users plus anonymous refused for save, view and reset, each with its own valid nonce; administrator with forged and wrong-action nonces refused; 9 hostile or invalid payloads (script, SQL, out of range, unknown action/mode, unregistered or path-like post type, non-boolean, injected rule) rejected with nothing stored; oversized nested payload; the rendered form submitted unchanged keeps the effective policy; every field type saved; settings stay out of autoload; reset needs confirmation; every control labelled; a hostile third-party rule label escaped; help tabs. Anonymous HTTP requests through Apache to the screen, options.php and admin-post.php were also checked by hand (302 to login, 302 to login, 400; option unchanged). options.php itself is not run in-process | sprint 6 |
| Editor preview (T05–T08, T14) | part of `composer smoke:publishing` | Preview route: saved draft gives blockers/warnings with labels; unsaved title and categories are what is checked; no DB writes and no publish event; published posts not checked; unknown taxonomy base, invalid post ID, non-integer terms 400; anonymous 401; subscriber, contributor and author on another user's post 403; missing post looks forbidden; non-REST post type 403. Editor script only on enabled post edit screens and not when the mode is Off, with dependencies from the build manifest. Classic meta box in words, explanation for published posts, nothing for a user who cannot edit. Regression: a saved draft with only the default category is blocked through REST and core | sprint 7 |
| JS unit | `npm run test:js` | Jest: payload from editor state (terms by REST base, featured image, author), reducer request sequencing (stale answers ignored), status words, summary text | sprint 7 |
| JS lint / build | `npm run lint:js`, `npm run build` | `@wordpress/scripts` ESLint rules on `assets/src` and `tests/js`; build to `assets/build` | sprint 7 |
| Browser (T05–T07, T23 partly) | `npm run test:e2e` | Real Chromium on http://wordpress.local, see below | sprint 7 |
| SEO contract fixtures (T16 design) | `scripts/xampp-php composer test` | `tests/fixtures/seo/contract.json` (21 cases for Yoast 29.1, Rank Math 1.0.285, AIOSEO 5.0.6.2 and none/conflict/untested-version): shape, per-vendor coverage, reference normaliser. Runtime behaviour of the vendors **untested** (see docs/SEO_ADAPTERS.md) | sprint 8 |
| Lifecycle smoke (T01) | `scripts/xampp-php composer smoke:lifecycle` | Deactivate preserves data, activation stores disabled defaults with no output, idempotent reactivation, uninstall keeps data without opt-in and deletes only with opt-in; restores original state | sprint 1 |
| Save paths (T05–T12) | `scripts/xampp-php composer smoke:publishing` | Real saves through REST, classic `edit_post()`, `wp_insert_post`/`wp_update_post`, the `publish_future_post` cron hook and autosave on the existing site, inside one rolled-back transaction (see below) | sprint 5 |
| Review regressions (T05–T12, T14) | part of `composer smoke:publishing` | Sprint 9 checks for the independent review: due cron with no user (KSES active) keeps content, title and excerpt byte-identical; nonexistent category/tag IDs and `tax_input` category names do not count (REST, core, preview) and do not fall back to the default category; a post type whose REST base starts with "autosaves" is still refused; preview refuses another author without `edit_others_posts` and an attachment the user cannot read | sprint 9 |
| Latency (T22) | `scripts/xampp-php composer perf` | `Api::check()` with all rules off and on, and a real REST publish with enforcement on and off, on a 2,000-word post: median/p95 ms, queries, peak memory. One rolled-back transaction (refuses to write unless `@@in_transaction` is 1), HTTP blocked, checksums compared | sprint 9 |
| PHP below the minimum | `composer compat:old-php` | With each installed php7.2…8.1: the main file and `uninstall.php` parse; uninstall (default and opted-in) has no fatal and leaves the settings unchanged, inside a rolled-back transaction. Fails on a non-zero PHP exit or a missing success line | sprint 9 |
| Release metadata (sprint 10) | `scripts/xampp-php composer test` | `PluginMetadataTest`: version and minimums consistent across header, constants and readme; header Description < 140 characters; readme short description ≤ 150 without markup; 1–5 tags; `Tested up to` major.minor; readme < 10 KB; no development wording; `Domain Path` holds the POT for the current version | sprint 10 |
| Candidate ZIP (T24 partly) | `composer build:zip` | ZIP of the committed plugin files with a single `publishguard/` root, reproducible, SHA-256 and contents printed. Install on a clean WordPress not run (no second WordPress allowed) | sprint 9 |

Every runner that loads WordPress fails when WordPress stops while loading (for example without a database connection): `wp_die()` exits with status 0, which would otherwise count as a pass (fixed in sprint 9).

The smoke runner is not a substitute for integration tests. It runs against the owner's development site and only touches PublishGuard's own options and active state.

## Save-path suite (sprint 5): existing site, one rolled-back transaction
The owner decided that no new or disposable database is created. Instead `composer smoke:publishing` (`tests/wordpress/PublishingChecks.php`) runs real saves on the development site, and none of them persist:
- **Isolation**:
  - It refuses to run unless every WordPress table is InnoDB.
  - Everything runs inside `START TRANSACTION`, with `ROLLBACK` in `finally` followed by `wp_cache_flush()`.
  - A `query` filter replaces any statement that would end the transaction (DDL, COMMIT, ROLLBACK, BEGIN, autocommit, LOCK, SAVEPOINT) with `SELECT 1` and fails the run.
  - HTTP (`pre_http_request`) and mail (`pre_wp_mail`) are blocked.
  - Settings come from memory (`pre_option_publishguard_settings`); the stored option is never changed.
  - Saves are made as the first administrator.
  - After the run it checks that every post created is gone and that the temporary category was rolled back.
  - `wp-cron` spawning is disabled. Scheduled events are fired by calling the `publish_future_post` hook directly, after moving the post's date into the past inside the transaction.
- **Spies**: `transition_post_status` records every move to `publish`, so blocked scenarios assert no publish event. `publishguard_decision_recorded` counts decisions to assert one validation per save.
- **Side effect**: InnoDB does not roll back AUTO_INCREMENT counters, so each run advances post, postmeta, term and option IDs (about 40 post IDs per run). Data checksums are unchanged. This is harmless: IDs are only skipped.
- **Scenarios** (69 checks with the base smoke checks):
  - T05/T08 REST: invalid create gives 422 `publishguard_blocked` with no row and no publish event; valid create publishes with one decision; a warning is reported in the response; draft unaffected.
  - T06 REST: title and categories fixed in the same request; partial update uses stored data; explicit `categories: []` blocked, with the post and its saved terms untouched; same-request `featured_media` to a deleted ID blocked; default category counted only when configured and not explicitly cleared.
  - T10 REST: published edit allowed; warnings-only mode; global off (no decision); unenabled type (page).
  - T07 classic (`edit_post()`, simulating `load-post.php`):
    - an invalid new post becomes a draft with its content kept, a floating date, an empty slug, notice meta with source `classic`, the "draft updated" redirect message and the rendered notice;
    - a fixed draft publishes and its notice is cleared;
    - new tag names typed in the same request count.
  - T12 core and programmatic:
    - `wp_insert_post` invalid becomes a draft with a `core` notice, and a titled blocked post gets no slug;
    - `wp_update_post` (the Quick and Bulk Edit path) stays draft, and pending stays pending;
    - private and trash are unaffected;
    - published edits and revision restore are allowed;
    - `tags_input` names count, and a `tax_input` category clear is respected;
    - `Api::check()` makes no writes;
    - the `publishguard_enforce` opt-out works;
    - direct `wp_publish_post()` is a **documented gap** and publishes.
  - T11 scheduled: scheduling invalid gives a draft; scheduling valid is allowed. Due cron on data that became invalid gives a draft with no publish event and a `cron` notice, and core's handler is restored. Due valid publishes. An early event is ignored even for an invalid post.
  - T09 autosave (run last, because core defines `DOING_AUTOSAVE` for the rest of the process): draft autosave allowed. Autosave of a scheduled post is stored intact; core ignores errors from that filter on this route.
- **Mutation check**: 21 hand-made mutants of `Enforcer` and `ContextFactory` (sprint 5 evidence in docs/TASKS.md).
- **Not covered here** (manual or later):
  - Quick/Bulk Edit UI in a browser (block editor and classic screen: browser suite, sprint 7);
  - XML-RPC and WP-CLI binaries;
  - application-password REST over HTTP;
  - multisite;
  - minimum WordPress version, MySQL 8 and other PHP versions.

  The WordPress core PHPUnit library still needs a disposable database. It is not used, by owner decision; CI's ephemeral MySQL is the option if it is wanted later.

## Browser suite (sprint 7): existing site, temporary data removed
`npm run test:e2e` runs `tests/e2e/editor.e2e.mjs` with playwright-core and the system Chromium (`CHROMIUM_PATH`, default `/usr/bin/chromium`); no browser is downloaded. The helper supplies its own policy in memory (`title_required` and `categories_required` at Block for posts, everything else off) and shows the checklist box if the user collapsed or hid it, through filters active only for requests carrying the run's random cookie; stored settings and the owner's browser are unaffected (sprint 10, after the suite failed on an owner-changed policy).
- **Setup** (`tests/e2e/wp-helper.php begin`): a one-hour session for the first administrator; a temporary category; a temporary must-use plugin that enables the block editor only for requests carrying a random cookie (the Classic Editor plugin stays active for everyone else). The administrator's user meta is snapshotted before the session is created.
- **Teardown** (`end`, always run in `finally`): deletes posts created after setup with their revisions and meta, the category, the must-use plugin (and directory if it was created) and the session; restores the administrator's user meta exactly (editor preferences included).
- **Classic editor**: the meta box lists the problems on a new post in words; a blocked Publish shows "Not published" and "Post draft updated" with no success message; the post is a draft with its content kept; after adding a title and a real category it publishes; the meta box then explains that published posts are not checked again.
- **Block editor**: the sidebar checklist shows the blocking problems in words; an unsaved title is checked after typing pauses; "Check again" works from the keyboard; saving a draft is allowed; the pre-publish panel warns; Publish is refused with the PublishGuard reason and the post stays a draft; with a real category it publishes.
- **Evidence** (2026-12-17): 12/12. A row-level diff of `wp_options` and `wp_usermeta` before and after shows identical values (only row IDs change: `category_children` is re-created and user meta is re-inserted). AUTO_INCREMENT counters advance.
- **Not covered**: screen readers, RTL, mobile editor, other browsers, keyboard navigation beyond "Check again".
