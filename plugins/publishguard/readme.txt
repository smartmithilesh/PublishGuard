=== PublishGuard ===
Tags: editorial, publishing, featured image
Requires at least: 6.7
Requires PHP: 8.2
Stable tag: 0.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Development build only. Not for public distribution.

== Description ==
PublishGuard is planned as a configurable publishing quality control plugin.

This development build contains the plugin foundation, the validation engine
and twelve rules: featured image (set, minimum dimensions, maximum file size,
allowed formats, alt text) and content (title, content, minimum word count,
categories, tags, excerpt, valid author). It includes settings storage with every rule disabled by
default, a settings screen under Settings > PublishGuard, and the
rule/decision engine.

Enabled rules are checked when a post is published or scheduled, from the
block editor, the REST API, the classic editor, Quick and Bulk Edit,
programmatic saves and scheduled publication. A blocked publish from the
block editor or REST API is refused with an explanation and nothing is saved.
Other paths save the post as a draft (or keep it pending or private), keep its
content and show the reasons on the edit screen. Drafts, autosaves and edits
to posts that are already published are never blocked. Every rule is disabled
by default. Administrators choose post types, a global mode, what happens when
a check cannot be evaluated, and Disabled, Warn or Block with its limits for
each rule under Settings > PublishGuard.

While writing, the block editor shows a PublishGuard checklist in the
document sidebar and in the pre-publish panel. It checks the unsaved title,
content, excerpt, featured image, author, categories and tags a moment after
typing stops, and says in words what will block or warn. The classic editor
shows the same checklist for the last saved version in a "PublishGuard
checks" box. The checklist is advice; the check on Publish is final. Saving
a draft is never blocked.

Image checks read only WordPress attachment data and, when the original file
is inside the uploads directory on this server, its size and content type.
Files are never modified, compressed or fetched over the network.

Content checks read the saved markup only: shortcodes are not run, blocks are
not rendered and no content filters are applied. Word counts are approximate
for languages written without spaces (see the FAQ).

The plugin makes no external network requests and loads nothing on the site
front end. Its only script loads in the block editor for enabled post types.
The script's source is in assets/src in the plugin; the built file in
assets/build is made with @wordpress/scripts (npm run build in the
development repository).

== Frequently Asked Questions ==
= What happens to my settings when I deactivate or delete the plugin? =
Deactivating keeps all settings. Deleting the plugin also keeps them unless a
site administrator has explicitly opted in to data removal.

= Which publishing paths are checked? =
The block editor and REST API, the classic editor, Quick Edit, Bulk Edit,
wp_insert_post() and wp_update_post() callers (including XML-RPC and WP-CLI)
and scheduled posts when they become due. A direct call to wp_publish_post()
by another plugin and direct database writes cannot be checked; developers can
call PublishGuard\Publishing\Api::check() first. Details: docs/ENFORCEMENT.md
in the development repository.

= How are words counted? =
Tags, block comments, scripts and shortcode tags are removed and entities
decoded. A word is a run of letters, marks and digits, which may contain an
apostrophe, hyphen or period. Each Chinese character and each Japanese kana
counts as one word. Thai, Lao, Khmer and Myanmar text, which is written
without spaces, is undercounted. Text produced by shortcodes or dynamic blocks
is not counted. Numbers count as words; punctuation and emoji do not.

== Changelog ==
= 0.8.0 =
* Fix: a scheduled post that is blocked when due keeps its content exactly
  (it was re-saved through content filters, which could strip markup).
* Fix: category and tag IDs that do not exist no longer count towards the
  category and tag rules.
* Fix: very large HTML comments or script blocks no longer turn content
  rules into warnings.
* Fix: deleting the plugin on PHP older than 8.2 no longer fails.
* The editor checklist no longer re-reads the whole post on every keystroke.
* The checklist preview refuses other authors and private images the user
  cannot read.

= 0.7.0 =
* Editor checklist: block editor sidebar and pre-publish panel checking the
  unsaved post, and a checklist box in the classic editor. Text, not colour,
  says what blocks or warns.
* Fix: an existing post with only the default category no longer passes the
  categories rule when the default category does not count.

= 0.6.0 =
* Settings screen: post types, global mode, unknown-fact policy, per-rule
  action and limits with units, data removal on uninstall, reset with
  confirmation, policy summary and contextual help. Invalid input is
  rejected with the field named and nothing is saved.

= 0.5.0 =
* Enforcement: enabled rules are checked when a post is published or
  scheduled. REST and block editor saves are refused before anything is
  written; classic, Quick/Bulk Edit and programmatic saves fall back to draft
  with a notice on the edit screen; scheduled posts that became invalid are
  moved to draft instead of being published.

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
