# Sprint 04: Content

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 20–24 · PG-006.
Read specifically: PRODUCT_SPEC R06–R10, ARCHITECTURE, TEST_PLAN. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Implement title, nonempty content, min words, taxonomy required, excerpt and author rules. Define Unicode tokenization and stripping block comments/HTML without shortcode execution. Respect supported post-type features and taxonomy applicability. Handle default category explicitly, explicit empty incoming terms vs saved terms. Validate parameter ranges. Avoid reading all posts or using expensive content filters.

## Acceptance gate
Tests for blank HTML, multibyte samples, threshold, empty and default taxonomy, unsupported type, deleted user and explicit empty values. Drafts unaffected. Document limitations of word counts.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
