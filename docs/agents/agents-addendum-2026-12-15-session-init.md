# 2026-12-15 - Serial Search And OCR Branch Review

The owner requested a status check before continuing development. The active
production release is `e614545d1b`. Remote `master` and the guide checkpoint
both point to `5425442fc9`, which adds the deployment record.

## Development starting point

- `origin/claude/serial-search-label-ocr` at `d77e52ea2b` is six commits
  ahead of remote master and includes the initial OCR work. Its plan and
  December 12 addendum describe several stages. Read the later entries for
  the completed push, phone review and subsequent serial wording changes.
- The workstation's port 8011 still uses `codex/device-label-ocr-dev` at
  `8a67ceb7c8`. Preserve its ignored OCR Dockerfile. The separate local
  master has uncommitted changes. Use an isolated checkout of the newer
  branch to test its rebuilt frontend and OCR service.

## Findings and next checks

- Ran the branch's PHP extractor with synthetic lines in a disposable
  read-only container without network access. The single-field control
  worked. For `SN: TEST123 Product ID: DEMO8EA#ABH`, both proposals were
  `DEMO8EA#ABH`. Reversing the fields made both proposals `TEST123`.
  A trailing MAC was also proposed as the serial. Add regression cases for
  multiple fields on a line and keep multilingual qualifiers working.
- The review JavaScript preselects the first enabled option even for an
  ambiguous model. Require an explicit choice, allow skipping fields, and
  check rapid rescans and delayed model-field responses before acceptance.
  Replace real device identifiers in the branch's public test examples.
- Navigation still submits to the tag-only route. The branch proposes a
  shared lookup, partial suggestions and an existing-device warning in OCR.
  Preserve the printed QR route and filter matches by visibility before
  deciding whether to open a record or show choices.
- OCR is optional and wired into development Compose only. Test real phone
  labels, large photos, mobile identifiers, manual fallback and shared-host
  capacity before enabling it in production. No schema change on this branch.
- Reviewed source and release status only. No checkout switch, merge,
  deployment or print. Full suites and physical acceptance were not rerun.

## PX13 development and release access

- Prepared a [second-laptop handoff](secondary-development.md) and a private
  transfer kit outside Git on the primary laptop.
  The kit contains a read-only local check, these notes, the handoff,
  instructions, the public Inbit CA, the pinned NUC host public key and a
  separate SSH configuration. PX13 must keep its own development credentials
  and generate or reuse its own dedicated SSH key.
- Confirmed the primary workstation's existing deployment login and the
  NUC host fingerprint over pinned SSH. The current release resolved to
  `e614545d1b` and the production unit was active. The dated backup, resume
  and cutover helpers are on the server under that release's incoming
  directory. Read the December 10 recovery note before adapting any helper.
- Verified the TLS hostname and issuer with OpenSSL. Windows curl reported
  unknown revocation status. A TLS client using only the exported public CA
  verified the live chain and returned HTTP 200 on health and login.
  The old checkout's development certificates were excluded.
- The preflight passed seven simulated cases and identified expected
  differences in this Windows checkout. The six command examples passed
  Bash syntax checks. No application changes or PHPUnit runs.
- The older Windows tree has draft onboarding, printer settings and print
  node work outside the OCR branch. Reconcile separately if needed. No
  copying of whole worktrees, private keys, data or production configuration.
- Pending after access point work and private file transfer are the actual
  PX13 inventory, local login and OCR checks, SSH public key enrolment,
  production browser trust and release rehearsal. No network, server, access
  or PX13 configuration changed.

## Push preparation

- The November onboarding drafts describe superseded releases and machine
  paths. Folded their source map and environment checks into the new handoff.
  The original transfer kit retains the initial handoff snapshot.
- Compared all 47 source files under the old local `scripts/print-node`
  folder with the standalone print-node repository at `8033701`. Every file
  has a counterpart. Eight differ after line-ending normalization, including
  the collector, agent, enrollment and image builder. The standalone checkout
  has a local handoff update and no configured remote. Preserve it separately.
