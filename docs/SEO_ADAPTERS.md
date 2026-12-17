# SEO adapters (R13, PG-011): compatibility report and Pro design

Status: **design and contract fixtures only**. No adapter code exists. The adapters belong to PublishGuard Pro (`plugins/publishguard-pro`, sprint 11); nothing SEO-specific is in Free, locked or otherwise. Fixtures: `tests/fixtures/seo/contract.json`, checked by `tests/Unit/Integrations/SeoAdapterContractTest.php`.

## Versions read and what was (not) tested

| Plugin | Version read | Source | SHA-256 of ZIP | Installed? | Run? |
|---|---|---|---|---|---|
| Yoast SEO (`wordpress-seo/wp-seo.php`) | 29.1 | downloads.wordpress.org, latest stable on 2026-12-17 | `7fbb05fc…cdc07` | no | **untested** |
| Rank Math SEO (`seo-by-rank-math/rank-math.php`) | 1.0.285 | same | `ff732a4a…dbbc4` | no | **untested** |
| All in One SEO (`all-in-one-seo-pack/all_in_one_seo_pack.php`) | 5.0.6.2 | same | `9ffb7315…13a29` | no | **untested** |

The ZIPs were downloaded to a scratch directory and read as source; they were not installed on the development site (owner rule: no unrelated plugins) and no code from them was executed. Every statement below comes from reading that source. It has **not** been observed in a running editor. Full hashes are in the fixture file. Premium editions (Yoast Premium, Rank Math Pro, AIOSEO Pro) were not read.

## Where each plugin stores the fields

| Field | Yoast 29.1 | Rank Math 1.0.285 | AIOSEO 5.0.6.2 |
|---|---|---|---|
| SEO title | post meta `_yoast_wpseo_title` | post meta `rank_math_title` | table `{prefix}aioseo_posts.title`, mirrored to `_aioseo_title` |
| Meta description | `_yoast_wpseo_metadesc` | `rank_math_description` | `aioseo_posts.description`, mirrored to `_aioseo_description` |
| Focus keyword | `_yoast_wpseo_focuskw` | `rank_math_focus_keyword` (comma-separated; first is the focus keyword) | `aioseo_posts.focus_keyword` (older rows: `keyphrases` JSON), mirrored to `_aioseo_focus_keyword` |
| Noindex | `_yoast_wpseo_meta-robots-noindex`: `0` type default, `1` noindex, `2` index | `rank_math_robots` array; empty means type default | `robots_default` = 1 means type default; else `robots_noindex` |
| Replacement variables | `%%title%%`, `%%sep%%` … | `%title%`, `%excerpt%` … | `#post_title`, `#separator_sa` … |

## Explicit versus computed values

When a field is empty, each plugin computes the output from per-type templates in its own settings (Yoast `wpseo_titles[title-post]` defaults to `%%title%% %%page%% %%sep%% %%sitename%%` and `metadesc-post` to empty; Rank Math `pt_post_description` defaults to `%excerpt%`; AIOSEO's post description defaults to `#post_excerpt`, or `#post_content` for types without excerpts). A field can also hold a template typed by the user.

PublishGuard **checks only what is stored on the post**, in four states:
- `explicit`: non-empty text with no replacement variables. Length checks are exact.
- `template`: contains the vendor's variables. The rule knows the field was set, but not the output text, so length checks return NOT_EVALUATED.
- `absent`: empty, or only whitespace/NBSP/zero-width characters. The vendor will compute something; PublishGuard never claims what, and never says a description "will be generated".
- `unknown`: no adapter can answer (see below).

Computing the vendor's output (Yoast `YoastSEO()->meta->for_post()`, Rank Math's `Paper`, AIOSEO `aioseo()->meta->description`) is **out of scope**. Those APIs read the saved post rather than the proposed one, run shortcodes and filters, and change between versions.

## Is the editor's data available when publishing? (the key finding)

| Path | Yoast | Rank Math | AIOSEO |
|---|---|---|---|
| Block editor (default) | Hidden meta-box inputs, posted **after** the core REST save in the meta-box request | Separate `POST rankmath/v1/updateMeta`, sent **while** the post saves (not ordered with it) | Hidden JSON field `aioseo-post-settings`, posted **after** the core REST save in the meta-box request |
| Block editor, Yoast filter `wpseo_disable_metabox_in_block_editor` = true | Fields are REST post meta, sent **in the same request** (`meta`) | — | — |
| Classic editor | In the same form POST (`yoast_wpseo_*`), saved by Yoast after the row is written | In the same POST (CMB2 fields) | In the same POST (JSON field + `aioseoPostSettingsNonce`) |
| REST API client | `meta` param if registered for the type | not settable through the core route | not settable through the core route |
| Scheduled publication (cron) | stored = final | stored = final | stored = final |

