# Agent Handbook

This guide keeps automation agents and human contributors aligned on the expectations for this fork. Review it whenever workflows change, and update the related docs listed below when you ship notable changes.

## Daily Workflow Checklist
- Read `PROGRESS.md` and `docs/fork-notes.md` before starting to confirm current context and open follow-ups.
- Scan outstanding docs for drift (README, CONTRIBUTING, `docs/*`); plan updates alongside code changes.
- When a new work session begins, add a dated stub to `PROGRESS.md` so the log captures context as the day unfolds.
- When a new work session begins, create a dated addendum file under `docs/agents/agents-addendum-YYYY-MM-DD-session-init.md` to capture session-specific notes.
- Prefer focused tests that exercise touched code; call out skipped coverage in `PROGRESS.md` when risk remains.
- Close the loop by logging your work in `PROGRESS.md` (new dated addendum for a new day) and linking any supporting docs.

## Automation Environment Notes
- When emitting multi-line files from PowerShell, use here-strings (`@"..."@`) or pass string arrays to `Set-Content`/`Out-File` so real CRLFs are written; avoid building text with literal sequences like `` `r`n `` because those characters persist in the file.
- Work from the repo root; run shell commands via `bash -lc` when possible and lean on `rg` for file and text discovery.
- Default to ASCII when editing files; only add clarifying comments when logic is non-obvious.
- Never revert uncommitted changes you did not author; coordinate if you encounter unexpected diffs.
- Maintain sandbox hygiene: avoid privileged commands unless the task explicitly requires them.
- Destructive database commands (`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`) are forbidden on shared dev environments unless the user explicitly approves them in the current message.
- Before any destructive DB command, print a DB preflight summary (`APP_ENV`, `DB_CONNECTION`, `DB_DATABASE`) and state the impact in plain language.
- Before running PHPUnit inside Docker, clear cached Laravel config first (`php artisan optimize:clear`) and verify tests are resolving to the isolated testing DB; cached local config can override PHPUnit env vars and accidentally target the dev MySQL database.
- Pass `APP_ENV=testing`, `DB_CONNECTION=sqlite`, and `DB_DATABASE=:memory:` explicitly at the Docker command boundary for local PHPUnit runs. The executable test guard must remain enabled; external MySQL/PostgreSQL tests require `SNIPEIT_ALLOW_EXTERNAL_TEST_DATABASE=1` and the exact disposable database name `snipeit_test`.

## Documentation Touchpoints
- `AGENTS.md` (this file) captures the ground rules for agents and contributors working in the fork.
- `PROGRESS.md` tracks session-level outcomes; update it at the end of each working block.
- `docs/agents/agent-progress-consolidated.md` is a historical archive of past session notes; do not append new sessions there.
- `docs/agents/old/` stores archived yearly logs and prior session addenda (read-only).
- `docs/fork-notes.md` summarizes fork-level feature deltas; reference PRs or issues when logging changes.
- For a second development machine, start with `docs/agents/secondary-development.md`.
  Confirm which checkout serves the app. Olimex imaging and relay recovery
  have a separate repository and handoff.
- For QR printers see `docs/label-printer-settings.md`. A saved empty list
  disables server printing. Keep display labels separate from CUPS IDs and
  exercise printer changes using mocks before any authorized physical job.

## Operator Guide Authoring
- Start at `docs/manuals/operator-guides/README.md` and `HANDOFF.md` for the
  current manual state. `current-set.json` records the last delivered 25-manual
  baseline; it is not a live NAS inventory or an acceptance ledger. The owner
  reports copying the set to the NAS. Compare the actual shared files before
  revisions and preserve later human edits in the saved native `.af` masters.
  Update the paired PDF and relevant version/specification records together.
  Local `Handleidingen/` and delivery ZIPs are generated/ignored, not resources
  supplied by a fresh clone. Use manual/handleiding in new user-facing wording;
  preserve existing internal paths and historical artifact names.
- The reusable `snipeit-operator-guides` skill is maintained at
  `docs/manuals/operator-guides/skill/SKILL.md`. Use it for guide authoring,
  review and Affinity preparation; the method and owning standards below
  remain authoritative. Install the personal copy with
  `scripts/manuals/install-operator-guide-skill.py` when needed.
- Before generating, fixing or adjusting manuals, read
  `docs/manuals/operator-guides/authoring-method.md` and the relevant guide
  specification. Establish the reader outcome, information relevance and
  action/choice structure before selecting screenshots or editing a generator.
- Reconcile current shared standards, family rules and linked owner decisions
  before reusing a baseline. Record applicable requirements, desired targets,
  retired approaches and unresolved gaps; check the complete revision against
  them. Earlier acceptance does not override later decisions.
- Accepted guides establish the design direction and a basis for improvement.
  Distinguish required application updates from chosen reader improvements;
  judge the complete revised guide against that direction.
- Keep a short reasoning brief in the specification or version review. Local
  alignment/wording repairs may reuse the existing outline; substantive changes
  must explain the affected reader decision, placement and preservation tradeoff.
