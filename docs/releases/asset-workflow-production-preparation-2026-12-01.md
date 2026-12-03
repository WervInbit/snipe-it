# Asset Workflow Production Preparation - 2026-12-01

## 2026-12-03 deployment completion

This checkpoint has been deployed from exact application commit
`22486c8c621c0330022d56bb56b6b812554a5fd9`. The final app/web registry
digests, verified pre-change recovery set, two applied migrations, additive
permission activation, readiness rebuild, post-cutover checks, and rollback
anchors are recorded in the
[production deployment record](asset-workflow-production-2026-12-03.md).
The remaining signed-in role/phone/performance checks are operator acceptance;
they do not change the completed immutable rollout evidence below.

## State and release boundary

This is a preparation checkpoint, not a deployment record. No production
image, database, permission, service, queue, printer, CUPS node, or user data
was changed while producing it. Production remains on the last recorded
application release, commit `2f703760d8` from 2026-10-01.

The candidate branch is `codex/guide-checkpoint-rebased`. The workflow changes
and initial runtime-pin refresh are committed through `3c13c391e063`; the final
qualified code commit containing the later security refresh is recorded in the
post-commit evidence section below. Do not build production from an uncommitted
worktree or silently substitute branch HEAD for that recorded code commit.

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

## 2026-12-03 acceptance delta

Authenticated testing on the current dev branch found that the dev services
were still mounted from a superseded worktree. After the services were pointed
at this branch, assets carrying legacy workflow attestations exposed a real 500
in the audit-history partial: every non-run audit was treated as a workflow
result. The branch now renders run, result, and legacy-attestation audits by
their actual target type and reuses the loaded parent relations to avoid an
inverse-morph query per audit.

The focused current-code gate passes 98 tests / 770 assertions across asset
history/detail, legacy evidence, status history, product/evidence images,
readiness integrity, asset edit, legacy-flow boundaries, and the production
role matrix. Composer validation passes with the production-pinned Composer
2.11.3. Existing-admin dev browser acceptance also passed the no-`All`,
workflow-only legacy intake, asset history, status history, and asset-list
paths.

This finding supersedes the application images recorded below: commit
`355e505a5184` and its app/web digests remain valid evidence for their exact
source, but they do not contain the audit-view repair and must not be deployed
as the final candidate. Build and scan new immutable images from the repair
code commit `6aed2bf0f1`, then repeat the production-clone smoke boundary before
scheduling the production window. Later documentation-only commits do not
replace that application-code boundary.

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

The subsequent production-clone rehearsal added the following evidence:

- A read-only SSH export of production release `2f703760d8` was copied to the
  workstation, checksummed, and structurally verified. The temporary server-side
  export was removed after transfer. Production services, data, and release
  files were not changed. This rehearsal export is not a substitute for a fresh
  recovery backup at deployment time.
- The export was restored into uniquely named database, Redis, upload, backup,
  and TLS resources bound only to workstation loopback ports. Baseline entity,
  identifier, workflow, history, and queue counts were captured before change.
- Exactly the two expected migrations applied once. The permission seeder added
  the legacy-evidence grant only to Senior Refurbisher, Supervisor, and Admin;
  ordinary Refurbisher and all unrelated grants remained unchanged.
- The readiness rebuild covered every active asset without adding history
  events. The production clone remained pending where it had no qualifying real
  or legacy evidence, rather than manufacturing a ready state.
- All seven production-profile services became healthy, survived a complete
  stop/start without volume removal, retained the restored database and upload
  hashes, and kept all default/mail/reports queues and failed jobs empty.
- HTTPS health, login, restored-public-upload, hidden-file denial, and security
  header checks passed through the loopback TLS edge. No authenticated account
  or browser bypass was created; the role/UI matrix remains a human acceptance
  gate.