Consequences:
- **Block editor, default setup, all three plugins**: when PublishGuard validates the publish request, the SEO values the user just typed are not available. Only the last saved values can be read, and they may be stale. Blocking on them would wrongly stop a post that was just fixed, or let through a field the user just cleared. Each fact therefore carries `fresh`: it is `true` only at scheduled publication or when the value came in the same request, as with Yoast REST meta.
- **Classic editor**: the values are in `$_POST`, but in each vendor's internal, unversioned field format, under the vendor's nonce. The design does not parse them (`fresh` = false). This can be revisited per vendor with version-pinned tests.
- **Cron**: values are final, so enforcement is safe.

## Adapter contract (for Pro)

```php
namespace PublishGuardPro\Integrations\Seo;

interface SeoAdapter {
	/** Stable ID: 'yoast' | 'rankmath' | 'aioseo'. */
	public function id(): string;
	/** Active and loaded; must not fatal or autoload vendor classes when absent. */
	public function is_active(): bool;
	/** Installed vendor version, for the tested-version check. */
	public function version(): string;
	/**
	 * Facts for one validation: field => SeoFact (state, value, fresh).
	 * Reads stored data with get_post_meta() / $wpdb->prepare() (read-only),
	 * and proposed values only from the core REST request's registered meta.
	 */
	public function facts( \PublishGuard\Domain\ValidationContext $context, ?\WP_REST_Request $request ): array;
}
```

- Exactly one active adapter is used. With none, rules return NOT_EVALUATED `seo.no_adapter`. With two or more, `seo.multiple_vendors`. With a vendor version outside the tested list, `seo.untested_version`. Under the default unknown policy these are warnings.
- Facts are added through Free's `publishguard_validation_context` filter with `with_extra()`, as dotted extras such as `publishguard_pro.seo.description`, with provenance `proposed` (in this request), `stored` (fresh, at cron) or `unknown` (stale or unavailable).
- **No writes** to vendor meta, tables or options, and no network access. Vendor classes are never required for reading; meta keys and the table are read directly, and the table only after checking that it exists.

### Rules planned for Pro (R13)

| Rule | Passes when | Stale or unknown |
|---|---|---|
| `seo_description_set` (min/max length) | `explicit` with length in range; `template` passes "set" but NOT_EVALUATED on length | NOT_EVALUATED (warn by default) |
| `seo_focus_keyword_set` | `explicit` | NOT_EVALUATED |
| `seo_not_noindex` | noindex `explicit false` or `absent` (type default; reported as a detail) | NOT_EVALUATED |
| `seo_title_set` | `explicit` or `template` | NOT_EVALUATED |

Recommended defaults: Warn. Blocking is only reliable for scheduled posts and for REST meta. The settings screen must say so, and the docs must advise against the fail-closed unknown policy with SEO rules in the block editor: it would stop every block-editor publish.

### Free changes needed before sprint 11 (backlog, not done here)
1. The `publishguard_validation_context` filter gets only the context. To read Yoast's REST `meta` an adapter needs the request. Proposal: pass the `WP_REST_Request`, or `null`, as a second argument from `ContextFactory::from_rest()`. This is additive and backward compatible, and needs a contract test and an EXTENDING entry.
2. Advisory preview in the editor: the sidebar could read each vendor's editor store (unsaved values) and send them to the preview route as `extras`. Needs a Free preview parameter and a hook. It would make pre-publish warnings accurate even where enforcement cannot be.

## Test plan for sprint 11 (T16)

- **Unit**: every adapter passes all `contract.json` cases for its vendor, plus the three environment cases (none, conflict, untested version).
- **Integration**: on a disposable site, or a site the owner approves for temporarily installing each vendor at the pinned version:
  - missing, activated, deactivated mid-request, upgraded to an untested version, and two vendors at once: no fatal, correct codes;
  - block editor and classic editor, observed in a browser, to confirm the save-order findings above;
  - no change in vendor data, compared by a before/after checksum of the vendor's meta and table.
- **Untested until then**: everything in this document that depends on runtime behaviour.

## Integration backlog for Pro
- [ ] Free: second argument for `publishguard_validation_context` (request or null) with contract test.
- [ ] Pro: `SeoAdapter` interface, `SeoFact`, adapter registry with single-vendor selection and tested-version list.
- [ ] Pro: Yoast adapter (meta and REST meta), Rank Math adapter (meta), AIOSEO adapter (table via `$wpdb->prepare`, with the meta mirror as fallback).
- [ ] Pro: four rules above, default Warn, help text about stale data in the block editor.
- [ ] Free and Pro: optional editor-store reading for the preview (advisory only).
- [ ] Runtime verification in a browser per vendor; update the versions table.