- Derive composition from the reader's task. Application-change lists, available
  captures and fixed card/page templates must not determine instructional scope.
- Read the rendered page for its implied actions and plausible wrong readings;
  compare useful baseline support and actual target recognition sizes. Geometry,
  rendering and checksum checks do not establish instructional usability.
- Frozen HTML and dated generators reproduce proposals. They do not override
  guide specifications or owner decisions. Preserve historical artifacts and
  make reasoned new versions within the user's existing authorization.

## Repository Guidelines

### Project Structure & Module Organization
- `app/` hosts Laravel 11 application logic (controllers, jobs, models), with HTTP entry points declared in `routes/`.
- `resources/` contains Blade views, JavaScript, and LESS; compiled assets output to `public/` via Laravel Mix.
- `database/` holds migrations, seeders, and factories; demo CSVs live in `sample_csvs/` and scripts in `scripts/`.
- `tests/` splits into `Feature/`, `Unit/`, `Concerns/`, and `Support/`; mirror production namespaces when adding coverage.
- Deployment and infrastructure aids sit in `docker/`, `docker-compose.yml`, `ansible/`, and `heroku/`; update related docs in `docs/` when flows change.

### Build, Test, and Development Commands
- `composer install` followed by `npm install` to bootstrap PHP and front-end dependencies.
- `cp .env.example .env` then `php artisan key:generate` to initialize local config.
- `npm run dev` for watchable asset builds; use `npm run prod` before packaging releases.
- `php artisan migrate --seed` seeds baseline data; `php artisan serve` exposes the app on http://localhost:8000.
- `docker-compose up -d` spins up the MySQL/PHP/queue stack defined in `docker/` when you prefer containers.

### Coding Style & Naming Conventions
- PHP follows PSR-12 with 4-space indentation; classes live under the App namespace in StudlyCase, methods in camelCase, config keys snake_case.
- Blade templates mirror controller names and use 4-space indents; JavaScript modules under `resources/js` stay ES modules with camelCase exports.
- Run `vendor/bin/phpstan analyse` on complex changes and use the installed
  `vendor/bin/phpcs` or `vendor/bin/phpinsights` tools for focused style/quality
  checks. Psalm and PHPMD are not installed release gates; do not report them
  as evidence unless their dependencies and maintained configuration are added
  deliberately.
- Localized strings belong in `resources/lang/<locale>/`; reuse existing keys before adding new ones.

### Testing Guidelines
- Copy `.env.testing.example` to `.env.testing` and point it at sqlite or your MySQL test database.
- Execute `php artisan test --env=testing` for the full suite, or target classes (`php artisan test tests/Feature/AssetTest.php --env=testing`).
- Use PHPUnit `@group` annotations to toggle expensive suites (e.g., `--exclude-group ldap`).
- Name new test files `*Test.php`, keep assertions focused, and prefer factories over fixtures in `database/factories`.

### Commit & Pull Request Guidelines
- Write concise, Title Case commit subjects (<70 chars) reflecting the change scope; body lines explain why, not what.
- Reference related issues using `Refs #123` and note any migrations, seeds, or breaking changes.
- Pull requests include a summary, test evidence (`php artisan test`, asset build status), and UI screenshots when views change.
- Request at least one reviewer and keep revisions rebased; update docs or config samples when behavior shifts.

### Documentation & Fork Alignment
- Maintain `PROGRESS.md` within the repo; new-day sessions add dated addenda and summarize functional differences from upstream.
- Update `AGENTS.md`, `README.md`, and relevant files in `docs/` whenever the fork gains, alters, or drops features so downstream readers see changes without diffing code.
- Call out new configuration or UX behavior in a short note under `docs/` (e.g., `docs/fork-notes.md`) and link PRs or issues for traceability.
- When merging upstream Snipe-IT, document conflicts or overrides before closing the work to preserve context for future triage.

### Security & Configuration Tips
- Never commit `.env*` files; use `.env.testing.example` and document overrides in `docs/`.
- Secrets stay in your runtime environment; rotate tokens before sharing logs.
- Automatic asset/component tags use database-backed reservations; preserve
  `identifier_sequences` and `identifier_write_locks` during upgrades and backups.
  Identifier writes must use model save validation; duplicate tags and serials
  require explicit acceptance, and lookups must handle ambiguous matches. See
  `docs/sequential-identifiers.md` before changing allocation behavior.
- Use `app/Services/Identifiers/IdentifierResolver.php` for interactive tag
  and serial searches. Limit results to visible active records. Keep printed
  QR routing separate and retain `IdentifierDuplicateService` for writes,
  including checks against deleted records. See `docs/device-label-ocr.md`
  for the optional intake service and its review steps.
- For OCR troubleshooting, inspect only the photo the operator explicitly
  [shared for development](docs/device-label-ocr.md#sharing-a-development-photo).
  Keep photos, real serials and OCR text out of Git. Use
  synthetic fixtures when reproducing a finding.
- When adding third-party packages, vet licenses and update `SECURITY.md` if new attack surfaces appear.
