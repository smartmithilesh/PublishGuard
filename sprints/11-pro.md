# Sprint 11: Pro

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 66–76 · PG-014–016.
Read specifically: PRODUCT_SPEC R11–R18, ARCHITECTURE Pro, SECURITY. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Implement separate GPL-compatible Pro add-on, compatible Free dependency check and versioned extension contracts. Add deterministic per-post-type profiles, advanced image/ratio and declarative allowlisted field rules; only implement verified SEO adapters from sprint 8. Add audit schema migration, minimal event summary and capability-limited CSV safe export, retention and explicit override reason. Defer scheduled reports if needed. Define licensing interface with local test fake (not production access) and no impact on installed policy if expiry/outage. Never place paid code in Free.

## Acceptance gate
Free works independently; Pro disabled/missing version no fatal; profile precedence tested; audit dedup, retention, CSV injection, privacy and migrations tested. Pro ZIP separate, no operational license or report claims if deferred.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
