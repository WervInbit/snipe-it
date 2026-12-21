# Serial Search, Label OCR And Branch Workflow - Proposal

Date: 2026-12-12
Status as of 2026-12-15. The local `codex/ocr-serial-search` branch combines
the [web lookup](../sequential-identifiers.md) and [OCR review](../device-label-ocr.md).
The following proposal records the original design. The Lilly API and
production rollout remain separate follow-ups.
Base: `master` at `5425442fc` (production release `e614545d1b`).

Owner decisions of 2026-12-21, which replace parts of the proposal below:

- A product is matched exactly against the catalogue or not at all. Each
  product code is its own model number; a new code is added as a new product.
- The label scan on the add page has three outcomes: it finds an existing
  catalogue product, it says the code is not in the catalogue, or it says the
  photo could not be read. Adding a product is its own flow; the scan offers
  no link to it. No manufacturer or model-family suggestions.
- Not built: extra codes (aliases) per model number, "remember this code for
  this model number", and the wordings list's "try it" box (part F1).
- Not built: serial barcode reading. The etched labels in use carry no serial
  barcode.

## 1. Goal

One intake path from a device label to the right record:

1. An operator scans a QR, types or pastes an identifier, or photographs a
   device label.
2. Snipe-IT answers "is this device already here?" with one rule everywhere:
   open the record when exactly one visible record matches, show an explicit
   choice when several match, and never pick one silently.
3. When the device is new, the confirmed OCR values fill the Add Asset form,
   and the operator saves it as usual.

Lilly needs the same answer. The refurb bench (olimex-kvm-controller) already
reads a device's serial and MAC by code. Its post-v1 plan builds the work order
"from a Snipe-IT asset (id, serial, MAC)" and sends the result back to that
asset. The Lilly provider contract (branch `codex/lilly-workspace-provider`)
already requires that "duplicate tags or serials never choose an asset". A
serial-to-asset resolver with a read-only API is the missing link.

## 2. What exists today

### Serial lookup: four entry points, four rules

| Entry point | How it matches | Duplicates | Company scope | Soft-deleted |
|---|---|---|---|---|
| Top navigation search (`findbytag/hardware`) | Asset tag only | Chooser | None | Excluded |
| `hardware/byserial` (`getAssetBySerial`) | Serial, trimmed and upper-cased | Chooser | None | Excluded |
| Scan page, manual mode (`ScanController::resolve`) | Asset tag, then component tag, then serial | Chooser | `scopeCompanyables` | Excluded |
| API `GET /api/v1/hardware/byserial/{serial}` | Serial, exact and case-sensitive, not normalized | Returns a list | Standard API | Optional |

That is why the backlog says a serial can't be found from search: the
navigation box sends everything to the tag-only route. The scan page's manual
field already does tag-then-serial correctly, but it sits behind the
`scanning` permission and isn't the box people use.

The duplicate chooser (`identifiers.choose`) already exists. It filters every
record through `Gate::allows('view')`, but it can show only one field (`tag`
or `serial`) per request.

Printed QR labels contain the bare asset tag (`CMP:<uid>` for components). The
scanner resolves them by tag, and that path must stay exactly as it is.

### Device-label OCR branch (`codex/device-label-ocr-dev`, 1 commit)

What it does well:

- The feature is off by default and authorized through asset-create
  permission. It's rate limited, and the upload is re-encoded by
  `SafeRasterImageService` before it leaves Laravel.
- Nothing is persisted or logged. A failure falls back to manual entry.
- Product codes are matched exactly against every active `model_numbers.code`,
  so new catalogue rows work without OCR configuration.
- IMEI candidates are checksum-checked. Values fill the form only and never
  save it.
- 14 Laravel tests and 3 service tests passed on the other machine.

Problems found in review:

1. **The service can't be built from the repository.** `.gitignore` line 103
   ignores every file named `Dockerfile` except `docker/production/Dockerfile`.
   `services/device-label-ocr/Dockerfile` was therefore never committed, while
   `docker-compose.yml` builds from that folder. The file exists only on the
   machine where Codex worked (`wervinbit_lap`).
2. **It contradicts the earlier decision without recording why.** The
   2026-06-16 plan and the 2026-12-10 TODO both say browser-local recognition,
   with no label-photo upload by default. The branch uploads to a PaddleOCR
   sidecar (8 CPUs, 4 GB limit). The sidecar is probably the better engine for
   small printed labels, but the change needs an owner decision on record. The
   production host also has an open Docker-capacity warning (2026-12-01).
