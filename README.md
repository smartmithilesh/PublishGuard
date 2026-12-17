# PublishGuard — development repository

A development repository and implementation brief, not a finished or installable commercial product. Sprint 1 (foundation: bootstrap, settings, lifecycle), sprint 2 (validation engine, docs/EXTENDING.md) sprint 3 (image rules R01–R05) sprint 4 (content rules R06–R10) and sprint 5 (enforcement on REST, classic/core and scheduled save paths, docs/ENFORCEMENT.md) and sprint 6 (editable Settings > PublishGuard screen) are implemented. Editor preview, Pro and commerce are delivered in later sprints.

## Local environment: existing XAMPP WordPress (Linux Mint)

Development uses the existing XAMPP stack and WordPress install. No Docker, no second WordPress, no new database. Details and recorded versions: [docs/ENVIRONMENT.md](docs/ENVIRONMENT.md).

| Piece | Value on this machine |
|---|---|
| WordPress | `/opt/lampp/htdocs/wordpress`, http://wordpress.local |
| PHP used by XAMPP Apache | PHP-FPM 8.4.21, CLI `/opt/php-8.4.21/bin/php` |
| Database | XAMPP MariaDB 10.4.32, WordPress' existing database |
| Plugin under test | copied to `wp-content/plugins/publishguard` by `scripts/sync-plugin.sh` |

`/opt/lampp/bin/php` is XAMPP's bundled PHP 8.1.25. Apache does not use it (its module is disabled in favour of PHP-FPM 8.4.21), and it is below the plugin's PHP 8.2 minimum, so do not use it here. `scripts/xampp-php` always runs the PHP Apache uses. Override it with `PUBLISHGUARD_PHP=/path/to/php`.

### First run
```bash
cd /opt/lampp/htdocs/phptest/PublishGuard-Starter-Kit
scripts/xampp-php -v                       # expect PHP 8.4.21
scripts/xampp-php composer install         # dev tools only (PHPUnit, PHPCS/WPCS); needs network
scripts/xampp-php composer check           # validate + lint + WPCS + unit tests
scripts/sync-plugin.sh                     # copy the plugin into the local WordPress
scripts/xampp-php composer smoke           # read-only checks against the local WordPress
```
Then activate **PublishGuard** in WordPress' Plugins screen if it is not active, and open Settings > PublishGuard.

### Daily workflow
```bash
# edit plugins/publishguard/...
scripts/xampp-php composer check
scripts/sync-plugin.sh                     # --dry-run to preview
scripts/xampp-php composer smoke
scripts/xampp-php composer smoke:lifecycle # optional: deactivate/activate/uninstall cycle, restores state
scripts/xampp-php composer smoke:media     # optional: image rule scenarios, no DB writes, HTTP blocked
scripts/xampp-php composer smoke:content   # optional: content rule scenarios, read-only, HTTP blocked
scripts/xampp-php composer smoke:publishing # optional: real saves on every save path, rolled back
scripts/xampp-php composer smoke:admin      # optional: settings screen roles/CSRF/invalid input, rolled back
```

Editor script (Node 20, npm 10; dev tools only, nothing from npm ships):
```bash
npm ci                                     # once; needs network
npm run build                              # plugins/publishguard/assets/src -> assets/build (commit the build)
npm run lint:js && npm run test:js         # ESLint (WordPress rules) and Jest
npm run test:e2e                           # real Chromium on http://wordpress.local; removes what it creates
```