- The legacy application worktree also contains a printer settings panel.
  Recover the printer changes separately against current master, retaining
  the newer location labels, password rules and QR script. Keep the existing
  development mounts, access point work and private files undisturbed.

## Printer settings recovery

- Recovered only the application settings panel, discovery, migration and
  tests. Retained Office and Storage display labels, current password rules
  and the shared print script. Added an explicit return to server defaults.
  No printer calibration or node code changed.
- The isolated SQLite selection passed 42 tests with 265 assertions. Focused
  PHPStan and PSR-12 checks passed after formatting corrections. The current
  app vendor volume and generated frontend manifest were read-only inputs.
  No browser, physical output, live discovery, full suite or deployment checks.
- Simulated a merge with the remote OCR tip `d77e52ea2b` using Git's
  merge-tree. There were no conflicts. Ran the resulting PHP sources in
  an isolated, network-disabled container with a read-only development
  vendor volume and the existing OCR frontend manifest. The expanded
  SQLite selection passed 80 tests with 345 assertions, including asset,
  component, settings, PDF and OCR tests. This did not build the new OCR
  frontend or test a live OCR engine. The OCR review findings above remain.
- Prepared a separate private Git bundle from the print-node repository
  plus the uncommitted handoff as a patch. An offline clone reproduced the
  expected commit and the exact working handoff hash. No card images,
  private provisioning inputs or node repository files entered this branch.

## Local OCR and serial search review

- Confirmed `origin/codex/label-printer-settings` at `05b451f789`. The
  separate local branch `codex/ocr-serial-search` in the label-printer-settings
  checkout integrates Claude's code at `d77e52ea2b`. The later PX13 handoff
  at `ed79323256` only updates the December 12 addendum. It supersedes the
  earlier transfer status. The three OCR findings it lists are addressed
  on this local branch. Coordinate before duplicating the fixes on PX13.
- [OCR](../device-label-ocr.md) keeps adjacent identifiers separate in
  either order. Multiple candidates and existing serials default to skip.
  The operator can open an existing visible record, review ambiguous
  choices or leave individual fields unchanged. New uploads supersede old
  responses. Model-specific fields wait for the corresponding request.
  Replaced real-looking test identifiers in the current PHP and Python tests.
- [Search](../sequential-identifiers.md) in navigation and manual Scan
  resolves visible active records across assets and tracked components.
  The full results page includes both types. The existing printed QR and
  API routes remain separate. No OCR or search database migration.

### Repeating the local review

1. On the primary laptop open `http://127.0.0.1:8012/login` while Docker
   containers `snipeit-serial-review` and `serial-review-ocr` are running.
   This loopback-only demo has its own SQLite data and disabled printing.
   The standard dev stack and the older preview on port 8011 are separate.
2. With the local demo administrator, type `450G` in navigation. Check the
   two HP hits, keyboard selection, Escape and the all-results link.
   Submit `dev-hp450g8-complex` directly. Repeat on Scan with `surf` and
   `dev-surfpro4-edge`.
3. On Add Asset choose a clear photo containing the synthetic line
   `SN: TEST123 Product ID: 2E9F8EA#ABH`. Verify the HP catalogue match
   and serial on the form before saving. Add a second line
   `Serial Number: DEV-HP450G8-BASELINE` to check the existing record
   link and the unselected serial group.

### Evidence and remaining checks

- The isolated test container cleared cached config, verified
  `testing sqlite :memory:` and generated temporary Passport keys.
  The focused set passed 154 tests with 762 assertions, including
  `IdentifierLookupTest`, `IdentifierDuplicatesTest`, `ScanResolverTest`,
  `DeviceLabelOcrTest`, `DeviceLabelCandidateExtractorTest`, intake,
  images and printer regressions. Four Python service tests passed.
