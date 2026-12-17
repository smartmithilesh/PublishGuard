# Product specification v1.0
## Objectives and scope
PublishGuard is a local WordPress publishing-policy engine for bloggers, agencies, newsrooms and businesses across industries. Reduce incomplete releases without replacing editorial approvals, SEO tools or media compression. Initial budget INR 5,000, 90-day launch target, first INR 5,000/month recurring revenue objective. Demand, name, pricing and directory acceptance remain unverified.

Personas: administrator sets policy; editor sees actionable failures and fixes them; author receives guidance; agency manages multiple independent installations; buyer purchases Pro updates/support. No cloud content sync.

## Functional requirements
IDs are permanent references for tasks and tests. Defaults: rules OFF, target post type posts only, enforcement enabled when selected, safe activation with no immediate retroactive changes. Pages/custom post types opt-in if supported; only applicable capabilities/features. Every rule offers disabled/warn/block, localized explanation, expected versus actual value when useful. Global mode normal/warnings-only/off overrides severity at runtime without mutating configuration. Use contextual help and examples rather than universal defaults.

| ID | Rule / scope | Free or Pro | Criteria |
|---|---|---|---|
| R01 | Featured image present | Free | Existing valid image attachment; thumbnail ID 0 or deleted fails |
| R02 | Image min dimensions | Free | Configured width AND height in px; inclusive; use original attachment metadata |
| R03 | Image max file size | Free | Byte threshold (KiB = 1024 bytes), exact comparison; unknown size policy |
| R04 | MIME allowlist | Free | Trusted attachment metadata, actual file check when local; no extension-only trust |
| R05 | Image alt text | Free | Non-whitespace alt; configurable on feature image, respect decorative-image exceptions if implemented |
| R06 | Title/content required | Free | Treat blank/whitespace and empty markup as empty |
| R07 | Word count minimum | Free | Define stripping blocks/HTML/shortcodes without executing them; Unicode caveat documented |
| R08 | Categories/tags | Free | Selected taxonomy count, configurable default category handling |
| R09 | Excerpt required | Free | Explicit excerpt, not auto-generated summary |
| R10 | Author required | Free | Existing valid user ID, only post types supporting author |
| R11 | Image exact ratio, max dimensions | Pro | Tolerance configurable; avoid floating point boundary errors |
| R12 | Per-type policy profiles | Pro | Deterministic precedence: specific type profile then default |
| R13 | SEO field checks | Pro | Optional adapters for Yoast, Rank Math, AIOSEO; distinguish stored explicit metadata vs computed defaults; never mutate vendor data |
| R14 | Advanced rules | Pro | Declarative, allowlisted field/operators; no PHP/eval or raw SQL |
| R15 | Audit & CSV | Pro | Failed rule IDs, actor, transition, timestamp, action; no content; configurable retention |
| R16 | Scheduled reports | Pro (post-launch if needed) | Weekly summary, site cron, opt-in recipient and retention; no external content |
| R17 | Capability-controlled override | Pro | Explicit single-attempt override with reason and audit; disabled by default; no blanket admin bypass |
| R18 | Licensing | Pro | Entitlement to updates/support; no remote calls during post save, no disabling previously installed validation on expiry |

## Status/enforcement contract
On transition from non-public to publish or future, validate proposed effective data. Draft/pending/private/trash saves, autosaves and revisions never blocked by default. Future creation and actual scheduled publication both checked. If due job fails, keep nonpublic (document safe status and rescheduling procedure), notify editor/admin in local UI, no automatic retry loop. Existing public posts stay editable by default; optionally warn about invalid content. Blocking an edit to an already-public post requires a tested pre-save rejection path; defer if unavailable. Warning always allows a supported publish path and supplies visible/structured feedback; background warnings may be recorded locally when no response channel exists. Global warning-only maps all blockers to warnings. Unknown facts (offloaded media, unavailable SEO data) return NOT_EVALUATED, show warning by default; require deliberately enabled fail-closed policy where predictable. Missing required data is FAIL, distinct from unknown. Rule inapplicability does not block. Never silently fall back to old saved metadata when an explicit incoming clear is present.

Admin screens: Settings > PublishGuard: status summary, post types, rule settings with units, global mode, reset (confirmation), save feedback, help. Editor checklist: pass/warn/block/not evaluated, clear fix suggestions, refresh, pre-publish confirmation for warnings if practical. Do not lock draft saving. Accessibility: keyboard, focus, screen reader notices, contrast, no color-only state. Classic editor fallback. No site frontend JS/CSS. Use native WP controls, original layout.

## Nonfunctional
Local data processing; Free no external network/telemetry. Aim p95 validation overhead <100ms on reference local fixture of 20 rules (measure separately from WP save; report hardware/fixture, no guarantee). Cache within request, never reuse across different proposed post contexts. Exclude full post scans on save. i18n, RTL, accessible UI, correct escaping. No database table for Free; preserve data by default; opt-in removal on uninstall. Support proposed WP 6.7 through current stable and PHP 8.2–8.4, verify actual compatible combinations. Multisite per-site settings, no global control initially. Direct SQL and third-party custom status workflows unsupported until tested.

## Acceptance and shipping
User can enable/disable a rule, save settings, publish a valid post, see warning on invalid post, prevent invalid new publication on supported paths, save drafts, use both editors. No data loss on block. All tests in TEST_PLAN; no critical/high findings; unsupported paths clearly disclosed. Pro is separate and GPL-compatible. Deactivation/expiry must not unexpectedly remove enforcement or destroy data. Payment, subscription and name checks are go/no-go gates; reports and extra adapters can slip if core validation is not stable.
