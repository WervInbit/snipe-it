# Device-Label OCR Production Preparation - 2026-12-21

## State and release boundary

This is a preparation checkpoint, not a deployment record. No production
image, database, permission, service, printer or user data was changed while
producing it. Production remains on application commit `e614545d1b`
(deployed 2026-12-10).

The candidate branch is `codex/ocr-serial-search`. The rehearsed code commit is
`b89087006`. Markdown files are part of the application image, so a later
commit that only changes documentation still changes the app and web digests:
build the release from the final pushed commit and repeat the image checks
below for it. Never build production from a worktree.

One code change followed the rehearsal: the OCR service now merges three
detection passes and levels tilted photos, and the extractor reads more
serial and product forms (see "Changes made during preparation"). It changes
no migration and no upgrade or rollback step; it adds
`DEVICE_LABEL_OCR_DETECTION_PASSES`, which defaults to 3. Rebuild the OCR image
from the final commit and repeat the OCR checks for it.

The release adds:

- device-label OCR on the new-asset page: product and serial candidates from a
  label photo, an unlabelled "possible serial", and a "not recognised / add
  this product" banner with a link for users who may edit products;
- serial and asset-tag search;
- label-printer settings in Admin, stored in the new nullable
  `settings.label_printers` column. Until someone saves that page, printers
  keep coming from the environment as they do now;
- the OCR service as its own container
  (`docker-compose.production.ocr.yml`); see
  [Device-label OCR service](../production-deployment.md#device-label-ocr-service).

## Data retention

- Exactly one migration: `2026_10_06_120000_add_label_printers_to_settings`
  adds one nullable column. Its `down` only drops that column.
- No seeder runs in this release. Never run a plain `db:seed` (it runs
  `ProductionFoundationSeeder`). Skip `ProductionPermissionGroupSeeder` this
  time: the release adds no permissions, and the seeder can restore a grant
  that was deliberately denied on a foundation group.
- Fingerprint the database before and after the migration with
  `scripts/production/data-snapshot.sh` (row count and `CHECKSUM TABLE` per
  table, read-only). The only expected difference is one new row in
  `migrations`.
- Rollback keeps the migrated database: the current production code reads and
  saves settings with the extra column present. Do not run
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
4. Run `migrate:status` against production with the current release: only the
   migration named above may be pending.

In the window, follow the documented upgrade steps with these choices:

- step 3: also take the before fingerprint with `data-snapshot.sh`;
- step 5: `migrate --force` only, no seeder; take the after fingerprint and
  compare;
- before step 6: start `device-label-ocr` and wait until it is healthy;
- steps 6 and 7: recreate `web` with `app`, and the edge, as documented.

Right after cutover, test OCR on a phone with real labels: product match,
serial offer, the "not in the catalogue" message for a code that isn't, and
the hard-to-read mark on a deliberately blurred photo.

Rollback: keep the database, select the previous app and web digests, start
them with the previous Compose files, stop `device-label-ocr`, recreate `web`
and the edge.

## Known limitations and open items

- OCR on hard photos: on 8 of 38 test copies the serial is not read at all
  (the operator types it). A tilted photo can add a second, misread reading
  of the same code next to the right one, shown as an unknown product or an
  extra possible serial; nothing is preselected among several, and the
  operator compares them with the photo. The copies are synthetic turns and
  tilts of one real photo of one label model (an HP ProBook); photograph real
  labels of the fleet's makes at work, also tilted, before relying on it.
- The OCR service now needs more time and memory per photo (see above). Check
  the production host's headroom with its other services before the release.
- At work: CPU and memory headroom on the production host with its other
  services (to size the OCR limits), production `migrate:status`, the CI build
  step, and phone acceptance.
