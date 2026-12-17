=== PublishGuard ===
Tags: editorial, publishing, featured image
Requires at least: 6.7
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Development build only. Not for public distribution.

== Description ==
PublishGuard is planned as a configurable publishing quality control plugin.

This development build contains the plugin foundation and the validation
engine: settings storage with every rule disabled by default, a read-only
status screen under Settings > PublishGuard, and the rule/decision engine that
later releases will call from publishing paths. No rules ship yet and nothing
is checked or blocked.

The plugin makes no external network requests and loads nothing on the site front end.

== Frequently Asked Questions ==
= What happens to my settings when I deactivate or delete the plugin? =
Deactivating keeps all settings. Deleting the plugin also keeps them unless a
site administrator has explicitly opted in to data removal.

== Changelog ==
= 0.2.0 =
* Validation engine: immutable validation context and rule results, rule
  registry, per-rule actions, unknown-fact policy and global mode. Not yet
  connected to publishing.

= 0.1.0 =
* Foundation: autoloader, activation/deactivation lifecycle, versioned settings
  schema with disabled-by-default rules, read-only status screen, opt-in uninstall.

= 0.0.1 =
* Development bootstrap.
