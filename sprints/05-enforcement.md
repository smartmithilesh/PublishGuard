# Sprint 05: Enforcement

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 25–36 · PG-007–008.
Read specifically: ARCHITECTURE save paths, TEST_PLAN T05–T12, SECURITY. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Before coding, inspect actual WordPress source in supported versions for REST controller insert/update ordering, wp_insert_post_data, classic edit flow, cron publication, wp_publish_post, quick/bulk and programmatic paths. Produce hook/order matrix, incoming field sources, error contract and unsupported gaps. Implement REST pre-insert with effective proposed context and WP_Error before persistence when blocking. Implement classic/core adapter with safe nonpublic fallback only where proven and clear notices; do not return WP_Error from wp_insert_post_data. Never revert a public transition after side effects. Preserve drafts, no recursive saves. Prototype scheduled path separately; verify no publish events before validation and safe failed-due behaviour; if impossible mark unsupported instead of pretending. Include public API for cooperative programmatic callers. Run integration suite with disposable DB.

## Acceptance gate
Actual persisted status remains nonpublic for supported invalid transitions; valid posts publish; warning allows; verify publish hook/notification spies not triggered on blocked REST/cron; REST same-request image/terms/meta, explicit clears/partial updates tested. Autosave, revisions, existing published edit safe. Document quick/bulk/API/direct wp_publish_post and cron coverage or limitations. Stop and ask owner if core safety cannot be demonstrated.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
