# Asset Workflow Production Preparation - 2026-12-01

## State and release boundary

This is a preparation checkpoint, not a deployment record. No production
image, database, permission, service, queue, printer, CUPS node, or user data
was changed while producing it. Production remains on the last recorded
application release, commit `2f703760d8` from 2026-10-01.

The candidate branch is `codex/guide-checkpoint-rebased`. Its committed
application checkpoint currently ends at `a07b4e2af9`; the final release source
must be the later immutable commit containing the qualified dependency lock and
this checkpoint. Record that full commit, source-bundle hash, app/web image
digests, and build evidence before maintenance begins. Do not build production
from an uncommitted worktree.

The application scope prepared here is:

- audited pre-Snipe-IT workflow evidence during single-asset creation, exposed
  only as complete applicable workflows and never as individual internal tests;
- optional historical date/note, explicit revocation, stale-context handling,
  dependency/readiness integration, and retained workflow snapshots;
- lazy asset History loading with progress, error, and retry feedback, a
  scoped asset-history API, and the status-history drawer;
- the mobile asset-page modal/scroll recovery accepted on the affected phone;
- verified, fail-closed asset-list workflow readiness caching and bounded
  activity lookups;
- tag-only model assignment without requiring an asset name;
- separation of model/model-number catalogue images from physical-asset
  evidence images; and
- conditional status-note behavior plus the reviewed asset-form layout.

The operator-guide work is versioned in the same repository but is not a
database or runtime deployment action. CUPS/printer-node reconciliation is a
separate workstream and must not be combined with this release.

## Qualified evidence

The 2026-12-01 candidate preparation produced this evidence:

- `npm ci` completed from the lockfile and applied the reviewed Bootstrap 3
  security backports.
- `npm run test:node` passed 4/4 security and compatibility tests.
- `npm run production` compiled successfully and changed no tracked bundle.
- The focused current-checkout application suite passed 69 tests / 403
  assertions. It ran in a disposable, network-disabled PHP container with
  explicit `APP_ENV=testing`, `DB_CONNECTION=sqlite`, and
  `DB_DATABASE=:memory:` values, temporary Passport keys, and the executable
  database guard enabled.
- `npm audit --omit=dev` reports 0 critical, 0 high, 2 moderate, and 0 low
  findings. The two moderate records are the known Bootstrap 3/AdminLTE 2
  metadata findings; reviewed backports are applied and tested.
- The complete build/development lock reports 0 critical, 2 high, 7 moderate,
  and 5 low findings. The two high records belong only to Laravel Mix 6's
  transitive webpack development server/middleware and have no compatible fix
  within the latest Laravel Mix 6. They are absent from the production audit.
  Do not expose `npm run hot` or another development server to a network.
- `git diff --check` passes.

The earlier supported non-LDAP gate remains 2,308 tests / 11,397 assertions
with four expected skips. Its seven production-configuration byte failures were
limited to CRLF bytes in that stale Windows checkout; no changed application
test failed. The immutable release build must use a fresh LF checkout and rerun
the repository's release gates.

## Reviewed database and permission changes

The repository contains exactly two migrations dated after the recorded
production release:

1. `2026_11_10_120000_create_workflow_legacy_attestations`
   creates the audited evidence table and adds the nullable workflow-run
   snapshot column.
2. `2026_11_24_120000_add_workflow_readiness_cache_metadata`
   adds readiness verification metadata and deliberately invalidates every
   older cached readiness flag.

Production `php artisan migrate:status` is authoritative. Stop if it shows any
other unexpected pending migration or if either expected migration is already
in an ambiguous state.

Run the additive, idempotent `ProductionPermissionGroupSeeder` after migration.
It grants `tests.manage_legacy_evidence` to Senior Refurbisher, Supervisor, and
Admin foundation groups; ordinary Refurbisher does not receive it. Preserve
custom groups and direct grants. Do not run the complete foundation, demo, or
scenario seeders during an upgrade.

The readiness metadata migration sets existing `tests_completed_ok` values to
false because old booleans have no verifiable evidence basis. Therefore the
following command is a mandatory maintenance-mode step before traffic returns:

```sh
"${production_compose[@]}" run --rm app \
  php artisan workflow:refresh-readiness-cache --chunk=100
```

The command evaluates all assets without creating asset-history events. If it
does not finish successfully, keep maintenance mode enabled; do not reopen the
site with a partly rebuilt list cache.

## Implementation sequence

Follow the complete controls in [production-deployment.md](../production-deployment.md).
The release-specific order is:

1. Freeze an exact clean LF release commit. Re-run locked dependency install,
   Node tests, production asset build, PHP release gates, container-content
   verification, and current image vulnerability scans. Record source and image
   digests.
2. Read production state before writing: service health/restarts, queue depth,
   failed jobs, migration status, table/column absence, foundation-group grants,
   entity counts, duplicate identifiers, and current workflow-readiness totals.
3. Enter maintenance mode and stop queue/scheduler writers as prescribed by the
   runbook. Do not clear the maintenance marker accidentally while preparing
   caches.
4. Create the complete production recovery set: native database dump,
   application backup, public/private uploads, application and Passport keys,
   runtime configuration/secrets, Redis/session state where retained, and
   release metadata. Verify all hashes and archive structures on-host and on an
   off-host copy before migration.
5. Recheck `migrate:status`, then run `php artisan migrate --force` once.
   Confirm that both expected migration rows occur exactly once and that the
   legacy-evidence table plus both readiness columns exist.
6. Run `php artisan db:seed --class=ProductionPermissionGroupSeeder --force`
   once. Compare effective grants for all four operational roles with the
   captured baseline and the expected new legacy-evidence grant.
7. Run `workflow:refresh-readiness-cache --chunk=100`. Verify every active asset
   has a non-null verification time; ready assets must use `actual`, `legacy`,
   or `mixed`, while pending assets deliberately retain a null basis. Confirm
   the command added no asset-history rows.
8. Start the immutable candidate app/web services while maintenance remains
   active. Check health, migrations, queues, failed jobs, logs, entity counts,
   duplicate identifiers, and upload access before reopening traffic.
9. Reopen traffic, start queue/scheduler writers, and perform the authenticated
   acceptance matrix below. Record a post-cutover backup/evidence point.

## Authenticated acceptance matrix

Use existing accounts; do not create an authentication bypass.

- Refurbisher can use normal asset/workflow functions but cannot accept or
  revoke pre-Snipe-IT evidence.
- Senior Refurbisher can create a tag-only asset with no asset name, select a
  model/model number, expand the collapsed historical section, and select only
  complete applicable workflows. There is no `All` option and no internal-test
  checkbox. Note and date may remain empty.
- Verify Shipping is recorded only when explicitly selected; it must never be
  implied for prechecked cabinet stock.
- Supervisor/Admin can inspect and revoke historical evidence with a reason;
  another asset's evidence cannot be addressed through the route.
- A later real result supersedes matching historical evidence, while stale
  evidence is visible as review-required rather than silently accepted.
- Asset list readiness/filter/count data is verified and not marked live-ready
  from an unverified cache. Record response time/query evidence on the
  production-sized list.
- Asset History waits until first opened, visibly loads, supports retry on an
  induced safe failure, and returns a bounded page. Observe timing on the
  largest real history available; the 1,000-row deterministic test is the
  pre-release performance boundary.
- On the affected phone, scroll the hardware page before/after opening and
  closing component/status dialogs; no stale body lock may remain.
- Status note is shown and required only for a newly selected status configured
  to require it. Status-history drawer and full History remain readable.
- Product imagery resolves from model number, then model, then category;
  physical evidence remains in the asset gallery and does not become the
  catalogue product image.
- Exercise the internal asset-images response with its only in-repository
  consumers; there are no external clients to preserve for the retired flat
  response.

## Rollback boundary

Do not use an improvised production `migrate:rollback` after operators have
created evidence. The legacy-evidence migration deliberately refuses rollback
once attestations or run snapshots exist. If cutover fails, keep maintenance
mode active and writers stopped, restore the previous immutable image/release,
and use the complete verified pre-change database/uploads/configuration backup
when database rollback is required. Record whether valid post-cutover writes
would be discarded before restoring data.

The previous application cannot interpret the new evidence table, and the
readiness migration invalidates old cache flags. A code-only rollback may be
possible only before any new feature use and after a reviewed compatibility
check; the complete recovery set is the authoritative rollback anchor.

## Still open after preparation

- Final immutable release commit and image digests are not yet recorded.
- Fresh-LF full release gates and current app/web image scans still belong to
  the immutable build, not this Windows worktree checkpoint.
- Production migration status, backup hashes, data baselines, role journeys,
  real-list/history timings, and post-cutover evidence can only be recorded
  during an explicitly authorized production window.
- Replacing Laravel Mix 6's development-server stack remains later developer
  hardening; it is not present in the production dependency tree.
