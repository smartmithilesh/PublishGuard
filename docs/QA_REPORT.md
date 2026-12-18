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
| Smoke: bootstrap, hooks, no front-end hooks | `composer smoke` | 21/21 | 2026-12-18; includes the sprint 9 check that a throwing context filter is contained |
| Image rules in WP | `composer smoke:media` | 53/53 | 2026-12-18; zero DB writes, zero HTTP |
| Content rules in WP | `composer smoke:content` | 37/37 | 2026-12-18; read-only |
| Save paths, preview, editor loading | `composer smoke:publishing` | 93/93 | 2026-12-18; review regression checks included; REST, classic, core, cron, autosave, revisions; preview roles; rolled back |
| Settings screen, roles, CSRF, hostile input | `composer smoke:admin` | 54/54 | 2026-12-18; rolled back |
| Activation/deactivation/uninstall | `composer smoke:lifecycle` | 34/34 | 2026-12-18; state restored |
| Browser: both editors and preview access | `npm run test:e2e` | 14/14 | 2026-12-18; Chromium 137.0.7151.103 |
| PHP below the minimum | `composer compat:old-php` | exit 0 (2026-12-18, fixed script) | 7.4, 8.0, 8.1: main file and uninstall.php parse; uninstall (default and opted-in) has no fatal; settings unchanged |
| Latency | `composer perf` | see below | 2026-12-18, 3 runs; rolled back (checked), HTTP blocked, 0 refused statements |
| Site data unchanged | table checksums and a value-level dump of `wp_options` (without transients) and `wp_usermeta` | identical values | 2026-12-18: table checksums identical except `wp_options` and `wp_usermeta`, where lifecycle and e2e re-create rows with new IDs; every option and user meta value identical before and after (164 rows), PublishGuard settings hash unchanged |
| Front end | `curl` home and login page | 0 mentions of PublishGuard (2026-12-18) | no scripts, styles or markup |
| Candidate ZIP | `composer build:zip` | `dist/publishguard-0.8.0.zip`, SHA-256 `c1505ff44eaeab3ec453b9faa0a7b697d16649246b29b83cfd8e3e2b8487e0d5` | 2026-12-18, plugin tree of commit `eb0c557`: 65 files, 266,598 bytes uncompressed, single `publishguard/` root; rebuilt twice with the same hash; unpacked copy byte-identical to `plugins/publishguard`; no tests, vendor, node_modules or dotfiles; every PHP file lints on 8.4.21. Not installed on a clean WordPress |
| Candidate ZIP, sprint 10 (supersedes the row above) | `composer build:zip` | `dist/publishguard-0.8.0.zip`, SHA-256 `54520dccb2438e4c765b58b330b92a81bb956976324b977313aea1460c9f61e1` | 2026-12-18, plugin tree of commit `e736d98` (readme, header and POT changed; code unchanged): 66 files, 285,837 bytes uncompressed; reproducible; byte-identical to the source; no tests, vendor, node_modules, dotfiles, local paths or credentials; every PHP file lints. Not installed on a clean WordPress |
| **Release candidate 1.0.0** (supersedes the rows above) | `composer build:zip` | `dist/publishguard-1.0.0.zip`, SHA-256 `6abb9409e67c68cbe6ce42fbd44a8d3c321706d6424ddcf0dd37d3c4d33e4082` | 2026-12-18, plugin tree of commit `899ea2c`: 66 files, 285,837 bytes uncompressed; reproducible; byte-identical to the source; no dev files, local paths or credentials; every PHP file lints. With 1.0.0 installed: smoke 21/21, media 53/53, content 37/37, publishing 93/93, admin 54/54, lifecycle 34/34, e2e 14/14, compat:old-php exit 0. Not installed on a clean WordPress; Plugin Check not run |
| Plugin Check | — | **not run** | download of WP-CLI and Plugin Check was not permitted in this session; see "Not run" |
| Independent review | `sprints/review.md` by a separate agent | see below | |
| Hand-made mutants | sprint evidence in docs/TASKS.md | all killed | sprint 9: 5/5 for the review fixes; uninstall guard removed in the installed copy: PHP 7.4 fatal (exit 255) and `compat:old-php` exit 1, i.e. killed (PHP 8.0/8.1 load the classes it reaches without a fatal); copy restored |

## Latency (T22 baseline)

Measured 2026-12-18 on the final code (linear `Domain\Text` scanner). `composer perf`: 2,000-word post with title, excerpt, category and tags; 30 iterations after one warm-up per run; three runs. The site has no image attachments, so the image rules return fail/not evaluated without reading files (the image path is measured by `smoke:media`).

