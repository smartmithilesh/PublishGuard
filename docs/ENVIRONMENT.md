# Local development environment (recorded 2026-12-17)

Inspected on the owner's Linux Mint machine during sprint 1. Re-check after any XAMPP, PHP or WordPress upgrade and update this file.

## Stack
| Component | Recorded | How it was checked |
|---|---|---|
| OS kernel | Linux 5.15.0-139-generic (Linux Mint) | `uname -r` |
| XAMPP | XAMPP for Linux 8.1.25-0, Apache 2.4.58 | `/opt/lampp/lampp status`, HTTP `Server` header |
| PHP served by Apache | **PHP-FPM 8.4.21** at `/opt/php-8.4.21`, systemd unit `php-8.4.21-fpm`, listening on 127.0.0.1:9084, workers run as `daemon` | `/opt/lampp/etc/extra/httpd-xampp.conf` (`SetHandler proxy:fcgi://127.0.0.1:9084`), `X-Powered-By: PHP/8.4.21` |
| PHP CLI for tools/tests | `/opt/php-8.4.21/bin/php` 8.4.21 (NTS, OPcache), ini `/opt/php-8.4.21/etc/php.ini` + `conf.d/` | `scripts/xampp-php -v`, `--ini` |
| XAMPP bundled PHP | `/opt/lampp/bin/php` 8.1.25. Its Apache module is commented out. **Not used**: below the 8.2 minimum | `httpd-xampp.conf` |
| Other PHP on PATH | Herd Lite `~/.config/herd-lite/bin/php` 8.4.1 (first on PATH; sets `PHP_INI_SCAN_DIR`); `/usr/bin/php5.6`–`php8.1` with FPM services | `which php`, `systemctl` |
| Database | XAMPP MariaDB 10.4.32 on 127.0.0.1:3306 | `mysql --version`, smoke runner |
| Composer | 2.8.12, run through `scripts/xampp-php composer` | `composer --version` |
| WordPress | 7.2 at `/opt/lampp/htdocs/wordpress`, http://wordpress.local, single site, DB `wordpress_theme`, prefix `wp_`, `WP_DEBUG` false | `wp-includes/version.php`, `wp-config.php`, smoke runner |
| Active plugins at inspection | classic-editor, industrypress-toolkit, publishguard | `active_plugins` option (read-only query) |
| Active theme | industrypress | `template` option |
| Tools | git, rsync, make, python3 (+PyYAML) available; WP-CLI not installed | `which` |

Why `scripts/xampp-php` unsets `PHP_INI_SCAN_DIR`: the shell exports Herd Lite's scan dir. Unsetting it makes the CLI load the same ini files as the PHP-FPM pool.

## Dev dependency versions (composer.lock)
PHPUnit 9.6.39, PHP_CodeSniffer 3.13.6, WordPress Coding Standards 3.4.1, dealerdirect/phpcodesniffer-composer-installer 1.2.1. `composer audit`: no advisories on 2026-12-17. The lock resolves for PHP 8.2 (`config.platform.php = 8.2.0`) so CI's 8.2–8.4 matrix uses the same versions.

PHPUnit 9.6 is kept deliberately: the WordPress core test library used for the sprint 5 integration suite is built around PHPUnit 9 plus Yoast PHPUnit Polyfills. Re-evaluate in sprint 5.

## How the plugin reaches WordPress
`scripts/sync-plugin.sh` rsyncs `plugins/publishguard/` into `/opt/lampp/htdocs/wordpress/wp-content/plugins/publishguard/`, with `--delete` scoped to that folder and world-readable modes for the `daemon` FPM user. It refuses to write through a symlink. The copy that existed before sprint 1 was byte-identical to the kit; it is archived at `~/.local/share/publishguard-backups/wp-plugin-copy-2026-12-17.tar.gz`.

## Web exposure
- `/opt/lampp/htdocs/phptest` is the DocumentRoot of the `testphp.local` vhost, and Apache listens on all interfaces (`*:80`). This repository was therefore reachable over HTTP, LAN included. The root `.htaccess` (`Require all denied`) now returns 403. Verified: `README.md` 200 before, 403 after; other `phptest` content unaffected.
- The installed plugin's PHP files return an empty 200 when requested directly (the ABSPATH guard exits).

## Not verified
- The PHP-FPM log `/opt/php-8.4.21/var/log/php-fpm.log` is root-only and was not read. The Apache vhost error log showed no new lines during HTTP checks.
- Logged-in browser checks of Settings > PublishGuard (no credentials were used; the screen was rendered in-process by the smoke runner).
- The database `wordpress_test` belongs to another local site (testphp.local, WooCommerce). It is **not** a disposable test database and must never be used by tests.
