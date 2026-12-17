# Sprint 03: Images

**Paste this prompt into Codex from the repository root.**

Read AGENTS.md, README.md and all relevant docs. Work only on this sprint. Days 14–19 · PG-005.
Read specifically: PRODUCT_SPEC R01–R05, SECURITY, TEST_PLAN T02–T04. Inspect git status and existing implementation before edits. Present a short plan, risks, files and acceptance tests; wait for owner approval for major changes. Ask if prerequisites are missing.

## Implementation
Implement featured image presence, minimum dimensions, maximum bytes, MIME allowlist and alt text. Design testable attachment-facts resolver using WP attachment APIs and permitted local file properties. Do not fetch arbitrary URLs or accept path inputs. Distinguish deletion from offload, missing metadata, unreadable file, invalid mime and explicit clear. Use inclusive thresholds, KiB conversion, validated integer bounds, clear messages. Add fixture images with safe small sizes; never auto-compress or rewrite files.

## Acceptance gate
Unit and real-WP tests for absent/valid/deleted attachment, exact boundary and one unit above/below, alt whitespace, unsupported type, unknown offloaded size, disabled rules. No remote access or fatal warnings.

## Handoff
Run actual available commands; report command, exit status, versions, failures, unrun checks and reasons. Review diff for security/performance, update docs/TASKS.md, CHANGELOG.md and docs/DECISIONS.md, record test evidence and next suggestion. Do not claim production readiness or move to the next sprint without owner review. Do not push/deploy/purchase.