3. **It misses common label wording.** It catches "Serial No", "S/N",
   "Service Tag", "Product ID/No", "P/N" and "Model No". It misses a bare
   `SN`, Cisco `PID`, Lenovo `MTM`/`Type`, and HP's bare `Product:`. Product
   codes are partly rescued because the catalogue matcher scans every line.
   Serials aren't.
4. **It doesn't check for existing devices.** A recognized serial isn't
   compared with existing assets until the form is saved. That's the moment
   the operator most wants "this device already exists: open it".
5. **Manufacturer and model-type candidates are missing.** The TODO asked for
   them; see section 4 for why I wouldn't add them as free text.
6. **No barcode path.** Most laptop and network labels print the serial as a
   Code 128 barcode as well. Barcode decoding is exact and can run in the
   browser without any upload.

## 3. Proposed work, in order

### Part A - One identifier resolver (core, needed by everything else)

- Add `App\Services\Identifiers\IdentifierResolver`. Given one string, it
  returns every exact match across asset tag, asset serial, component tag and
  component serial. Each match carries type, id, matched field and deleted
  flag. Visibility is filtered once, with the same Gate and company rule for
  every caller. It reuses `IdentifierDuplicateService::normalize` (trim plus
  upper-case only).
- Resolution rule when the operator presses Enter:
  - no visible exact match: the asset list, searched for that value, with the
    existing "not found" warning (that list already searches partially, see
    Part B);
  - exactly one visible exact match: open it;
  - more than one: the chooser, listing each record with what matched
    ("asset tag" or "serial").
- Extend the chooser with a `field=any` mode and a "matched on" column. The
  existing `tag` and `serial` modes keep working.
- Point the navigation search box at a new `findbyidentifier/hardware` route
  and change its placeholder to "Look up by asset tag or serial" (NL:
  "Opzoeken via asset tag of serienummer").
- Make `getAssetBySerial` and the scan page's manual mode use the resolver,
  keeping their current behaviour.
- Leave unchanged: `findbytag/hardware`, the QR scan path, and the upstream
  API `byserial`.

### Part B - Partial serial and tag matching (autocomplete)

The owner's rule (2026-12-12): partial matches are allowed when the typed
characters are identical. The typed part may sit at the start, end or middle
of the serial. If only one suggestion shows, the operator knows it's a hit.

- **Matching:** case-insensitive "contains" on asset tag and serial, for
  assets and tracked components. The typed characters must appear exactly and
  in order: no O/0 or I/1 swaps, no skipped characters, and no stripping of
  dashes or spaces. In SQL that's `UPPER(serial) LIKE '%<typed>%'`, with `%`,
  `_` and `\` in the typed text escaped so they stay literal.
- **Where it shows:** a suggestion list under the navigation search box and
  under the scan page's manual field, after a minimum of 4 characters and a
  250 ms pause in typing. It shows up to 10 records, each with tag, serial
  (matched part highlighted), model, status and component/asset type, plus a
  "show all N" link to the asset list.
- **Selecting:** clicking a suggestion, or arrow keys plus Enter, opens that
  record. Enter without choosing a suggestion follows Part A's exact rule. So
  a partial match is always opened by the operator choosing it, even when it's
  the only one: the single visible suggestion is the "you have a hit" signal.
- **Endpoint:** `GET /hardware/identifier-suggestions?q=` (session
  authentication, JSON). It returns only records the user may view, excludes
  soft-deleted ones, and is rate limited like other lookup routes.
- **Lilly stays exact.** The API in Part C doesn't offer partial matching. An
  agent that sees one partial match would be tempted to bind it, and the bench
  reads full serials by code anyway. This can be revisited with an explicit
  `match=contains` flag that never selects.

### Part C - Read-only resolver API for Lilly

- `GET /api/v1/hardware/resolve?identifier=<value>` returns all visible exact
  matches as `{type, id, asset_tag, serial, matched_on, deleted}`. Values are
  raw JSON, not HTML-escaped, which matches the `snipe.workflow-progression.v1`
  convention. The response states `"selected": null` whenever there is more
  than one match. The API never chooses.
- The value goes in a query parameter, not the path, so serials containing
  `/` or `#` survive proxies.
