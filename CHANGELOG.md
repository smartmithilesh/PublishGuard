# Changelog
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
