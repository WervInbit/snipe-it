# Workflow Table Upgrade And Rollback

The legacy `test_*` to `workflow_*` transition is deliberately staged:

1. `2026_05_26_120000_rename_tests_to_workflows_and_add_profiles.php` creates only the destination schema.
2. `2026_05_26_120010_copy_legacy_tests_to_workflows.php` copies rows by primary key, verifies every mapped value and ID set, and records whether a legacy source existed.
3. `2026_05_26_120020_cutover_workflow_photo_foreign_key.php` repeats the parity check and only then retargets the optional `asset_images.source_photo_id` foreign key.

The copy phase is retryable after partial DDL or DML completion. Existing destination rows are compared rather than skipped, missing rows are inserted with their original IDs, and any conflicting row, relationship, or count stops the migration. Foreign-key enforcement is restored in a `finally` block even when cutover fails.

## Compatibility Window

Legacy tables are intentionally retained after a successful upgrade. Do not drop them manually. Their removal requires a future, explicit cleanup migration after:

- a database backup and restore rehearsal;
- a release-long compatibility window;
- a fresh parity check;
- confirmation that rollback to the legacy application is no longer supported.

An installation upgraded by the older all-in-one migration may already lack legacy tables. The new copy phase records that source state as `absent`, validates the workflow schema, and does not claim historical parity that can no longer be proven.

## Production Rehearsal

Before applying the upgrade:

1. Put the application in maintenance mode and stop queue/scheduler writers.
2. Take a database-native, transactionally consistent backup and a matching copy of workflow/photo storage.
3. Restore both into an isolated clone and run the complete migration there first.
4. Confirm that `workflow_migration_checkpoints` contains `legacy_copy_verified` and `asset_image_fk_cutover_verified`.
5. Compare legacy/workflow row counts and exercise a workflow run plus its evidence photo before migrating production.

The database backup is the primary recovery path. Keep it until the compatibility window and a production smoke test are complete.

## Rollback Boundary

The migrations support deterministic rollback when the workflow data still fits the legacy Standard Diagnostics model. Before dropping the workflow schema, rollback:

- copies current workflow rows back by ID;
- verifies mapped values and relationships;
- restores the exact foreign-key target that existed before cutover;
- records a verified rollback-copy checkpoint.

Rollback fails closed when data would be lost, including additional workflow profiles, category/profile assignments, non-standard run snapshots, result/profile-item mismatches, destination-only legacy rows, or a missing checkpoint. In those cases, restore the tested backup or write a reviewed data-conversion migration; do not force-drop tables.

Use `php artisan migrate:status` on the isolated clone to identify the exact migration batch before rehearsing Laravel rollback. Do not assume a fixed `--step` count, because later migrations may share the deployment batch.

## Database Coverage

Automated upgrade tests exercise clean, populated, interrupted/retried, mismatch, and rollback states on in-memory SQLite. The implementation also verifies foreign-key metadata through MySQL/MariaDB `information_schema` and PostgreSQL `information_schema`.

Before V1 production release, repeat the populated upgrade and rollback rehearsal on the exact supported MySQL/MariaDB image. PostgreSQL should remain outside the declared V1 support matrix until the repository's other PostgreSQL-specific migration gaps are resolved and the same rehearsal passes there.

## Post-V1 Execution Guards