- The production frontend build, PHPStan on the changed services and
  controllers, and focused PSR-12 checks passed. A separate check on the
  whole Asset model also found pre-existing issues involving the unused
  serial helper, image relation typing and workflow summary annotation.
  Kept those outside the lookup work. The model change types the existing
  `model()` relationship for the suggestion query.
- Headless Chrome exercised keyboard search and 390 px layout. Real OCR
  on synthetic label images separated fields and detected a demo serial.
  Simulated slow responses checked overlapping scans, ambiguous choices,
  skipped fields and IMEI after a delayed custom field load.
- This preview used the existing local OCR runtime with the new service
  source and warmed model cache, one worker and two threads. It does not
  qualify a fresh production image. Full suites, physical phone capture,
  realistic label accuracy, live-scale database performance and production
  host capacity remain untested. No production changes or printer output.

## Phone access on the development laptop

- The regular dev site returned 503 with the web setup warning. Its app
  container had started with only the base Compose file. The template
  database host pointed to loopback and no database was selected. Check
  connectivity and the active Compose files before assuming a fresh install.
- Verified the existing local override in a temporary container, then
  recreated just the dev app with the override and reloaded nginx. Pinned
  both files in that checkout's ignored local environment. A plain Compose
  dry run kept the running services. Health and login returned 200. No
  web setup, seeding or migration. The existing MariaDB development data
  retained 19 assets and 21 users.
- For the December 15 phone test, port 8443 on the dev hostname served
  the same SQLite demo and app volume as loopback port 8012. The temporary
  proxy required separate browser authentication, used the existing dev
  certificate and a distinct secure session cookie, and was limited to a
  six-hour session on the Wi-Fi address. This temporary listener was
  retired early when the owner requested the regular dev hostname.
- Checked the 24 changed application source files against Git at
  `90a39811b4`. Chrome at phone width reached Add Asset via HTTPS,
  uploaded a synthetic label for live OCR, applied the values without
  saving, and passed navigation and manual Scan lookups. The physical
  phone's network, camera and real labels still need a user check.

## Current dev site

- Use the normal HTTPS dev hostname on port 443 and the existing dev login.
  The app and web containers now mount the label-printer-settings checkout
  on `codex/ocr-serial-search`. The app uses the existing local MariaDB
  service, uploads, application key and storage. The separate 8012 sandbox
  still has its own SQLite data. The 8443 listener has been removed.
- Local Compose overrides select the tested frontend bundle and connect
  the app to the existing `serial-review-ocr` container on its private
  network. Both local checkouts select the same Compose files. Keep those
  overrides and service credentials private. If Docker restarts, check
  `docker ps -a` and start `serial-review-ocr` if stopped. A new frontend
  build must also refresh the mounted JS, CSS and Mix manifest together.
- Ran only `2026_10_06_120000_add_label_printers_to_settings` on local
  `snipeit`. Migration count went from 486 to 487 with none pending.
  The nullable setting retained its default and the counts remained
  19 assets and 21 users. No data reset, seeding or production access.
- Chrome at 390 px verified the Dutch Add Asset form, live OCR with a
  synthetic label, a partial serial, exact lookup and the printer panel
  on the regular site. No asset was saved or label printed. Existing
  missing logo and avatar files still return 404. Physical phone testing
  remains open. This runtime change did not require a new PHP test run.

## Phone OCR diagnostics

- The first phone request returned 200 after about 46 seconds. The detector
  processed a nearly full 3024 by 4032 frame. The worker reached its 3 GiB
  memory limit and reported about 1.2 GB of swap. It did not crash.
- Limited only the detector input to 1536 pixels on its longest side.
  Reloaded the dev OCR worker. A different synthetic image at the same
  resolution took 15.1 seconds in the service and 15.8 seconds end to end.
  Observed peak worker memory was 1.73 GiB with zero swap. This is a
  functional check, not a controlled comparison of the same photograph.
