# QA report: PublishGuard Free 0.7.0 candidate (sprint 9, PG-012)

Date: 2026-12-17. Run by: coding agent on the owner's development machine. Owner review: **pending**.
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
| Composer validate, PHP lint, WPCS, unit tests | `scripts/xampp-php composer check` | exit 0 | lint 91 files, 0 failures; WPCS clean; PHPUnit OK, 404 tests, 1735 assertions |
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
| PHP below the minimum | `composer compat:old-php` | exit 0 | 7.4, 8.0, 8.1: main file and uninstall.php parse; uninstall (default and opted-in) has no fatal; settings unchanged |
| Latency | `composer perf` | see below | rolled back, HTTP blocked; checksums and rows unchanged |
| Front end | `curl` home and login page | 0 mentions of PublishGuard | no scripts, styles or markup |
| Plugin Check | — | **not run** | download of WP-CLI and Plugin Check was not permitted in this session; see "Not run" |
| Independent review | `sprints/review.md` by a separate agent | see below | |
| Hand-made mutants | sprint evidence in docs/TASKS.md | all killed | sprint 9: uninstall guard regression confirmed by removing the guard (fatal on PHP 7.4) |

## Latency (T22 baseline)

`composer perf`: 2,000-word post with title, excerpt, category and tags; 30 iterations after one warm-up. The site has no image attachments, so the image rules return fail/not evaluated without reading files (the image path is measured by `smoke:media`).

| Measurement | Median ms | p95 ms | Queries |
|---|---|---|---|
| `Api::check()`, all rules disabled | 0.23 | 0.30 | 0 |
| `Api::check()`, all 12 rules enabled | 0.45 | 0.54 | 0 |
| REST publish, enforcement on (all rules Warn) | 15.55 | 24.47 | 50 |
| REST publish, enforcement off | 13.50 | 17.34 | 50 |

PublishGuard adds about **2 ms and 0 queries** to a REST publish on this machine. Peak memory 12 MiB for the whole script. No HTTP request was attempted. These are single-machine wall-clock numbers, comparable only with each other.

## Defects found and fixed in sprint 9

| Severity | Defect | Fix | Regression test |
|---|---|---|---|
| Medium | On PHP below 8.2 (allowed by WordPress), deleting the inactive plugin ran `uninstall.php`, which loaded PHP 8.2 classes: parse error, and WordPress could not delete the plugin. | `uninstall.php` returns before loading classes when PHP < 8.2 and keeps data. | `PluginMetadataTest::test_uninstall_has_php_guard_matching_min_php`; `composer compat:old-php` |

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
