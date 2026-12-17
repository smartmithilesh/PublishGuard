# Sprint 08: Seo Adapters

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 50–53 · PG-011.
Read specifically: PRODUCT_SPEC R13, ARCHITECTURE, TEST_PLAN T16. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Research official supported integrations for Yoast, Rank Math and AIOSEO, exact installed versions and explicit/computed metadata. Design adapter interface and contract fixtures; implementation belongs exclusively in Pro, not locked Free code. Determine whether incoming editor data is available before publication and whether validation can safely enforce. Implement minimal adapter in Pro only if dependency ready, otherwise record design/tests for sprint 11. No direct edits to vendor plugin metadata, no network. Use NOT_EVALUATED for unknown data and optional warning.

## Acceptance gate
Compatibility report including tested versions or untested flags; plugin missing/deactivated does not fatal; no false claims about automatically generated SEO fields. Test fixtures and integration backlog ready for Pro.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