- The new build on the regular dev hostname includes a timer, download of
  the original photo and the initial scan reporting flow (replaced below).
  Local debug mode was enabled only on that checkout. The report action
  reuses the actual scan. Verified the expected and detected values, 27
  lines, box coordinates and full image dimensions from the private saved
  report. Removed the synthetic test report. No asset was created.
- The extractor recognizes Product Code and declines unrelated next lines
  when the boxes are distant. Any separate-line serial requires a choice.
  An explicit serial from a tapped line clears the automatic selection.
- At review time the regular dev catalogue contained no NUC model or
  product code. The September 29 production release notes mention
  `SWNUC12WSKI5000`. Verify the specific device against an operator report
  before recommending a catalogue change. No production query or data edit.
- Tests passed on the isolated in-memory SQLite database after config
  clearing and preflight (72 tests, 339 assertions). Five Python tests
  passed with one existing test-client deprecation warning. The production
  Mix build passed. Only the OCR JS and source map changed in the manifest.
  Focused PHPStan and PSR-12 checks passed. Real phone accuracy, rotated
  label accuracy, capacity under concurrent load and full suites remain open.

## Direct photo review

- The owner requested direct image inspection without a report. On the
  regular dev site, use [one-tap photo sharing](../device-label-ocr.md#sharing-a-development-photo).
  Only a sanitized photo is retained for the signed-in user. No expected
  fields, saved text, feedback form or reference handoff is needed.
- Reviewed the supplied NUC photo and independently confirmed the serial
  with a Code 128 barcode read. The shorter identifier on the label is a
  regulatory model. The exact product code includes the processor suffix.
  No matching NUC variant was present in the regular dev catalogue.
- Replayed the image on the Dutch Add Asset form at 390 px. OCR took 6.1 s
  and found 54 lines. The correct serial appeared in the first viewport
  and reached the unsaved form. The only product suggestion was the full
  product code. All original lines remained available in the expandable
  section. No product, asset or production data was changed.
- Isolated PHP tests passed (73 tests, 347 assertions), as did the
  production frontend build, PHPStan and focused PSR-12 checks. Regression
  data is synthetic. Test other devices and catalogue variants separately.

## NUC12 catalogue check

- Production had one active Intel NUC 12 variant matching the full product
  code. A read-only query supplied the model and its catalogue dependencies.
  Added that variant, Intel, the NUC asset category, five model attributes,
  the DDR4 SO-DIMM option and a two-module memory template to regular dev.
  Mapped definitions by key and options by value. Verified the stored values
  against production and left the generic dev RAM definition intact.
- The resolver returns 16 GB from two 8 GB DDR4 SO-DIMMs at 3200 MHz,
  plus the i5-1240P, 256 GB NVMe, Windows and 2022. The same photo now
  yields one exact variant and one serial. Applying them on the 390 px
  Chrome form loaded the expected specification without horizontal overflow.
- This was a local catalogue change. No seed, OCR rule or production edit
  was needed. Dev retained 19 assets, 21 users and one component instance.
  The production diagnostics item "Geschiedenis wissen" was outside the
  catalogue import. Asset saving and workflow parity were not tested.

## Private OCR handoff

- The offline checkpoint `af2d5a5a8f` builds on `ed79323256`. It includes
  the printer settings integration, serial search, OCR fixes and direct
  photo sharing through `6d8d1345c8`. The earlier Claude branch alone lacks
  those changes.
- The owner subsequently approved publishing the integrated branch
  `codex/ocr-serial-search`. Use that branch for online continuation.
  If the bundle was already imported, compare histories before switching.
  The archive, real photos, local configuration and database stay off Git.
- Follow [secondary development](secondary-development.md) using the
  imported branch. Check the actual Compose mount, local OCR service,
  frontend build and pending printer settings migration on PX13. The dev
  catalogue is separate on each machine. Use a synthetic label for a known
  local product first. No production access is needed for this check.
