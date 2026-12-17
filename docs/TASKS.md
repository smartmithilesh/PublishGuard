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
- [ ] PG-005 Image rules R01–R05; T04.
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
