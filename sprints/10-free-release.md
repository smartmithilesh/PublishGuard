# Sprint 10: Free Release

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 62–65 · PG-013.
Read specifically: RELEASE_CHECKLIST, SOURCES, SECURITY. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Prepare Free release candidate only; check latest official directory rules, name/slug approval status, licenses and assets, readme contributors/stable tag/tested up to actual tested version, source/build instructions, translation catalog and truthful support docs. Package single plugin root without development files, inspect ZIP, install on clean local WP and run smoke upgrade/uninstall. Generate SHA256 and release checklist. Prepare submission description, screenshots from working plugin and reviewer response template. Do not submit/push/publish without owner approval.

## Acceptance gate
Installable verified Free artifact with no locked premium code, no secrets, truthful compatibility/limitations, test record. Owner approves submission; review timeline not guaranteed.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
