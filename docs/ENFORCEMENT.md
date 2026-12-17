# Enforcement: save paths, hook order and limits (sprint 5)

Status: plugin 0.5.0. This page explains how PublishGuard stops an invalid post from becoming public. The analysis comes from WordPress 7.2 core source, checked by `composer smoke:publishing` on that version. It has not yet been checked on the minimum supported WordPress version (see "Not verified" below).

Code: `src/Publishing/Enforcer.php` (hooks), `ContextFactory.php` (what is validated), `Notices.php` (editor feedback), `Api.php` (cooperative callers).

## When a save is checked

All of these must be true:
- The requested status is `publish` or `future`.
- The previous status is not `publish`.
- The post type is in **enabled post types**.
- The global mode is not `off`.

In every other case the save passes through untouched. That includes drafts, pending, private, trash, autosaves, revisions, edits to published posts and unenabled types. Each save is validated once.

## Hook and order matrix

| Path | Callers | PublishGuard hook | Runs before | Blocked result |
|---|---|---|---|---|
| REST | Block editor, REST API clients | `rest_pre_insert_{type}` (priority 99), for every `show_in_rest` type | `wp_insert_post()` (the row write, `transition_post_status`, `publish_post`, `save_post`), then `handle_featured_media`, `handle_terms` and meta | `WP_Error` `publishguard_blocked`, HTTP 422. **Nothing is written** and no hook fires. The block editor shows the message. |
| Core | Classic editor (`edit_post`), Quick Edit, Bulk Edit, `wp_insert_post()`, `wp_update_post()`, XML-RPC, WP-CLI, importers | `wp_insert_post_data` (priority 99) | The row write and every transition and publish hook | The post is saved with a non-public status: its previous draft, pending or private status, otherwise `draft`. Content and fields are kept. For drafts the date floats and `post_name` stays empty, as core does. A blocked notice is stored in post meta. |
| Scheduled | WP-Cron `publish_future_post` | `publish_future_post` priority 5 | Core's `check_and_publish_future_post()` at priority 10 | The post is moved to `draft`, and core's handler is removed for this one event and restored afterwards. A notice is stored with source `cron`. If the move fails, the post stays `future` and core's handler is still skipped. |

Why `wp_insert_post_data` cannot return an error: core ignores errors from that filter. Returning a status keeps the save atomic. Content is never lost, and no public transition happens that would later have to be reverted.

## What is validated (field sources)

| Field | REST | Core / classic | Scheduled |
|---|---|---|---|
| Title, content, excerpt, author | Proposed if present in the prepared post, otherwise stored | Proposed (core has already merged stored values for updates) | Stored |
| Featured image | `featured_media` from the request (0 means cleared), otherwise stored | `_thumbnail_id` from postarr (≤ 0 means cleared), otherwise stored | Stored |
| Terms, every taxonomy of the type | Request `rest_base` list, otherwise stored | `tax_input` (only when the user can assign terms; strings are split like core), `post_category`, `tags_input`, otherwise stored | Stored |
| Default category | New post with no `categories` sent | New post, or `post_category` empty with no category `tax_input` | Default for `post` |
| Feature support | `get_all_post_type_supports()`; `thumbnail` also needs theme support | same | same |

New tag names typed in the same request are counted as terms: an existing name resolves to its ID, and a new name is kept as text. Only the first 200 bytes of a name are kept, cut on a UTF-8 character boundary.

An explicit empty list is respected. For example, REST `categories: []` removes every category, including the default one, because core assigns the default category and then the REST terms handler clears it. The context models this as proposed `[]` with no default category.

## Error contract (REST)

```json
{
  "code": "publishguard_blocked",
  "message": "PublishGuard stopped publishing: Add a title. Choose at least 1 category other than the default category.",
  "data": {
    "status": 422,
    "publishguard": {
      "allow": false,
      "policy_version": "d3c97625d8c1",
      "blockers": [ { "rule": "title_required", "outcome": "fail", "code": "title_required.missing", "message": "Add a title.", "details": {} } ],
      "warnings": []
    }
  }
}
```