- A current container and Composer security gate found newer advisories after
  the first image build. The candidate now uses current patched PHP/Debian and
  Alpine/Nginx bases, Composer 2.11 policy enforcement, Laravel 11.57.2,
  SVG Sanitizer 1.1.1, league/csv 9.29.1, and patched transitive packages.
  Both rebuilt runtime images report zero fixable HIGH/CRITICAL findings and no
  detected secrets under the refreshed scanner database.
- The refreshed application image passed the broader changed-area gate
  (219 tests / 1,255 assertions), production Composer/container configuration
  tests (18 tests / 1,430 assertions), and dedicated malicious/truncated SVG
  tests (3 tests / 6 assertions). Composer validation, clean production install,
  patch checksum verification, patch doctor, and audit also pass.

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

## Preparation gates after deployment

- The immutable build, production preflight, fresh recovery backup, exact
  migration set, permission seed, readiness rebuild, and post-cutover evidence
  were completed on 2026-12-03. The final identities supersede the earlier
  candidate values below and are recorded in the linked deployment record.
- Authenticated role journeys and the affected-phone/browser checks still need
  an operator with existing credentials. No authentication bypass is allowed.
- Representative real-list/history timings remain operator acceptance because
  the production dataset is currently small.
- Replacing Laravel Mix 6's development-server stack remains later developer
  hardening; it is not present in the production dependency tree.

## Post-commit release evidence

The immutable code candidate is commit
`355e505a5184b373219b6f7d446d2e4c6ebc73b8` (`Refresh Production Security
Dependencies`). It was exported with checkout conversion disabled so the build
did not inherit Windows CRLF bytes.

- Source archive:
  `C:\dev\snipe-it-transfer-355e505a51-lf\source-355e505a51.tar.gz`
- Archive SHA-256:
  `f6b5c72b006061ca2c901e3ed468659366d5342d462ee2d042ec144cd2e731fe`
- Archive size: `302521092` bytes
- App image:
  `local/inbit-app@sha256:d89b090aaf62d04a6579d756c48434a0cc7e298e302a0030997860d52b59c08e`
- Web image:
  `local/inbit-web@sha256:9e3efae55684f0f7cb11c3f2b32a7e2dbf5ec2a96b85f3ec49a804ed0659a58a`

Dockerfile, production entrypoint, Nginx main configuration, and Composer lock
all contain zero CR bytes in the extracted archive. Both exact images built
successfully from that extraction. Trivy 0.66.0 with the refreshed 2026-12-01
database reports zero unsuppressed fixable HIGH/CRITICAL findings and no secret
findings. The formal app scan uses the repository's reviewed, expiring ignore
for the version-only Laravel CRLF record because the official fix is already
checksum-patched and regression-tested; the web scan needs no suppression.

The exact digests were promoted into the isolated production clone and retained
through a full `down`/`up --wait` cycle without volume removal. All seven
long-running services returned healthy, TLS initialization exited successfully,
and the following state remained unchanged: 486 migration rows (exactly the two
expected new rows), 19 assets, 52 action logs, zero legacy attestations, zero
failed jobs, and empty default/mail/reports ready/delayed/reserved queues. Three
restored-upload hashes matched the SSH export. HTTPS health, login, and public
upload returned 200; dotfile access returned 403; required security headers
were present; and app/web logs contained no Nginx startup alert.

During final scanning, C: reached zero free bytes and Docker's metadata store
returned an I/O error. The source archive and named volumes were unaffected.
After freeing only superseded release artifacts, restarting the Docker WSL
backend, and pruning 10.97 GB of rebuildable BuildKit cache, image and volume
metadata recovered and both exact scans plus the cold restart completed. This
was a workstation-capacity incident, not an application/rehearsal failure; keep
adequate Docker and host free space for the actual deployment build/import.
BuildKit now has no retained cache, but Hyper-V denied VHDX compaction to this
non-administrator session. C: had 2.97 GB free after both dev and rehearsal were
restarted. Compact the stopped Docker VHDX from an authorized administrator
session before another large image build.
