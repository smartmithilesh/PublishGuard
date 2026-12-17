# Sprint 01: Foundation

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 1–7 · PG-001–003.
Read specifically: README, AGENTS, PRODUCT_SPEC, ARCHITECTURE, ROADMAP, TEST_PLAN. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Inspect current repository and tools. Confirm Docker Compose local-only environment, PHP and WordPress version assumptions. Record actual versions, bootstrap status, and dependency compatibility. Keep the development scaffold separate from production. Create namespaces/autoloader, activation/deactivation lifecycle, versioned settings schema and defaults, admin menu stub, uninstall opt-in policy, and pure unit-test harness with at least one meaningful assertion. Add PHPUnit CI command only after real tests exist. Set up integration-test plan with disposable WordPress DB, never production. Review composer lock and CI action version choices. Document interview questions and competitor validation; have owner perform external outreach and name checks before expenditures.

## Acceptance gate
Docker Compose starts and Free activates when available, no fatal; settings defaults disabled, deactivate preserves data; tests actually execute and lint/WPCS pass. Record blockers if tools unavailable. Owner confirms demand checkpoint before next phase.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
