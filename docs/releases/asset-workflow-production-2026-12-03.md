# Asset Workflow Production Deployment - 2026-12-03

## Release identity

- Application commit:
  `22486c8c621c0330022d56bb56b6b812554a5fd9`.
- Release directory: `/srv/snipeit-v1/releases/22486c8c62`.
- App image:
  `127.0.0.1:5000/inbit/snipeit-app@sha256:726d196eddff9e858e97fcb9fecb6dc563fe4144a1c0f50745be6499c3b85737`.
- Web image:
  `127.0.0.1:5000/inbit/snipeit-web@sha256:08d95a8b0f374758df1c81700b027f7070f2e5096353591a6e3e935dbcb02367`.
- LF source archive SHA-256:
  `824bacb35d0017fda6ccf40122109b5a253dc8b0063a702655c4f307acdd2063`.
- Combined image archive SHA-256:
  `3492c79459a6f194432cff3741c96c3d2ff7c38d43d9f9417ddcbf9320e4254f`.

The host verified both transfer hashes, loaded the exact images, reran the
repository content verifier, and pushed them into its loopback-only registry.
The registry digests above, rather than the workstation tags or image IDs, are
the deployed identities. The existing Frigate edge override remained in every
resolved production Compose command.

## Qualification

- The final LF source passed the exact production Composer/container/security
  set: 30 tests / 1,503 assertions. The preceding changed-area acceptance set
  passed 98 tests / 770 assertions against guarded in-memory SQLite.
- Both exact images passed the repository content verifier. Trivy 0.66.0 with
  the refreshed 2026-12-03 database reported zero unsuppressed fixable
  HIGH/CRITICAL findings and zero detected secrets for both images.
- The final source includes the checksum-pinned official Laravel request-key
  budget backport for `CVE-2026-142612`, refreshed Alpine OpenSSL/Nginx pins,
  and BusyBox `1.37.0-r32` for `CVE-2026-140044`.
- The exact app/web digests were promoted into the isolated production clone.
  All seven services passed a complete stop/start without volume removal while
  retaining 486 migrations, 19 assets, 52 action logs, zero failed jobs, empty
  queues, and the aggregate upload hash.
- The transferred Windows-created source archive initially extracted with
  permissive modes. Before validation or activation, the new root-owned
  release was normalized to `0755` directories and `0644` files. The protected
  runtime environment remained `0600` and root-owned.

## Recovery and rollback anchors

- Complete pre-change recovery set:
  `pre-asset-workflow-20261203T133918Z`.
- On-host archive:
  `/srv/snipeit-v1/incoming/22486c8c621c0330022d56bb56b6b812554a5fd9/pre-asset-workflow-20261203T133918Z.tar`.
- Off-host copy:
  `C:\dev\snipeit-production-backups\pre-asset-workflow-20261203T133918Z\pre-asset-workflow-20261203T133918Z.tar`.
- Archive size: `535838720` bytes.
- Archive SHA-256:
  `6d0090be9eb0aa0c0a90248f452b027d686f43ab0ab1982049f90f317fa3d080`.
- Previous release retained at `/srv/snipeit-v1/releases/2f703760d8`.
- Previous environment retained as
  `/srv/snipeit-v1/runtime/production.env.pre-asset-workflow-20261203T133918Z`.

The complete set contains the application backup volume, a native
transaction-consistent database dump, public and private uploads, a fresh Redis
snapshot, runtime configuration/secrets/TLS, and release metadata. Every
internal hash passed on-host; the outer archive hash and required structure
passed again after the SSH copy to the workstation.

A post-cutover database/evidence point is retained as
`post-asset-workflow-20261203T134739Z`. Its on-host and off-host archive
SHA-256 is
`0460184f7cc77adb1aedd401713fadcd2794b4585650b0b912d55f8b623eb6fb`.

Do not improvise with `migrate:rollback`. If rollback is required, enter
maintenance, stop queue/scheduler, restore the previous environment and
`current` release, and use the complete pre-change database/uploads/config
recovery set when database rollback is necessary. A restore would discard valid
post-cutover writes and therefore needs an explicit data-loss decision.

## Applied changes

- Production preflight showed 484 migrations, 19 assets, 18 active assets, 52
  action logs, 19 users, no failed jobs, no duplicate tags/non-empty serials,
  and no legacy/readiness schema yet.
- Maintenance mode was enabled and queue/scheduler were confirmed stopped
  before the recovery set or migrations were created.
- `migrate:status` under the new image showed exactly two pending migrations.
  Applied only:
  `2026_11_10_120000_create_workflow_legacy_attestations` and
  `2026_11_24_120000_add_workflow_readiness_cache_metadata`.
- Ran only the additive, idempotent `ProductionPermissionGroupSeeder`.
  `tests.manage_legacy_evidence` was added to Senior Refurbisher, Supervisor,
  and Admin; Refurbisher retained no grant and its permission hash was
  unchanged.
- Ran `workflow:refresh-readiness-cache --chunk=100`. All 18 active assets were
  checked; none was falsely made ready and no asset-history row was added.
- Recreated app, web, and edge on the new digests while maintenance remained
  active, then reopened traffic and recreated queue/scheduler on the same app
  digest.

## Post-cutover evidence

- App, web, edge, queue, scheduler, MariaDB, and Redis are healthy. Every
  recreated release service reports zero restarts.
- Production retains 19 assets, 18 active assets, 52 action logs, and 19 users.
  It now has 486 migrations, zero legacy attestations, zero failed jobs, 18
  checked readiness caches, zero ready assets, and no pending migration.
- Default, mail, and reports ready/delayed/reserved queues are all empty.
- Duplicate active asset tags and duplicate non-empty serials remain zero.
- The public/private upload aggregate remains
  `cca260abb0a47960a7b22d46bb4b6fbe1e87e2cbbe218c236a2caf9209cc6cdf`.
- Host-loopback and workstation-external HTTPS health, login, and restored
  public upload checks returned 200; an upload dotfile returned 403. HSTS, CSP,
  frame, MIME-sniffing, and referrer headers remain present.
- Fresh app, web, edge, queue, and scheduler log scans contain no fatal,
  critical, alert, or uncaught-exception signatures.

No production account, password reset, temporary user, authentication bypass,
printer job, or CUPS change was introduced. Existing-account role journeys,
the affected-phone interaction check, and representative real list/history
timings remain operator acceptance rather than automated deployment evidence.