- Authorization: normal API token, `index` on assets, plus per-record `view`.
  The endpoint grants no write authority. Results keep going through the
  existing `/api/v1/agent/reports`.
- The Lilly branch (`codex/lilly-workspace-provider`, local only, 3 commits)
  should be rebased onto `master` and pushed as its own branch. Its
  progression endpoint and this resolver together give Lilly "find the asset,
  then read its workflow state".

### Part D - Device-label OCR

Owner direction (2026-12-12): OCR is for Snipe-IT and runs from Snipe-IT,
preferably in the browser like the QR scanner, but accuracy comes before
speed.

#### What was planned, and what was built

- **The June plan** (`docs/plans/inactivity-timeout-and-serial-ocr-2026-06-16.md`):
  browser-local OCR with `tesseract.js`, bundled and lazy-loaded with no CDN.
  The camera code would be split into a shared `camera-session` module (camera
  choice, torch, lifecycle), a `qr-scanner` and a `device-label-ocr` module.
  It used a still capture with a crop guide, grayscale/contrast preprocessing,
  and candidate rules. The operator confirms every value, and no server
  endpoint is needed. Google Lens was the stop-gap.
- **The December branch** went the other way. The browser uploads the photo to
  Laravel, which re-encodes it and sends it to a PaddleOCR server container
  (detection plus recognition, OpenVINO, 8 CPUs and 4 GB). Laravel then
  extracts candidates and matches product codes against the catalogue. The
  branch doesn't record why the June decision changed. The likely reason is
  accuracy: Tesseract is built for document text and is weak on small, mixed
  label print.

#### Where accuracy comes from

Owner priority (2026-12-12): this is data entry, so accuracy matters more
than instant results.

Running OCR in the browser is not, by itself, more or less accurate than
running it on the server. Accuracy comes from three things: the model, the
photo, and how many attempts the engine makes per photo.

| Factor | Browser engine | Server engine inside Snipe-IT's stack |
|---|---|---|
| Model | Practically limited to the small "mobile" models: the official browser SDK documents only `PP-OCRv5_mobile_det`/`_rec`. Bigger models mean a large download and slow inference on a phone. | Can run larger models. The branch already uses `PP-OCRv6_small_det` with `PP-OCRv6_medium_rec`. |
| Photo | The same as the server, if the browser uses the phone's own camera app (full resolution, autofocus, HDR). A frame grabbed from live video in the page is usually worse. | The same full-resolution photo, uploaded. |
| Attempts per photo | Each extra pass (rotated, cropped, enlarged) costs seconds on the phone. | Extra passes are cheap, so several variants can be tried and the best-supported result kept. |
| Consistency | Results can differ per phone and browser (WASM vs WebGPU, memory limits, iOS). Every phone model is effectively its own engine to qualify. | One engine for every device. Phones differ only in photo quality. |
| Upgrades | Every phone downloads new models. | Changed in one place. |

**Conclusion:** with accuracy first, the server engine is the better choice.
It's still Snipe-IT's own: it runs in Snipe-IT's Compose stack, nothing
leaves the organisation, and nothing is stored. The browser keeps the jobs it
does best:

- the phone's own camera for a full-resolution still (`capture="environment"`,
  as the branch already does);
- exact barcode reading with the existing ZXing reader, which costs no upload;
- a crop and rotate step before upload, so the engine sees only the label.

A browser engine stays an option if the qualification (below) shows the
mobile models are just as accurate on our labels, or if the production host
can't carry the server engine. This reverses the June plan's browser-local
choice, so the decision and its measurements go into
`docs/device-label-ocr.md`.

#### How it fits together (server engine)

1. **Camera:** a "Scan label" button opens the phone's own camera app. The
   "choose existing photo" option stays for desktops and denied camera
   permission. The scan page's live ZXing view stays available for barcodes.
2. **Barcodes first:** add Code 128, Code 39 and Data Matrix to the ZXing
   formats (`resources/js/scan/index.js:489` decodes only `QR_CODE` today).
   Run them on the still photo in the browser. A decoded serial barcode is
   shown as an exact, preferred candidate.
3. **Prepare the upload:** the operator can crop and rotate. The browser then
   scales the photo to a fixed long edge (proposed 3,000 px; the qualification
   sets the real value) and encodes it as JPEG. That keeps uploads under the
   branch's 5 MB limits, which a raw 12-50 MP phone photo can exceed.
