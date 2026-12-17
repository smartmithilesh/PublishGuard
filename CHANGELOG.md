# Changelog
## 0.1.0 — sprint 1 foundation (development build, unreleased)
- Plugin: PHP/WP requirement guard with admin notice; namespaced autoloader; activation/deactivation/upgrade lifecycle; versioned settings schema v1 with every rule disabled by default (read path fails open, write path atomic); read-only Settings > PublishGuard status screen and Plugins-screen Settings link; opt-in-only uninstall, multisite-aware.
- Tests: PHPUnit unit suite (settings schema, autoloader, header/readme consistency); WordPress smoke and lifecycle runner for the local install.
- Tooling: XAMPP PHP runner (`scripts/xampp-php`), plugin sync script, PHP-binary-aware lint, WPCS ruleset with prefixes/text domain, `composer check`, composer.lock; CI runs audit and unit tests.
- Environment: development moved to the existing XAMPP WordPress (docs/ENVIRONMENT.md); repository root denies HTTP access.

## 0.0.1 — starter kit
- Development scaffold, planning docs, prompts and initial tooling.
- No functional publishing validation or commerce implemented.
