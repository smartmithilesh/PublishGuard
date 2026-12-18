# WordPress.org submission pack (Free)

Status 2026-12-18: **not ready to submit**. Prepared by the coding agent for the owner. Nothing has been submitted, and nothing may be without the owner's approval (AGENTS.md).

## Blockers (owner)
| # | Blocker | Why it blocks | Needed from |
|---|---|---|---|
| 1 | `Contributors:` is missing from readme.txt | It must list real wordpress.org usernames (case sensitive). The submitting account becomes the plugin owner. | Owner: wordpress.org username |
| 2 | Name and slug not cleared (PG-001) | Guideline 17: no trademark as the first term of the slug, no implied affiliation. The slug comes from the plugin name and cannot be changed after approval. | Owner: name/trademark/domain check, or a new name |
| 3 | `Requires at least: 6.7` is not tested | The release checklist forbids unverified compatibility claims. Only WordPress 7.2 was tested. | Owner: either allow a disposable WordPress 6.7 to test on, or raise the minimum to 7.2 |
| 4 | Plugin Check not run | AGENTS.md and the release checklist require it before release, and the directory review runs the same checks. | Owner: approve downloading WP-CLI and Plugin Check, and where to run its runtime checks (they add tables and an object-cache drop-in) |
| 5 | ZIP not installed on a clean WordPress | Sprint 10 gate: install, upgrade and uninstall the ZIP on a clean site. The owner's rule is no second WordPress and no new database. | Owner: allow a temporary clean install, or accept recording the step as not run |
| 6 | Screenshots | Optional for submission, but expected on the listing. They must come from the working plugin. | Owner: OK to capture from the dev site (no private posts shown) |
| 7 | Version number | 0.8.0 is a development number. A first public release is often 1.0.0. | Owner decision; changing it needs a rebuild and a new hash |

## What to submit
- **Form**: https://wordpress.org/plugins/developers/add/ (logged in as the owner's account).
- **File**: `dist/publishguard-<version>.zip` built by `composer build:zip` from the reviewed commit; record its SHA-256 in docs/QA_REPORT.md.
- **Plugin name**: as in the header, subject to blocker 2.
- **Description for the form** (the readme is what the reviewers read; this is the short pitch):

  > PublishGuard checks a post when it is published or scheduled and stops incomplete posts from going live. Site owners turn on the checks they want (featured image presence, size, format and alt text; title; content and minimum word count; categories; tags; excerpt; valid author) and set each to warn or block. It works in the block editor, REST API, classic editor, Quick/Bulk Edit, programmatic saves and scheduled publishing; drafts and edits to published posts are never blocked. It makes no external requests, has no front-end assets and stores only its settings and per-post notices. The editor script's source is included and the full repository with build tools is public on GitHub.

## Checked against the directory guidelines (pages last updated 2026-03-11)
| Guideline | Status |
|---|---|
| 1 GPL | GPLv2-or-later headers and LICENSE shipped; no third-party code bundled (WordPress packages are externals) |
| 4 Human-readable code, public source and build tools | `assets/src` shipped next to `assets/build`; readme "Source code" section links the public repository and gives the build command |
| 5 No trialware | Nothing locked or time-limited; no Pro code in Free |
| 7 No contact with external servers | No HTTP calls (blocked and asserted in the smoke, perf and media suites) |
| 8 No remote executable code / CDNs | None |
| 10 No front-end credits/links | Nothing loads on the front end (checked with `curl`) |
| 11 Admin notices limited and dismissible or self-dismissing | Requirements notice: administrators only, disappears when requirements are met. Blocked-publish notices: only on that post's edit screen |
| 12 Readme not spammy | 5 tags, no competitor names, no affiliate links |
| 13 Use bundled libraries | Only WordPress script packages, as externals |
| 15 Version consistency | Header, `VERSION`, `Stable tag` and newest changelog entry checked by `PluginMetadataTest` |
| 17 Trademarks | **Open** (blocker 2) |
| readme limits | Short description ≤ 150 characters, header Description < 140, `Tested up to` major.minor, readme < 10 KB: checked by `PluginMetadataTest` |

## Reviewer response template
Reply within the review email thread, from the submitting account.

> Hello, and thank you for the review.
>
> We have addressed each point:
> 1. **[Reviewer's point, quoted briefly]**: [what changed, with file and line], or [why the code is correct, with a link to the WordPress documentation].
> 2. …
>
> The updated ZIP (version [x.y.z], SHA-256 [hash]) has been uploaded. Every change was tested with [commands and results, e.g. PHPUnit, Plugin Check, our WordPress integration suites].
>
> Please let us know if anything else is needed.

Rules for answering: answer every point, change the version for each re-upload, never argue about a guideline, and keep a copy of each reply and ZIP hash in docs/QA_REPORT.md.

## After approval (not started)
SVN deployment per https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/ (trunk, then `tags/<version>`; `Stable tag` must match), directory assets (banner, icon, screenshots) in `/assets`, then re-test the public build, watch the support forum and publish a security contact.