4. **Engine:** the branch's route continues: authenticated, rate limited,
   re-encoded by `SafeRasterImageService`, then sent to the internal
   PaddleOCR container. If text is poor, the engine also tries rotated and
   enlarged variants and keeps the result the most variants agree on.
5. **Extraction and checks in Laravel:** the branch's candidate extractor and
   live catalogue matcher, plus the Part A resolver for "already registered".
6. **Review:** the branch's dialog (crop, recognized line, confidence, exact
   catalogue choices, IMEI checksum, no overwrite without confirmation), with
   an inline "Already registered: open" warning. Applying values fills the
   form only and never saves it.

#### What happens to the branch

- **Kept:** everything, including the server container. The Dockerfile must
  be committed from the work laptop
  (`git add -f services/device-label-ocr/Dockerfile`) and `.gitignore` gets
  `!services/device-label-ocr/Dockerfile`. Without that file the engine can't
  be rebuilt, so it blocks this route.
- **Added:** barcode formats, crop/rotate and client-side scaling, variant
  passes in the engine, the existing-asset check, and wider label wording
  (`SN`, `PID`, `MTM`, `Type`, bare `Product:`).
- **Checked:** production host capacity for the container (an open Docker
  capacity warning exists from 2026-12-01), and memory with preloaded models.

### Part E - Label and camera qualification

Goal: show that the labels we handle today read correctly on the cameras we
use, and give a repeatable way to qualify a new label type or a new phone.

#### What gets qualified

- **Label types:** one entry per physical label layout. For example: HP
  ProBook 450 G8/G9 underside label, HP service label, Cisco, Lenovo (S/N plus
  MTM), Dell service tag, Intel NUC, and phone or box labels with IMEI/EID.
  The list starts from the models in the current catalogue.
- **Cameras:** every phone or webcam used for intake, recorded by model, OS,
  browser, still resolution, closest focus distance and torch support. Small
  print (about 1-2 mm on HP labels) needs either close focus or enough
  resolution to zoom.
- **Conditions:** per label and camera, at least 5 photos: good light, dim
  light, glare (torch or glossy label), about 30 degrees angled, and rotated
  90/180 degrees. Add a worn or scratched label when one is available.

#### Ground truth and storage

- The true values come from the existing Snipe-IT record of the photographed
  device, confirmed by the operator. The 36 production assets cover the
  current label types.
- **The repository is public** (a public fork). Real label photos and their
  serials must never be committed. The photo corpus and its expected values
  live in private storage (for example the NAS, or a private disk in the
  development stack). The public repo gets:
  - the qualification matrix: label type x camera, pass rates, dates, engine
    and model versions; no serials;
  - text fixtures: recognized OCR lines with serials replaced by fake values
    in the same format, used by the PHP unit tests.

#### Measures

Per field (serial, product code, IMEI, EID):

- **Top candidate correct:** the first proposal is exactly right.
- **Correct among candidates:** the right value is offered at all.
- **Confident wrong:** a wrong value shown as a catalogue match or with high
  confidence. This is the dangerous one, because the operator may accept it.
- **Catalogue match:** the product code selects the right model number.
- **Time:** photo to review dialog.

Proposed acceptance; the owner sets the final numbers:

- serial top candidate exact in at least 95% of good-light photos and 85%
  overall;
- correct among candidates in at least 98%;
- product code catalogue match in at least 95%;
- no confident-wrong catalogue match. Wrong serial candidates are tolerable
  only because the operator confirms every value against the label.

#### Tools

1. **OCR check mode in Snipe-IT** (development or staging, admin
   permission only). The operator picks the label type, takes the photo with
   the real phone, and enters or scans the true values. The page runs the
   normal pipeline and records the per-field result, timings, camera
   resolution and browser. A tick box adds the photo to the private corpus.
   This is how a new label or phone is qualified in the field, on the exact
   device.
2. **Replay command** (`php artisan device-label-ocr:qualify <corpus>`). It
   reruns the whole corpus through the current engine and extractor and
   compares the result with the last recorded run. It runs when the engine,
   model, extractor or scaling changes, not on every commit. With a server
   engine this replay gives exactly what phones get, because only the photo
   comes from the phone.
