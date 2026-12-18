=== PublishGuard ===
Tags: editorial, publishing, checklist, featured image, workflow
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publishing checks for posts: featured image, title, word count, categories, tags, excerpt and author. Warn about problems or block publishing.

== Description ==
PublishGuard checks a post when it is published or scheduled and stops
incomplete posts from going live. You choose which checks run, for which post
types, and whether each one only warns or blocks publishing.

Every check is off until you turn it on under Settings > PublishGuard.

= Checks =
* Featured image: set, minimum width and height, maximum file size, allowed
  formats (JPEG, PNG, WebP, AVIF; GIF optional) and alt text.
* Title is not empty.
* Content is not empty, and has a minimum number of words.
* At least one category (the default category can be made not to count) and
  at least one tag.
* A hand-written excerpt.
* The author is an existing user of the site.

Each check can be Disabled, Warn or Block, with its own limits. A global mode
can turn every check into a warning, or switch all checks off, for example
during an import.

= Where checks run =
* Block editor and REST API: a blocked publish is refused with the reasons,
  and nothing is saved.
* Classic editor, Quick Edit, Bulk Edit, and code that calls wp_insert_post()
  or wp_update_post() (including XML-RPC and WP-CLI): the post is kept as a
  draft (or stays pending or private) with its content, and the reasons are
  shown on the edit screen.
* Scheduled posts are checked when scheduled and again when due. A post that
  became incomplete is moved to draft instead of being published.

Drafts, autosaves, revisions and edits to posts that are already published
are never blocked. A warning never blocks.

= While writing =
The block editor shows a PublishGuard checklist in the document sidebar and
in the pre-publish panel. It checks the unsaved post a moment after typing
stops and says in words what will block or warn. The classic editor shows
the checklist for the last saved version in a "PublishGuard checks" box. The
checklist is advice; the check on Publish is final.

= Limitations =
* A direct call to wp_publish_post() by another plugin, and direct database
  writes, are not checked. Developers can call
  PublishGuard\Publishing\Api::check() before publishing.
* Content checks read the saved markup. Shortcodes are not run and blocks are
  not rendered, so text they would produce is not counted.
* Word counts are approximate for languages written without spaces (see the
  FAQ).
* Image checks read WordPress attachment data and, when the original file is
  in the uploads folder on this server, its size and type. For images stored
  elsewhere (for example offloaded to a CDN) some checks cannot be made; you
  choose whether that warns or blocks.
* Tested with WordPress 7.2 on PHP 8.4, single site. Multisite has not been
  tested.

= Privacy =
PublishGuard makes no network requests, sends no data anywhere and adds
nothing to the front end of the site. It stores its settings in one option
and, when a publish was stopped, the reasons in post meta on that post.

= Source code =
The editor script's source is included in the plugin (assets/src). The full
development repository, with tests and build tools, is public:
https://github.com/smartmithilesh/PublishGuard

To rebuild assets/build: install Node.js 20, then run `npm install` and
`npm run build` in the repository (@wordpress/scripts 35.0.0).

== Installation ==
1. Install and activate the plugin.
2. Go to Settings > PublishGuard.
3. Choose the post types to check (posts by default).
4. Set each check to Warn or Block and adjust its limits.
5. Save. Checks apply from the next publish or schedule.

== Frequently Asked Questions ==
= Will it block edits to my published posts? =
No. Posts that are already published can be edited freely. Checks run only
when a post is published or scheduled.

= What happens to my settings when I deactivate or delete the plugin? =
Deactivating keeps all settings. Deleting the plugin also keeps them unless a
site administrator has opted in to data removal on the settings screen.

= Can a check be skipped for one post? =
Not in this version. Set the check to Warn instead of Block, or switch the
global mode to warnings while you publish.

= How are words counted? =
Tags, block comments, scripts and shortcode tags are removed and entities
decoded. A word is a run of letters, marks and digits, which may contain an
apostrophe, hyphen or period. Each Chinese character and each Japanese kana
counts as one word. Thai, Lao, Khmer and Myanmar text, which is written
without spaces, is undercounted. Numbers count as words; punctuation and
emoji do not.

= Does it work with custom post types? =
Yes, for post types with an admin screen. Checks a post type cannot use (for
example image checks when it has no featured image support) are skipped.

== Changelog ==
= 1.0.0 =
* First public release: featured image and content checks with Disabled,
  Warn or Block per check; enforcement in the block editor, REST API, classic
  editor, Quick and Bulk Edit, programmatic saves and scheduled posts; and an
  editor checklist.
