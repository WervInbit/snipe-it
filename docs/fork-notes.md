# Fork Notes

Maintain this log to highlight differences between this fork and upstream Snipe-IT. Add a dated section whenever features change, regressions are fixed, or documentation diverges. Reference pull requests or issues when available.

## Update Log

### 2026-12-30

Everything from the section of 2026-12-15 up to this one went live on 2026-12-30 with
release `da88b9d305`; see
[the production record](releases/device-label-ocr-production-2026-12-30.md).

Laravel 12 instead of 11, the version upstream Snipe-IT uses too. Live since 2026-12-30.
Nothing changes in how pages or workflows behave.

- Laravel 12.78 contains the three fixes that this fork patched into Laravel 11, so the
  patches and their audit exceptions are gone. The patch mechanism itself stays.
- New major versions come along: the backup package 9, the SAML library 4 and, for
  development only, PHPUnit 11 and Larastan 3. User provisioning (SCIM) uses the
  Laravel 12 branch of the same package, which also has one small fix.
- Encrypted custom fields for numbers and yes/no pass an extra argument that Laravel now
  requires. All encrypted field rules have a test.
- Backups stay unencrypted, as before. `config/backup.php` now says so with an empty
  password, because the new package no longer accepts an empty encryption setting.

The tray reminder flags a component once. Live since 2026-12-30.

- A component that lies in a tray for a day becomes "Unknown" once, with one line in its
  history. The reminder used to do this again every 15 minutes, so the pages of the
  component and of its device kept growing.
- Poor and Broken stay, and so does a condition that someone set while the component was
  in the tray. The reminder used to overwrite both.
- The repeated lines of before stay in the database and show as one line that says how
  often it was repeated. No migration and no setting.
- Lines that the system wrote say "System" instead of `general.system`.
- "My tray" and its labels are the same as before.

