# Sprint 06: Admin

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 37–42 · PG-009.
Read specifically: PRODUCT_SPEC, SECURITY, TEST_PLAN T13–T15. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Build WordPress-native settings screen using Settings API: post type selection, global mode, per-rule action, typed parameters/units, unknown policy, validation/reset confirmation, contextual help. Persist canonical schema; reject invalid choices without silently losing saved settings. Capability and nonce checks, localized escaped labels, accessible controls. No upsell takeover, no frontend assets. Admin can view current policy summary.

## Acceptance gate
Authorized admin can configure all modes and save; editor/author/anonymous cannot change settings; invalid payload tested, settings roundtrip/migration safe. Keyboard and screen reader labels, no color-only feedback. No settings mutation on preview.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