The field contents:
- `code` and `rule` values are stable.
- Messages are translated, plain text, and capped at 300 characters.
- `details` are flat scalars, with no paths or private values.

Allowed saves add the same `publishguard` object to the REST response.

## Editor notices

Notices are stored in the post meta key `_publishguard_notice`:

```
{ blocked, kept, source, user, time, items[ { rule, code, message, severity } ] }
```

The record holds at most 20 items. It is shown on the post edit screen to users who can edit the post. Warnings are shown only to the user who saved and are cleared once shown. A blocked notice is cleared when the post is published, and the meta key is removed on uninstall.

## Editor preview (advisory, 0.7.0)

`POST /wp-json/publishguard/v1/preview` checks the editor's unsaved state and writes nothing. The block editor calls it as the user edits; the classic editor's meta box checks the saved version on page load. A preview can be stale or differ from the final state; only the checks above decide whether a post is published. Parameters: `post_id` (required), `status` (`publish` or `future`), `title`, `content`, `excerpt`, `author`, `featured_media`, `terms` (`{ rest_base: [ids] }`). Response: `{ applicable, skip_reason, allow, policy_version, counts{block,warn,pass,skip}, items[ {rule, label, status, outcome, code, message, details} ] }`. Requires `edit_post` on the post, a post type shown in REST, and the REST nonce for cookie authentication.

## Programmatic API

- `PublishGuard\Publishing\Api::check( array $postarr ): ValidationDecision`. It validates exactly what `wp_insert_post( $postarr )` would save, with `post_status` defaulting to `publish`, and writes nothing. An update merges the stored post the same way `wp_update_post()` does.
- Filter `publishguard_enforce` (bool `$enforce`, `ValidationContext $context`): return `false` to skip enforcement for one save. Use it for a trusted importer, and only for its own saves.

## Not covered (known limits)

| Gap | Why | Effect |
|---|---|---|
| Direct `wp_publish_post()` outside the cron event | Core updates the row with `$wpdb->update()` and has no pre-filter | The post publishes without a check. Callers should use `Api::check()` first. |
| Direct SQL, or plugins that write `wp_posts` themselves | No hook | Not checked |
| Custom REST controllers that do not call `rest_pre_insert_{type}` | No hook | They fall back to the core path if they use `wp_insert_post()` |
| Quick Edit, Bulk Edit, XML-RPC, WP-CLI | They use the core path, which cannot return an error | The post is kept as a draft and the stored notice is shown on the edit screen. The list table or CLI output does not say why. |
| Meta-based rules (SEO plugins) | No meta rule in Free | Pro adapters, designed in docs/SEO_ADAPTERS.md. In the block editor the vendors save SEO fields outside the publish request, so publish-time checks of them are advisory there |
| Stored notices inside the block editor | The block editor does not render `admin_notices` | A post moved to draft by the core or cron fallback shows no stored notice in the block editor; the sidebar checklist shows the current problems instead |

Core's autosave controller reuses `rest_pre_insert_{type}` but never checks its result for an error. If a WP_Error were returned, the autosave would be corrupted rather than refused, so PublishGuard skips `/autosaves` routes. The smoke suite checks this for a scheduled post.

## Evidence (WordPress 7.2, PHP 8.4.21, MariaDB 10.4.32)

`composer smoke:publishing` makes real saves on the development site inside one database transaction that is always rolled back:
- Statements that would end the transaction (DDL, COMMIT, LOCK) are replaced and reported as failures.
- HTTP and mail are blocked.
- A spy on `transition_post_status` records every move to `publish`.
- The scenarios cover REST, the classic editor, core, cron, autosave and revisions; see docs/TEST_PLAN.md.

Not verified:
- Minimum supported WordPress.
- Multisite.
- The Gutenberg plugin version.
- Third-party themes.
- MySQL 8.
- Real wp-admin browser flows (simulated through `edit_post()` here).
- Real WP-Cron spawning (the hook is fired directly).
