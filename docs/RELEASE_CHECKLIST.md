# WordPress.org Free release checklist
Do not submit the scaffold. Verify current directory guidelines and Plugin Check output.
- [ ] Verify name, trademark/slug, author account and contributor details; no implied affiliation.
- [ ] Free works without paid keys/trials, signup, remote calls or premium locked code. Pro separately distributed, GPL-compatible.
- [ ] GPLv2 or later notices and license included; all bundled code/data/assets compatible; dependency licenses and public source/build instructions documented.
- [ ] No obfuscation, remote executable code, intrusive upsells, tracking without explicit consent or external assets without justification.
- [ ] Headers and readme: accurate name, description, version/stable tag, tested-up-to actual tested version, minimum PHP/WP, license, text domain; contributors valid. Do not present placeholders or unverified compat.
- [ ] Describe actual supported editors, REST, scheduling and unsupported paths; explain rules/limitations, screenshots, FAQ, setup, privacy and external services (if any).
- [ ] Validate i18n, unique names/options, settings sanitization, capabilities/nonces, escaping and prepared SQL.
- [ ] Run Plugin Check, PHPCS, PHP lint, unit/integration tests, browser QA; address blockers and record versions/results.
- [ ] No frontend overhead, no unexpected data loss, correct deactivation/uninstall, multisite support claims tested.
- [ ] Build Free ZIP with single publishguard/ root, no .env, .git, tests, Pro, platform or dev-only vendor; include runtime assets and readable source/build instructions. Inspect ZIP contents and install on clean WP.
- [ ] Tag reviewed release, changelog/readme consistent; archive tested artifact hash. Do not push or submit without owner approval.
- [ ] Submit through https://wordpress.org/plugins/developers/add/; respond to review, use official SVN deployment process after acceptance, directory assets per guideline. No approval timeline promise.
- [ ] Re-test public build; support forum monitoring, security contact, update plan.
Pro release: separate ZIP, compatible Free dependency and Update URI, licensing outage tests, approved gateway and signed webhook tests, privacy/terms/refunds, secured package downloads and backup restore.

## Status 2026-12-18 (sprint 10, release candidate; details and blockers in docs/SUBMISSION.md)
| Item | Status |
|---|---|
| Name, slug, contributors | **Open**: no wordpress.org username yet; name/trademark check (PG-001) not done |
| Works without keys, remote calls, locked code | Done: no HTTP (asserted by suites), no Pro code in Free |
| GPL, licenses, source/build instructions | Done: LICENSE shipped, no bundled third-party code, readme "Source code" section links the public repository |
| No obfuscation, tracking, intrusive upsells, external assets | Done |
| Headers and readme accurate | Done except `Contributors` (missing); version 1.0.0, `Requires at least: 7.2` (tested version); `Tested up to: 7.2` = tested version; limits checked by `PluginMetadataTest` |
| Supported paths, limitations, FAQ, setup, privacy | Done in readme.txt |
| i18n, names, sanitization, capabilities, escaping, SQL | Done: sprint 9 review and suites; POT in `languages/` (176 entries) |
| Plugin Check, PHPCS, lint, tests, browser QA | PHPCS, lint, unit, WordPress suites and browser done (QA_REPORT). **Plugin Check not run** |
| Front end, data loss, deactivation/uninstall, multisite | Done for single site; multisite not tested and not claimed |
| ZIP built and inspected | Done (hash in QA_REPORT). **Install on a clean WordPress not run** |
| Tag, changelog, artifact hash | Hash recorded; tag waits for owner review |
| Submit, SVN, assets | Not started; needs owner approval |
