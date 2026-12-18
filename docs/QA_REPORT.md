# QA report: PublishGuard Free 0.8.0 candidate (sprint 9, PG-012)

Dates: 2026-12-17 and 2026-12-18. Run by: coding agent on the owner's development machine. Owner review: **pending**.
This is evidence for a release **candidate**, not a production-readiness claim. Only the combinations listed as tested were run.

## Environment

| Item | Version |
|---|---|
| OS | Linux Mint (XAMPP) |
| WordPress | 7.2 (existing site, http://wordpress.local, Classic Editor plugin active) |
| PHP (web and CLI) | 8.4.21 (PHP-FPM; CLI `/opt/php-8.4.21/bin/php` via `scripts/xampp-php`) |
| Database | MariaDB 10.4.32, all tables InnoDB |
| Node / npm | 20.20.2 / 10.8.2 |
| Browser | Chromium 137.0.7151.103 (system), driven by playwright-core 1.66.0 |
| Older PHP for compatibility checks | 7.4.33, 8.0.30, 8.1.32 (`/usr/bin/php7.4` …) |

## Evidence table

| Check | Command | Result | Notes |
|---|---|---|---|
| Composer validate, PHP lint, WPCS, unit tests | `scripts/xampp-php composer check` | exit 0 | 2026-12-18: lint 91 files, 0 failures; WPCS clean; PHPUnit OK, 406 tests, 1753 assertions |
| PHP dependency audit | `scripts/xampp-php composer audit` | no advisories | dev dependencies only; none ship |
| JS lint | `npm run lint:js` | exit 0 | `assets/src`, `tests/js`, `tests/e2e` |
| JS unit | `npm run test:js` | 10/10 | |
| npm audit (shipped) | `npm audit --omit=dev` | 0 vulnerabilities | no runtime npm dependencies; WordPress packages are externals |
| npm audit (dev) | `npm audit` | moderate/high in `@wordpress/scripts` dev tree | not shipped; accepted in DECISIONS (sprint 7) |
| Smoke: bootstrap, hooks, no front-end hooks | `composer smoke` | 20/20 | |
| Image rules in WP | `composer smoke:media` | 52/52 | zero DB writes, zero HTTP |
| Content rules in WP | `composer smoke:content` | 36/36 | read-only |
| Save paths, preview, editor loading | `composer smoke:publishing` | 81/81 | REST, classic, core, cron, autosave, revisions; preview roles; rolled back |
| Settings screen, roles, CSRF, hostile input | `composer smoke:admin` | 53/53 | rolled back |
| Activation/deactivation/uninstall | `composer smoke:lifecycle` | 33/33 | state restored |
| Browser: both editors and preview access | `npm run test:e2e` | 14/14 | option and user meta values identical before/after (row-level diff) |
| PHP below the minimum | `composer compat:old-php` | exit 0 (2026-12-17; that version of the script could not fail, see defects) | 7.4, 8.0, 8.1: main file and uninstall.php parse; uninstall (default and opted-in) has no fatal; settings unchanged |
| Latency | `composer perf` | see below | rolled back, HTTP blocked; checksums and rows unchanged |
| Front end | `curl` home and login page | 0 mentions of PublishGuard | no scripts, styles or markup |
| Candidate ZIP | `composer build:zip` | `dist/publishguard-0.8.0.zip`, SHA-256 `c1505ff44eaeab3ec453b9faa0a7b697d16649246b29b83cfd8e3e2b8487e0d5` | 2026-12-18, plugin tree of commit `eb0c557`: 65 files, 266,598 bytes uncompressed, single `publishguard/` root; rebuilt twice with the same hash; unpacked copy byte-identical to `plugins/publishguard`; no tests, vendor, node_modules or dotfiles; every PHP file lints on 8.4.21. Not installed on a clean WordPress |
| Plugin Check | — | **not run** | download of WP-CLI and Plugin Check was not permitted in this session; see "Not run" |
| Independent review | `sprints/review.md` by a separate agent | see below | |
| Hand-made mutants | sprint evidence in docs/TASKS.md | all killed | sprint 9: 5/5 for the review fixes; uninstall guard removal printed a fatal on PHP 7.4 (to be re-confirmed by exit status with the fixed script) |

## Latency (T22 baseline)

**Measured 2026-12-17, before the linear `Domain\Text` scanner (review finding 3) replaced the regexes; to be rerun.** `composer perf`: 2,000-word post with title, excerpt, category and tags; 30 iterations after one warm-up. The site has no image attachments, so the image rules return fail/not evaluated without reading files (the image path is measured by `smoke:media`).

| Measurement | Median ms | p95 ms | Queries |
|---|---|---|---|
| `Api::check()`, all rules disabled | 0.23 | 0.30 | 0 |
| `Api::check()`, all 12 rules enabled | 0.45 | 0.54 | 0 |
| REST publish, enforcement on (all rules Warn) | 15.55 | 24.47 | 50 |
| REST publish, enforcement off | 13.50 | 17.34 | 50 |

PublishGuard adds about **2 ms and 0 queries** to a REST publish on this machine. Peak memory 12 MiB for the whole script. No HTTP request was attempted. These are single-machine wall-clock numbers, comparable only with each other.

## Independent review (2026-12-17)

A separate agent reviewed the 0.7.0 working tree read-only with the prompt in `sprints/review.md`. It did not run the suites. It reported **no critical findings, 2 high, 3 medium and 8 low**. Both highs and two of the mediums are fixed. Nothing critical or high is open.

| # | Severity | Finding | Status | Evidence |
|---|---|---|---|---|
| 1 | High | Blocking a due scheduled post called `wp_update_post()`. In WP-Cron the current user is 0, so KSES stripped iframes, scripts and other markup from content, title and excerpt. | **Fixed**: a status-only update, as core's `wp_publish_post()` does (row update, cache clean, `transition_post_status`). | `smoke:publishing` "cron with no user (KSES active): … byte-identical"; mutant restoring `wp_update_post()` killed |
| 2 | High | Category and tag IDs that do not exist counted towards `categories_required`/`tags_required`, while core drops them: the post published with no category. Same for category names in `tax_input`. | **Fixed**: `ContextFactory::term_list()` mirrors core (existence check per taxonomy; `intval` for hierarchical core input). | 5 checks in `smoke:publishing` (REST, `post_category`, `tax_input` names, no default-category fallback, preview); mutants killed |
| 3 | Medium | Content over about 1 MB in a comment or script block hit the PCRE backtrack limit, so content rules became "not evaluated" (a warning under the default policy). | **Fixed**: linear scanner in `Domain\Text`. | `TextTest` large-input cases; `composer perf` to be rerun (the scanner changed) |
| 4 | Medium | Release metadata not ready for WordPress.org: stale header Description, "Development build" readme text, no `Tested up to` or `Contributors`, `Requires at least: 6.7` untested. | **Open, sprint 10 (PG-013)**. It blocks directory submission, not this candidate's review. Needs the owner's wordpress.org username. | — |
| 5 | Medium | The editor serialized the whole post on every keystroke (`getEditedPostContent()` inside `useSelect`). | **Fixed**: `useSelect` reads only cheap fields and the edits reference; content is serialized once, when a check runs. | `lint:js`, `test:js`, reproducible build, `test:e2e`. Typing latency was **not measured** with a profiler |
| 6 | Low | A REST approval can outlive a failed insert in the same request (batch), letting a later core-path save of the same key skip validation. | **Backlog**: needs a failed insert followed by a second, core-path save in one request. | — |
| 7 | Low | For a new post, a stored "blocked" notice can attach to another new post created by a `save_post` callback. | **Backlog**: cosmetic, no publish bypass. | — |
| 8 | Low | Autosave detection matched `/autosaves` anywhere in the route. | **Fixed**: anchored match. | `smoke:publishing` check with a post type whose REST base starts with "autosaves"; mutant killed |
| 9 | Low | The preview route let any editor probe attachment details and author IDs. | **Fixed**: another author needs `edit_others_posts`; an attachment needs `read_post`. | `smoke:publishing` preview checks; preview access over HTTP in `test:e2e` |
| 10 | Low | Settings written without the form marker skip strict validation. | **Accepted**: by design since sprint 6 (activation, migration and reset values pass through); only `manage_options` users reach options.php, and every read normalizes. | DECISIONS sprint 6 |
| 11 | Low | A non-serializable context extra could throw in the validator's cache key. | **Not reproducible**: extras are checked to be scalars when the context is built (`ValidationContext::is_extra_value`, since sprint 2), and `ValidationContext`/`Field` are `final readonly`. The related case, a throwing `publishguard_validation_context` filter, is now contained in `Engine`. | unit tests |
| 12 | Low | The `default_category_post_types` filter is ignored, so custom types that core gives the default category may be falsely blocked. | **Backlog** (sprint 10 or later). | — |
| 13 | Low | `_x( ',', 'tag delimiter' )` has no text domain; `wp_set_script_translations()` points at a missing `languages/` folder. | **Accepted / sprint 10**: the delimiter deliberately uses core's string, as core does (phpcs ignore with reason). `languages/` is created with the POT in sprint 10. | — |

Mutation check of the review fixes: 5 hand-made mutants, all killed. Two survived at first: the default-category fallback when it counts, and the unanchored autosave match. A check was added for each.

## Defects found and fixed in sprint 9

| Severity | Defect | Fix | Regression test |
|---|---|---|---|
| High / Medium / Low | Review findings 1, 2, 3, 5, 8 and 9 | See "Independent review" above | See above |
| Medium | On PHP below 8.2 (allowed by WordPress), deleting the inactive plugin ran `uninstall.php`, which loaded PHP 8.2 classes: parse error, and WordPress could not delete the plugin. | `uninstall.php` returns before loading classes when PHP < 8.2 and keeps data. | `PluginMetadataTest::test_uninstall_has_php_guard_matching_min_php`; `composer compat:old-php` |
| Medium (test harness) | `composer smoke*` and `composer perf` **reported success when WordPress stopped while loading**: `wp_die()` (for example "Error establishing a database connection") exits with status 0. Found on 2026-12-18 with MariaDB stopped. | The runners mark completion; a shutdown handler fails the run (smoke exit 1, perf exit 2) when WordPress did not load or the runner did not return. | Run with the database stopped: smoke exit 1, perf exit 2 (before the fix: 0) |
| Medium (test harness) | `composer compat:old-php` **always exited 0**: `PIPESTATUS` was read after a command substitution, so it held `tail`'s status, not PHP's. A fatal on old PHP showed up only in the printed line. | PHP's exit status is captured directly, and the success line "no fatal; settings unchanged" is required. | Run with the database stopped: exit 1 (before the fix: 0). The guard-removal mutant is to be rerun with the fixed script |

## Supported paths (proof)
- Blocked on publish/schedule: block editor and REST (422, nothing saved), classic editor (kept as draft with notice), `wp_insert_post`/`wp_update_post` including Quick/Bulk Edit, XML-RPC and WP-CLI (kept non-public with stored notice), scheduled publication (moved to draft). Evidence: `smoke:publishing`, `test:e2e`.
- Never blocked: drafts, pending, private, autosaves, revisions, edits to published posts.
- Unsupported, with user consequences: docs/ENFORCEMENT.md "Not covered".

## Not run, or untested (no claim is made for these)
- **Plugin Check** (static and runtime). Runtime checks would also create temporary tables and an object-cache drop-in on the site, so they need an owner-approved environment. To do before submission (sprint 10).
- Minimum versions: WordPress 6.7 and PHP 8.2/8.3 not run (only WordPress 7.2 with PHP 8.4.21).
- MySQL 8 and other database servers; multisite (no network install available); Windows/macOS servers.
- Screen readers (NVDA/VoiceOver), RTL, mobile editor, browsers other than Chromium.
- Install of the candidate ZIP on a clean WordPress (no second WordPress allowed); the ZIP was checked by contents, lint and byte comparison with the source.
- Persistent object cache (Redis/Memcached).
- WP-Cron spawned over HTTP (the scheduled hook is fired directly).
