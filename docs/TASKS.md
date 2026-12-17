# Task tracker
Status notation: [ ] not started; [x] evidenced complete. Starter scaffold exists, all functional work pending. Record owner, commit, test evidence and date as tasks complete.

- [ ] PG-001 Name/domain/trademark preliminary review and 10 interviews; 3 credible purchase signals.
  - 2026-12-17: interview script, competitor table and name/domain checklist prepared in docs/MARKET_VALIDATION.md. **Owner action**: no interviews or checks have been run; demand checkpoint not passed.
- [ ] PG-002 Confirm stack, Docker boot, plugin activation and Git branch; record versions.
  - 2026-12-17: Docker replaced by the existing XAMPP install (owner decision, docs/DECISIONS.md). Stack and versions recorded in docs/ENVIRONMENT.md: WP 7.2, PHP-FPM 8.4.21, MariaDB 10.4.32, Composer 2.8.12. Plugin activation verified by `composer smoke:lifecycle` (26/26 ok). Git: repository initialized 2026-12-17; baseline commit `f3d9562` on `main` = original kit; sprint 1 work on `feature/sprint-01`.
- [ ] PG-003 Bootstrap, settings repository, unit harness, CI tests; T01.
  - 2026-12-17 local evidence, all with `/opt/php-8.4.21/bin/php` 8.4.21: `composer validate --strict` ok; `composer audit` no advisories; `composer lint` 16 files, 0 failures; `composer standards` (WPCS 3.4.1) 9 files, 0 errors/warnings; `composer test` OK (53 tests, 127 assertions); 4/4 hand-made mutants killed; `composer smoke` 12/12 ok; `composer smoke:lifecycle` 26/26 ok (T01: activation no output, disabled defaults, deactivate preserves, uninstall keeps without opt-in and deletes only with it); before/after DB checksum of `active_plugins` and PublishGuard options identical; HTTP: front page 200 with no plugin output, settings URL logged-out 302 to login.
  - **Remaining**: first GitHub Actions run of the updated workflow (not pushed; no remote). Logged-in browser check of Settings > PublishGuard by the owner.
- [ ] PG-004 Context/registry/decision contract; T02/T03.
  - 2026-12-17 (branch `feature/sprint-02`): pure engine in `src/Domain` (immutable context with field provenance, rule results with stable codes, typed parameters, registry with duplicate rejection, validator with transition/post-type gating, action/unknown-policy/global-mode mapping, failure containment, request cache) and `Engine` WordPress glue with three hooks; contract in docs/EXTENDING.md. Evidence with PHP 8.4.21: `composer check` exit 0 (WPCS clean; PHPUnit OK, 185 tests, 540 assertions; covers no rules, duplicate IDs, mixed results, every action × outcome × unknown policy, global modes, unknown/not-applicable, malformed configuration and stable message codes); 7/7 validator mutants killed; `composer smoke` 20/20 incl. 7 engine checks in WordPress 7.2 with zero DB writes; `composer smoke:lifecycle` 33/33 with identical before/after DB state. T03 covered at engine level; T02 needs the rules (sprints 3–4). No change to real publication.
  - **Remaining**: owner review and merge; first CI run (no remote). Started before the PG-001 demand checkpoint at the owner's request.
- [ ] PG-005 Image rules R01–R05; T04.
  - 2026-12-17 (branch `feature/sprint-03`): rules `featured_image`, `image_dimensions`, `image_file_size`, `image_format`, `image_alt` registered as core rules (disabled by default); `Media\AttachmentFactsResolver` over an `AttachmentStore` interface with `WordPressAttachmentStore` (core attachment APIs; reads only size/dimensions/content type of the original file inside uploads; no path/URL input, no network, no writes); `AttachmentFacts::$file_mime`; fixture images in `tests/fixtures/images`. Evidence with PHP 8.4.21: `composer check` exit 0 (validate ok; lint 59 files, 0 failures; WPCS 40 files clean; PHPUnit OK, 249 tests, 843 assertions); `composer audit` no advisories; 15/15 hand-made mutants killed (boundaries, KiB, rounding, alt classes, content check, GIF default, deleted handling, scaled originals, offload mapping, and in real WP: uploads containment, stream wrappers, original_image); `composer smoke:media` 43/43 (7 engine + 27 media scenarios + guards: zero DB writes, zero HTTP attempts, cleanup verified, no PHP errors from plugin files); `composer smoke:lifecycle` 15/15; full DB snapshot before/after: every table identical except `wp_options`, where only PublishGuard's two rows were re-created by the lifecycle uninstall/restore (same names, values, autoload; new option_id). `validate-kit.py` PASS. Acceptance gate items: absent/valid/deleted attachment, exact boundary ±1, alt whitespace, unsupported type, unknown offloaded size, disabled rules — covered in unit and real-WP suites; no remote access.
  - **Remaining**: owner review and merge. `composer smoke` (read-only suite) reports 1 failure only because PublishGuard is currently inactive on the development site (deactivated in wp-admin at 16:21); reactivate to run its settings-screen checks. Upload-path coverage (`wp_insert_attachment` / metadata generation) waits for the sprint 5 integration suite. Rules not yet called from publishing (PG-007). Decorative-image alt exception not implemented.
- [ ] PG-006 Content rules R06–R10; boundary checks.
- [ ] PG-007 REST/core/classic pre-publication adapters; T05–T10; prove no public side effects.
- [ ] PG-008 Scheduled/other pathway research and integration; T11/T12; documented limits.
- [ ] PG-009 Settings UI, types/global override; T13–T15.
- [ ] PG-010 Editor preview and notices; T23.
- [ ] PG-011 SEO adapter design and test fixtures; T16; Pro only.
- [ ] PG-012 Security/performance/compatibility run; T14/T15/T22.
- [ ] PG-013 Free packaging, directory submission checklist, review response.
- [ ] PG-014 Pro dependency, profiles, declarative rules; T17.
- [ ] PG-015 Audit/retention/export; T18/T19.
- [ ] PG-016 Reports if time allows; otherwise backlog.
- [ ] PG-017 Pricing/site/checkout policy and gateway approval; budget checkpoint.
- [ ] PG-018 Secure platform payments/licensing/updates; T20/T21.
- [ ] PG-019 Beta, backups, restore, release and monitoring; T24.
- [ ] PG-020 Post-launch reviews, docs and support.

Use PR template: scope, tests run/results, security impact, migration/rollback, limitations, next task.