`2026_09_15_120000_add_workflow_execution_guards.php` is a separate additive
extension. It adds editable profile dependencies, a repeat policy, and run
snapshots for prerequisites, authorized overrides, and legacy profile display
order. Existing profiles receive the safe `override_required` repeat policy but
no inferred dependencies. The display-order snapshot was kept to validate older
readiness hashes; since 2026-12-26 those hashes no longer decide (see
[Which Finished Checks Still Count](#which-finished-checks-still-count)).

After applying it, review every active profile in Workflow Profiles and connect
the intended graph deliberately. Every dependency requires all Required items
in its prerequisite to be Pass/Done; optional items do not block progression.
Any exceptional early start must use the audited override. Grant
`tests.override_dependencies` only to operators who may start out of order or
otherwise bypass a dependency. Repeats use the separate `tests.start_new_run`
ability. The production Supervisor/Admin seed defaults include both.
The migration does not rewrite runs or infer policy from display order.

`2026_09_15_130000_add_workflow_execution_levels_and_status_guard_audits.php`
is the follow-up additive extension. It:

- adds `workflow_profiles.execution_level` with the compatible `operator`
  default;
- normalizes the removed unrestricted `allowed` repeat policy to
  `override_required`;
- adds confirmation hash, override reason, and issue-detail columns to asset
  status history.

After both migrations, rerun `ProductionPermissionGroupSeeder`. It merges the
new workflow abilities into the operational role floor without removing custom
permissions: Refurbisher can execute Operator profiles and edit runs; Senior
also executes Senior profiles; Supervisor/Admin also execute Supervisor
profiles, start guarded new runs, bypass dependency guards, perform sale
transitions, and override live sale-readiness issues.

The corresponding abilities are `tests.execute.senior`,
`tests.execute.supervisor`, `tests.edit_runs`, `tests.start_new_run`,
`tests.override_dependencies`, `assets.sale_transition`, and
`assets.override_sale_readiness`. Review custom groups explicitly after seeding.
Do not grant either override merely to make a blocked workflow disappear.

The status confirmation is deliberately short-lived: any asset, workflow, or
component change invalidates an already open dialog and returns a conflict so
the operator must review the current state. A clean protected transition still
requires confirmation, but only transitions with issues require the override
ability and reason.

## Which Finished Checks Still Count

What was finished stays finished. A workflow is finished the first time every
required check in it passed (`workflow_runs.passed_at`). From then on it keeps its
own steps (`workflow_runs.finished_steps`): a step that is added or made required
later is asked only on devices that have not finished that workflow. Correcting one
answer afterwards opens that one check, not the others. A list in which something
failed is not finished: a component that is replaced there gets a new line in the
same list, and a step that is added to the workflow is asked there too.

Until 2026-12-26 a run counted only while a hash of the whole workflow and every
part of the device stayed the same, so one changed word or one swapped part
cancelled all of its checks. Now each answer is judged by itself
(`WorkflowCheckValidity`). It is about an earlier state of the device only when:

- a component that belongs to its step was taken out or put in since. Putting the
  same component back makes the old answer count again;
- the specification it was checked against became another value. Filling in one
  that was empty changes nothing;
- the asset got another model number. Then the workflows need a new run, started
  by a supervisor.

Wording, help text, step order, labels, catalogue edits and the condition of a
component change nothing. An older run that was replaced by a newer one stays as it
was recorded.

The catalogue can't say what a component without a definition ("Custom Component")
is. When a component of a step is out and no known one took its place, a Custom
Component or one of the same category that was placed since counts as the possible
replacement. When there is none and nothing of that step is inside, one that was in the
device already counts, because people also register the new one first. Every answer
keeps for which of those it was given (`workflow_results.stand_in_components`):

- a Custom Component that passed as the battery is missed when it leaves. It is not
  named as the replacement of a display that is taken out later. When both were out it
  can be both, as with one lid for the display and the webcam, but one that was not
  checked yet is named first;
- a known component is not named when another step names it and does not name what is
  out: a touchpad does not replace a keyboard, although both are input devices;
- one that is placed afterwards, such as a charger, opens nothing again;
- when an answer can be about two of them, the step is asked again as soon as one of
  them leaves.

Two cases are not recognised. Both start with a Custom Component that was registered
while the old one was still in, and a workflow that was finished before the old one was
taken out. When another Custom Component was placed after that, only the last one is
named. When another component of the step is still inside, such as the second memory
module, none is named. Such a component is not missed when it leaves.

### Post-Swap Component Check

When a component or specification changes after its workflow was finished, the old
answer stays with a note and can't be changed any more. The device then needs a
Post-Swap Component Check, named after the steps it asks again, for example
"Post-Swap Component Check: Batterij":

- It holds only the steps that belong to what changed, once each, whatever the
  number of finished workflows they are in. A component that is built into the new
  one (a webcam in a display) is asked too. Several swaps share one check.
- It stands after the last finished workflow. Workflows that have not started wait
  for it when they are set to wait for the workflow it comes from; one that is under
  way can go on. The device is not ready for sale until it passed. Checks from
  workflows that do not count for sale do not block it.
- Whoever may do the strictest workflow that requires one of its steps may do the
  whole check, without a supervisor. An optional step from a workflow that asks for
  more rights is left out. When a later swap adds a required one, the whole check is
  for someone with those rights, and says so, until that step is not needed any more.
  A page that was open already says so when an answer is refused.
  A supervisor can still skip the wait or sell with a reason.
- When the new component fails and is replaced again, that line stays as it is and
  the next component gets its own. After a check passed, a later swap starts another
  check.
- While a component is out and nothing took its place, the check says so and can't
  be started, also when the model number does not list that component or when it was
  taken out of another one. When the same component goes back in, the check
  disappears.
- A new component whose condition was Unknown becomes Good when every required step
  that can be about it passed and one of them was about this component for certain. It
  becomes Unknown again when such an answer is changed back. A condition that someone
  chose is never changed.
- Starting one of its workflows again, or deleting the check, works as for any
  other run: what is still needed is asked again.

A step has to be linked to its component category or definition, or to the
specification that the component determines. Without that link nothing appears after
a swap. Devices that left (sold, taken apart, destroyed) keep their finished work
and get no new steps until they come back.

Nothing is stored until someone starts the check. It is then a run without a
workflow: `workflow_runs.purpose` is `component_check` and `workflow_profile_id` is
empty. A line about a component that was replaced has `workflow_results.replaced_at`.

### Migrations

Both are additive.

- `2026_12_26_120000_remember_components_per_workflow_answer.php` adds the nullable
  `component_snapshot` to `workflow_results`, and `component_snapshot` and
  `expected_value` to `workflow_legacy_attestations`. New answers store there which
  components made the device differ from its original state. Answers from before the
  migration have no such list; for those the recorded component movements since the
  answer decide, so checks finished before the upgrade still count. It also clears
  `assets.workflow_readiness_checked_at`: run
  `php artisan workflow:refresh-readiness-cache` after it.
- `2026_12_28_120000_add_post_swap_component_checks.php` adds the nullable `purpose`,
  `finished_steps` and `passed_at` to `workflow_runs`, the nullable `replaced_at` and
  `stand_in_components` to `workflow_results`, and `whole_workflow` (default true) to
  `workflow_legacy_attestations`. For answers without `stand_in_components` the parts
  that were in the device at that moment decide. It fills `finished_steps` and `passed_at` for runs in
  which every required step passed. A run with a failed or open step gets neither, also
  when an older release set its `finished_at`. No answer, note, photo or time changes.
  Going back to the previous release needs no rollback of this migration; a rollback
  loses which lines are about a replaced component.

After the upgrade a device whose component was swapped after its workflows were
finished no longer says "Changed - new run needed". Its workflows are finished and it
has an open Post-Swap Component Check.

Runs still store the old hash, so the previous release can run on the migrated
database. It judges by its own, stricter rule, does not know the check, and has no
scheduled refresh: run the same command once after going back.

The previous release does not store which steps a list was finished with. When it was
used on the migrated database and this version comes back, run the second migration's
`up()` once more before anyone opens a device, and then the refresh. It adds what was
finished in the meantime and changes nothing else. With the production image, where
`tinker` needs a folder in memory for its settings:

```bash
"${production_compose[@]}" run --rm -e XDG_CONFIG_HOME=/tmp app php artisan tinker --execute='(require database_path("migrations/2026_12_28_120000_add_post_swap_component_checks.php"))->up();'
"${production_compose[@]}" run --rm app php artisan workflow:refresh-readiness-cache
```