The label scan reads more serials right and no longer hides a doubtful one. Live since
2026-12-30. No migration. See [Device Label OCR](device-label-ocr.md#reviewing-the-suggestions).

- The scan also reads the code on the label: HP's small square code, or the stripes that
  belong to the serial. That value goes first, says where it comes from and gets no
  warning.
- The least certain character decides about the warning, not the average of the line.
- One or two doubtful characters become a question, "6 of 5?", with both readings, the
  differing characters marked and that line of the photo upright beside them. Nothing is
  selected.
- **Nieuwe foto** opens the camera again, from the bottom of the window and from the
  message that nothing was recognised.
- The scan service has one engine instead of two. Photos that come in at the same moment
  are read one after the other, and the app waits up to 100 seconds for them. The
  production image allows 20 PHP workers instead of 5, so waiting scans don't hold up the
  other pages.
- A new package in the scan image: zxing-cpp 3.2.3, for the codes.

Six small things that turned up on a copy of production's data. Live since 2026-12-30. No
migration and no setting.

- Searching part of a tag or serial, also fewer than four characters, opens the list of
  devices and components that contain it. When there are none, the device list searches
  for the text and says so. Before, it showed every device. An ampersand or a quote in
  the search text no longer gets garbled.
- The warning about missing workflows says which ones have not passed yet.
- People who may change a component see the button to add a file on its page. The list of
  files loads there and on the page of a model number.
- `resources/lang/nl-NL.json` is new: Dutch for the workflow list and for the condition,
  status and history of a component. Notes that were saved in English stay English.
- "All workflows" on a phone shows the whole name, with the buttons below it.
- Every text that the code asks for by name exists. `TranslationKeysTest` checks this.

### 2026-12-29

Post-Swap Component Check. Live since 2026-12-30. What was finished stays finished; a
component that is swapped afterwards gets its own new step, where the device is now.

- After a swap the workflow list shows "Post-Swap Component Check: " with the steps
  concerned, after the last finished workflow. The green message after placing a
  component has a button to it. Workflows that have not started wait for it, and the
  device is not ready for sale until it passed.
- Refurbishers do the check without a supervisor. The sale window names the check
  instead of a missing workflow; selling anyway with a reason stays possible.
- A component that fails before its workflow is finished keeps its answer, marked as
  replaced, and the next one gets a new line in the same list.
- The answer about the old component stays where it was given, with a note, and can't
  be changed any more.
- A step that is added to a workflow is asked only on devices that have not finished
  that workflow. This includes optional steps.
- A new component with an Unknown condition becomes Good when its check passes.
- Placing a component asks nothing when no step is linked to its category, its
  definition or the specification it determines. Only when a checked component went
  out and no known one came in, a "Custom Component" counts as the possible
  replacement and can be checked.
- A second additive migration. See
  [Which Finished Checks Still Count](workflow-migration-upgrade.md#which-finished-checks-still-count)
  and the [agreed plan](plans/part-swap-follow-up-check-2026-12-26.md).

### 2026-12-26

Six fixes from the whole-project review. Live since 2026-12-30.

- Finished checks stay finished. Each check is judged by itself instead of by one
  hash of the whole workflow, so editing a step, its order or a component's
  condition cancels nothing. This adds an additive migration. What happens after a
  component swap was changed on 2026-12-29, see above.
- The scheduler refreshes the stored workflow state that an edit cleared, every
  minute. The device list shows `Updating` until then instead of a warning. Working
  out one device takes about a quarter of the time it did.
- The active checklist shows a check as done only when the server stored it. A
  failed save says why, keeps the answer, note and photo on the screen, blocks
  Done, and is sent again after signing in or when the connection is back. An
  answer is not stored under the name of someone else who signed in meanwhile.
  Answers and notes also survive a reload in the same tab. Two quick taps are
  handled one after the other, so a finished run no longer stays In progress.
- An enlarged photo on the checklist closes with its ×, and Cancel works in the
  delete-photo window. Both buttons did nothing before.
- A form that is sent after the login ran out comes back filled in after signing
  in again, once, within 30 minutes. Files and passwords are not kept.
- The workflow list and its buttons fit on phones from 360 pixels wide, the last
  buttons are no longer covered by the floating one, and the Tests page is no
  longer cut off on tablets and small laptops.
- Each warning shows once.
- The Ready for Sale and Sold window closes after saving and shows the new status.
- `scripts/production/data-snapshot.sh` can leave out columns that a release
  changes on purpose, so the rest of those tables is still compared.

### 2026-12-15

- Added [direct development photo sharing](device-label-ocr.md#sharing-a-development-photo).
  The phone shows the serial and product suggestions before the complete
  text. Regulatory model lines are excluded from product suggestions.
  Detection limits working image size, the phone displays elapsed time
  and a separate-line serial requires explicit review.

- The local integration branch adds [serial and tag search](sequential-identifiers.md)
  to navigation and manual scans. Visible matches determine whether to open
  one item or display a chooser. [Label OCR](device-label-ocr.md) now
  separates adjacent fields, flags existing serials and waits for model
  fields before applying mobile identifiers. OCR defaults off. These
  changes add no migration beyond the separate printer settings change.

- Recovered [label printer selection](label-printer-settings.md) for
  superusers. The nullable settings column keeps the existing environment
  defaults until a selection is saved. The shared label widget retains its
  location names. Both print endpoints reject unconfigured destinations,
  including when the approved list is empty. Release review is pending.

### 2026-12-10

- Deployed the new-asset intake ordering from exact commit `e614545d1b` with
  no migration or seeder. Status, Location, Available for webshop, and Legacy
  product options now precede the longer specification section in production.
  The verified pre-change recovery point is retained on-host and off-host;
  entity, workflow, migration, queue, and failed-job baselines remained stable.
  See the
  [production release record](releases/asset-intake-order-production-2026-12-10.md).
- Reordered new-asset intake so Status, Location, and Available for webshop sit
  directly below Model, before Legacy product options and model specification
  attributes. Existing-asset edit ordering is unchanged, and the shared fields
  render from one partial.
- Defined the QR alignment follow-up as queue-and-template calibration rather
  than a global label-layout change. Each 330/Twin side/400 queue will retain a
  bounded X/Y offset with preview, reset, one controlled test label, and audit
  data while central CUPS continues to own media, driver, input-slot, and route
  defaults.

- Added a disabled-by-default, additive `Scan device label` path to Add Asset.
  It proposes serial, exact catalogue product code, IMEI and EID values for
  operator review without replacing the QR scanner, saving the asset, or
  persisting the uploaded label image.
- Added an authenticated/rate-limited Laravel proxy and an internal CPU OCR
  sidecar using PP-OCRv6 with OpenVINO. Product recognition resolves against
  every active `model_numbers.code`, so later catalogue entries require no OCR
  rule or primary-model fallback. See [Device label OCR](device-label-ocr.md).
- Kept production disabled while the separate deployment in progress finishes.
  A separate development-only application is available for interactive
  acceptance before any production enablement decision.

### 2026-12-08

- Refreshed the production web image's exact Nginx package pin from
  `1.30.8-r1` to the repository's replacement revision `1.30.8-r2`. The
  immutable Alpine base is unchanged, and the production-container regression
  now rejects the retired package revision before deployment.
- Qualified the `Legacy product options` follow-up on exact app/web images and
  a populated production-clone cold restart. Quality selection and complete
  legacy readiness passed authenticated development acceptance; partial legacy
  evidence remains guarded. Production deployment is still pending a fresh
  recovery point and authenticated post-cutover acceptance.
- Normalized an omitted `AGENT_USER_ID` before token-only workflow reports
  create their audit row. Empty configuration now records unattributed agent
  evidence with a null user, while malformed non-empty IDs still fail closed;
  this avoids a database foreign-key error when agent attribution is optional.
- Added three production HP ProBook 450 G8 product IDs as ordinary peer
  catalogue records rather than hardcoded presets: `2E9F9EA#ABH`,
  `2X8A5EA#ABH`, and `27J13EA#ABH`. Their expected RAM layout, LTE modem, and
  keyboard/backlight differences resolve through reusable component data.
- Added optional, unique 15-digit IMEI and 32-digit EID asset fields through a
  standard custom-field set assigned to the G8 base model. Existing assets and
  the legacy primary pointer were not changed. See the
  [production catalogue record](releases/hp-probook-450-g8-variants-production-2026-12-08.md).

### 2026-12-03

- Deployed the asset-workflow release from exact commit `22486c8c621c` after
  current image scans and a populated production-clone cold restart. Production
  received only the two reviewed additive migrations, the least-privilege
  permission seeder, and the mandatory 18-asset readiness rebuild. Entity and
  history counts, identifiers, uploads, queues, and failed jobs remained
  stable; all seven services are healthy on immutable registry digests. See the
  [production release record](releases/asset-workflow-production-2026-12-03.md).
- Refreshed the Alpine production-web pins after the 3.24 package repository
  retired the prior revisions: `libcrypto3` and `libssl3` now use `3.5.10-r0`,
  Nginx now uses `1.30.8-r1`, and the BusyBox runtime packages now use
  `1.37.0-r32` after `CVE-2026-140044` was published. The
  production-container regression tracks the exact replacements so stale or
  vulnerable repository pins fail before deployment.
- Backported Laravel's official `b7f41a9` request key-byte limit to the retained
  Laravel 11 line after the current scanner database disclosed
  `CVE-2026-142612`. The checksum-pinned patch caps cumulative transformed key
  work, avoids copying unchanged arrays, and has direct amplified-JSON tests.

### 2026-12-01

- Refreshed production runtime pins that left their base-image repositories:
  Debian `libpcre2` moved from `10.42-1+deb12u1` to `10.42-1+deb12u2`, Alpine
  `libcrypto3` and `libssl3` moved from `3.5.8-r0` to `3.5.9-r2`, and Alpine
  `libexpat` moved from `2.8.5-r0` to `2.11.0-r0`. The production-container
  regression tracks each exact replacement pin.
- Removed the production dependency release blocker with compatible lockfile
  updates, including patched `probe-image-size`, `source-map-js`, DOMPurify,
  archive/URI, date, selector, process-launch, proxy, crypto, SVG, and HTTP
  transitive packages. A clean install, four Node security/compatibility tests,
  and the production asset build pass without tracked bundle drift.
- The production npm tree now has no critical/high findings and only the two
  known moderate Bootstrap 3/AdminLTE 2 metadata records. Reviewed Bootstrap 3
  backports remain applied and tested; the semver-major Bootstrap 5/AdminLTE 4
  migration is intentionally separate.
- The complete development lock has no critical findings. Its two remaining
  high findings are confined to Laravel Mix 6's transitive webpack development
  server/middleware, which has no compatible fix and is not shipped in the
  production tree. Network-exposed hot development is prohibited until that
  build stack is replaced.
- Prepared, but did not execute, the asset-workflow production sequence for
  legacy evidence, mobile/History repairs, readiness caching, image/API
  boundaries, tag-only model assignment, and status UX. See the
  [2026-12-01 release checkpoint](releases/asset-workflow-production-preparation-2026-12-01.md).

### 2026-10-01

- Corrected the visible label of the existing `programeerbare_toets` laptop
  attribute to `Programmeerbare toets` and assigned it to the verified HP
  ProBook 450 G8 `2E9F8EA#ABH` plus an existing HP ProBook 450 G9
  `6A140EA#ABH` model number. The established internal key is retained.
- Programmable-key workflow content remains administrator-managed. Catalogue
  seeding does not create or rewrite the item, its applicability, profile
  membership, instructions, or history.
- Added an `Optical Drives` component category with unassigned, asset-only
  DVD-ROM and DVD+/-RW definitions. Models gain an optical drive only when an
  administrator explicitly adds the matching expected component.
- Workflow Items and workflow-profile Included/Available lists now have live
  search across item identity, applicability, help text, requirement, and
  result mode. Drag reordering is unavailable while a filter is active so the
  hidden rows cannot produce an ambiguous saved order.
- The administrator-authored `Geschiedenis wissen` content remains local and
  is not changed by the foundation seeder.
- Deployed this slice to production from application commit `2f703760d8` with
  immutable, content-verified, zero-HIGH/CRITICAL app and web images. The
  controlled rollout ran only the three catalogue seeders, preserved the
  operator-owned workflow content, retained zero duplicate identifiers, and
  completed with all services healthy. See the
  [production release record](releases/workflow-catalog-search-production-2026-10-01.md).

### 2026-09-29
- Added the production catalogue baseline for HP ProBook 450 G9 product ID
  `6A140EA#ABH` without a deployment or physical asset. It reuses existing
  laptop components and adds only the missing i5-1235U motherboard, 42.8 Wh
  battery, HDMI 2.1b, and 802.11ax/6 GHz/Bluetooth 5.2 definitions. See the
  catalogue update in
  [the production release record](releases/refurbisher-followups-production-2026-09-29.md).
- Deployed configurable numeric component aggregation from application commit
  `4751683ac0`. Existing numeric attributes remain additive except
  `ram_speed_mhz`, which keeps distinct speeds so the production NUC now shows
  `3200 MHz` instead of `6400 MHz` while retaining `16 GB`. The controlled
  rollout preserved all current entity counts and identifiers; see
  [the aggregation production record](releases/numeric-component-aggregation-production-2026-09-29.md).
- Deployed the refurbisher follow-up release from application commit
  `0df107a50b` using immutable app/web digests after clean-build, contract,
  runtime, and zero-HIGH/CRITICAL vulnerability gates. The controlled rollout
  preserved baseline data and zero-duplicate checks, ran only the two intended
  additive migrations, and completed a physical `dymo330` QR-label job. See
  [the production release record](releases/refurbisher-followups-production-2026-09-29.md)
  for backup hashes, image identities, verification evidence, rollback anchors,
  and the remaining authenticated/manual acceptance checks.
- Refreshed the production web image's pinned Alpine `libexpat` runtime package
  from `2.8.4-r0` to `2.8.5-r0` after the older package left the pinned base
  image's repository; the production container contract tracks the new pin.
- Pinned the app runtime to Debian's fixed `libpcre2 10.42-1+deb12u1` and
  `libssh2 1.10.0-3+deb12u1` revisions after the pre-deployment vulnerability
  gate identified five HIGH findings with available fixes in the base image.
- Moved the permission-aware New Asset action from the recent-device panel to a
  full dashboard tile directly beside Assets. The tile uses the dashboard's
  existing responsive presentation and remains hidden from users, including
  ordinary Refurbishers, who cannot create assets.
- Removed duplicate New Asset buttons from the recent-device header and empty
  dashboard action row. The recent-device panel now renders only when it has
  rows to display.
- Account menus now identify the active session with the signed-in user's full
  name and username. The compact Refurbisher header also exposes the name on
  desktop without removing password, logout, or Remember Me behavior.
- The asset-created page now sends its QR label through the authenticated
  server-print endpoint instead of linking directly into public storage. It
  renders the label server-side and dispatches it to the configured default
  CUPS/`lp` queue, preventing the former 404 without opening a browser PDF.
- Refurbisher release regressions now explicitly cover Supervisor Afgevoerd
  access, status-rule persistence, attribute-generated workflow items, stable
  completed-run timestamps, and locked lifecycle semantics.

### 2026-09-22
- Added the refurbisher follow-up application slice: compact account controls,
  permission-aware New Asset/quality actions, Scan QR wording, and a five-row
  per-user recent-device dashboard list. Remember Me remains available on
  desktop and mobile.
- Status labels now support editable group/user View and Choose/use rules plus
  configurable required transition notes. Exits from Sold, Broken/Parts, and
  Destroyed lifecycle stages are Admin-only and require a reason and exact
  asset tag/QR confirmation with status-history audit data.
- Workflow completion now reflects completed cards in green, keeps the Klaar
  action disabled with guidance until required work is saved, returns to the
  asset Workflows tab, and reports when all workflows are complete. Foundation
  workflow seeding preserves administrator-managed item/profile content and
  order; local operational steps stay manual.
- Successful asset creation now opens one focused result/QR page, including a
  single multi-create summary. Asset detail puts Serial immediately below the
  asset tag. Existing hidden/deprecated model/component attributes remain
  editable/removable without becoming eligible for new assignment.
- See [refurbisher follow-up configuration](refurbisher-follow-up-configuration.md)
  for the required manual Dutch status matrix, Afgevoerd, workflow steps,
  camera-permission guidance, and the unresolved 6400/3200 MHz data check.

### 2026-11-17 - Manual Repository State Reconciled

- Aligned manual entry points, specification headers, backlog and ownership
  with the finished 25-pair/68-page delivery and owner-reported NAS copy.
  The current register and lightweight JSON ledger identify exact delivered
  versions/files/hashes without claiming a live NAS inventory or acceptance.
- Preserved former project/registry indexes as explicit history. Shared saved
  native masters own later human edits; future revisions compare them before
  synchronizing PDF, specification/review and version metadata. Technical
  production is complete; release/reader/fresh-device evidence remains open.
- Documentation/metadata only. The sealed local delivery, NAS files, manual
  content and unrelated application work remain unchanged. Root outputs stay
  ignored; repository source publication is separate from the owner's NAS copy.
  [Manual entry](manuals/operator-guides/README.md).

### 2026-11-17 - Manual Checkpoint Made Clone-Verifiable

- Replayed the scoped manual checkpoint onto current `origin/master` without
  importing the dirty root checkout's application/printer work. Shared history
  conflicts retain both product and manual records; no deployment is implied.
- The guide package verifier now distinguishes committed links from exact
  historical/local artifact paths declared in manifests. Undeclared missing
  relative links still fail, so a fresh clone no longer needs a 198 MB ignored
  archive merely to run its source checks.
- Registered the three retained CAT draft PDFs that were previously outside
  their manifest, and fixed cross-platform bytes for the two hash-locked SVG
  baselines. Manual tooling now uses patched Sharp0.35.5. Package tests and the
  dependency audit pass; no native/PDF guide content or acceptance changed.

### 2026-11-12 - Portable Shared Handleidingen Folder

- Created the approved flat PDF/Affinity delivery with descriptive paired
  filenames, offline Dutch task navigation and root AGENTS.md. The _Beheer
  register/text/specifications/rules, original images, native image maps and
  dated application context support unfamiliar models without chat history.
- All170 native image placements are Embedded; four isolated single-file tests
  retain full pixels, recrop/undo and23 exact export pages. All original print
  PDFs remain byte-identical. Native test exports match67/68 pages exactly;
  AC-01's bounded phone-image colour variation is explicitly recorded without
  changing the generic strict comparison or inferring owner acceptance.
- Manual artifact/tooling scope only: no application/runtime/DB/printer or
  NUC change. The ignored root folder and ZIP are local deliverables, not
  published fresh-clone resources. [Current handoff](manuals/operator-guides/HANDOFF.md).

### 2026-11-12 - Reusable Guide Skill And Native Handoff

- Built/installed snipeit-operator-guides from maintained authoring rules and
  owner feedback, with case boundaries and a reusable exact IDML/PDF checker.
  Tested baseline comparisons, actual failure/repair cases and new guide cases;
  [test record](manuals/operator-guides/reviews/guide-skill-2026-11-12.md).
- Completed25 native guide conversions/68 pages and practical image, style,
  vector/master and representative catalogue edits. CAT-04 v8 adds missing
  point-of-use controls, USR-04 v9 fixes a screenshot-state caption and CAT-06
  retains its full URL at unchanged type size. Earlier artifacts are preserved.
- Assembled native/PDF/image packages without copied font binaries; four
  representative relocated packages reproduce23 pages and full image hashes.
  All68 pages have recorded visual review. No application, database or printer
  change; live-target, fresh-device, operator/A4 and exact acceptance gaps
  remain. [Current handoff](manuals/operator-guides/HANDOFF.md).

### 2026-11-05 - Owner-Run Affinity Conversion Script

- Prepared an all25/68-page script for manual execution in Affinity3.3.3.5004,
  with a copy/run page, explicit input identities, separate per-run outputs,
  native reopen before PDF export and optional image-resource packages.
- Passed24 offline input/flow/failure checks and reference checks against nine
  installed SDK files. No computer control, native execution or final guide
  delivery is inferred. See the [current guide handoff](manuals/operator-guides/HANDOFF.md).

### 2026-11-04 - All25 Guide Source And Affinity Preparation

- Prepared the owner's selected newer guide set as25 proposed versions across
  68 A4 pages, with repaired account/component/catalogue navigation and control
  evidence, a central change list and equal-width old/new comparisons. Genuine
  original captures, live paragraph/style IDML, editable vectors and common
  master objects are included. Historical acceptance/runtime selections stay.
- Native `.af` and final PDF creation remain incomplete: both desktop runtimes
  fail before initialization, and the owner will restart later. Application-note
  validator/configuration alignment and a clipped native status-choice capture
  also remain release checks. No application, database or printing change. See
  [the execution handoff](manuals/operator-guides/reviews/final-set-preparation-2026-11-04.md).

### 2026-11-04 - Operator Guide Pilot

- AST-03 v19 is an unaccepted two-sided pilot restoring the named Dashboard
  creation control alongside duplicate search while retaining registration,
  optional notes, Save, printing, placement and verification. The comparison
  includes accepted v15, rejected v18 and a central change list. Reused Dutch
  captures still need a fresh live UI check; no application, fixture, printer
  or accepted guide selection changed. See
  [the exact review](manuals/operator-guides/reviews/AST-03-v19.md).

### 2026-10-08 - Three Manual Test Revisions

AC-01 v11, SC-01 v14 and AST-05 v8 are separate unaccepted test drafts under
the repaired authoring method, four A4 pages in total. The
[reasoning and change list](manuals/operator-guides/reviews/reauthoring-test-2026-10-08.md)
links exact artifacts, retained baselines and a visual comparison. Dutch demo
locale, owned synthetic clean release/save, untranslated app copy, mobile
history width and unperformed reader/physical trials are recorded separately.
No accepted selection, production behavior or concurrent printer work changed.

### 2026-10-08 - Manual Role And Focus Corrections

Owner feedback places the three earlier manual test drafts in requires-rework
state. Keep existing access-group names exactly and review a crop without
marks before adding focus for remaining search/confusion. Complete joint
forms/checks do not need repeated outlines. AC-01 v12, SC-01 v15 and AST-05 v9
are bounded unaccepted corrections preserving task text, source crops and
printed image size. The [feedback and exact review](manuals/operator-guides/reviews/emphasis-feedback-2026-10-08.md)
records each omission/retention and wider remaining gaps. No new capture,
application/database change, accepted selection, commit or printer change.

### 2026-10-20 - Five Operational Manual Revisions

AST-02 v10, WF-01 v16, WF-02 v14, AST-04 v8 and HELP-01 v9 are separate
unaccepted drafts following positive review of the corrected examples.
Seven A4 sides preserve task-specific structure, exact group names and useful
image scale while integrating current workflow order, result/evidence saves,
Klaar return and required QA audit note. HELP is a two-sided problem lookup.
The [reasoning and change list](manuals/operator-guides/reviews/operational-guides-2026-10-20.md)
links exact PDFs and visual comparisons. Controlled demo UI actions, synthetic
results and unperformed physical/reader trials are recorded separately.
No application source, accepted selection, printer, camera or card change.

### 2026-10-20 - Remaining Seventeen Operator Guides

The remaining active subjects now have separate working drafts: AC-02, AST-03,
CMP-01/02/04, USR-01 through USR-05 and CAT-00 through CAT-06. Together with
the previous eight proposals, all 25 active guide subjects are covered;
AST-01 stays retired. No new version is automatically accepted. The
[central change list and reasoning](manuals/operator-guides/reviews/remaining-guides-2026-10-20.md)
and [old/new comparison](../resources/manuals/operator-guides/review-rounds/2026-10-20-remaining-guides/review.html)
make every change reviewable. Exact group names, Dutch account settings,
task-dependent composition, useful screenshot scale and conditional warnings
carry through the batch. The 17 PDFs contain 56 A4 sides versus 52 baseline
sides; the four added sides preserve relevant explanations and alternatives.

Owned demo account, asset, component, numeric-attribute and group UI trials
provide genuine saved evidence. Existing shared catalogue records were not
saved; destructive branches, physical work/printing and reader trials remain
unperformed. The retained sources distinguish the mounted follow-up checkout
from the root and record translation/native-control and role-grant drift.
All pages were visually reviewed; artifact checks and separate frozen-HTML
reproduction passed. Historical accepted/review packages remain unchanged.
No application source, accepted/runtime selection, commit, deployment or other
agent's printer/camera/card work was changed.

### 2026-10-27 - Manual Navigation And Guidance Corrections

AC-02 v7 and AST-03 v18 are new unaccepted drafts correcting the owner's
navigation, lost-help and image-space feedback. The full batch has a
[concrete follow-up audit](manuals/operator-guides/reviews/navigation-and-space-feedback-2026-10-27.md);
only these two examples have been revised in this pass. The shared method now
preserves useful hint/recovery jobs, teaches transitions and terms, and reflows
content after removals. Registration notes follow the current root optional
rule; an older mounted create validator is documented as source drift.

[Compare the three corrected A4 sides](../resources/manuals/operator-guides/review-rounds/2026-10-27-navigation-and-space/review.html).
Genuine Dutch captures, source hashes, one owned synthetic registration, final
renders, QA and editable SVG interchange are retained. Native Affinity import
and physical/reader trials remain untested. Accepted artifacts, application
source, permissions, runtime selections, printer/camera/card work and commits
are unchanged by this manual pass.

### 2026-10-06
- Repaired the shared operator-guide authoring process after owner clarification:
  reader outcome, relevance and action/choice structure now precede evidence,
  composition and generation; rendered meaning and baseline support are reviewed
  separately from artifact checks. AGENTS.md and shared manual contracts require
  the method; nineteen proposal headers no longer treat generated HTML as
  instructional authority. Accepted guides establish the direction to develop;
  required updates and chosen improvements are judged in the complete revision.
  Reauthoring reconciles current standards, desired targets and retired points
  before baseline reuse and across the rendered result; historical acceptance
  does not override later owner decisions.
  No new PDFs or acceptance. See the
  [authoring method](manuals/operator-guides/authoring-method.md).
- Reviewed the twenty-five operator-guide subjects after owner rejection of
  AC-01 v10 and SC-01 v13 rework feedback. Recommended an editorial hold on the
  nineteen October replacements: generic added pages, misleading alternatives,
  reduced screenshot targets and English account-locale overrides need repair.
  Exact PDFs/accepted selections remain unchanged; see the
  [purpose and quality audit](manuals/operator-guides/reviews/guide-purpose-and-quality-audit-2026-10-06.md).

### 2026-10-01
- Generated 19 application-aligned operator-guide drafts / 66 A4 pages, with
  current account/navigation, handoff/release, creation/quality/status rights
  and numeric catalogue aggregation. Old/new review links and genuine local
  evidence are retained; new versions remain unaccepted and accepted selections
  are unchanged. See [batch review](manuals/operator-guides/reviews/aligned-guides-2026-10-01.md).
- Revised WF-01 to unaccepted v15 after owner feedback: Standard Diagnostics
  Start and waiting Cleaning form the entry example; "Bekijk de workflowvolgorde"
  replaces an unexplained agreement about a row. One page retained; prior PDFs
  and WF-02 are unchanged. See [v15 review](manuals/operator-guides/reviews/WF-01-v15.md).
- Created WF-01 v14 and WF-02 v13 as separate, explicitly unaccepted manual
  drafts for owner comparison. Fresh local captures show row-based workflow
  progression, result-label variants, evidence controls, and Done/Klaar return.
  Existing page counts and accepted artifacts are preserved; operational,
  physical-print, and exact-version reviews remain pending. See the
  [paired comparison](manuals/operator-guides/reviews/workflow-revisions-2026-10-01.md).

### 2026-09-17
- Fixed the workflow-profile dependency Select2 dropdown inside its long edit
  modal. It now positions against stable modal content instead of the scrolling
  modal and no longer lets Select2 reset modal scrolling while open.

### 2026-09-15
- Refined the current USR-05/CAT-05/CAT-06 v2 manuals after owner readability
  review: exact left-menu navigation and permission precedence in USR-05, a
  screen-based maintenance task finder and plain CAT-05 title, and an explicit
  verification-only purpose and three-outcome result for CAT-06. All pages and
  package checks pass; accepted PDFs and application behavior are unchanged.
- Workflow profiles now support editable dependencies and per-profile repeat
  policy. Dependencies require every Required item to be Pass/Done. Asset workflow surfaces render
  every applicable profile as a numbered progression list with guarded rows
  muted and explained. Web and agent start paths enforce the same rule; only
  authorized, explicitly confirmed web overrides with a required reason are
  recorded. An override permits only that exceptional start and never makes a
  later dependent eligible. Existing profiles are left unconnected for
  deliberate rollout.
- Required profile items now control progression: every required item must be
  Pass/Done for the default dependency rule, while optional items do not hold
  back the next workflow. Profile-item required/label settings are editable
  and authoritative at run creation/readiness.
- Workflow profiles now sort by configured `display_order` everywhere instead
  of promoting the default profile in lists, and the settings table supports
  persistent mouse/touch drag ordering. Default agent selection remains
  independent. Presentation-only reordering no longer invalidates current or
  legacy workflow hashes; the migration snapshots legacy profile order.
- Concurrent starts serialize on the asset, and shared checkbox/radio labels
  use an explicit input margin to prevent text overlap.
- Completed workflow runs remain editable and never auto-lock. The current run
  is consistently the newest-started run; completing or later editing an older
  run cannot promote it back into readiness. Continuing an incomplete run stays
  the ordinary action, while every repeat is an explicit, separately permitted,
  reasoned `Start new...` action.
- Workflow profiles now have Operator, Senior, or Supervisor execution levels.
  Level restrictions apply to starts and result edits on both web and agent
  paths while every applicable step remains numbered and visible. The complete
  tracker compacts automatically for longer processes, and the asset Info tab
  shows the sale-required workflows plus their prerequisite closure.
- Dependency administration now uses a searchable Select2 multi-select and
  remains editable after rollout. A separate additive migration converts the
  obsolete unrestricted-repeat value to guarded repeats without inferring a
  dependency graph. Configured profiles with no items applicable to an asset
  remain visible as `Needs configuration` and cannot satisfy progression or
  sale readiness.
- Detail-page transitions to Ready for Sale or Sold now open one cancel/confirm
  dialog before any write. The server rechecks a signed snapshot under the asset
  lock, combines workflow and attached-component issues, requires a reason and
  dedicated override right when issues exist, and records the confirmation hash,
  reason, issue details, and actor in status history.
- Asset-detail status and workflow-override dialogs are hoisted to the document
  body before opening. This keeps Bootstrap's body-level backdrop behind the
  dialog instead of invisibly intercepting all pointer input on the asset page.

- Revised USR-05, CAT-05 and CAT-06 operator manuals as new v2 working drafts:
  group grants versus user access, independent Admin maintenance procedures,
  and a real manufacturer-source applicability example. No application
  behavior changed. The v1 and accepted PDFs remain unchanged; operational
  trials and exact-version acceptance are still pending. See the
  [revision review](manuals/operator-guides/reviews/USR-05-CAT-05-CAT-06-v2-2026-09-15.md).

### 2026-09-10
- Production application images now include PHP `intl`. This restores Laravel
  number and file-size formatting used by supported console/runtime paths while
  retaining ICU's runtime library and removing compiler/build dependencies.

### 2026-09-08
- New asset and component tags use independent, transactional numeric-first
  sequences: AA0001 through AA9999, then AB0001. Existing tags and QR payloads
  remain unchanged; occupied identifiers in either table, including deleted
  records and other companies, are skipped. New-form reservations can leave
  gaps. Requires both identifier migrations; see
  [sequential identifiers](sequential-identifiers.md).
- Owner expanded the policy to explicitly accepted duplicate tags and serials
  for assets and tracked components. Added live per-field confirmation, server
  write serialization, activity records, existing-record warnings, authorized
  scan selection, and record-specific label caches. Component administrators
  can edit visible tags without changing QR UUIDs. Ambiguous asset imports and
  agent reports require an explicit record ID; legacy assignment imports stop
  rather than pick the first match. The former unique-tag policy is superseded.

### 2026-09-03
- Designated the exact source and image pair deployed on 2026-09-01 as the
  internal V1.0.0 production baseline. The annotated `v1.0.0` tag identifies
  commit `1c9131f4c9`; the release record contains the immutable app/web
  digests. Current dependency, CI, documentation, and feature work is post-V1.
- The V1 designation accepts the remaining representative private-file check,
  manual alignment, and named operational ownership as follow-up work. It does
  not turn the fork into a generally supported public distribution.
- Reconciled the V1 release status with the completed data-bearing production
  migration, four-role browser permission matrix, owner-confirmed migrated
  password login, and current seven-service health check.
- Added V1.0.0 release notes and separated remaining release-control,
  representative workflow, manual-alignment, and final-host deployment gates
  from already-complete application implementation.
- Confirmed read-only that the five inherited demo model-number placeholders
  have no assigned assets in the migrated database. Current production seeding
  already excludes them; any deprecation/replacement is explicit data cleanup,
  not a V1 code blocker. No live row was changed.
- Updated Livewire from 3.6.4 to 3.8.7 after GHSA-g3hc-697w-wm82 and refreshed
  the published Livewire client assets. Updated the locked `fast-uri` and
  `postcss-selector-parser` transitive packages to patched releases after the
  refreshed npm audit. Composer and npm high/critical policy checks are green.
- Made the complete SQLite, MariaDB/MySQL, PostgreSQL, and V1 GitHub Actions
  test jobs install the LDAP extension explicitly. This keeps mocked LDAP
  coverage deterministic instead of depending on runner defaults; real LDAP
  integration remains outside the V1 support boundary.
- The refreshed post-V1 source passed 2,170 supported non-LDAP tests with 10,641
  assertions, focused Livewire coverage, the affected CI contract suite, the
  production asset build, and a browser Livewire interaction. The deployed
  V1.0.0 images predate these dependency changes; a later deployment requires
  a separately committed and qualified release.
- Corrected Bootstrap 3 checkbox and radio label gutters for the fork's larger
  custom controls. Stacked, inline, table, and nested-inline form variants now
  keep controls in normal flex flow so labels cannot overlap them as widths or
  translations change.
- Restored optional server-side QR printing in the hardened production profile.
  Production app images now include the CUPS client, Compose passes the
  queue/command/options/server settings to app workers, and the deployment
  runbook requires a read-only queue preflight plus one physical label check.
  The temporary production repair used its stable LAN address because that
  host's CUPS service did not accept IPP through Docker's default host bridge.

### 2026-09-01
- Converted the successful data-bearing single-host migration arrangement into
  reusable, secret-free production configuration. The immutable base profile
  still supports external database, Redis, and TLS infrastructure.
- Added an optional production dependency overlay with digest-pinned MariaDB
  and Redis, file-backed database/root/Redis credentials, internal-only
  networking, durable volumes, service health checks, and app/writer
  dependency wiring. Production no longer needs to borrow the isolated
  rehearsal overlay for a self-contained host.
- Added an optional public TLS edge overlay and generic Nginx configuration
  based on the qualified deployment. TLS material is staged through a one-shot
  root container into a restricted volume; the long-running edge remains
  unprivileged, read-only, health-checked, and overwrites forwarded headers.
- Added the qualified loopback-only registry as an optional offline artifact
  transfer profile. It retains repository-plus-digest deployment identities
  without exposing a registry beyond localhost and does not replace transfer
  hashes, image-content verification, scanning, or an archive of record.
- Expanded the production environment template and runbook with overlay
  selection, configuration validation, managed-database native backups,
  certificate renewal, volume inventory, and the rule that host-specific
  secondary proxies and all live secrets/data remain outside the repository.

### 2026-08-25
- Implemented the owner-approved Supervisor product-setup contract. Supervisor
  can perform ordinary model, model-number/specification, attribute,
  component-definition, and workflow setup, while lifecycle transitions,
  destructive removal, and specification cleanup remain Admin-only. The
  additive foundation-role upgrade preserves existing custom grants and is
  now an explicit production-upgrade step.
- Renewed guarded full-suite evidence after the permission split: SQLite and
  MariaDB 11.4.7 each pass 2,166 tests with 10,553 assertions. Focused route,
  policy, navigation, seeder, and denial coverage is included in those totals.
- Hardened upgrades from legacy role data: a preserved Supervisor
  `models.delete` grant is no longer sufficient for model or model-number
  deletion/restoration without the new Admin-only lifecycle grant.
- Updated `paragonie/sodium_compat` to v1.24.2 after the August 18 Ed25519
  public-key-validation advisory. Rebuilt production images and reran current
  Composer, npm, SQLite, MariaDB, production-content, and image-security gates.
- Completed the first populated beta-data migration and rollback rehearsal on
  MariaDB 11.4.7. The 468-migration baseline applies nine fork migrations,
  rolls exact batch 2 back with row/upload parity, and reapplies to 477 ran and
  zero pending migrations.
- Proved candidate image promotion and controlled cold-restart persistence
  without changing users, assets, models, failed-job state, or public/private
  upload manifests.
- Made rehearsal secret generation fail closed: rerunning the runtime preparer
  against managed files now requires explicit `-Force`, preventing accidental
  database/Redis secret rotation.
- Recorded the updated V1 no-go boundary. Supervisor product setup is now
  implemented, automated application/image gates are green, and the populated
  rehearsal is promoted and cold-restart clean. The browser role matrix,
  migrated-password login, managed release rehearsal, and release ownership/
  metadata remain open.

### 2026-08-18
- Recovered the interrupted V1 gate session without repeating already-green
  database work. Retained current-tree evidence confirms both guarded
  non-LDAP SQLite and private MariaDB runs pass 2,128 tests with 10,198
  assertions; real LDAP and SMTP/TLS remain deferred.
- Refreshed the PHPStan level 4 baseline after the old 5,817-error baseline
  produced stale message/count mappings. A baseline-free measurement now
  finds 2,779 errors, the exact CI command is green, and a removed negative
  control proves new errors still fail.
- Rebuilt browser assets and final local production targets, reran Composer
  and npm audits, and retained source/image security, SBOM, and license
  evidence. Blocking app/web image scans have zero fixable high/critical
  findings and zero secrets; the complete app inventory retains 71 unfixed
  Debian findings while the web inventory remains at zero.
- Scoped the root-user Dockerfile misconfiguration exception to legacy,
  unsupported, and local-development images only. The releasable production
  Dockerfile remains unignored and clean.
- Preserved Laravel intended redirects across the complete authentication
  flow. Direct regular-user and administrator logins still use the dashboard,
  while protected Settings, QR/scan, and other deep links resume after local,
  Google, or two-factor authentication; logout clears obsolete redirect state.
- Follow-up PHPStan reruns in both the shared container and a clean locked
  container exposed 3,037 existing ORM dynamic-property findings that are not
  covered by the refreshed 2,779-entry baseline. The static-analysis gate is
  therefore open until its schema-aware execution context is reproducible; the
  retained earlier pass remains evidence, not the current frozen-candidate gate.
- Owner follow-up deferred PHPStan until after V1 because its result is not
  reproducible. The analyzer step was removed from the V1 workflow without
  changing its configuration or baseline; runtime tests, syntax checks,
  dependency/build checks, migration rehearsal, and operator validation remain
  release gates.
- Split private asset and asset-model attachments from ordinary record access.
  New `assets.files.view/upload/manage` and `models.files.view/upload/manage`
  permissions independently gate list/download, upload, and delete behavior in
  the API and asset page. License-tab check-in controls now follow the existing
  `licenses.checkin` permission instead of appearing to every license viewer.
- Confirmed V1 product boundaries: ship the current QR layout; build the
  printer/sticker/resolution-aware label tool and harden Windows battery/smart
  diagnostics after V1. Workflow Profiles and Workflow Items are the canonical
  configurable vocabulary while diagnostic-specific "test" wording and legacy
  `Test*` compatibility remain where useful.
- Implemented the unvalidated-integration V1 boundary. Production now defaults
  to LDAP disabled and an in-memory mail sink with no SMTP secret requirement.
  Runtime guards prevent directory contact even when an upgraded settings row
  still enables LDAP; mail/reset/inventory/test actions are suppressed or
  rejected without logging private message content. Real LDAP and SMTP remain
  unsupported pending their external acceptance rehearsals.
- Hardened sensitive license surfaces. Product keys no longer leak through
  API list output, general search, forbidden key filters/sorts, reports, or CSV
  exports without the key ability. License attachments use the dedicated file
  ability, and web/API seat check-in behavior now agrees on assignment targets
  and non-reassignable entitlements.
- Made the accepted media boundary explicit in policy and UI. Publishing
  workflow evidence into the public asset gallery requires the dedicated image
  upload ability; private evidence is cleaned when its workflow run is deleted;
  asset soft-delete/restore preserves gallery images and private evidence; and
  upload surfaces warn that galleries are public while attachments/evidence
  are controlled but are not credential vaults.
- Corrected the dashboard header only at the affected 768-899px narrow-desktop
  range: combined logo-and-text branding suppresses its redundant text there,
  while the asset-search input and action now share an exact 34px height. The
  mobile layout below 768px and wider desktop layout from 900px are unchanged.

### 2026-08-13
- Ran the first isolated end-to-end V1 production-profile rehearsal with
  disposable MariaDB 11.4.7, authenticated Redis, file-backed secrets,
  durable volumes, HTTPS termination, Mailpit, and immutable local image
  digests. First deployment, CLI bootstrap, authenticated login, maintenance,
  backup/restore, volume persistence, image rollback, queue delivery, and the
  scheduler were exercised without changing the development stack.
- Fixed production PHP-FPM startup: the master must retain root long enough to
  open its configured stderr/access-log descriptors, while request workers
  remain explicitly configured as `www-data`.
- Kept `/health` available during shared Redis maintenance mode and registered
  the fork middleware that owns that exception. Normal application routes
  continue returning 503, allowing Compose to replace and validate app/web
  containers before activation as the deployment runbook requires.
- Declared queued mailable payload properties so they survive Laravel queue
  serialization on PHP 8.2, and added the missing `failed_jobs` migration
  required by the configured `database-uuids` failed-job driver.
- Completed the guarded supported-database gate on disposable MariaDB 11.4.7:
  the strict repository suite passes 2,139 tests with 10,238 assertions.
- Removed two sources of nondeterministic test failure by fixing the importer
  custom-mapping status fixture and accepting the valid clock-boundary range in
  the API rate-limit retry contract.
- Established an owned PHPStan level 4 baseline for 5,817 measured errors,
  corrected the remaining `AttributeValueService` throwing return contract,
  and proved both a green exact CI run and a failing new-error negative control.
- Remediated newly published Composer advisories by updating
  `league/commonmark` and PHP_CodeSniffer, and removed current npm high findings
  by updating Less tooling and replacing AdminLTE's obsolete transitive
  `slimscroll` package. Clean installs, affected tests, Node tests, production
  assets, and current high-severity advisory gates pass.
- Refreshed the fork README and current V1 readiness status. V1 remains a
  no-go pending external LDAP/browser evidence, populated upgrade and rollback,
  production rehearsal and artifact scans, and product/owner approvals.
- Aligned README, CONTRIBUTING, SECURITY, TESTING, and their automated
  documentation boundary with the August 13 readiness status after the
  CommonMark-backed local help regression exposed stale August 4 links.
- Hardened the production application image by refreshing its PHP 8.2 base and
  removing compiler/development packages after extension compilation. Updated
  the web image from NGINX 1.27 / Alpine 3.21 to immutable NGINX 1.30.4 /
  Alpine 3.24.1 inputs, eliminating all current high/critical web-image scan
  findings.
- Production-image CI now retains complete high/critical security reports and
  blocks on fixable vulnerabilities or secrets. Unfixed distribution findings
  remain explicit release evidence rather than being silently ignored or
  making the gate permanently unactionable.

### 2026-08-04
- Removed the remaining Laravel Collective `link_to_route()` calls after the
  retired helper caused authenticated asset detail pages with status-event
  actors to return HTTP 500. Blade views now use standard escaped anchors and
  presenters use the shared escaped `RouteLink` renderer.
- Completed the guarded repository-wide non-LDAP SQLite suite after repairing
  31 diagnostic failures: 2,120 tests and 10,153 assertions now pass. LDAP and
  the supported MariaDB/MySQL job remain explicit separate release gates.
- Hardened supported checkout paths with row-lock/recheck behavior,
  inactive/expired license rejection, and company-boundary enforcement.
- Added deterministic hashed custom-field column fallbacks for names that
  cannot be transliterated, corrected partial component note validation and
  QR/PDF controller response typing, resolved external-URL message
  placeholders, and repaired Slack settings page/component Blade ownership.
- Isolated PHPUnit cache and locale state between cases, while retaining the
  configured locale and within-test API rate-limit behavior.
- Completed full serial PHPStan measurement at 5,887 errors across 549 files;
  this is tracked as an owned-baseline release gate rather than reported as a
  pass. Refreshed the fork README and current V1 readiness status accordingly.
- Verified the complete LDAP test group with the real extension in isolated
  guarded SQLite (18 tests, 75 assertions). The escape regression now checks
  the extension's distinct DN and filter encodings instead of relying on a
  namespace mock that is bypassed when the built-in function is loaded.
- Began the exact disposable MariaDB 11.4.7 matrix and retained its partial
  failure inventory at the user-requested pause; the supported database gate
  remains open.

### 2026-07-23
- Added a separate production Compose profile with immutable PHP/frontend artifacts, external database/Redis and file-backed secrets, read-only service filesystems, durable public/private upload and backup volumes, dedicated PHP-FPM/queue/scheduler services, and service health/restart policies. Production startup now fails closed for missing or placeholder APP/Passport keys and never installs dependencies, generates keys, migrates, or seeds.
- Removed automatic Passport key generation during application-provider boot and automatic Passport installation/database migration from dashboard requests. Missing production signing keys now return a controlled service-unavailable response.
- Added a production deployment runbook covering CI image builds, TLS/reverse-proxy and browser-header requirements, controlled backup/migration order, off-host retention, restore drills, and image/database rollback.

### 2026-07-21
- Added a fail-closed PHPUnit bootstrap that validates and synchronizes the effective test environment before Laravel starts, then rechecks the booted database target before refresh traits can run. Local/default tests are restricted to in-memory SQLite and explicitly reject the persistent `database/database.sqlite`; external MySQL/PostgreSQL CI requires an explicit marker and the exact disposable database name `snipeit_test`.
- Added a separate Dusk database guard so its intentional `migrate:fresh` path can run only against the dedicated `database/dusk.sqlite` target; after validating the exact non-symlink path, it creates the empty file for clean clones.
- Removed legacy checkout behavior from the asset-update API contract: assignment fields now return a controlled 422 before mutation, model-number selection is required when an active preset applies, explicitly supplied factory presets are preserved, and localized API messages no longer depend on the current locale.
- Component display labels and badges now treat the current lifecycle condition as authoritative while retaining legacy-code fallback, and stale agent-report fixtures now use component-backed workflow applicability.
- Demo asset resets now keep foreign keys enabled, remove runtime component hierarchies coherently, retain work-order snapshots with null live-asset links, and delete rather than truncate assets so old numeric IDs cannot be reused by the new demo dataset.
- Docker build filtering now excludes local environment files, backups/dumps/databases, TLS/OAuth keys, runtime uploads, and local storage. A rebuilt audit image contained zero prohibited files in the checked path classes, and the legacy root Dockerfile now handles filtered storage directories defensively. Local/test entrypoints install Composer development dependencies; other environments retain `--no-dev`.
- Replaced the inherited upstream README and security policy with fork-specific pre-V1 documents, added a dated V1 release-readiness audit, and aligned the local demo/testing guides with the actual seed sequence and safety boundary.

### 2026-06-23
- Component detail pages now support adding or changing a component serial after the part has already been removed to tray or otherwise opened later. The serial row is always visible, the edit modal keeps the field locked until explicitly enabled, changing a non-empty serial still requires confirmation, and changes are recorded as `serial_updated` component events.
- Asset workflow history now labels runs by their stored workflow profile snapshot instead of a generic test-run label, and asset workflow status surfaces name missing required workflow profiles consistently.
- The asset table workflow-status tooltip now uses the same per-blocking-workflow readiness summary as asset detail/status changes, so a newer unrelated workflow run does not hide missing or failed required workflows.
- Asset-page tab cleanup planning is documented in `docs/plans/asset-page-tab-cleanup-2026-06-23.md`: Licenses, Images, Files, and Extra files are marked for later rework/investigation, while Devices, Maintenance, and the Send/Upload paperclip nav action are marked for deprecation/removal planning.

### 2026-06-18
- Browser sessions now default to a 30-minute idle lifetime with a client-side warning modal and explicit `Stay signed in` keepalive action. Passive AJAX is not treated as user activity.
- On mobile, the asset Tests / Workflows floating action now starts the currently selected workflow profile instead of only scrolling/focusing the profile selector.
- The fork-specific scan, component workflow, QR label, serial-change, and Tests / Workflows labels now use locale keys, with a first Dutch pass for operational UI text.
- Scanner page text is now supplied through `window.scanConfig.text`, preserving current QR behavior while preparing the camera block for later serial OCR modularization.

### 2026-06-16
- Added a scoped `SamsungGalaxyPhoneCatalogSeeder` for repeatable production-safe Samsung phone catalog additions. It can be run directly for the Samsung phone batch, refreshes workflow component applicability when workflow tables exist, is wired into the production foundation path, and only prunes expected-component templates previously marked as owned by that seeder so manual production additions stay intact.
- Samsung phone catalog seeding now covers black A32 `SM-A325F/DS-6GB-128GB`, A50 `SM-A505FN/DS-4GB-128GB`, and A51 `SM-A515F/DSN-4GB-128GB` variants with model-number specs and expected logic-board, display, battery, camera, audio, wireless, and port components.
- Added `eMMC-opslag` as an `Opslagtype` option for lower/midrange phone storage cataloging, used by the Galaxy A32 128GB storage component.
- Tracked component tags now use an explicit component namespace (`INBIT-C-AB1234` style) instead of looking like asset tags. Existing dev-phase component tags are migrated into the new namespace, generated tags still avoid asset-tag collisions, visible component tags resolve to component detail pages from the scan resolver, and component QR labels say `Component tag` while keeping the stable `CMP:{qr_uid}` QR payload.
- Component removal-to-tray flows now expose a locked serial field. Users must click `Add serial`/`Change serial` before editing; changing an existing non-empty serial requires confirmation and records the old/new serial in the removal event payload. Expected baseline components moved to tray can capture a serial at materialization time.
- Moving a component to tray now redirects to the moved component detail page, including expected baseline rows that become tracked components during the move.

### 2026-06-15
- Asset detail Info rows now stack safely on mobile so specification values stay inside the viewport while preserving the wider two-column layout for desktop/tablet widths.

### 2026-06-14
- Added an opt-in `DevelopmentDeviceScenarioSeeder` for local component-hierarchy development. It seeds `DEV-COMP-*` assets plus tracked parts through the component lifecycle services, covering baseline-only assets, expected-tracked parts, damaged children, removed expected parts, extra/custom components, phone camera cases, tablet edge cases, tray parts, stock parts, and verification states without wiring dev data into production/default seed paths.

### 2026-06-11
- Component catalog seeding now includes structured wireless/network attributes for reusable device research: max Wi-Fi standard using IEEE identifiers (`802.11n`, `802.11ac`, `802.11ax`, `802.11be`), 2.4/5/6 GHz band flags, Bluetooth version, NFC, and max cellular generation.
- Seeded wireless component definitions now include standard-specific selectable entries (`Wireless - 802.11n`, `Wireless - 802.11ac`, `Wireless - 802.11ax`, `Wireless - 802.11be`) while leaving device/region-specific band and cellular details explicit on attributes.
- Camera component seeding now includes optional aperture, autofocus, and OIS attributes plus more phone-oriented camera definitions such as 64MP main, 8MP ultrawide, 5MP macro/depth, 20MP selfie, and 10.5MP selfie. Camera megapixel specs now display grouped component labels instead of relying only on a summed numeric value.
- Wi-Fi and Bluetooth workflow applicability now follows all `Wireless*` component definitions, and rear-camera workflow applicability includes macro and depth camera definitions.
- Added a Samsung Galaxy A51 `SM-A515F/DSN-4GB-128GB` catalog preset with expected display, battery, logic-board, wireless, audio-port, camera, speaker, and microphone components. Shared camera definitions now stay role/megapixel focused so model-specific aperture differences do not leak across reused camera components.

### 2026-06-09
- Added `assets.sale_transition` for Ready for Sale and Sold lifecycle transitions. Production Supervisors receive this permission without the broad legacy `supervisor` override; production Admins receive the actual `admin` permission. The same permission can be granted to experienced refurbishers without making them broad admins.
- Asset status changes now keep sale listing separate from lifecycle state: pre-sale/Ready for Sale does not automatically set `is_sellable`, while Sold, archived, broken/parts, and destroy-style statuses force `is_sellable=0`.
- Asset detail, edit, and bulk status controls now filter Ready/Sold options by the sale-transition permission boundary, and workflow runs can be started with `assets.view` plus `tests.execute` without requiring asset edit rights.
- Component catalog naming now uses `Webcam` and `Wireless` instead of `Webcam Module` and `Wireless Module`; the production foundation seeder renames existing legacy component definition rows before reseeding expected templates and workflow applicability.

### 2026-06-07
- Default seeding is now production-foundation oriented: `DatabaseSeeder` seeds the device catalog, expected component catalog, workflow item/profile catalog, and permission groups without calling demo/destructive seeders for users, companies, locations, departments, suppliers, status labels, depreciation, or demo assets.
- `SettingsSeeder` now only creates settings when none exist and uses the neutral `Snipe-IT` site name instead of `Snipe-IT Demo`.
- Numeric device attribute labels no longer include parenthesized units; units live on the attribute `unit` column and are rendered with numeric values in resolved specs, for example `Werkgeheugen: 8 GB`, `Opslagcapaciteit: 256 GB`, `Schermgrootte: 15.6"`, and `Verversingssnelheid: 60 Hz`.
- Catalog seed helpers avoid factory side effects and restore matching soft-deleted foundation categories, manufacturers, and asset models instead of creating duplicate catalog rows on reseed.

### 2026-06-06
- Clean-start component seeding now includes manually selectable generic fallback definitions for vague or one-off hardware: `USB-A Port - Generic`, `USB-C Port - Generic`, broad HDMI/DisplayPort/eSATA connector entries, RAM, SSD, HDD, battery, camera, keyboard, wireless, and Bluetooth. These are catalog options only and are not automatically assigned to seeded model-number expected components.
- Generic SSD/HDD definitions contribute only storage type, while generic ports contribute only connector type. Version/capability details remain blank until operators refine the expected component or replace it with a more specific definition.
- The Docker app image now normalizes the copied PHP-FPM entrypoint line endings during build so Windows checkouts do not produce a `bash\r` startup failure.

### 2026-06-04
- Component-backed model-number specs now cover all attribute datatypes marked `resolves_to_spec`, not only numeric totals, so seeded RAM/storage/display/battery/keyboard/camera/port values stay on expected components instead of being duplicated as manual selected attributes.
- Clean-start device seeding prunes stale manual model-number attribute rows whenever an expected component already supplies that spec, while leaving intentionally manual policy/product fields such as CPU, OS, release year, color, and Surface keyboard-layout entries intact.
- Clean-start component seeding now includes model-number-specific motherboard/logic-board definitions with expected child subcomponents. HP laptop boards carry CPU/core/GPU specs and own physical ports, Surface boards additionally own soldered LPDDR memory and wireless, and phone boards own LPDDR memory, UFS storage, wireless, and charge/data ports while removable/serviceable parts remain top-level expected components.
- The 3.5mm audio connector catalog is now split into physical connector and role data: `port_connector_type=audio_3_5mm` captures the jack itself, while `audio_port_role` and `audio_jack_standard` distinguish headset combo, headphone out, microphone in, line in, line out, and TRS/TRRS variants on the port component.
- Workflow item applicability still follows components moved under boards because expected subcomponent definitions are included when resolving which workflow items apply to an asset.
- Component Definition settings search now filters as the user types, shows a spinner while debounced paginated results are loading, and still falls back to the existing server-side GET search for full result sets.
- Component Definition expected-subcomponent editing is more compact: child definitions are selected through a searchable picker, and row notes are hidden behind a per-row collapse control unless notes or validation errors are present.
- Attribute Definition settings search now follows the same live-search pattern as Component Definitions, with immediate row filtering, loading/no-match feedback, and broader paginated GET search across label, key, datatype, unit, and category.

### 2026-06-02
- Clean-start catalog seeding now separates reusable product attributes from expected hardware components: removed present-style booleans and old summary attributes are hidden/deprecated, while structured RAM speed, battery capacity, camera, and port capability attributes are seeded for component use.
- Added a component catalog seeder for generic memory, storage, display, battery, port, camera, audio, input, network, and power definitions, plus expected component templates for the real preserved model-number catalog.
- Repeated expected components now display as grouped rows such as `USB-A Port - USB 3.1 Gen1 x3` while still contributing the correct quantity to numeric calculated specs.
- Default seeding no longer calls demo asset creation; demo inventory remains available only through the dedicated demo seeder.
- Removed catalog attributes are tracked in `docs/plans/catalog-removed-attributes-2026-06-02.md` so future reliance can be audited and restored or replaced intentionally.
- Workflow item applicability now supports explicit always-on tasks, component categories, and component definitions, so standard diagnostics can be filtered by the actual expected/attached hardware instead of broad present-style booleans or laptop/mobile category shortcuts.
- Asset workflow start screens can add per-run extra workflow items for one-off checks, while same-asset component hierarchy corrections can move tracked components under another top-level component or back to the asset root.

### 2026-05-26
- Began the test-to-workflow foundation: legacy test tables are migrated into workflow-named tables with workflow profiles, ordered profile items, run/profile snapshots, required-item snapshots, and result label modes for pass/fail versus done/not-done task flows.
- Asset workflow start screens now expose profile selection, and active workflow result cards keep the existing two-button, note, and photo workflow while broadening the labels for task-style profiles.
- Seeded workflow profiles now separate standard diagnostics from pre-sale, cleaning, and shipping-laptop task lists, keeping task-style operational steps out of the standard diagnostic set.
- Agent report ingestion accepts both `test_results` and `workflow_results`, stores workflow run/profile metadata, and returns both `workflow_run_id` and the legacy `test_run_id` field for compatibility.

### 2026-05-19
- Asset selling-state web flows now warn before proceeding when attached damaged or needs-attention components remain on the asset. The warning covers hardware detail status changes, hardware edit status changes, bulk status changes, and the explicit available-for-sale toggle; confirmed actions proceed, while detached parts do not trigger the warning.
- Component instances now support structured instance-level attributes through service/API sync. Instance attributes override component-definition attributes for the same component row during calculated component-derived spec resolution, while definition attributes remain the fallback when no instance override exists. Attribute option propagation and usage/delete safeguards include these instance rows.
- Asset calculated specs are now hierarchy-aware: attached child component values suppress parent component values for the same attribute, detached/non-attached parts do not contribute, and generic specification screens warn when a parent value is ignored in favor of attached child values.
- Asset Components tabs now render hierarchy context inline: attached child components, expected child templates, and removed expected children appear under their parent rows, with damaged/needs-attention issue badges visible while preserving existing expected/default/extra/custom classifications.
- Model-number specification screens now preview nested expected child structure for selected component definitions and link to definition editors, while component-definition and model-number edit surfaces show non-blocking warnings when parent and expected child definitions both contribute the same numeric calculated spec.
- Added a read-only `component-hierarchy:preview-conversion` command that scans production-like data for candidate parent/child component definitions, suggested expected-subcomponent templates, and numeric calculated-spec overlaps without applying any writes.
- Added selected-pair conversion tooling via `component-hierarchy:apply-conversion`: it defaults to dry-run, requires explicit `--pair=parent_id:child_id` selections, only writes with `--apply`, records conversion provenance on created templates, and prints rollback guidance for the exact created rows.
- Added `docs/component-hierarchy-operations.md` as the operator/admin reference for the completed asset/component/subcomponent hierarchy, warning policy, spec precedence, and conversion command workflow.
- Review follow-up hardened hierarchy behavior: parent tray/stock/destruction transitions now carry attached children off the old asset, expected subcomponent templates contribute to calculated specs until materialized children replace them, placement modes are enforced on direct asset vs subcomponent usage, and final destruction now requires destruction-pending state plus a note or verification payload.

### 2026-05-07
- Added the component hierarchy persistence foundation: component instances can now reference one parent component, track the root attached asset, and keep materialization/ancestry fields for later expected-subcomponent workflows.
- Component definitions now carry a `placement_mode` (`asset_only`, `subcomponent_only`, or `either`), with the current default kept at `either` for compatibility while later UI and validation sprints refine behavior.
- Component definitions can now define expected subcomponents, including catalog-backed child definitions or freeform expected child names, with quantity, required flag, notes, and editor-side reorder/delete support.
- Component detail pages now show a read-only child structure with attached child component links and assumed expected subcomponent rows from the component definition.
- Expected subcomponent rows on component detail can now be explicitly tracked, creating an installed child component attached to the parent and decrementing the expected remaining quantity through parent-specific state.
- Attached child components can now be detached from the parent detail page to tray or stock; detached/directly transferred expected children keep a closed ancestry snapshot and remain visible on the parent as removed expected child components.
- Moving a parent component to another asset now carries currently attached child components with it and writes both a parent movement summary and individual child movement events.
- Component instances now split placement from condition through `lifecycle_status` and `condition_status`: attached/tray/stock placement can coexist with `Needs Attention` or `Damaged`, damaged/needs-attention components can still be installed, and destroyed/destruction-pending remains blocked for normal attachment.
- Installing or attaching damaged, needs-attention, and sold/returned components now requires an explicit warning confirmation across web and API install paths; confirmed actions proceed, while destroyed terminal components remain blocked.
- Creating a definition-backed component from an asset now persists the definition name into `component_instances.display_name`, avoiding null-name insert failures when no custom component name is entered.

### 2026-04-23
- Finished the follow-up expected-baseline component UX cleanup: model-number spec previews now treat numeric component-derived values as authoritative, and the stale “manual model value overrides the derived total” messaging was removed.
- Asset `Add / Install Component` pages now keep tray/storage flows intact but convert `New` into a single toggle-driven definition/custom creation form on the same page.
- Tray and component detail pages now use dedicated workflow launch screens instead of embedding install/storage/verification/destruction forms inline.
- Added explicit GET workflow pages for tracked component lifecycle actions (to tray, install, to storage, verification, destruction) with safe return-to redirects back to tray/detail surfaces.
- Hardened test-environment support for the expected-baseline tranche by making the `component_definition_attributes.resolves_to_spec` backfill in `2026_04_21_180000_add_expected_baseline_asset_component_state` cross-database instead of MySQL-only.
- Simplified the asset add/install UX again: tray and storage installs are now merged into one searchable picker, the add-page no longer asks for install notes or installed-as/slot metadata, and the new-component form is hidden by default.
- The asset add-page new-component form now defaults source type to manual and condition to unknown without exposing either field, and it no longer asks for installed-as/slot metadata.
- Removed the model-number `Effective Specification Preview` block entirely so model-number spec pages only show manual attributes and expected-component editing.

### 2026-04-21
- Internal work orders now respect FMCS company scoping in the staff UI: internal list/show and nested asset/task writes are company-scoped for company-bound staff, while the authenticated portal keeps its explicit visibility rules.
- The generic component API update endpoint is now metadata-only; direct lifecycle fields such as `status`, install location, tray holder, verification timestamps, and destruction timestamps are rejected and must go through dedicated lifecycle endpoints.
- Tray-install flows now enforce holder ownership, and the public remove-to-tray API no longer accepts arbitrary `held_by_user_id` reassignment.
- Model-number screens now link to a dedicated Expected Components management page for each model number, with create/update/delete/reorder support for `model_number_component_templates`.
- Asset detail `Components` tabs now keep Expected Components collapsed by default behind an explicit toggle so installed components and history remain the primary visible surfaces.
- The existing scan page now resolves both asset tags and tracked component QR labels (`CMP:{qr_uid}`), redirecting to the correct detail page from the same camera flow.
- Tray-aging escalations now render distinctly in component history/detail as automatic verification escalation events instead of looking identical to manual verification flags.

### 2026-04-16
- Model specification edit now surfaces validation issues in one pass: a top error navigator lists failing attributes with click-to-jump behavior, invalid selected rows/detail panels are visibly highlighted, and required-missing validation now emits per-field errors (`attributes.{id}`) in addition to summary copy.
- Scan page viewport now uses a fluid-width layout (removed fixed 720px caps) with taller portrait-oriented small-screen sizing so camera framing fills more of the phone screen.

### 2026-04-09
- Fixed a runtime regression where `__('Attributes')` could resolve to a translation array and crash shared layout rendering (`htmlspecialchars(): ... array given`), by moving the new attribute-definition warning copy into a non-conflicting translation group (`attribute_definitions.*`).

### 2026-04-02
- Test Type settings now keep the slug field admin-visible but default it to an auto-generated normalized value from the test name, with an explicit manual-override toggle.
- Test Type slugs are now normalized and de-duplicated before validation/save; collisions automatically get numeric suffixes (`-2`, `-3`, etc.) instead of relying on users to hand-author unique slugs.
- Hardware detail page status editing now renders quality grading as its own row instead of bundling it into the same status control block.
- Removed checkout-oriented hardware detail UI for the refurb flow: no checked-out-to side panel, no assigned/deployed rendering inside the status row, and no checkout-date detail line on the asset page.
- Hardware detail delete action no longer uses `Checkin and Delete` wording; the page now consistently shows a plain delete action.
- Hardware edit page no longer exposes the collapsed optional-information section; asset name was moved into the main visible form and notes now appear directly below status.
- Hardware detail QR widget now exposes a single download action for the full rendered label PNG image and no longer shows a `Print PDF` action or a raw-QR download button.
- Hardware detail tests tab icon now uses a clipboard-check symbol instead of a vial, and the history panel heading now has a dedicated translated `status_history` label.
- Hardware detail upload tab no longer uses a special right float, so the paperclip/upload action stays aligned with the rest of the tab list on narrow screens.
- Hardware detail now includes a `Test uitvoeren` shortcut button under the edit action that opens the existing Tests tab in place.
- Hardware detail Tests tab now uses responsive new-run controls: desktop shows the action at the upper left, while phones/tablets get a lower-right floating plus-action button that appears only when the Tests tab is active.
- Hardware detail latest-tests warning is now foldable via the full callout surface and shows a right-side disclosure icon; the mobile tests FAB was also enlarged for thumb reach.
- Hardware detail latest-tests warning now also shows muted helper copy indicating that the block can be unfolded.
- Hardware detail Tests-tab run history now stays in a single full-width column instead of splitting into two columns on desktop.
- Test-run history rows now use a stable label/status/note grid so entries align cleanly under each other on the tests list page.
- On small screens, the shared page title/breadcrumb header no longer keeps its left float, so it can wrap beside the existing floated sidebar hamburger instead of wasting a separate row below the navbar.
- On small screens, the shared content header now preserves a small amount of side padding for the breadcrumb/title block instead of collapsing flush to the edge.

### 2026-03-17
- Added admin UI management for model-number default images on model-number edit screens (upload, caption update, sort-order update, replacement, and delete actions).
- Added web routes/controller flow for model-number image CRUD in the authenticated settings/model management UX.
- Updated model-number image ordering UX to drag-and-drop (with save action) instead of manual numeric order inputs, using a pointer-event handle that supports both mouse and touch interactions.
- Added client-side image previews for model-number image uploads and replacement file selection in admin UI.
- Hardened model-number image ordering integrity: appended uploads now start at sort order `0`, and reorder submissions must include the full image ID set for the model number.
- Reworked model-number image editing into a single-save UX on edit screens: image captions, replacements, reorder state, staged removals, and new uploads now persist with the main model-number save instead of separate image-level save buttons.
- Removed the now-obsolete standalone admin model-number image CRUD/reorder route path from the web UI, keeping the single-save model-number update flow as the only admin write path.
- API model-number image creation now defaults the first created image to `sort_order = 0` when no explicit order is supplied.
- Added explicit destructive-command governance to `AGENTS.md`: shared dev DB destructive actions require in-message approval and preflight context output before execution.

### 2026-03-12
- Added an image-source workflow for hardware with explicit override control: assets now support `image_override_enabled` to switch between model-number defaults and asset-specific override images.
- Added ordered metadata to asset images (`sort_order`) plus source tracing (`source`, optional `source_photo_id`) so downstream consumers can reliably render image galleries.
- Added `model_number_images` to store ordered default image sets per model number (with migration-time backfill from existing model image values).
- Added webshop-oriented API endpoint `GET /api/v1/hardware/{asset}/images` that returns the active image source and ordered image payload.
- Added API CRUD endpoints for model-number default images: `GET/POST/PUT/DELETE /api/v1/model-numbers/{modelNumber}/images`.
- Added test-photo promotion route for refurb flows: `POST /hardware/{asset}/tests/{testRun}/results/{result}/photos/{photo}/promote`, allowing a captured test photo to become an asset override image.

### 2026-02-17
- Quality grading is now tracked directly on assets via a dedicated hardware-detail dropdown (`Kwaliteit A` to `Kwaliteit D`) instead of being handled through the testing/spec workflow.
- Added an asset `quality_grade` field with migration-time backfill from legacy `condition_grade` attribute overrides/model defaults.
- Hardware specification override views now hide the legacy `condition_grade` attribute, and test-type resolution excludes that attribute so grading stays outside test runs.
- Device catalog condition-grade option labels were renamed to `Kwaliteit A` through `Kwaliteit D`.

### 2026-02-12
- Dashboard now includes a camera quick-action card (same style as other summary cards) that links directly to the scan page.
- The dashboard camera card is permission-gated by `scanning` and intentionally uses direct action copy instead of a `View All` footer.
- Dev seeding now includes a broader refurb dataset (10 demo assets with status spread + test runs) and richer demo user personas with asset visibility enabled for operational roles.
- Demo guide documentation now matches seeded account names and includes the full `migrate:fresh --seed` reset workflow.
- Hardware asset list now invalidates stale persisted bootstrap-table state after resets by versioning the table cookie key, preventing "empty assets list" confusion when old filters survive a DB refresh.

### 2026-02-05
- QR preview on the hardware detail page now renders the same label layout used for printed PDFs so on-screen previews match the final output.
- Test run edit links can now target a specific prior run; editing an older run updates its finished timestamp so it becomes the latest run.

### 2026-02-03
- Dashboard widgets now respect permissions: unauthorized summary blocks and charts are hidden, and counts are only computed when permitted.
- Hardware list tables no longer show Checked Out To, Purchase Cost, or Current Value columns in the refurb flow.
- Asset tags and serial numbers now default to uppercase on entry/save, with per-field override toggles to preserve original casing.

### 2025-09-25
- Added contributor guide (AGENTS.md) describing fork workflows and documentation expectations for the fork.
- Expanded the agent handbook with workflow reminders and linked it from README.md and CONTRIBUTING.md.
- Completed the model-number attribute rework (definitions/options admin, model spec editor, asset overrides, and test-run generation from needs-test attributes).

### 2025-09-26
- Converted test run generation and agent ingestion to derive diagnostics from needs_test attributes (with expected spec values).
- Persist asset specification overrides on edit and exposed formatted spec readouts on asset/model pages.
- Added feature and unit coverage around the attribute specification pipeline.
- Hardened asset overrides and test runs: reject override payloads on non-overrideable attributes and block new runs until required model specs are complete.
- Normalized numeric attribute inputs entered with alternate units (e.g., TB, GHz) while preserving the original entry for audit context.
- Added `attribute:promote-custom` artisan command to list recurring custom enum values and promote them to formal options on demand.

### 2025-09-27
- Landed multi-model-number support: schema migrations are in place with backfill, `ModelNumber` Eloquent model, and admin CRUD for adding, updating, deleting, and promoting presets (with primary selection).
- Model specification editor and asset create/edit flows now require/model-number selection; spec and override UIs reload based on the chosen preset, and asset/test views display asset-specific model numbers.
- Added feature coverage for model-number management and refreshed documentation to outline the multi-preset workflow.
- Models can now be created without an initial model number; presets are attached from the Model Numbers panel, and spec/asset flows prompt when a preset is required.
- Migration skips altering the column when running on SQLite (tests already operate with the nullable default schema in memory).

### 2025-09-30
- Removed the unfinished SKU layer in favour of multi-model-number workflows; dropped SKU routes/UI, and added a migration to prune the table/foreign keys.
- Updated asset API responses to expose model number strings and IDs, and aligned factories/tests with the model-number requirement.
- Linked test runs to model numbers so diagnostics follow the selected preset.

### 2025-10-23
- Consolidated per-session agent addenda into `docs/agents/old/agent-progress-2025.md` and trimmed the demo seed data to refurb-focused records and curated assets.
- Hid the legacy hardware-page “Generate Label” button so only the new QR module controls remain visible while we plan the long-term QR/label unification.
- Removed company selectors from the asset form for the current single-company refurb workflow (companies stay in the data model for future reinstatement).
 - Removed checkout/checkin/audit flows; status transitions now drive lifecycle tracking with status event history and notes.

### 2025-11-19
- Refreshed the QR label system for the Dymo LabelWriter 400 Turbo: added dedicated templates for 30334 (57x32 mm), 30336 (54x25 mm), 99012 (89x36 mm), 30256 (101x59 mm), plus the legacy 50x30 mm option, and exposed the picker on the asset page and bulk actions so refurbishers can match whatever roll is loaded.
- Rebuilt the PDF/layout renderer so QR codes and captions scale within a single label (no more text spilling onto extra pages) and added an inline preview/print/download widget that regenerates whenever a new template is selected.
- QR stickers now include a single block of text beside the QR containing the model + preset, serial number, asset tag, and the Inbit company line (no mutable specs/status/property-of text). The default template is now the Dymo 99010 (89×36 mm) roll, the QR column consumes ~90% of the label height, and the asset name/tag block is bottom-aligned so only one sticker prints per asset.
- Demo assets use the actual product names (e.g., “HP ProBook 450 G8”) instead of QA/Intake suffixes to keep the dataset intuitive for testers.
- Latest QR layout polish: only the asset name + asset tag render on the text column, which sticks to the bottom-right with a 5% inner margin while the QR honors the same top/bottom padding—PDFs now open with exactly one page and match the requested framing.
- Raised the QR column so it shares the same top alignment as the text block and hardened the PDF styles to eliminate the stray blank pages; 99010 labels now render as a single page with the QR on the left and asset name/tag on the lower-right.

### 2025-12-23
- Test runs are now generated from configured Test Types (with optional tests and category scoping), and attribute definitions no longer drive test creation via a needs-test flag.

### 2026-01-07
- Asset detail now highlights latest test health (failed/incomplete/missing) and includes a compact latest-tests badge.
- Asset list tables show a new Tests column reflecting latest run health, backed by test run counts in asset list APIs.
- Status changes to Ready for Sale/Sold require confirmation when tests are missing or failed, and the tests active page now prompts before finishing with open failures.

### 2026-01-08
- Latest Tests list column now shows completed/total counts, with lazy hover details for failed/missing tests including note excerpts and photo markers.
- Asset creation now allows custom asset tags (unlocking the auto-generated tag on create), while serial entry warns on duplicates and can be overridden with an explicit allow-duplicate toggle (asset tags remain unique).

### 2026-04-07
- The active test-run screen now removes the large top testing header and keeps save/progress/history controls in the bottom action bar so operators stay focused on the test cards themselves.
- The hardware detail QR print/download panel now renders below the main action buttons instead of sitting mid-stack inside the primary action group.

### 2026-04-09
- Shared bootstrap-table bulk-action toolbars now collapse within the viewport on mobile instead of forcing 400-500px minimum widths that pushed bulk-edit selects and action buttons off-screen.
- The hardware QR widget now constrains its template/printer selects and print button so those controls stay inside the page width on narrow screens.
- The hardware detail `Test uitvoeren` button is now intentionally oversized with larger text and a lighter blue treatment so refurbishers can find the testing action faster.
- Attribute creation now defaults the `key` field to an auto-generated snake_case value derived from label text, with an explicit manual-override toggle for admins who need to set a custom key.
- Attribute keys are now de-duplicated during create by appending numeric suffixes (`_2`, `_3`, etc.) before validation/save, while key immutability on existing attributes remains unchanged.
- Attribute version option editing for enum datatypes now uses drag-and-drop row ordering instead of manual sort-number entry; sort order is synchronized from row position automatically when saving.
- Attribute version save now warns when an enum option draft is filled in but not added to the list, with localized confirmation copy for English and Dutch.
- Model create/edit now hide legacy model-level inventory/request fields (`min_amt`, `eol`, `requestable`) for the refurb flow; these fields are now treated as deprecated UI inputs and kept only for backward-compatible payload handling.
- Model-number create/edit now use serial-style code casing controls: code is uppercased by default with an explicit `Aa` preserve-case override, and server-side normalization enforces the same behavior for direct/manual posts.
- The model-number "default selection" checkbox was removed from create/edit forms; model-number selectors already return individual model-number entries, while primary-model fallback remains in backend compatibility paths.
- Model-number edit and model-number specification edit pages now have route-level breadcrumbs (via `models.numbers.edit` and `models.numbers.spec.edit`) so navigation context matches other model-management screens.
- Hardware create/edit now includes a mobile floating save CTA (fixed bottom) so operators can save without scrolling to form actions on small screens.
- Test types now support persistent drag-and-drop ordering in admin settings; test runs and active test result cards follow this configured order through a new `display_order` workflow.

### 2026-04-21
- Attribute versioning is no longer a user-facing workflow: the admin attribute index/edit UI no longer shows version columns or `New Version`, while datatype remains immutable and attribute keys can now be corrected in place.
- Editing an enum option value now propagates that corrected value to current model-number attributes, asset overrides, and component-definition attribute contributions that reference the same option id; historical test-result expected values remain unchanged.
- Component definitions can now contribute shared specification values through the same `AttributeDefinition` vocabulary used by model specs and asset overrides.
- Model-number specification editing is now unified: manual attributes, expected components, and an effective-spec preview live on the same screen, and legacy expected-component routes redirect to that unified screen anchor.
- Effective spec resolution now understands component-derived values:
- model-number previews aggregate linked expected-component templates
- asset specs resolve with precedence `asset override -> installed components -> manual model value -> expected-component-derived model value`
- asset detail/spec surfaces now show component-derived provenance/source labels instead of treating every inherited value as a plain model value

### 2026-04-23
- The asset Components tab now prioritizes tracked deviations: `Extra` and `Custom` rows render first, followed by a slim `Expected baseline` divider and the expected/default rows.
- Component detail pages now support note editing directly on the detail screen instead of leaving notes trapped behind the old unimplemented full-edit flow.
- Calculated numeric component specs now explain themselves on hardware/detail surfaces by showing separate `Expected/default` and `Extras/custom` subtotals instead of a single opaque total.
- Matching tracked installed components intentionally remain `Extra` until expected baseline quantity is explicitly reduced; only then do matching tracked parts render as `Expected (Tracked)`.
- Remaining web `installed_as` / slot inputs have been removed from component install/transfer workflows and related read surfaces, while lifecycle internals keep backward-compatible support underneath.
- `To Storage` now means a stock-state change first: the web workflows no longer force a storage-location picker up front, and loose components can be assigned to a specific storage location later from the component detail page.
- On the asset Components tab specifically, `To Storage` now opens a confirmation modal on the same page instead of navigating away; the modal keeps the verification checkbox and note field inline while still posting to the stock-move endpoints.
- On the component detail page, installed components now use the same inline confirmation pattern for `To Tray`: the move opens a modal with the note field inline instead of bouncing out to a separate confirmation page.
- Expected-baseline components that have been materialized away from the source asset now remain visible on that source asset as greyed `Removed` rows with only an `Open` action, instead of only shrinking the expected/default list.
- Component detail now makes follow-up handling more explicit by showing a storage-location editor for loose parts, humanized status labels, and a more visible file-upload section above the history table.
- Component detail status handling now follows the asset-style pattern more closely: there is a `Change Status` dropdown with modal confirmations plus a dedicated `Status History` table built from the existing component event log.
- The closed status dropdown on component detail now shows the component’s current status directly instead of a generic `Change Status` label.
- The component-detail status control now uses a select-style field rather than a bootstrap action menu, so it behaves more like other status selectors in the app while still opening the same confirmation modals underneath.
- Loose components can now be explicitly marked `Defective`, and `Needs Verification -> In Stock` no longer forces a storage-location choice first; storage location can still be assigned afterward on the detail page.
- Removed rows on the asset Components tab now keep the row content muted while leaving the `Open` action visually normal, so the follow-up detail action still reads like an active control.
- On the asset Components tab, tracked component names and tags now link directly to the component detail page when the viewer has access, including greyed `Removed` rows.
- On the asset Components tab, expected/default row names now link to the component-definition editor when they are backed by a catalog definition and the viewer has rights to manage that definition.
- On the component detail history, `From asset:` and `To asset:` entries now link to the corresponding hardware detail pages when the viewer can access those assets.

### 2026-05-26
- Workflow execution is being broadened from single standard test runs into selectable workflow profiles.
- The first workflow slice introduces workflow-named tables, profile/profile-item models, migration copy paths from legacy `test_*` data, profile selection when starting an asset workflow, and profile item snapshots for requiredness/order/button labels.
- Admin settings now include a Workflow Profiles page where profiles can be category-scoped, sorted, sale-readiness-blocking, and assigned ordered workflow items.
- Ready for Sale/Sold warnings now evaluate every active applicable profile marked as sale-readiness blocking, while retaining the same acknowledgment flow and legacy latest-run fallback when no blocking profiles are configured.
- Workflow Items remain the reusable vocabulary of checks/tasks and keep compatibility through the existing TestType-backed admin surface for now.

### 2026-06-04
- Workflow Profiles settings now use per-profile item subpages: the index stays compact, each profile has an `Items` action, and included profile items can be reordered with drag-and-drop instead of manual order fields.
- Workflow Items now have their own Settings entry and own the default result button mode (`Pass / Fail` vs `Done / Not Done`); Workflow Profile item pages now focus on adding, removing, and ordering reusable items instead of exposing `Use`/`Required`/button-mode toggles inline.
- Existing enum attribute edit pages now support adding new option values in place, retain pending new options on validation errors, and show clearer in-use warning copy so new values such as `eSATA` are distinguished from edits that update existing model/component rows.
- RJ45 ports are now modeled like other structured ports: `port_connector_type` stays `RJ-45`, `ethernet_speed_max` stores 1GbE/2.5GbE/5GbE/10GbE capability, and seeded RJ45 component definitions are speed-specific while the old generic row is retired.

### 2026-06-06
- Generic fallback component definitions now support quick catalog entries for vague or partially known hardware without automatically adding those fallbacks to seeded model-number expected templates.
- Asset detail pages now collapse routine component-derived provenance into a compact tooltip icon beside the resolved value. Routine tooltips show only the contributing parts, while inline expanded detail is reserved for exception cases such as extras/custom components, reduced default baselines, hierarchy overlap warnings, and overrides.
- Component-derived specs now have a configurable display mode per attribute: admins can keep the old distinct value labels or display grouped component labels for overview attributes such as `port_connector_type`.
- Component definitions now support an editable spec display label, and individual component-definition attributes can be marked for generated label composition in their configured order. This keeps USB/HDMI/audio port summaries maintainable through seed data and settings UI instead of hardcoded asset-page formatting.
- Port catalog seeding now uses the component-label display path for `Poortconnector`: USB-A/USB-C labels include USB standard, DP alt-mode, Power Delivery, Thunderbolt, and sleep/charge details when configured; HDMI includes its version; headset-combo audio is represented from the port role while the lower-level audio jack standard stays out of asset specs.
- Camera position and camera role are no longer seeded as top-level asset specs, leaving camera overview output closer to practical asset-view needs while still allowing detailed component data where needed.

### 2026-06-07
- Asset and model specification readouts now append configured units for numeric attributes while preserving numeric stored values for calculation and comparison. Inch values display with the `"` suffix; other units such as `GB`, `Hz`, and `kg` display beside the value.

### 2026-06-08
- Default seeding now uses an explicit `ProductionFoundationSeeder` for first production setup. It seeds settings, permission groups, status labels, attribute definitions, model-number presets, component definitions, and workflow catalog data without destructive truncation or demo user/company creation.
- Production status labels and permission groups are idempotent foundation rows. Production suppliers have their own seeder, but it is intentionally empty until real supplier names are provided; the old demo `SupplierSeeder` remains separate and is not part of the production foundation path.

### 2026-09-29

- Numeric component-derived attributes now define how repeated component
  values aggregate. `Sum values by quantity` remains the backward-compatible
  default for capacities and counts; `Keep distinct values` ignores repeated
  equal values and exposes mixed values with a warning.
- Attribute settings expose this choice to authorized users. Changing it after
  component values exist is guarded by lifecycle-management permission because
  resolved model and asset specifications change immediately.
- `ram_speed_mhz` is migrated and seeded as distinct, so two 3200 MHz modules
  resolve to 3200 MHz rather than 6400 MHz. `ram_size_gb` stays additive.

### 2026-10-01

- The existing programmable-key attribute keeps its internal compatibility key
  and now displays as `Programmeerbare toets`; catalogue seeding enables it for
  the HP ProBook 450 G8 and an already-present `6A140EA#ABH` G9 model number.
- The component catalogue includes unassigned asset-only DVD-ROM and DVD+/-RW
  optical-drive choices. No device gains an optical drive automatically.
- Workflow Items and per-profile item management now include client-side quick
  search. Included-item drag ordering is disabled while filtered so a partial
  list cannot overwrite the persisted full order.
- Production release dependencies were refreshed to patched CommonMark,
  Flysystem, phpseclib, and brace-expansion versions after the current scanner
  database detected newly published advisories during qualification.
### 2026-11-10

- Single-asset registration can now record exact refurbishment workflow items
  completed before Snipe-IT adoption. These are audited legacy attestations,
  not fabricated pass results or workflow runs.
- Readiness and workflow dependencies accept current matching attestations
  while labelling legacy-only and mixed evidence distinctly. Requirement,
  model, expected-value, or relevant component changes make affected evidence
  stale; unrelated new items remain pending without invalidating old items.
- Real results take precedence permanently. Revocation retains the original
  evidence and, when necessary, exposes the item as pending in an open mixed
  run. Asset detail/history, the summary API, and asset-list status/filtering
  share the same evidence semantics.
- Senior Refurbisher, Supervisor, and Admin receive the dedicated
  `tests.manage_legacy_evidence` ability; the create path still independently
  requires `assets.create`.
- Refreshed local qualification passed the complete supported non-LDAP gate
  (2,290 tests, 11,316 assertions, 2 expected external-MariaDB skips and 2
  expected Windows symbolic-link skips), an
  authenticated Senior Refurbisher create/start/revoke journey, and real
  Chrome execution of the collapsed/AJAX/model-change controls. Production was
  not changed; migration, permission seeding, immutable-image qualification,
  backup, and deploy smoke remain a separate release operation.

### 2026-11-24

- Asset History now loads its paginated activity request only when the tab is
  opened and exposes accessible loading, failure, and retry feedback instead
  of appearing frozen during a slow response.
- Activity-history metadata now batches only referenced lookup IDs and delays
  custom-field work until custom metadata is present, avoiding whole-table
  location/model/status/supplier/company reads on ordinary history pages.
- Asset component dialogs now use body-level Bootstrap placement consistently.
  Asset-page dialogs also recover a stale mobile body-scroll lock only after
  no modal remains visible. Physical affected-phone acceptance remains a
  release check.
- Pre-Snipe-IT asset intake now offers one checkbox for every applicable
  overarching workflow. Internal tests are intentionally hidden: selecting a
  workflow records all of its currently applicable required and optional steps
  as legacy evidence. The source note and original date are optional, making
  serial cabinet intake possible without repetitive text entry; operator
  identity and acceptance time remain audited.
- Pre-Snipe-IT evidence has no `All` shortcut. Operators select only the
  applicable overarching workflows that actually occurred; Shipping is not
  implied for cabinet devices. Individual internal tests remain hidden, and
  each selected workflow is expanded and revalidated on the server.
- Operational users may load activity for an asset they can view without
  receiving access to the global activity report. Status events also have a
  quick detail-page drawer, and status-note inputs appear only for a newly
  selected status configured to require one.
- Product images now resolve from model number, model, then category. Asset
  uploads and promoted test photos remain condition/evidence gallery records
  and no longer override product presentation.
- Asset-list serialization no longer recalculates full workflow definitions per
  row. On the 14-row dev dataset the measured path fell from about 10 seconds
  and 14,293 queries to about 0.2 seconds and 38 queries.
- Workflow list caches now record their verification time and evidence basis.
  Catalogue, workflow, model-number, attribute, and component-context changes
  invalidate affected caches; API rows label verified cached versus stale
  state, and stale state fails closed without reintroducing per-row definition
  queries. The additive migration invalidates older unverified flags; the
  release runbook rebuilds active-asset caches quietly during maintenance.
- The internal asset-images API now returns separate `product_images` and
  `evidence_gallery` objects. The ambiguous flat fields and override/count
  fields were removed before production because there are no external clients.
- Tag-only assets can receive a model/model-number while keeping the optional
  asset name empty. Candidate specifications are authorized through the asset
  create/edit permission, and the form uses select-list metadata instead of an
  unauthorized model-detail API request.
- Physical mobile scrolling was accepted by the owner. A synthetic 1,000-row
  History timeline also verifies 50-row pagination with bounded query count;
  representative production timing is unavailable because no current asset
  has that history volume.

### 2026-12-01

- Production container inputs were refreshed after the current scanner database
  identified fixable HIGH/CRITICAL findings in the earlier PHP/Debian,
  Alpine/Nginx, Laravel, Symfony, and SVG Sanitizer stack. The application now
  builds on the pinned patched PHP 8.2 Bookworm and Alpine 3.24 inputs, with an
  explicitly non-root Alpine Nginx runtime compatible with read-only services.
- Composer 2.11 advisory policy blocks unreviewed packages during resolution and
  audit. Every retained Laravel advisory has a specific documented prerequisite
  or checksum-pinned backport; a repository test keeps the unused vulnerable
  Concurrency invocation absent.
- SVG Sanitizer 1.1.1 is covered by malicious-DTD and malformed-input regression
  tests. Laravel, Symfony, league/csv, phpseclib, and compatible transitive
  dependencies were refreshed through the lockfile.
- Exact images built from code commit `355e505a5184` pass the current image
  security gate and a production-clone cold restart with persistent data,
  upload hashes, queues, HTTPS boundary, and health intact. Digests and full
  evidence are maintained in
  `docs/releases/asset-workflow-production-preparation-2026-12-01.md`.

### 2026-12-03

- Asset detail now renders legacy workflow-attestation audits as legacy
  evidence instead of treating them as ordinary workflow results. This fixes a
  500 on assets carrying pre-Snipe-IT evidence and keeps safe fallbacks for
  missing or unknown audit targets.
- The detail view reuses already loaded workflow run, result, and legacy
  attestation parents while composing the audit table, avoiding inverse morph
  lookups for every displayed audit.
- The earlier `355e505a5184` application/web images predate this repair. They
  remain historical rehearsal evidence but are superseded as the deployment
  candidate; new immutable images require rebuild, scan, and clone smoke.

### 2026-12-08

- The new-asset legacy intake section is now titled `Legacy product options`
  and offers the existing quality-grade choices to users with the dedicated
  quality permission. The same permission is enforced server-side.
- Creating a product directly in Ready for Sale now accepts complete legacy
  evidence without an incorrect incomplete-tests confirmation. The initial
  save bypass is limited to a transaction whose selected legacy workflows
  cover every applicable sale-blocking workflow (including prerequisites);
  attestation failures roll the asset back, and partial selections still show
  the existing warning.

### 2026-12-10

- Site-specific production recovery inputs are now versioned under
  `docker/production/site/`. Frigate waits for the NUC's fixed address and
  retries failed starts, while the shared edge resolves Frigate dynamically so
  an unavailable NVR cannot prevent Snipe-IT from serving.
- The production systemd unit invokes the configuration validator through Bash,
  and the validator also retains executable mode in Git. This prevents copied
  file-mode drift from disabling boot recovery.
- The live controlled dependency rehearsal kept Snipe-IT healthy while Frigate
  was stopped and restored Frigate without recreating the edge. Operational
  checks and the remaining full-reboot acceptance are documented in
  `docs/operations/production-host-recovery.md`.
- Asset intake now relies on the combined searchable model/product-ID picker;
  the redundant category selector is removed because category belongs to the
  selected catalogue model. Legacy product options follow the model picker and
  precede specification attributes.
- Duplicate-identifier warnings stay within their responsive form column on
  narrow screens. Phone post-create results avoid the desktop table and expose
  Print QR plus Open asset in one action row, while desktop retains the table.
- Asset detail shows model and model number immediately after tag/serial. The
  OCR wishlist now covers confirmation-led serial, product ID/model number,
  manufacturer and model/type extraction from one label image, extending the
  existing browser-local serial-OCR plan.
- Printer selectors can now show configurable operator-facing labels while
  retaining stable CUPS queue IDs. The production mapping distinguishes
  Office/Storage and each physical printer/roll without changing routing.
