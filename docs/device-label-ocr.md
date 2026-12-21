# Device Label OCR

## Purpose

Device-label OCR is an optional aid on the Add Asset page. An operator can take
or choose a photo, review proposed identifiers, and apply selected values to the
ordinary asset form. It does not replace the existing QR scanner or manual
entry, and it never saves the asset automatically.

The first supported proposals are:

- serial number;
- product ID or model number;
- IMEI;
- EID.

A serial can follow a recognized wording anywhere on a label line, including
`Serial`, `Serial Number/No./Nr/#`, `S/N`, `SN`, `S.N.`, `Ser. No.`,
`Serienummer`, `Serie nr`, `Seriennummer`, `Serien-Nr.`, `N° de série` or
`Service Tag` (in `DeviceLabelCandidateExtractor`). Short forms must stand
alone, so `HSN-Q27C` or `SN850X` don't count. A `#` after the wording separates
it from the value, also without a space, as etched HP labels print it
(`SN#…`, `S N #…`, `S/N#…`). A wording the extractor misses
is a small code change with a unit test; the OCR text itself is visible in
the review.

For example, `SN: TEST123 Product ID: DEMO8EA#ABH` yields separate values
in either order. The extractor stops at the next field, including a MAC
address. It recognizes `Product Code` and the etched-label form `ProdID`
(also `Prod ID`, `Prod. ID`) as product identifiers; a hyphen straight after
a wording ending in "ID" is accepted, because OCR often reads the gap on an
etched label as one (`ProdID-DEMO9EA#ABH`). An HP product number with its
localisation option (`DEMO9EA#ABH`) also counts without any wording, when read
with at least 80% confidence: the text detector sometimes cuts "ProdID" off.
Intel Core names (`i5-1135G7`, also misread as `15-1135G7`) beside "Model" are
never product identifiers. If the value follows a heading on a separate line,
bounding boxes must be near each other when provided: on the same row
(measured along the heading's own slant, so a tilted photo works), or on the
next line starting under the heading, not in the column to its right. The
operator must explicitly select a serial read on a separate line. A distant
sticker remains visible in the text list.

When no serial wording is read at all (a faint or etched `S N #`), lines that
look like a serial on their own (8 to 16 capital letters and digits, both
present, OCR confidence of at least 80%) are offered as a **possible serial**;
a leading `#`, the end of a faint `S N #`, is dropped. They are never
preselected; the operator compares them with the photo. They
are not offered when a labelled serial was found, and plain numbers, MAC-like
codes and catalogue codes are excluded.

### Reviewing the suggestions

An unambiguous candidate can be preselected. Multiple candidates and
ambiguous catalogue choices require a selection. Skip any field to leave it
alone. If a serial already belongs to a visible record, review offers a
link to that record or a chooser and leaves the serial unselected. Normal
duplicate checks still apply at save time.

The review says plainly when a photo can't be used as it is. With nothing
recognised it asks the operator to type the values or tap text in the photo.
When a product code was read but isn't in the catalogue, it names the code and
chooses no product. The scan only finds products that are already in the
catalogue; adding a product is its own flow and isn't offered from the scan.

A serial or product code the photo didn't show clearly is marked **hard to
read**, with the advice to compare it with the photo or take a sharper one.
This happens in two cases. The value was read with less than
`DEVICE_LABEL_OCR_LOW_CONFIDENCE` (default 0.95), or it was read in two forms
one or two characters apart, which is the same value read two ways (one notice
above both readings).

A serial is also flagged when its length differs from the serials of the
matched model's devices already in the system: "devices of this model have
10-character serials; this one has 9". This needs at least five known serials
of the model, nine in ten of them of one length (the newest 500 count); with
fewer, or with varying lengths, there is no check. A marked or flagged serial
is never preselected.

Recognition confidence alone is a weak signal: on blurred, dark, compressed
and smudged copies of the reference label, readings with one character wrong
or missing still scored 0.94-0.99. The second rule catches most of them,
because the right reading usually turns up as well. Measured on 72 copies of
the reference label (turned, tilted, scaled and degraded):

- product codes: 5 of 6 misreads marked; a right code was marked only next to
  its misread or on a blurred copy. The miss was a smudge over the code.
- serials: every misread was one character wrong or missing (8 of 11 one
  short), cut by OCR itself. The two hard-to-read rules marked 7 of 11, all
  those that came with the right reading; the other 4 came alone at 0.99.
  With the length check (assuming the model's devices have the reference
  serial's length) 10 of 11 are flagged, and in five read-two-ways pairs it
  shows which reading is short. The one left is a single misread of the right
  length. No right serial was flagged for length; 3 on tilted copies were
  marked for low confidence (0.90-0.95).

Tune the threshold on real photos.

Applying a model waits for its custom fields before filling mobile identifiers.
If the fields fail to arrive, review the warning and fill missing values
manually. A newer photo supersedes earlier OCR responses. Review the
resulting form before saving.

Product IDs are matched at request time against every active
`model_numbers.code`. Adding a normal catalogue model-number record therefore
makes that code discoverable without OCR-specific configuration. The matcher
preserves meaningful punctuation and accepts exact codes only; it does not
silently convert lookalikes such as `O` and `0`.

### Text on the label

The review also shows the photo with a box over every line of text found, and
the same lines as a list. Tapping a line puts its text in an editable box; the
operator can shorten it, then copy it or put it in the serial, asset name,
notes or a text custom field of the chosen model (choose the model first: its
custom fields load with it). This covers what the identifier proposals don't,
such as names or memory type. Each action fills the form only; existing values
are replaced only after confirmation, and notes are appended.

"Show last label" reopens the review until another photo is taken, for example
to fill custom fields after choosing the model. The photo stays in the browser
as a `data:` image (the content security policy does not allow `blob:`
images). Use **Download original photo** to save a copy on this device.
The original may contain camera metadata. Ordinary scans stay temporary.
Setting a serial manually from a line clears the automatic serial choice.

Boxes are per line, not per word. The service returns them in the pixel
coordinates of the photo Laravel sent, which already has its EXIF rotation
applied, and maps them back if its orientation step turned the photo. If the
photo the browser shows has a different shape, the boxes are hidden and the
list still works.

## Request path and trust boundary

1. The authenticated Add Asset page sends the selected image to Laravel.
2. Laravel checks asset-create permission and rate limits the route.
3. `SafeRasterImageService` decodes and re-encodes the upload before it crosses
   the application boundary.
4. Laravel sends the normalized raster to the internal OCR service with a
   bearer token.
5. Laravel extracts identifier candidates and performs live catalogue matching.
6. The browser shows the photo with every recognized line, the proposals with
   their source line and confidence, exact catalogue choices, and validity
   warnings.
7. The operator explicitly chooses values and applies them to the normal form.
   Normal form validation remains authoritative when the asset is saved.

The service has no published port in the normal Compose topology. Ordinary
scans do not persist photos or recognized text or write them to ordinary
application logs. Service failures fall back to manual entry.

## Sharing a development photo

Set `DEVICE_LABEL_OCR_SHARE_PHOTOS=true` on a local development instance
with OCR enabled. Sharing defaults off and is blocked outside local and
testing environments. After taking a photo, tap **Foto delen met ontwikkelaar**
(Share photo with developer). A confirmation appears on the same screen.
There are no fields or codes to exchange. The photo is shared only on a tap.
A normal scan does not save a copy.

The action posts the selected photo to the local application. It saves only
a validated, re-encoded image in private local storage. It leaves out camera
metadata, the original filename, OCR output and form data. The developer can
read the image in the dev app container under
`storage/framework/device-label-ocr-debug/photo-<user-id>.<jpg|png|gif>`.
There is no public read route. Use only a photo the operator has shared
for the current debugging session. If several operators have shared photos
and the right file is unclear, check with the operator before opening it.

The next shared photo replaces the previous one for that account.
Pruning removes files older than 24 hours on the next share or hourly
when the Laravel scheduler is running. Without either event they can
remain longer. Keep images and OCR text out of Git and ordinary logs.

### Checking the result

Compare the printed S/N and product code with the suggestions. A barcode
beside the serial can supply an independent check. The app presents serial
and product suggestions before the full text on mobile. Expand **Tekst op
het label** or tap a box to review the individual text lines. A regulatory
model is retained in the text but cannot stand in for the product code.
When the exact product code is visible but unavailable, check active
`model_numbers.code` records in the database served by that hostname.

## Runtime

The sidecar is under `services/device-label-ocr/` and uses:

- PP-OCRv6 small text detection;
- PP-OCRv6 medium text recognition;
- Paddle2ONNX conversion and OpenVINO CPU inference;
- two independent, pre-warmed engine instances by default;
- four CPU threads per engine by default.

The text detector limits its longest side to 1536 pixels. Recognition still
uses the original crops and the returned boxes use the uploaded image size.
The review shows elapsed time while waiting. The browser timeout allows
20 seconds beyond the configured service timeout for transfer and processing.

Separate engines are intentional: inference predictors are not shared across
concurrent requests. Readiness is delayed until all configured engines have
loaded and completed a representative warm-up scan.

### Image and hardening

- **Models are baked in.** The image build downloads the models, converts
  them to ONNX and runs a warm-up scan, all under `/opt/device-label-ocr`. The
  running container never downloads anything, and one image always runs the
  same models, which keeps label qualification reproducible. To change models,
  set `DEVICE_LABEL_OCR_DETECTION_MODEL` / `DEVICE_LABEL_OCR_RECOGNITION_MODEL`
  and rebuild; they are build arguments, not runtime switches.
- **Orientation.** The recognition model only reads upright text lines. Two
  small classifiers run before it: one turns a sideways or upside-down photo
  upright (0/90/180/270 degrees, `PP-LCNet_x1_0_doc_ori`), and one flips single
  upside-down lines (`PP-LCNet_x1_0_textline_ori`). The service also applies the
  EXIF rotation tag phone cameras write, before anything else. Set
  `DEVICE_LABEL_OCR_DOC_ORIENTATION_MODEL` or
  `DEVICE_LABEL_OCR_TEXTLINE_ORIENTATION_MODEL` to an empty value and rebuild to
  leave a classifier out. A wrong orientation decision can produce a plausible
  value, so the operator still confirms every field; include rotated photos in
  label qualification.
- **Detection passes and levelling.** Etched labels sit close to the text
  detector's limits: each detector setting misses different lines, and even a
  slight tilt loses the faint serial. A tilted photo can also make the
  orientation step mistake it for a quarter turn, so nothing is read. The
  service therefore:
  - runs three passes over the photo (the default, a larger working size, and
    a lower threshold for faint text) and merges their lines;
  - measures the text's tilt (from the line boxes, refined by the rows'
    projection profile to about 0.1 degree), and when the photo is 1 to 30
    degrees off level, levels it and runs the three passes again. The first
    reading is merged in, unless levelling changed the quarter turn, in which
    case the first reading had the photo the wrong way round and is dropped;
  - returns every box on the photo as it was uploaded.

  A line read identically twice is kept once; differing readings of the same
  spot are all kept for the catalogue and the operator to decide. Measured on
  26 turned, tilted (2 to 12 degrees) and scaled copies of the reference
  ProBook label, re-encoded as the application sends them, plus 12 control
  copies: the right catalogue product on 38 of 38 (one pass: 15 of 26), the
  serial on 30 of 38 (one pass: 5 of 26), and no copy offered only a wrong
  serial or only a misread product. On PX13 a photo takes about 1.5 s when
  level and 2.5 to 3 s when tilted (one pass: 0.4 s). With two workers, two
  tilted photos at once take about 7 s each on 4 CPUs and the service peaks at
  about 3.1 GB, within the 4 GB limit. `DEVICE_LABEL_OCR_DETECTION_PASSES=1`
  returns to the qualified single pass without levelling, with byte-identical
  output, for a host that is too slow.
- **No network route out.** The service sits only on the internal `ocr`
  Compose network, which the app also joins. It has no published port and no
  route to the internet or the host network.
- **Telemetry off.** `DO_NOT_TRACK=1`, `HF_HUB_DISABLE_TELEMETRY=1`,
  `HF_HUB_OFFLINE=1` (runtime) and `PADDLE_PDX_DISABLE_MODEL_SOURCE_CHECK=True`
  are set in the image; the OpenVINO telemetry opt-out runs at build time when
  its tool is present. The isolated network is the actual guarantee.
- **Least privilege.** Non-root user (UID 10001), read-only root filesystem
  with a small `/tmp` tmpfs, all Linux capabilities dropped,
  `no-new-privileges`, and CPU/memory limits.
- **Supply chain.** The base image is pinned by digest. `requirements.in`
  names the direct packages; `requirements.lock` holds the complete, exact
  package set of the qualified image and is applied as constraints to every
  pip run in the build. That includes the runs PaddleX and the model converter
  start on their own: the converter (Polygraphy) switches on auto-install and
  used to pull the newest onnxruntime and numpy. The build fails when the
  finished image differs from the lock in any package or version, and it
  records the set in `/opt/device-label-ocr-pip-freeze.txt`. The CPU
  high-performance plugin (`ultra-infer-python`) and the models are fetched
  from Baidu's PaddleX download hosts during the build, not from PyPI. Change
  the lock only together with a new label qualification run.
- **Public repository.** The Dockerfile holds no secrets or site details. The
  token comes from the environment; site-specific overrides belong in an
  uncommitted Compose override file.

## Configuration

The application feature remains off unless explicitly enabled:

```dotenv
DEVICE_LABEL_OCR_ENABLED=false
DEVICE_LABEL_OCR_SHARE_PHOTOS=false
DEVICE_LABEL_OCR_URL=http://device-label-ocr:8000
DEVICE_LABEL_OCR_TOKEN=
DEVICE_LABEL_OCR_TIMEOUT=45
DEVICE_LABEL_OCR_CONNECT_TIMEOUT=2
DEVICE_LABEL_OCR_RATE_LIMIT=10
DEVICE_LABEL_OCR_LOW_CONFIDENCE=0.95
DEVICE_LABEL_OCR_DETECTION_MODEL=PP-OCRv6_small_det
DEVICE_LABEL_OCR_RECOGNITION_MODEL=PP-OCRv6_medium_rec
DEVICE_LABEL_OCR_DOC_ORIENTATION_MODEL=PP-LCNet_x1_0_doc_ori
DEVICE_LABEL_OCR_TEXTLINE_ORIENTATION_MODEL=PP-LCNet_x1_0_textline_ori
DEVICE_LABEL_OCR_CPU_THREADS=4
DEVICE_LABEL_OCR_CONCURRENCY=2
DEVICE_LABEL_OCR_DETECTION_PASSES=3
DEVICE_LABEL_OCR_PRELOAD=true
```

The four `DEVICE_LABEL_OCR_*_MODEL` values are read at image build time only.

Set a long random token and use the same value for the application and service.
The service refuses to start without a non-empty token.
The Compose service is opt-in through the `ocr` profile. A controlled
development start is:

```sh
docker compose --profile ocr build device-label-ocr
docker compose --profile ocr up -d device-label-ocr
```

Enable the application flag only in the environment being tested, clear the
Laravel configuration cache, and confirm the service before browser testing:

```sh
curl http://device-label-ocr:8000/health
php artisan route:list --path=device-label-ocr
```

Healthy output reports `model_loaded: true` and the configured worker count.
The OCR endpoint itself must return 401 without the configured bearer token.

## Acceptance checklist

Use the development environment first and confirm all of the following:

- camera capture and existing-photo selection both open the review modal;
- the photo is shown with boxes on the right lines, also for a sideways or
  upside-down photo; tapping a box or list line selects it;
- copy, serial, asset name, notes and custom-field actions fill only the form;
- "Show last label" reopens the last review;
- a known product code selects the exact model-number variant;
- an unknown product remains visible but cannot select a catalogue item;
- a blurred or badly lit serial or product code is marked hard to read;
- a serial one character short for its model is flagged (needs five devices
  of that model with serials);
- a duplicate catalogue code requires an explicit model choice;
- serial, IMEI and EID values match the photograph character for character;
- an IMEI that fails its checksum is shown but cannot be applied;
- IMEI/EID populate only fields exposed by the selected model;
- applying values does not submit the form;
- existing form values are not overwritten without confirmation;
- duplicate-serial handling still occurs through the normal asset form;
- manual entry and the existing QR scanner behave as before;
- two operators can scan at the same time without errors;
- ordinary scans leave no photo or OCR text in persistent storage or logs.

For production, use the self-contained overlay described in
[Production container deployment](production-deployment.md#device-label-ocr-service).

Production should remain disabled until this checklist passes and the active
production release has completed. Enabling later is a configuration and
service deployment change; this feature requires no database migration.

## Recovery and troubleshooting

- If health is unavailable, inspect the sidecar status and logs. Start-up loads
  the baked models and runs one warm-up scan per engine.
- If logs show the Paddle backend instead of OpenVINO, verify that the image was
  built from the current Dockerfile with both Paddle2ONNX and `hpi-cpu`.
- If `model_loaded` is false, wait for warm-up to finish. Do not send operator
  traffic until health is ready.
- If the application returns a generic unavailable message, verify its internal
  URL and token. Do not expose the sidecar port to work around routing.
- If a product is not matched, verify the recognized punctuation and the active
  `model_numbers.code` value. Add or correct catalogue data through the normal
  model-number workflow rather than adding an OCR exception.
