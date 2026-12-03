# Agent Addendum - 2026-12-03 - Dev Release Acceptance

## Session scope

- Reconcile the current development runtime with the release branch.
- Exercise the asset workflow/history changes through an authenticated browser.
- Fix release-blocking defects found during that acceptance pass.
- Re-run focused release tests without touching shared development or production
  databases.

## Findings and repairs

- `dev.inbit` was still bind-mounted from the superseded
  `legacy-workflow-attestations` worktree. The app and web services were
  recreated against `codex/guide-checkpoint-rebased` while preserving the dev
  database and upload volumes.
- The current readiness metadata migration was applied to dev and
  `workflow:refresh-readiness-cache` refreshed all 18 active assets.
- Authenticated acceptance then exposed a real asset-detail 500 for assets with
  pre-Snipe-IT evidence. The audit partial assumed every non-run audit belonged
  to a workflow result and dereferenced a missing test type.
- The audit view now renders run, result, and legacy-attestation targets
  explicitly, retains a safe unknown-target fallback, and reuses the already
  loaded audit parents instead of issuing inverse morph lookups per row.
- A regression test creates a legacy attestation and proves that the asset page
  renders its item and workflow snapshots successfully.

## Acceptance evidence

- Existing-admin browser checks passed on the current dev code: asset creation
  exposes no legacy `All` option or internal-test options; the representative
  model exposes three overarching workflows; asset detail/history and status
  history load; and the asset list remains usable.
- Measured dev examples: a 16-row asset list became usable in about 1.2 seconds;
  asset 17 loaded in about 3.0 seconds and its lazy history request completed in
  about 0.66 seconds. These small-data measurements are not production-scale
  evidence.
- The isolated SQLite test preflight reported `testing`, `sqlite`, and
  `:memory:` after `optimize:clear`. The focused history/UI set passed 51 tests
  / 303 assertions. Adjacent image-API, readiness, legacy-flow, asset-edit, and
  operational-role tests passed 47 tests / 467 assertions.
- Composer validation passes with the production-pinned Composer 2.11.3. The
  dev app image still contains Composer 2.10.2, whose older content-hash rules
  report the 2.11 policy lock as stale; that is development-image toolchain
  skew, not a dependency-lock change.

## Release boundary

- Production was not changed.
- The previously recorded `355e505a5184` images do not contain the audit-view
  repair and must not be deployed as the final candidate. The repair code is
  committed as `6aed2bf0f1`; rebuild, validate, scan, and identify new immutable
  images from that commit before the production window.
- A fresh deployment-time SSH recovery backup, production preflight, exact two
  migrations, permission seed, readiness rebuild, authenticated post-cutover
  smoke checks, and representative real-data timings remain deployment-window
  work.

## Production-window continuation

- The owner authorized production deployment on 2026-12-03.
- The exact application candidate built, but the web candidate stopped before
  any production action because Alpine no longer published the pinned OpenSSL
  and Nginx revisions. Repository policy checks identified the replacements as
  OpenSSL `3.5.10-r0` and Nginx `1.30.8-r1`; the Dockerfile and its exact-pin
  regression now use those versions.
- No production host, service, database, queue, upload, or printer was changed
  while resolving this release-image blocker.
- A refreshed image scan exposed `CVE-2026-142612`, published in the advisory
  database on 2026-12-03. Laravel identifies a small unauthenticated JSON body
  as enough to exhaust PHP workers before routing or authentication. The fork
  now carries the official `b7f41a9` request key-byte limit as a checksum-pinned
  Laravel 11 patch with direct regression and image-content checks. Production
  was still untouched when the scan stopped the candidate.
- The patched application candidate passed the refreshed vulnerability/secret
  gate. The following web scan found fixed BusyBox `CVE-2026-140044` in the
  immutable Alpine base, so the web stage now explicitly upgrades and pins the
  BusyBox runtime triplet to `1.37.0-r32` instead of suppressing the advisory.

## Production deployment outcome

- Exact commit `22486c8c621c` and its app/web images passed content checks,
  refreshed HIGH/CRITICAL vulnerability and secret scans, and the populated
  clone cold-restart gate. The host registry identities are app
  `726d196eddff...` and web `08d95a8b0f37...`.
- Live read-only preflight matched the clone: 19 assets, 18 active assets, 52
  action logs, 19 users, 484 migrations, no duplicates, empty queues, zero
  failed jobs, and the same aggregate upload hash. The existing Frigate edge
  override was retained in every Compose operation.
- Entered maintenance and confirmed queue/scheduler stopped. The complete
  on-host and off-host recovery archive
  `pre-asset-workflow-20261203T133918Z` passed internal and outer hashes; its
  SHA-256 is `6d0090be9eb0...`.
- Applied exactly the two reviewed workflow migrations, only
  `ProductionPermissionGroupSeeder`, and the 18-asset readiness rebuild.
  Counts/history/uploads stayed stable. Refurbisher remained ungranted; Senior
  Refurbisher, Supervisor, and Admin gained the legacy-evidence ability.
- Recreated app/web/edge under maintenance, reopened traffic, and recreated
  queue/scheduler. All seven services are healthy, release services have zero
  restarts, migrations are 486 with none pending, queues and failed jobs are
  empty, HTTPS checks/headers pass, and fresh service logs are clean.
- A post-cutover database/evidence archive also passed its off-host hash:
  `0460184f7cc7...`. No account, password, printer, CUPS node, or authentication
  bypass was created. Existing-account role/phone/performance checks remain
  operator acceptance. Full evidence is in
  `docs/releases/asset-workflow-production-2026-12-03.md`.
