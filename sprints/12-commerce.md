# Sprint 12: Commerce

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 77–90 · PG-017–020.
Read specifically: ARCHITECTURE platform, BUSINESS, SECURITY, RELEASE_CHECKLIST. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Before coding confirm interest, gateway eligibility, domain/name, tax/refund and owner budget; compare custom PHP MVC vs affordable hosted checkout/licensing. Keep launch minimal. Build product site/docs/pricing, secure account workflow if necessary, hosted checkout, verified webhook, transactional order/license issuance, activate/validate/deactivate endpoints with cap/concurrency, authenticated downloads and Pro update metadata. Use integer minor currency units, gateway sandbox and no live charges. Expiry affects updates/support only; no remote publish calls. Build renewal reminders, backup restore and alerts. Document secrets, deployment checklist, privacy and cancellation. No purchase/deployment/payment activation without approval.

## Acceptance gate
Sandbox success/failure/replay/refund/amount mismatch verified; concurrency test, unauthorized download denied, offline policy unchanged; backup restore and clean ZIP upgrade tested. Reflect real gateway approval/status, no live deployment without owner approval. Provide manual launch checklist, actual test evidence, budget and known limits.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