3. **Text fixtures in PHPUnit** for the extractor. They're fast, run in the
   feature tier, and catch wording regressions.

#### New label procedure

1. A new device model enters the catalogue. Run OCR check on 3-5 photos per
   intake camera.
2. If it passes, record it in the matrix.
3. If it fails, classify where it failed:
   - **Extraction** (the text was read but not recognized as a serial or
     product code): add a wording rule and a text fixture.
   - **Recognition** (the characters were misread): adjust capture guidance,
     scaling or variants, or try a larger model. Then replay the whole corpus
     so the fix doesn't break another label.
4. A label that still fails stays marked "manual entry" in the matrix, so
   operators know what to expect.

#### Phase 0 = the first qualification

Before building Parts D and E fully, collect the first corpus (15-20 photos
across current label types and the main work phone). Run it through:

- the server engine as built on the branch;
- the browser `PP-OCRv5_mobile` models;
- `tesseract.js` as a baseline.

The numbers decide the engine and fill the first matrix.

### Part F - Owner feedback from the first phone test (2026-12-13)

The phone upload works. The camera opens and the review dialog appears. Two gaps:

**F1. Label wordings and code variations the team can add.** Manufacturers
word labels differently (`SN`, `S/N`, `Serienummer`, `Ser. No.`), and the same
wording or code can be used by more than one company.

- *Wordings* (text that announces a serial, product code, IMEI or EID): an
  admin list in Snipe-IT, per identifier type. Entries are plain text, never
  regular expressions; the server escapes them and allows flexible spacing and
  punctuation. The current built-in list stays in code as the default.
  Wordings are not tied to a manufacturer: a wording only says "a value
  follows", so overlap is harmless. Minimum two characters. A "try it" box
  takes a pasted label line and shows what would be extracted (this doubles
  as the check mode of Part E).
- *Product code variations*: product codes are already found anywhere on the
  label, without wording, by looking up catalogue codes. Add extra codes
  (aliases) per model number, for example without the region suffix, or an
  older SKU. The same code may sit on several models and manufacturers; the
  review then lists every match and the operator chooses. This is the existing
  duplicate behaviour.
- *Learning from use*: when a code on the label is unmatched and the operator
  picks the model by hand, the review offers "remember this code for this
  model number" (permission-gated, logged).
- No fuzzy or prefix product matching in this step: a near match must never be
  pre-selected.

**F2. Lens-style review.** The photo disappears after it is taken, so text
that isn't auto-filled (names, RAM type, ...) is lost.

- The review dialog shows the photo with a tappable box over every text line
  found, plus the same lines as a plain list under it, which is easier on a
  small screen.
- Tapping a line opens it in an editable field, so part of a line can be
  taken. Actions: copy, use as serial, asset name, notes, or a chosen custom
  field (RAM and so on).
- The photo stays available ("show label again") until the form is saved or
  left. It stays in the browser and is not stored. Attaching it to the asset is
  a separate decision (storage, privacy).
- Needed server-side: the service already returns text and box per line;
  Snipe-IT currently discards them, so it should pass them through. The
  orientation step can rotate the image, so the service must also return the
  rotation it applied, so the browser can draw the boxes on the right spot.
- Boxes are per line, not per word (PaddleOCR detects lines).

Order: F2 first (it helps every scan), then "remember this code", then the
wordings admin list.

## 4. What I would not add, and why

- **Lookalike or edit-distance matching** (O/0, I/1, skipped or extra
  characters). Opening the wrong device is worse than "not found". Partial
  matching (Part B) covers the real need, which is a known fragment of a
  serial.
- **Auto-opening a partial match, or the first of several matches.** The
  operator always chooses. The fork's duplicate model and the Lilly contract
  both forbid silent selection.
- **Partial matching in the Lilly API**, for the reason given in Part B.
- **Changes to the upstream API `byserial`.** Existing clients and upstream
  merges depend on its behaviour. A new endpoint is cheaper than a semantic
  change.
- **Any change to printed QR payloads or the QR scan path.** Labels already
  in circulation must keep working.
- **Free-text manufacturer and model-type guesses from OCR.** An exact
  product-code match already supplies the manufacturer and model from the
  catalogue. Guessing "HP 450" from text invites the operator to pick a near
  miss. Unknown codes stay visible as text for a manual choice.
- **Continuous OCR on live video.** It drains the phone and produces
  flickering candidates. One still per tap is enough.
