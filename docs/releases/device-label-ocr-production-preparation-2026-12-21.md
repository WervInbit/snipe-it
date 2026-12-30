# Device-Label OCR Production Preparation - 2026-12-21

## State and release boundary

**Not released yet.** The agreed
[check for swapped components](../plans/part-swap-follow-up-check-2026-12-26.md),
which held this branch up, is built and tested (2026-12-30). Before the release
the last fixes have to be rehearsed (see the note at the
[third rehearsal](#third-rehearsal-the-post-swap-component-check-2026-12-29)), the
owner still has to see its screens and settle the open choices in that plan, and
the points under [Before the release](#before-the-release-look-at-a-copy-of-production)
have to be looked at on a copy of production.

This is a preparation checkpoint, not a deployment record. No production
image, database, permission, service, printer or user data was changed while
producing it. Production remains on application commit `e614545d1b`
(deployed 2026-12-10).

The candidate branch is `codex/ocr-serial-search`. The rehearsed code commit is
`b89087006`. Markdown files are part of the application image, so a later
commit that only changes documentation still changes the app and web digests:
build the release from the final pushed commit and repeat the image checks
below for it. Never build production from a worktree.

Three sets of code changes followed the rehearsal:

- The OCR service now merges three detection passes and levels tilted photos,
  and the extractor reads more serial and product forms (see "Changes made
  during preparation"). This changes no migration and no upgrade or rollback
  step; it adds `DEVICE_LABEL_OCR_DETECTION_PASSES`, which defaults to 3. Rebuild
  the OCR image from the final commit and repeat the OCR checks for it.
- Six fixes from the whole-project review (2026-12-26) add a second migration, a
  scheduled command, a rebuild step after the migration and one step after a
  rollback. Those parts were rehearsed separately; see
  [Second rehearsal](#second-rehearsal-the-workflow-fixes-2026-12-26).
- The Post-Swap Component Check (2026-12-29) adds a third migration and no other
  step; see [Third rehearsal](#third-rehearsal-the-post-swap-component-check-2026-12-29).

The release adds:

- device-label OCR on the new-asset page: product and serial candidates from a
  label photo, an unlabelled "possible serial", and a message when a code is not
  in the catalogue;
- serial and asset-tag search;
- label-printer settings in Admin, stored in the new nullable
  `settings.label_printers` column. Until someone saves that page, printers
  keep coming from the environment as they do now;
- the OCR service as its own container
  (`docker-compose.production.ocr.yml`); see
  [Device-label OCR service](../production-deployment.md#device-label-ocr-service);
- the workflow fixes: finished workflows stay finished, a component that is swapped
  afterwards gets its own Post-Swap Component Check, and a check only shows as done
  when it is stored; see
  [Which Finished Checks Still Count](../workflow-migration-upgrade.md#which-finished-checks-still-count).

## Before the release, look at a copy of production

- Which steps are linked to a component category, a component definition or a
  specification. A swap asks nothing for a step without such a link.
- Which workflows are set to wait for each other. Only those wait for the check.
- How many devices have a component that was swapped after its workflows were
  finished. They now say "Changed - new run needed"; after the upgrade their
  workflows are finished and the check is open. Tell the people who work with them.

## Data retention

- Exactly three migrations, all additive:
  - `2026_10_06_120000_add_label_printers_to_settings` adds one nullable column.
  - `2026_12_26_120000_remember_components_per_workflow_answer` adds three
    nullable columns to `workflow_results` and `workflow_legacy_attestations`, and
    empties `assets.workflow_readiness_checked_at`, the time the stored list state
    was last worked out. The rebuild after the migration fills it again. No check,
    run, note, photo or other device data is touched.
  - `2026_12_28_120000_add_post_swap_component_checks` adds three nullable columns
    to `workflow_runs`, two to `workflow_results`, and `whole_workflow` (default
    true) to `workflow_legacy_attestations`. It fills two of the new run columns for
    runs that are finished. No existing column changes.

  Their `down` only drops the added columns.
- No seeder runs in this release. Never run a plain `db:seed` (it runs
  `ProductionFoundationSeeder`). Skip `ProductionPermissionGroupSeeder` this
  time: the release adds no permissions, and the seeder can restore a grant
  that was deliberately denied on a foundation group.
- Fingerprint the database before and after the migrations with
  `scripts/production/data-snapshot.sh` (row count and checksum per table,
  read-only). Give it the columns the release adds or empties, both times, so
  every other column is still compared:

  ```sh
  columns="assets.workflow_readiness_checked_at settings.label_printers \
    workflow_results.component_snapshot workflow_results.replaced_at \
    workflow_results.stand_in_components \
    workflow_runs.purpose workflow_runs.finished_steps workflow_runs.passed_at \
    workflow_legacy_attestations.component_snapshot \
    workflow_legacy_attestations.expected_value \
    workflow_legacy_attestations.whole_workflow"
  bash scripts/production/data-snapshot.sh DB_CONTAINER $columns > before.tsv
  bash scripts/production/data-snapshot.sh DB_CONTAINER $columns > after.tsv
  diff before.tsv after.tsv
  ```

  The only expected difference is three new rows in `migrations`. Take the after
  fingerprint before the rebuild, which writes the stored list state.
- Rollback keeps the migrated database: the current production code reads and
  saves settings and checks with the extra columns present. Do not run
  `migrate:rollback`.

## PX13 rehearsal

All images were built from clean `git archive` exports. App and web were built
with buildx from the official Docker CLI image (PX13 has no buildx plugin; see
[Build, publish, and validate](../production-deployment.md#build-publish-and-validate)).
The OCR image was built from its own Dockerfile.

| Image | Commit | Local image ID |
| --- | --- | --- |
| app (current production) | `e614545d1b` | `sha256:ec6bdff0e75b…` |
| web (current production, Alpine pins refreshed for the rebuild only) | `e614545d1b` | `sha256:3264d66f824f…` |
| app | `b89087006` | `sha256:934a4bcb2e4b…` |
| web | `b89087006` | `sha256:b9a7ed957a9e…` |
| device-label-ocr | `b89087006` | `sha256:7fe36c2b37cc…` |

Data: a copy of the PX13 development database, whose catalogue (models,
product IDs, attributes, components) matches production. The copy was reset to
production's schema and its migration history matched the files of
`e614545d1b` exactly.

Sequence and results, following
[First deployment and upgrades](../production-deployment.md#first-deployment-and-upgrades):

1. Current version started with the production and rehearsal Compose files;
   all services healthy, sign-in and the asset, model and admin pages answer
   200, no OCR scanner.
2. Maintenance: pages answer 503, `/health` answers 200; queue and scheduler
   stopped.
3. `snipeit:backup` and the native dump completed; the dump passed its
   SHA-256 check. Before fingerprint: 101 tables.
4. `migrate:status`: 486 ran, exactly one pending.
5. `migrate --force`: the migration ran in 16 ms. After fingerprint: 100 of 101
   tables identical; `migrations` gained its one row. No seeder ran.
6. `device-label-ocr` started and healthy before the app; new app and web
   healthy.
7. Out of maintenance; queue, scheduler and edge healthy; sign-in and pages
   answer 200; the scanner appears on the new-asset page.

OCR through the upgraded app, with a real HP ProBook 450 G8 label photo: 0.8 s,
the product ID matched the catalogue exactly and the serial was offered as a
possible serial (confidence 0.98). A half-size and a grayscale copy gave the
same result.

Rollback: maintenance, writers stopped, the current-production app, web, queue,
scheduler and edge started on the migrated database, OCR service stopped. All
healthy; sign-in and pages answer 200; settings and all records read. Rolling
forward again needed no database step and gave the same scan result.

OCR switch: `DEVICE_LABEL_OCR_ENABLED=false` plus recreating `app` removed the
scanner; `true` brought it back.

## Second rehearsal: the workflow fixes (2026-12-26)

Only the parts that changed: the migrations, working on in the same data, and
the way back. The old version ran from the rebuilt production image of
`e614545d1b`, the new one from the uncommitted working tree in the development
image, both on a throwaway MariaDB 11.4.7 with a copy of the test data in
production's schema. Images of the new version were not built.

1. Old version: 486 migrations ran, none pending. One device was tested
   completely and one halfway through the screens.
2. `migrate --force`: both migrations in under 10 ms together on this small copy.
   The fingerprint with the five columns left out differed in `migrations` only,
   101 tables compared. It did notice one changed character in one note.
3. After `workflow:refresh-readiness-cache` the device finished in the old
   version was ready in the new one, and the halfway run could be finished. A
   third device was tested completely in the new version.
4. Rollback: the old version on the migrated database. After running its own
   `workflow:refresh-readiness-cache`, all devices finished in either version were
   ready. Pages opened, an answer could be changed, and a fourth device was tested
   completely.
5. Forward again: nothing to migrate. After the rebuild every finished device was
   ready and the stored part lists were still there.

The complete PHP suite passes on in-memory SQLite and on MariaDB 11.4.7 (2,477
tests; on SQLite the 2 MariaDB-only tests are skipped). The three browser tests
pass when `APP_URL=http://127.0.0.1:8000` is set for the command.

## Third rehearsal: the Post-Swap Component Check (2026-12-29)

Again only the parts that changed. The old version ran from the rebuilt production
image of `e614545d1b` and made the data itself: nine laptops with six workflows that
wait for each other, 65 answers. One half-filled workflow got a finish time, as
versions before 2026-09-15 left them. The new version ran in the development image,
both on a throwaway MariaDB 11.4.7. Images of the new version were not built.

1. Old version: 486 migrations ran, none pending. The laptop with every workflow done
   and the sold one were ready. Every laptop with a swapped or missing component
   said "Changed - new run needed".
2. `migrate --force`: three migrations, each within 35 ms. The fingerprint, with the
   columns above left out, differed in `migrations` only, 101 tables compared.
3. New version, after `workflow:refresh-readiness-cache`: the same two laptops ready.

   | Laptop, as the old version left it | New version |
   | --- | --- |
   | Everything done, then the battery swapped | All six stay finished, the check for the battery is open |
   | Done up to Cleaning, then the storage value changed | The check for the storage is open, Pre-Sale Check waits |
   | Done up to Cleaning, battery out and none back | The check says so and can't be started |
   | Battery failed halfway, then replaced | A new line in the same workflow; the failed answer and its note stay |
   | Work from before Snipe-IT accepted, then the battery swapped | The accepted work stays, the check for the battery is open |
   | One failed answer, nothing swapped | Unchanged: completed with issues |
   | Pre-Sale Check halfway, with that finish time | Not finished; goes on where it was |

4. A refurbisher then did three checks and finished two workflows through the
   website. Those laptops became ready or went on to their next workflow. A check
   that was not needed, and one without a component to check, were refused.
5. Rollback: the old version on the migrated database, with those new checks and
   second lines in it. After its own `workflow:refresh-readiness-cache` it treats
   every swap as it did before: a new run is needed, also when the check had passed.
   Laptops without a swap kept their state, also the one that was finished in the new
   version. All 67 pages opened for a refurbisher and for a supervisor. The last
   workflow of one laptop was then finished in the old version.
6. Forward again: nothing to migrate. After the two commands for that (see Rollback
   below) every laptop was as it was after step 4. The battery was then taken out of
   the laptop that was finished in the old version: all six workflows stayed finished
   and the check appeared.

**To repeat before the release.** Two more reviews came after this rehearsal. Their
fixes add the column `workflow_results.stand_in_components` to the third migration and
change how Custom Components are recognised. The test suite passes with them (see
`PROGRESS.md`), but this rehearsal has not been repeated with them yet.

## Changes made during preparation

- The OCR image pins its complete package set. The model converter used to
  auto-install the newest onnxruntime, which raised numpy to 2.5.5, outside
  PaddleX's supported range. The rebuilt image (numpy 2.3.5) keeps the
  downloaded model weights byte for byte and gives identical OCR output on the
  label photo and on rotated, resized and grayscale copies.
- Alpine no longer publishes the pinned busybox, busybox-binsh, ssl_client and
  nginx revisions, so the web image could not be rebuilt. The pins moved to the
  published revisions.
- The nginx proxies resolve the container behind them only when they start.
  After the web container was recreated, the edge answered 502 until it was
  restarted. The upgrade steps now force-recreate `web` with `app`, and the edge
  in step 7.
- OCR reads turned and tilted labels. The rehearsal showed that an
  upside-down label gave the product only, a label turned 90° or 270° gave
  nothing, and a label tilted 8° gave a misread CPU name as an unknown product.
  Causes found:
  - the etched top block (product number and serial) is detected only at the
    margin, each detector setting misses different lines, and even a 2° tilt
    loses the serial;
  - a tilted photo made the orientation step turn it by a quarter;
  - "Model" took the next row's value, which a tilt lifts beside it;
  - the serial was often read with the end of its "S N #" wording (`SN#…`,
    `#…`), which the extractor rejected.

  The service now merges three detection passes, levels a tilted photo and
  reads it again. The extractor compares rows along the heading's slant, takes
  a next-line value only when it starts under the heading, rejects Intel Core
  names as products, accepts a bare HP product number (`…#ABH`), and reads
  `SN#`, `S N #`, `S/N#` and a leading `#`. Measured on 38 copies of the
  reference label, re-encoded as the application sends them: the right
  product on 38 (one pass: 15 of 26), the serial on 30 (one pass: 5 of 26),
  and no copy offered only a wrong serial or only a misread product. All 11
  rehearsal copies give product and serial through the dev site. One pass
  (`DEVICE_LABEL_OCR_DETECTION_PASSES=1`) returns byte-identical output to the
  qualified image. A photo takes 1.5 to 3 s on PX13 instead of 0.4 s; two
  workers peak at about 3.1 GB, within the 4 GB limit; the model files are
  byte-identical to the rehearsed image.
- The scan finds an existing catalogue product, says a code is not in the
  catalogue, or reads nothing; it no longer links to adding a product (owner
  decision). A serial or product code read below
  `DEVICE_LABEL_OCR_LOW_CONFIDENCE` (0.95), or in two forms one or two
  characters apart, is marked hard to read. A serial of another length than
  the matched model's known serials is flagged.

## Release runbook (deploy from PX13)

Before the maintenance window:

1. Build app, web and OCR images from a clean export of the final pushed commit
   and record their digests; transfer them as in the previous releases.
2. On the production host, create the OCR token file (owner UID 10001, mode
   `0400`), add the OCR settings to the production environment with
   `DEVICE_LABEL_OCR_ENABLED=true`, and select the new digests.
3. Run `validate-config.sh` with the deployment's options plus `--ocr`.
4. Run `migrate:status` against production with the new image: only the three
   migrations named above may be pending.

In the window, follow the documented upgrade steps with these choices:

- step 3: also take the before fingerprint with `data-snapshot.sh`;
- step 5: `migrate --force` only, no seeder; take the after fingerprint and
  compare; then run `workflow:refresh-readiness-cache` as documented there;
- before step 6: start `device-label-ocr` and wait until it is healthy;
- steps 6 and 7: recreate `web` with `app`, and the edge, as documented.

To see which devices get an open Post-Swap Component Check, run this once after the
upgrade. It only reads:

```bash
php artisan tinker --execute='$progression = app(\App\Services\WorkflowProgressionService::class); foreach (\App\Models\Asset::query()->orderBy("id")->cursor() as $asset) { if ($check = $progression->overview($asset)["open_check"]) { echo $asset->asset_tag, ": ", $check["title"], PHP_EOL; } }'
```

Right after cutover, test OCR on a phone with real labels: product match,
serial offer, the "not in the catalogue" message for a code that isn't, and
the hard-to-read mark on a deliberately blurred photo. Also answer one check of
a real workflow on the phone, and look at the device list: finished devices show
`OK`, and none stays on `Wordt bijgewerkt` for more than a few minutes. Open one
device whose battery or storage was swapped after its workflows were finished: they
are still finished, and the Post-Swap Component Check stands below them.

Rollback: keep the database, select the previous app and web digests, start
them with the previous Compose files, stop `device-label-ocr`, recreate `web`
and the edge. Then run `workflow:refresh-readiness-cache` once with the previous
image: that version has no scheduled refresh. It asks a new run for every device with
a swapped component, as it does now; the checks done in the meantime stay stored and
count again after going forward.

Forward again after a rollback: nothing to migrate. Before anyone opens a device, run
the two commands at the end of
[Which Finished Checks Still Count](../workflow-migration-upgrade.md#migrations), so
that the workflows the previous version finished in the meantime stay finished too.

## Known limitations and open items

- OCR on hard photos: on 8 of 38 test copies the serial is not read at all
  (the operator types it). A tilted photo can add a second, misread reading
  of the same code next to the right one, shown as an unknown product or an
  extra possible serial; nothing is preselected among several, and the
  operator compares them with the photo. The copies are synthetic turns and
  tilts of one real photo of one label model (an HP ProBook); photograph real
  labels of the fleet's makes at work, also tilted, before relying on it.
- The OCR service now needs more time and memory per photo (see above). The
  production host has 16 GB; check how much of it its other services leave free
  before the release.
- The user guides WF-01, CMP-01, CMP-02 and CMP-04 need a new version for the
  Post-Swap Component Check. What has to change is in their specifications under
  `docs/manuals/operator-guides/guides/`; the PDFs are not made yet.
- The browser check in GitHub (`tests-browser.yml`) will stop before its first
  test: `php artisan dusk --env=example` reads `.env.example`, which has
  `APP_URL=null`. The same command fails that way on PX13. Setting `APP_URL` in the
  job's `env` solves it; the workflow file has not been changed.
- At work: CPU and memory headroom on the production host with its other
  services (to size the OCR limits), production `migrate:status`, the CI build
  step, and phone acceptance.
