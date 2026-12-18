# PublishGuard — instructions for Codex

## Mission
Build a reliable WordPress publishing quality-control product for all industries worldwide. Free + separately distributed Pro. User decisions: per-rule Disabled / Warning / Block; INR 5,000 initial cash cap; launch target 90 days; INR 5,000/month revenue target (not guaranteed). Prefer reliability, low maintenance and independent development over feature breadth.

## Required context
Read README.md, docs/PRODUCT_SPEC.md, docs/ARCHITECTURE.md, docs/SECURITY.md, docs/TEST_PLAN.md, docs/TASKS.md and the active sprint before editing. Consult docs/SOURCES.md for authoritative references and verify current versions/hook semantics rather than guessing. Keep this file concise and put implementation decisions in docs/DECISIONS.md.

## Working agreement
- Inspect git status and existing code; do not overwrite user changes. Propose a plan and acceptance criteria before significant edits. Ask before changing architecture, spending money, transmitting private data, publishing, pushing or deploying.
- Work on one sprint or task at a time. Use small, reversible changes. No employer proprietary code, credentials, customer data or production access.
- PHP 8.2+ target; WordPress 7.2+ minimum (owner decision 2026-12-18, the only tested version), verify all minimum/current version combinations before release. Prefer native WordPress APIs, namespaces, WP coding standards and GPLv2-or-later. Internationalize human-facing strings; slug/text domain provisional.
- Free is fully functional without external requests or activation. Do not include locked Pro code in Free. Pro is a separate extension; no arbitrary executable rules, code downloads or automatic execution of remote code.
- Central validation engine; explicit proposed post context, per-path adapters, server enforcement before public transitions. Never assume REST and classic save ordering are the same. Do not claim universal interception or rely solely on save_post, JS, or post-save rollback. Test actual persistence and side effects.
- Default rules disabled; only selected post types. Draft/autosave/revisions never blocked. Warning never blocks. Existing published edits remain unrestricted by default. Document unsupported paths. No frontend assets, per-keystroke network requests or licensing checks during publication.
- Security: capabilities plus nonces for administrative mutations; sanitize/validate input, escape output, prepared SQL, least privilege; review docs/SECURITY.md.
- Use test fixtures only. Add meaningful tests for each change; never fabricate passing checks. Check PHP lint, PHPCS, PHPUnit/integration as available, Plugin Check before release. Report unrun checks and blockers.
- Update TASKS, CHANGELOG and decision log; summarize files, tests actually executed, remaining risks and next action. Mark a task done only with evidence.