- **Storing label photos** from intake. Photos are processed and discarded;
  only qualification photos that an operator explicitly adds go into the
  private corpus.
- **Real label photos or serials in the public repository.**
- **Auto-create or auto-save from OCR**, and Lilly write endpoints (starting
  runs, posting results). Authority stays with the operator and the existing
  agent-report path.
- **MAC address lookup.** The bench uses it, but MAC isn't a first-class
  Snipe-IT field here. It comes after the Snipe-IT step of the KVM plan
  decides where MAC lives.
- **Enabling OCR in production.** That's a separate, owner-scheduled release.
- **Full-suite test runs during development** (see section 6).

## 5. What I would add on purpose, and why

- **One resolver, used everywhere.** Four slightly different lookup rules are
  how "works on the scan page but not in search" happened. One rule is one
  place to test.
- **Autocomplete with identical-character partial matching.** Partial serials
  are a real situation (worn labels, phone notes), and a single suggestion is
  a clear hit without the risk of auto-opening.
- **"Matched on" in the chooser and suggestions.** Asset tags (`INBIT-AA0039`)
  and serials can look alike. The operator must see why a record is listed.
- **A resolver API that never selects.** It lets Lilly bind the exact numeric
  asset id the provider contract requires.
- **A server engine with browser-side capture and barcodes.** It gives the
  larger models and multi-pass reading that accuracy needs. The browser still
  does what it's best at: the phone's camera, exact barcodes, and cropping.
- **Label and camera qualification with an in-app check mode.** "It worked
  on my label" becomes a measured matrix, and new labels and phones get a
  repeatable procedure.
- **Barcode formats in the existing ZXing reader.** It's nearly free and exact
  when a serial barcode exists.
- **The existing-device check inside the OCR dialog.** It's the point where
  duplicates are cheapest to catch.

## 6. Testing approach

The repository has 448 test files, 204 of them added by the fork. The full
guarded gate is about 2,300 tests. The proposal is two tiers:

- **Feature tier (every change):** new tests for the resolver, the chooser's
  `any` mode, the suggestion endpoint (including wildcard escaping and
  visibility) and the resolver API. Add the directly affected existing files:
  `tests/Feature/IdentifierDuplicatesTest.php`,
  `tests/Feature/Scan/ScanResolverTest.php`,
  `tests/Feature/Assets/DeviceLabelOcrTest.php`,
  `tests/Unit/Services/DeviceLabelCandidateExtractorTest.php`, and the asset
  create view tests. The target is minutes, not the full gate.
- **OCR:** extractor text fixtures run in the feature tier. The image corpus
  replay (Part E) runs only when the engine, model, extractor or scaling
  changes.
- **Release tier (before a production deploy only):** the existing full
  guarded gate and image checks, run by whoever cuts the release.

`AGENTS.md` does not say this today. Codex agents will keep running broad
suites unless the two tiers are written down there; that wording is the
owner's call.

**Prerequisite:** PX13 can't run PHP tests yet. PHP is not installed, and the
user isn't in the `docker` group. Adding the group is a system change for the
machine's own maintenance notes. Alternatives are running the test container with
`sudo` by hand, or testing on the work laptop.

## 7. Pitfalls

- **Tag and serial collisions.** One string can be one asset's tag and
  another's serial. The resolver must list both, never prefer one silently
  (QR scans excepted, because they are tag-only by design).
- **Short partial queries.** "12" matches half the inventory. The 4-character
  minimum, the 10-row cap and the "show all" link handle it. Unescaped `%` or
  `_` would silently widen a match.
- **Company scoping.** Today `getAssetByTag` doesn't scope while the scanner
  does. Unifying them changes behaviour only if full multiple-company support
  is on. Check the production setting first.
- **Hidden duplicates.** If two records match but the user can view only one,
  open that one directly; the chooser already does this. Suggestions and
  messages must never reveal records the user can't view.
- **Normalization.** Keep trim plus upper-case only. Stripping spaces or
  dashes would make OCR "match" different devices.
- **Performance.** `UPPER(TRIM(serial))` and `LIKE '%x%'` can't use an index.
  That's fine at 36 assets; revisit at thousands with a stored normalized
  column.
- **Upload size.** Raw phone photos can exceed the 5 MB input and output
  limits, and iPhones may produce HEIC. Scale and encode as JPEG in the
  browser before upload, and keep EXIF orientation handling.
