# Sprint 07: Editor

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 43–49 · PG-010.
Read specifically: PRODUCT_SPEC, ARCHITECTURE REST/UI, TEST_PLAN T05–T08/T23. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Create Gutenberg sidebar/pre-publish checklist using supported WP packages and build dependencies. Implement authorized preview route with effective editor state, edit capability checks and nonce; debounce requests, cancel/ignore stale results. Display actionable outcomes, expected values and fix hints. Classic editor accessible notices/checklist. Do not block normal saving/autosave; preview is advisory and enforcement authoritative. Show real rejected publish response without false success. Add JS lint/build commands and document source.

## Acceptance gate
Both editors show correct pass/warn/block, draft still saves, simultaneous edits and stale preview safe, direct REST enforcement unchanged. Build assets available and editor-only. Test actual user interaction and keyboard navigation.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
