=== PublishGuard ===
Tags: editorial, publishing, featured image
Requires at least: 6.7
Requires PHP: 8.2
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Development build only. Not for public distribution.

== Description ==
PublishGuard is planned as a configurable publishing quality control plugin.

This development build contains the plugin foundation, the validation engine
and twelve rules: featured image (set, minimum dimensions, maximum file size,
allowed formats, alt text) and content (title, content, minimum word count,
categories, tags, excerpt, valid author). It includes settings storage with every rule disabled by
default, a read-only status screen under Settings > PublishGuard, and the
rule/decision engine that later releases will call from publishing paths. The
engine is not yet connected to publishing, so nothing is checked or blocked.

Image checks read only WordPress attachment data and, when the original file
is inside the uploads directory on this server, its size and content type.
Files are never modified, compressed or fetched over the network.

Content checks read the saved markup only: shortcodes are not run, blocks are
not rendered and no content filters are applied. Word counts are approximate
for languages written without spaces (see the FAQ).

The plugin makes no external network requests and loads nothing on the site front end.

== Frequently Asked Questions ==
= What happens to my settings when I deactivate or delete the plugin? =
Deactivating keeps all settings. Deleting the plugin also keeps them unless a
site administrator has explicitly opted in to data removal.

= How are words counted? =
Tags, block comments, scripts and shortcode tags are removed and entities
decoded. A word is a run of letters, marks and digits, which may contain an
apostrophe, hyphen or period. Each Chinese character and each Japanese kana
counts as one word. Thai, Lao, Khmer and Myanmar text, which is written
without spaces, is undercounted. Text produced by shortcodes or dynamic blocks
is not counted. Numbers count as words; punctuation and emoji do not.

== Changelog ==
= 0.4.0 =
* Content rules: title, non-empty content, minimum word count, categories
  (the default category does not count unless allowed), tags, written excerpt
  and valid author. All disabled by default and not yet connected to
  publishing.

= 0.3.0 =
* Featured image rules: image set, minimum dimensions, maximum file size,
  allowed formats (content checked when the file is on this server) and alt
  text. All disabled by default and not yet connected to publishing.

= 0.2.0 =
* Validation engine: immutable validation context and rule results, rule
  registry, per-rule actions, unknown-fact policy and global mode. Not yet
  connected to publishing.

= 0.1.0 =
* Foundation: autoloader, activation/deactivation lifecycle, versioned settings
  schema with disabled-by-default rules, read-only status screen, opt-in uninstall.

= 0.0.1 =
* Development bootstrap.
