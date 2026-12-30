# Device-Label OCR Production Preparation - 2026-12-21

## State and release boundary

**Not released yet.** The agreed
[check for swapped components](../plans/part-swap-follow-up-check-2026-12-26.md),
which held this branch up, is built, tested and rehearsed. The finished images were
rehearsed on a copy of production's own data (2026-12-30, see the
[fifth rehearsal](#fifth-rehearsal-the-finished-images-2026-12-30)). The owner saw
its screens on 2026-12-30 and agreed, and settled the two open choices in that plan:
both stay as built.

This is a preparation checkpoint, not a deployment record. No production
image, database, permission, service, printer or user data was changed while
producing it. Production remains on application commit `e614545d1b`
(deployed 2026-12-10).

The candidate branch is `claude/release-candidate`, which contains
`codex/ocr-serial-search`. The rehearsed commit is `1356ec9c7`; the first rehearsal
was of `b89087006`. Markdown files are part of the application image, so a later
commit that only changes documentation still changes the app and web digests:
build the release from the final pushed commit and repeat the image checks
below for it. Never build production from a worktree.

Three sets of code changes followed the first rehearsal:

- The OCR service now merges three detection passes and levels tilted photos,
  and the extractor reads more serial and product forms. Since 2026-12-30 it also
  reads the codes on the label, warns on the least certain character, and reads
  photos one after the other with one engine (see "Changes made during
  preparation"). This changes no migration and no upgrade or rollback step; it adds
  `DEVICE_LABEL_OCR_DETECTION_PASSES`, which defaults to 3, and the package zxing-cpp
  in the OCR image. Rebuild the OCR image from the final commit and repeat the OCR
  checks for it.
- Six fixes from the whole-project review (2026-12-26) add a second migration, a
  scheduled command, a rebuild step after the migration and one step after a
  rollback. Those parts were rehearsed separately; see
  [Second rehearsal](#second-rehearsal-the-workflow-fixes-2026-12-26).
- The Post-Swap Component Check (2026-12-29) adds a third migration and no other
  step; see [Third rehearsal](#third-rehearsal-the-post-swap-component-check-2026-12-29).

The release also moves to Laravel 12 and updates the PHP packages and build tools
(2026-12-30). That adds no migration and no step: upgrade, rollback to `e614545d1b` and
forward again gave the same result on the copy of production's data as before. An API key
made on `e614545d1b` keeps working, and a backup has the same content. After cutover also
sign in, print one label and send one mail.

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

## What production's data shows (2026-12-30)

Read from production without changing anything, and tried on a copy.

- **Links between steps and components.** 19 of the 22 steps in Standard Diagnostics are
  linked. The other three (Processor, Behuizing, Geschiedenis wissen) belong to the
  whole laptop. A motherboard gets the steps of the ports that are built into it.
- **Two keyboards are not linked:** "Keyboard US International - Backlit" and
  "Keyboard US International - Non-backlit". Laptops with one of these are not asked
  for a keyboard test, and a keyboard swap gives no check. Link both to the step
  Toetsenbord **after** the release. On the version that production runs now, changing
  the links of a step makes the finished work of every device count as changed, so no
  device is ready any more; with this version nothing changes for finished devices.
  "Wireless - 802.11ax" has the same gap for Wifi and Bluetooth, on a variant without
  devices.
- **Programeerbare toets is asked for nowhere.** The step is in Standard Diagnostics, but
  tied to a component that no model has. It is about a key on the keyboard, not about a
  component, so tie it to the attribute `Programmeerbare toets`: all 20 ProBook 450 G8
  laptops have that, the 430 G3 does not. Also **after** the release: on the running
  version no device is ready any more after this change, with this version nothing
  changes for finished devices. Tried on the copy, through the admin page.
- **Which workflows wait.** Windows waits for Laptop wipen, Standard Diagnostics for
  Windows, Cleaning for Standard Diagnostics and Shipping Laptop for Pre-Sale Check.
  Pre-Sale Check waits for nothing, so it can be started while a check for a swapped
  component is open. The agreed flow needs it to wait for Cleaning. Tried on the copy:
  it then waits for the check, and no device changes by the setting, on either version.
- **Who may do what.** Pre-Sale Check is for a senior refurbisher or higher. Every step
  that is linked to a component is in Standard Diagnostics, so a refurbisher can do
  every check for a swapped component.
- **Swapped components.** No device has a component that was swapped after its workflows
  were finished, so no check is open after the upgrade.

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

Repeated on 2026-12-30 with the final code (`ea93c7e01`), which has one more column in
the third migration: the same outcome in every step.

## Fourth rehearsal: production's own data (2026-12-30)

On a copy of the production database without passwords, sign-in tokens, names, contact
details and device notes, from `e614545d1b` to `ea93c7e01`, on MariaDB 11.4.7:

- Three pending migrations, each within 30 ms. Fingerprints of all 95 tables before and
  after: only `migrations` differs.
- Working out the list state of every device takes 3 seconds; the old version needs 10.
- Every device is as ready as before, except one that is ready again. On three laptops
  the old version said that finished work had changed and had to be done again; there it
  counts again. Three lists that an older version had marked as finished while required
  steps were open do not count as finished.
- In the first minute the server finishes one list by itself: all its steps had passed,
  but it had no finish time.
- 515 pages opened as refurbisher, senior refurbisher, supervisor and admin: no errors.
- As refurbisher, every component of the two laptop variants that are for sale was
  taken out and replaced by a new one from the catalogue. Each swap gave the check for
  that component; several swaps in one laptop gave one check. After it passed the new
  component was "Good" and the laptop as ready as before. Exceptions: a keyboard without
  a link, and a laptop that has not started its workflows, which is asked for the
  component in the workflow itself.
- Back to `e614545d1b` on the upgraded database: every device as before the upgrade, no
  page with an error. Forward again: as after the upgrade.

One thing on production made pages heavy: the reminder for components in a tray wrote a
line every 15 minutes, and the pages of such a component and of the device it came from
showed all of them. The same reminder set a component that was marked as defective back
to "Unknown" once it lay in a tray for a day. Corrected on 2026-12-30, without a
migration; the old lines stay in the database. Measured on the same copy, which has two
components with more than 11,500 of those lines each:

| | Before | After |
| --- | --- | --- |
| Page of the device they came from | 52 MB, 230 MB of memory | 1.5 MB, 30 MB of memory |
| Page of one of the components | 17 MB | 0.1 MB |
| Lines the reminder adds in three runs | 6 | 0 |
| A component marked as defective, after the reminder | "Unknown" | Still "Broken" |

## Fifth rehearsal: the finished images (2026-12-30)

All three images of this release, started with production's Compose files (managed
dependencies, edge and OCR) and settings, on a copy of production's data. The running
version came from its own images of 2026-12-10. On the work laptop, with every volume in
memory.

| Image | Commit | Local image ID |
| --- | --- | --- |
| app | `1356ec9c7` | `sha256:3d48f1788b93…` |
| web | `1356ec9c7` | `sha256:909fb0720da0…` |
| device-label-ocr | `7ed0eeb83`, same service code | `sha256:b7b62c11a646…` |

1. `validate-config.sh` accepts the settings with `--managed-dependencies --edge --ocr`.
   App and web pass `scripts/ci/verify-production-image.sh`.
2. Maintenance: pages answer 503, `/health` answers 200. Dump and fingerprint made, 95
   tables. Exactly the three migrations named above are pending.
3. `migrate --force`: 6, 13 and 26 ms. Only `migrations` differs.
4. The rebuild takes 14 seconds; the running version needs 39 on the same computer. Every
   device is as ready as before, except the one that is ready again.
5. From starting the new app to all nine services healthy and out of maintenance: 35
   seconds.
6. 515 pages opened as refurbisher, senior refurbisher, supervisor and admin: no errors.
   124 other admin pages answer the same as on the running version.
7. Nine real label photos through the app, sent by two people at the same time: all
   eight serials right, and nothing for the photo that shows none. A photo takes 11 to
   17 seconds with the limit of four processors, and up to 51 with the wait for the other
   person. The service used 2.4 GB. Of four worse versions two were right, and the two
   wrong ones had the warning.
8. A battery was swapped: its check appeared, and the laptop went on after it. A photo
   with a check and an image of a device were stored and shown. `snipeit:backup`
   completed. The refresh ran every minute, in about a second.
9. Back to `e614545d1b` on the upgraded database: healthy in 23 seconds, every device as
   before the upgrade, 79 pages without an error. Forward again: nothing to migrate, and
   every device as before going back.

Corrected because of it: the `tinker` commands in this document and in the workflow
guide failed in the production image, which can't write its own settings file. They now
carry `-e XDG_CONFIG_HOME=/tmp`.

The three browser tests also pass with the scripts and styles from this app image.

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
  qualified image. The reference label takes 1.5 to 3 s on PX13 instead of 0.4 s;
  the model files are byte-identical to the rehearsed image.
- The scan finds an existing catalogue product, says a code is not in the
  catalogue, or reads nothing; it no longer links to adding a product (owner
  decision). A serial of another length than the matched model's known serials is
  flagged.
- Better serials, approved by the owner on 2026-12-30 and measured on nine real labels
  and ten worse versions of each:
  - the service also reads the codes on the label (HP's square code and stripes, with
    the new package zxing-cpp 3.2.3), and a code goes before the text;
  - the least certain character decides about the warning, not the average of the line
    (`DEVICE_LABEL_OCR_LOW_CONFIDENCE`, now 0.97). With one or two doubtful characters
    the operator chooses between both readings ("6 of 5?"), with that line of the photo
    beside them;
  - a **Nieuwe foto** button opens the camera again.

  Wrong serials without a warning went from 14 of 88 to none, right ones from 34 to 45,
  and all eight photos as taken are right. The numbers are in
  [Device Label OCR](../device-label-ocr.md#reviewing-the-suggestions).
- One scan engine instead of two (owner decision, 2026-12-30). Photos wait their turn,
  and the app waits up to 100 seconds instead of 45. Two engines with two phone photos
  at once went over the 4 GB limit and were stopped by the system; one engine stays
  under 2.8 GB. The app image allows 20 PHP workers instead of 5, so waiting scans don't
  hold up the rest of the site.

## Release runbook (deploy from PX13)

Before the maintenance window:

1. Build app, web and OCR images from a clean export of the final pushed commit
   and record their digests; transfer them as in the previous releases.
2. On the production host, create the OCR token file (owner UID 10001, mode
   `0400`), add the OCR settings to the production environment with
   `DEVICE_LABEL_OCR_ENABLED=true`, and select the new digests. Take the settings from
   the current `docker/production.env.example`: one engine
   (`DEVICE_LABEL_OCR_CONCURRENCY=1`), a memory limit of 4g and a limit of 0.97 for the
   warning. All three images are new in this release.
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
upgrade. It only reads. The production container can't write a settings file of its own,
so `tinker` gets a folder in memory for it:

```bash
"${production_compose[@]}" exec -T -e XDG_CONFIG_HOME=/tmp app php artisan tinker --execute='$progression = app(\App\Services\WorkflowProgressionService::class); foreach (\App\Models\Asset::query()->orderBy("id")->cursor() as $asset) { if ($check = $progression->overview($asset)["open_check"]) { echo $asset->asset_tag, ": ", $check["title"], PHP_EOL; } }'
```

Right after cutover, test OCR on a phone with real labels: product match,
serial offer, an HP laptop whose serial comes "from the code on the label", the
"not in the catalogue" message for a code that isn't, the question or the
hard-to-read mark on a deliberately blurred photo, **Nieuwe foto**, and two phones
that scan at the same moment. Also answer one check of
a real workflow on the phone, and look at the device list: finished devices show
`OK`, and none stays on `Wordt bijgewerkt` for more than a few minutes. Open one
device whose battery or storage was swapped after its workflows were finished: they
are still finished, and the Post-Swap Component Check stands below them.

When all of that is right, change three settings in Admin. Under Workflow Items: add
both keyboards to the component definitions of the step Toetsenbord, and give the step
Programeerbare toets the attribute `Programmeerbare toets` instead of its component.
Under Workflow Profiles: add Cleaning to the dependencies of Pre-Sale Check. See
[What production's data shows](#what-productions-data-shows-2026-12-30). After a rollback
the first two make every finished device count as changed, so undo them then. For the
keyboards that was tried on the copy: it brings everything back.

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

- OCR on hard photos: on 18 of 88 pictures no serial is read, and on 19 only a wrong
  one, always with a warning. None of these is a photo as it was taken: they are the
  versions made worse on purpose. Taking a new one from closer by helps most. The photos
  show nine labels, so other makes can still behave differently.
- A photo takes seconds, a hard one up to half a minute on PX13, and photos wait for each
  other. The production host has 16 GB, of which 9 GB was free with its other services
  running on 2026-12-30, enough for the 4 GB limit.
- The user guides WF-01, CMP-01, CMP-02 and CMP-04 need a new version for the
  Post-Swap Component Check. What has to change is in their specifications under
  `docs/manuals/operator-guides/guides/`; the PDFs are not made yet.
- The test runs in GitHub are repaired (2026-12-30, see `PROGRESS.md`) and have not run
  in GitHub yet. The package audit in `v1-quality-gate.yml` has two exceptions until
  2027-03-31, for the SAML library and TCPDF.
- At work: phone acceptance.
