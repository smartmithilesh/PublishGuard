# Sprint 02: Engine

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 8–13 · PG-004.
Read specifically: PRODUCT_SPEC, ARCHITECTURE, TEST_PLAN. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Implement immutable context and result contracts, action/outcome enums or validated constants, extensible registry with duplicate-ID rejection, policy evaluation, settings validation, global enforcement override, applicability and unknown policy. Keep engine independent of WordPress persistence and UI; use explicit presence flags for proposed data and request-scoped caching. Document extension hooks, schema version and examples. Return structured results; do not write post status or call external services in rules.

## Acceptance gate
Unit tests for no rules, duplicate IDs, mixed results, every action, global modes, unknown/not-applicable, malformed configuration, and stable message codes. No change to real publication yet.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