| Command | What it does | Writes to WordPress? |
|---|---|---|
| `scripts/xampp-php composer lint` | `php -l` on every PHP file, using XAMPP's PHP | no |
| `scripts/xampp-php composer standards` | WordPress Coding Standards on plugin sources (`standards:fix` to auto-fix) | no |
| `scripts/xampp-php composer test` | PHPUnit unit suite: pure PHP, no WordPress, no database | no |
| `scripts/sync-plugin.sh` | rsync `plugins/publishguard/` into `wp-content/plugins/publishguard/` | plugin files only |
| `scripts/xampp-php composer smoke` | Loads the real WordPress and checks the installed plugin | no |
| `scripts/xampp-php composer smoke:media` | Engine checks plus image-rule scenarios through real core attachment APIs; works with PublishGuard inactive (classes only) | Nothing: attachments live in the in-process object cache, files in a temporary directory that is removed; asserts zero DB writes and zero HTTP |
| `scripts/xampp-php composer smoke:content` | Engine checks plus content-rule scenarios using the site's real post type features, taxonomies, default category and users; works with PublishGuard inactive | Nothing: read-only; asserts zero DB writes, zero HTTP and that no content filter or shortcode runs |
| `scripts/xampp-php composer smoke:publishing` | Real saves through REST, classic `edit_post()`, `wp_insert_post`/`wp_update_post`, the scheduled-publish hook and autosave; requires all tables InnoDB | Nothing kept: one transaction, always rolled back; statements that would commit are blocked; HTTP and mail blocked. AUTO_INCREMENT counters advance (IDs skipped) |
| `scripts/xampp-php composer smoke:admin` | Settings screen: roles, nonces, invalid and hostile input, round trip, reset, labels, escaping; creates temporary users | Nothing kept: one transaction, always rolled back; mail and HTTP blocked |
| `npm run test:e2e` | Browser test of both editors with the system Chromium; needs `title_required` and `categories_required` on Block | Temporary: a one-hour admin session, a category, a must-use plugin enabling the block editor for the test browser only, and the posts it creates; all removed and the admin's user meta restored afterwards |
| `scripts/xampp-php composer smoke:lifecycle` | Also deactivates, activates and uninstalls PublishGuard, then restores its original state | PublishGuard's own options and active state, restored afterwards |

### Rules for using the existing install
- Only `wp-content/plugins/publishguard` and PublishGuard's own options (`publishguard_settings`, `publishguard_version`) may change. WordPress core, themes, other plugins and existing content are off limits.
- The plugin is a copy, not a symlink: WordPress' Plugins > Delete on a symlinked plugin deletes through the link and would wipe this repository's source. Delete still removes the copy only, so re-sync afterwards.
- This repository sits inside the XAMPP web root (reachable as http://testphp.local/PublishGuard-Starter-Kit/). The root `.htaccess` denies all HTTP access so `vendor/` and any `.env` are never served. Moving the repository outside `htdocs` would be cleaner.
- Exception, for the length of `npm run test:e2e` only: a temporary must-use plugin, category, admin session and test posts, all removed by `tests/e2e/wp-helper.php end` (also safe to run by hand with the state file it printed).
- No disposable database is used (owner decision, sprint 5). Save-path tests run on this site inside a rolled-back transaction (`smoke:publishing`). The WordPress core PHPUnit library, which wipes its database, is not used; see docs/TEST_PLAN.md.

### Optional: Docker
`compose.yaml` and `.env.example` remain from the original kit as an alternative isolated environment. They are not used in the XAMPP setup and nothing here depends on them.

## Repository map
- AGENTS.md — repository-wide agent instructions.
- docs/ — product, architecture, extension contract (EXTENDING), roadmap, tracker, security, test plan, release checklist, decisions, environment, market validation, budget and references.
- sprints/ — 12 sequential implementation prompts + review prompt.
- plugins/publishguard/ — Free plugin (foundation only; not a release).
- plugins/publishguard-pro/ and platform/ — reserved directories, no commercial software yet.
- scripts/ — `xampp-php` (PHP/Composer runner), `sync-plugin.sh`, `lint.php`, `validate-kit.py`.
- tests/ — `Unit/` PHPUnit suite, `wordpress/` smoke runner for the local install.
- composer.json, phpunit.xml.dist, phpcs.xml.dist, .github/workflows/ci.yml — quality tooling.
- VALIDATION.md — original packaging validation record.

## Version control
Git was initialized on 2026-12-17. `main` starts with baseline commit `f3d9562`: the starter kit exactly as delivered (also archived in `~/.local/share/publishguard-backups/`). Each sprint is developed on its own branch (`feature/sprint-01`, ...) and reviewed with `git diff main`. No remote is configured. Do not commit `.env` or `vendor/`.

## Delivery strategy
Start with a single private Git repository, keep release artifacts separate, and split repositories later if useful. Do not submit this development build to WordPress.org. Use the release checklist and only package the Free plugin directory after implementation and review. Budget and timelines are planning targets, not guarantees.
