# Agent Addendum - 2026-12-01 - Asset Workflow Release Preparation

## Session boundary

- Scope is the Snipe-IT asset-workflow release checkpoint: dependency gates,
  focused application tests, production runbook, and rollback boundary.
- Olimex image construction, CUPS relay recovery, SD-card diagnostics, and
  printer-node operations are maintained outside this repository.
- No production deployment, database migration, permission seeding, service,
  queue, printer, or user data change is authorized by this checkpoint.

## Outcome

- Compatible lock refreshes removed every production HIGH/CRITICAL finding and
  every full-lock CRITICAL finding. The two remaining full-lock HIGH findings
  are development-only Laravel Mix 6 webpack-server dependencies and are not
  part of the production dependency tree.
- Clean dependency installation, four Node security/compatibility checks, the
  production asset build, and the focused application suite passed. The PHP
  suite used guarded in-memory SQLite in a network-disabled disposable
  container with temporary Passport keys and storage.
- Production sequencing, acceptance checks, backup requirements, and rollback
  boundaries are documented in
  `docs/releases/asset-workflow-production-preparation-2026-12-01.md`.
- Workstation cleanup preserved active Snipe-IT database, upload, and dependency
  volumes. The original development containers were restarted without
  recreation and their database and HTTPS health checks passed.
- A verified production SSH export was restored into an isolated
  production-profile rehearsal. Exactly the two expected migrations, the
  additive permission seeder, and the readiness rebuild completed without
  changing baseline entity/history counts or leaving queued/failed work.
- The first candidate images exposed newly published operating-system and PHP
  dependency advisories under the refreshed scanner database. Patched pinned
  bases and compatible Composer packages replaced those inputs; both rebuilt
  images now have zero fixable HIGH/CRITICAL findings and no detected secrets.
- The updated candidate passed 219 changed-area tests / 1,255 assertions,
  18 production configuration tests / 1,430 assertions, and 3 SVG security
  tests / 6 assertions. The isolated seven-service stack is healthy, its HTTPS
  boundary passes, and its restored file hashes and database counts persist.
- Production remains unchanged. Existing-account role/UI acceptance and an
  explicitly authorized deployment window are still required.
- Immutable code commit `355e505a5184`, LF archive SHA-256 `f6b5c72b0060...`,
  app digest `d89b090aaf62...`, and web digest `9e3efae55684...` completed the
  final scan and production-clone cold-restart gate. Use the full values in the
  release preparation record; the later documentation commit is not the image
  source.
- A zero-free-space incident interrupted the first exact-image scan and left a
  stale BuildKit snapshot. The named volumes and release archive survived; a
  controlled Docker WSL restart plus removal of superseded artifacts and
  10.97 GB of rebuildable cache restored the engine. Final scans and the cold
  restart then passed.
