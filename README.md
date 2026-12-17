# PublishGuard — Codex development starter kit

A repository scaffold and implementation brief, not a finished or installable commercial product. Only the Free bootstrap exists; publishing rules, editor integration, Pro, commerce and automated tests must be implemented in the sprints.

## Quick start (Linux Mint + VS Code)
1. Extract this ZIP into a personal development directory (not a production WordPress tree). Install Git, VS Code, Docker Engine and Docker Compose v2 using trusted official installation instructions for your Mint/Ubuntu base version; follow Docker's Linux post-install guidance. Install PHP 8.2+ CLI and Composer 2 for host lint/tests, or arrange a development container. Check `git --version`, `docker version`, `docker compose version`, `php -v`, `composer --version`. Docker group membership grants root-equivalent access; do not grant it casually.
2. Open terminal inside the extracted root. Run:
   ```bash
   git init
   cp .env.example .env
   # Edit .env: choose unique local passwords; do not commit it.
   docker compose config --quiet
   docker compose up -d
   docker compose ps
   ```
3. Visit http://localhost:8087 (or your WP_PORT), complete WordPress setup using a local-only admin account. Activate the **PublishGuard** development bootstrap in Plugins. It deliberately has no validation logic. The database is not exposed to the host. Plugin sources are bind-mounted read-only inside the container; edit them on the host.
4. Run `composer install` (requires package-network access and PHP extensions per Composer). Commit the generated composer.lock after review. Then `composer validate --strict`, `composer lint`, `composer standards`. PHP scripts are linted; WordPress integration tests are a sprint deliverable.
5. Open the root: `code .`. In VS Code Extensions search for the official OpenAI Codex extension, sign in; or install Codex CLI with `npm install -g @openai/codex` using a supported Node/npm version. Prefer official current installation instructions in docs/SOURCES.md. Run `codex` from repository root. Verify it has read AGENTS.md.
6. Paste the following into Codex:
   > Read AGENTS.md and the docs, then work on sprints/01-foundation.md. Inspect the repository and environment; propose the plan and tests before modifying files. Follow the acceptance criteria, run only available checks and report untested items. Do not begin the next sprint until I approve.
7. Review `git diff`, test locally and commit a feature branch. Start the next prompt only after the previous acceptance gate passes.

## Repository map
- AGENTS.md — repository-wide agent instructions.
- docs/ — product, architecture, roadmap, tracker, security, test plan, release checklist, decisions, budget and references.
- sprints/ — 12 independent implementation prompts + review prompt.
- plugins/publishguard/ — minimal Free development bootstrap, not a release.
- plugins/publishguard-pro/ and platform/ — reserved directories, no commercial software yet.
- compose.yaml, .env.example — local-only WordPress and database.
- composer.json, phpcs.xml.dist, .github/workflows/ci.yml — initial code quality scaffold.
- scripts/validate-kit.py — structure/config sanity checks (Python 3 + PyYAML).
- VALIDATION.md — packaging validation record.

## Daily workflow
```bash
git switch -c feature/sprint-01
docker compose logs -f wordpress
# Ctrl+C stops log following, not the services.
docker compose stop
# Resume later:
docker compose up -d
```
To remove containers without losing named volumes: `docker compose down`. Do not use `down -v` unless you deliberately want to permanently delete local database and site data. Back up test data first. If port 8087 is occupied, set WP_PORT in .env. If image tags are unavailable, verify supported official tags and record the change. Never expose this environment to the public internet.

## Delivery strategy
Start with a single private Git repository, keep release artifacts separate, and split repositories later if useful. Do not submit this development scaffold to WordPress.org. Use the release checklist and only package the Free plugin directory after implementation and review. Budget and timelines are planning targets, not guarantees.
