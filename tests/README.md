# Tests

| Suite | Location | Needs | Command (XAMPP PHP) |
|---|---|---|---|
| Unit | `tests/Unit` | PHP 8.2+, `composer install` | `scripts/xampp-php composer test` |
| WordPress smoke | `tests/wordpress/smoke.php` | Local WordPress with the plugin synced | `scripts/xampp-php composer smoke` |
| WordPress lifecycle smoke | same, `--lifecycle` | as above; temporarily deactivates/reactivates PublishGuard and restores state | `scripts/xampp-php composer smoke:lifecycle` |

Unit tests are pure PHP: no WordPress functions, no database. The smoke runner loads the
real local WordPress (`PUBLISHGUARD_WP_PATH`, default `/opt/lampp/htdocs/wordpress`) and only
touches PublishGuard's own options and its own active/inactive state, which it restores.

The full WordPress integration suite (disposable database, core test library) is planned for
sprint 5; see docs/TEST_PLAN.md. Never point any test at a production site.