| Measurement | Median ms (3 runs) | p95 ms (3 runs) | Queries |
|---|---|---|---|
| `Api::check()`, all rules disabled | 0.24 / 0.25 / 0.25 | 0.34 / 0.32 / 0.35 | 0 |
| `Api::check()`, all 12 rules at Block | 0.55 / 0.52 / 0.54 | 0.70 / 0.81 / 1.01 | 0 |
| REST publish, enforcement on (all rules Warn) | 14.41 / 15.91 / 19.14 | 17.40 / 24.09 / 39.37 | 51 |
| REST publish, enforcement off | 17.84 / 16.67 / 12.59 | 29.03 / 28.75 / 16.93 | 51 |

PublishGuard's own check costs about **0.5 ms and 0 queries** with every rule enabled. The difference between the two REST rows ranged from -3.4 to +6.6 ms across runs, so it is within this machine's noise and is not a measurement of PublishGuard. Peak memory 12 MiB for the whole script. No HTTP request was attempted; the transaction was confirmed open and rolled back. These are single-machine wall-clock numbers, comparable only with each other. (2026-12-17, before the scanner change: 0.45 ms with all rules; the REST rows were 15.55 and 13.50 ms with 50 queries.)

## Independent review (2026-12-17)

A separate agent reviewed the 0.7.0 working tree read-only with the prompt in `sprints/review.md`. It did not run the suites. It reported **no critical findings, 2 high, 3 medium and 8 low**. Both highs and two of the mediums are fixed. Nothing critical or high is open.

| # | Severity | Finding | Status | Evidence |
|---|---|---|---|---|
| 1 | High | Blocking a due scheduled post called `wp_update_post()`. In WP-Cron the current user is 0, so KSES stripped iframes, scripts and other markup from content, title and excerpt. | **Fixed**: a status-only update, as core's `wp_publish_post()` does (row update, cache clean, `transition_post_status`). | `smoke:publishing` "cron with no user (KSES active): … byte-identical"; mutant restoring `wp_update_post()` killed |
| 2 | High | Category and tag IDs that do not exist counted towards `categories_required`/`tags_required`, while core drops them: the post published with no category. Same for category names in `tax_input`. | **Fixed**: `ContextFactory::term_list()` mirrors core (existence check per taxonomy; `intval` for hierarchical core input). | 5 checks in `smoke:publishing` (REST, `post_category`, `tax_input` names, no default-category fallback, preview); mutants killed |
| 3 | Medium | Content over about 1 MB in a comment or script block hit the PCRE backtrack limit, so content rules became "not evaluated" (a warning under the default policy). | **Fixed**: linear scanner in `Domain\Text`. | `TextTest` large-input cases; `composer perf` rerun 2026-12-18 |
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
| Medium (test harness) | `composer compat:old-php` **always exited 0**: `PIPESTATUS` was read after a command substitution, so it held `tail`'s status, not PHP's. A fatal on old PHP showed up only in the printed line. | PHP's exit status is captured directly, and the success line "no fatal; settings unchanged" is required. | Run with the database stopped: exit 1 (before the fix: 0); guard-removal mutant: exit 1 |

## Supported paths (proof)
- Blocked on publish/schedule: block editor and REST (422, nothing saved), classic editor (kept as draft with notice), `wp_insert_post`/`wp_update_post` including Quick/Bulk Edit, XML-RPC and WP-CLI (kept non-public with stored notice), scheduled publication (moved to draft). Evidence: `smoke:publishing`, `test:e2e`.
- Never blocked: drafts, pending, private, autosaves, revisions, edits to published posts.
- Unsupported, with user consequences: docs/ENFORCEMENT.md "Not covered".

## Not run, or untested (no claim is made for these)
- **Plugin Check** (static and runtime). Runtime checks would also create temporary tables and an object-cache drop-in on the site, so they need an owner-approved environment. To do before submission (sprint 10).
- Minimum versions: PHP 8.2/8.3 not run (only PHP 8.4.21). WordPress minimum raised to 7.2, the tested version (2026-12-18).
- MySQL 8 and other database servers; multisite (no network install available); Windows/macOS servers.
- Screen readers (NVDA/VoiceOver), RTL, mobile editor, browsers other than Chromium.
- Install of the candidate ZIP on a clean WordPress (no second WordPress allowed); the ZIP was checked by contents, lint and byte comparison with the source.
- Persistent object cache (Redis/Memcached).
- WP-Cron spawned over HTTP (the scheduled hook is fired directly).