- **Small print and glare.** HP labels use very small text, and glossy labels
  reflect the torch. Capture guidance (fill the frame, tilt slightly, torch
  off on glossy labels) belongs in the camera step and in the operator guide.
- **Host capacity.** The OCR container is limited to 8 CPUs and 4 GB. Confirm
  the production host can carry it alongside the seven existing services
  before enabling it there.
- **Public repository.** Qualification photos and expected values contain
  real serials. They stay in private storage; only the matrix and
  fake-serial text fixtures are committed.
- **If the browser engine is chosen after all:** production CSP needs
  same-origin workers and models; threaded WASM and WebGPU need COOP/COEP
  headers that could break external images; `@paddleocr/paddleocr-js` is 0.x;
  Laravel Mix 6 makes worker/WASM bundling awkward; and the web image grows
  by the model files.
- **Concurrent Codex edits.** `PROGRESS.md` and `docs/fork-notes.md`
  conflicted in both open branches. Expect the same here (see section 8).
- **Missing files.** The ignored Dockerfile shows that `git status` can look
  clean while a new folder is incomplete. Check `git status --ignored` before
  committing new folders.
- **Translations.** New strings go into both `en-US` and `nl-NL`.

## 8. Branch workflow review and advice

### How it has been done

- **Aug-Sep 2025:** Codex cloud tasks. Each task was a `codex/*` branch with a
  GitHub pull request (#27-#66), merged in the web UI. Merged branches were
  never deleted.
- **2026:** Codex on the work laptop committed straight to `master`: 125
  commits, one merge (PR #66, June). Release candidates lived on side branches
  (`v1-release-candidate-*`, `production-workflows-*`,
  `refurbisher-followups-*`).
- **Since mid-November:** the production line moved to a rebased branch,
  `codex/guide-checkpoint-rebased`. The pre-rebase copy
  (`legacy-workflow-attestations`) was left on the remote. Production ran from
  this branch for two months while `master` stayed 33 commits behind.
- **Lilly work** stayed on a local-only branch, invisible to the other
  machine.

### What went wrong

- `master` didn't show what production runs, so a fresh clone (like this one)
  was two months stale.
- Branch names stopped describing their content. "guide-checkpoint-rebased"
  carried the asset-intake releases.
- Rebasing left a second copy behind with the same commit subjects, which
  made it look like unmerged work.
- Work that wasn't pushed, or files that `.gitignore` swallowed, existed on
  one machine only.
- Every branch edits the top of `PROGRESS.md`, so every merge conflicts.
- PX13 has no Git identity or GitHub credentials, so this machine can't take
  part.

### Advice

1. **`master` is production.** Deploy only commits that are on `master`, and
   tag each release in Git (`release/2026-12-10-e614545d1b`). The release
   docs already record those identities; a tag also makes them rollback
   anchors.
2. **Short-lived topic branches from `master`.** Name them by agent and topic
   (`codex/serial-search`, `claude/label-ocr`). Merge back by fast-forward
   within days, then delete. Turn on "Automatically delete head branches" in
   the GitHub repository settings.
3. **Push the same day, even unfinished work.** Two machines and two agent
   families can't see local branches.
4. **Rebase only branches nobody else uses.** If you must rebase a shared
   branch, push it under a new name and delete the old one in the same step.
5. **Stop `PROGRESS.md` conflicts.** Quick fix: add
   `PROGRESS.md merge=union` and `docs/fork-notes.md merge=union` to
   `.gitattributes`, so both sides' entries are kept. Union merges can
   duplicate lines, so still review them. Structural fix: session detail goes
   only in the dated `docs/agents/` addenda (already the convention), and
   `PROGRESS.md` becomes a short index.
6. **One Git identity per machine, with an agent trailer.** For example, the
   work laptop as `wervinbit_lap` and PX13 as your own name, with
   `Co-Authored-By` naming Codex or Claude. History then shows who did what.
7. **Light protection on `master`.** Block force-pushes and deletion in
   GitHub. Requiring pull requests is optional for a one-owner repo; a pull
   request per feature does give you a review point and a link for the
   release notes.
8. **Use `AGENTS.md` for the rules.** Both agent families read it. Rules 1-5
   and the two test tiers belong there once you agree to them.
