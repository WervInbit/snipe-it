# Legacy Workflow Item Attestations

Date: 2026-11-10

Status: implemented and freshly requalified on an isolated branch; not deployed.

## Purpose

Register pre-Snipe-IT laptops one at a time and identify exactly which
refurbishment steps were historically completed. Keep current Snipe-IT test
results empty until a real workflow is run.

## Product rules

- Web single-asset creation only; no bulk/import/clone/API intake.
- Collapsed by default and permission-gated.
- Applicable internal items are grouped and presented as complete active
  workflows after model/model-number selection. Nothing is selected by
  default, and individual internal steps are not exposed.
- There is deliberately no `All` shortcut. Operators select only complete
  workflows that actually occurred, so Shipping is not implicitly included
  for prechecked cabinet devices that have not been shipped.
- The shared source/reason and original date are both optional. Actor and
  acceptance time are always recorded automatically.
- The visible state is `Legacy accepted - not executed in Snipe-IT`, never
  `passed`.
- New and unselected requirements stay pending. Accepted evidence follows the
  same rule as a finished check (2026-12-26): it stops counting only when a part
  of its step was taken out or put in, the specification it was accepted for
  became another one, or the model number changed. Wording and order cancel
  nothing, and an unrelated new item never does. The per-item hash is still
  stored as a record of the requirement, but no longer decides.
- Real results are authoritative and permanently supersede matching evidence.
  A failure is never hidden, even if a run is later removed.
- Revocation keeps actor, time, reason, original evidence, and audits.
- QR generation occurs after the database transaction. Printing is a separate
  explicit post-save action.

## Architecture map

- Migration/model: `workflow_legacy_attestations`,
  `WorkflowLegacyAttestation`, and `workflow_runs.legacy_attestation_snapshot`.
- Applicability/hash: `WorkflowRunDefinitionService` and
  `DraftAssetWorkflowContextFactory`.
- Merge semantics: `WorkflowItemEvidenceService`.
- Writes/revocation/supersession: `LegacyWorkflowAttestationService`.
- Create/options UI: `AssetsController`, `StoreAssetRequest`,
  `LegacyWorkflowAttestationController`, and hardware Blade partials.
- Consumers: readiness, progression, web/agent run creation, active/history
  views, asset transformer, latest-summary API, and asset-list filter.

## Release boundary

The schema, intake UI, shared resolver, mixed execution, revocation/history,
and API/list states are one release. Do not deploy a partial subset. The full
non-LDAP SQLite gate and authenticated local web/Chrome journey passed on
2026-11-10. Before production: build immutable images, verify a fresh backup,
run the additive migration and `ProductionPermissionGroupSeeder`, then perform
readiness/audit smoke plus a separate explicit 25x25 print check. A rollback
must not drop populated evidence or run snapshots.

## Local qualification evidence

- Guarded suite: 2,281 passed / 11,251 assertions / 2 expected external-DB
  skips / 0 failed.
- Refreshed 2026-11-17 gate: 2,290 passed / 11,316 assertions / 4 expected
  skips (2 external-DB and 2 Windows symbolic-link cases) / 0 failed.
- Live local intake: Senior Refurbisher created asset 16 with two attestations,
  no intake run/results, correct source/actor snapshots, and no print action.
- Mixed execution: starting the applicable profile snapshotted both legacy
  items and created only uncovered results.
- Revocation: one attestation was retained as revoked with reason/audits and a
  pending result was materialized in the open mixed run.
- Chrome JavaScript: collapsed/open state, grouped AJAX options, profile
  selection controls, and stale context clearing passed.
- 2026-11-24 follow-up: removed the broad `All` selector after owner testing;
  the create form now exposes only applicable overarching workflows.
