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

A code on the label goes before the text, see [below](#codes-on-the-label). A
value from a code says "Read from the code on the label" and gets no warning.

A serial or product code the photo didn't show clearly gets a warning, with the
line of the photo it was read from beside it, cut out and turned upright:

- **"6 or 5?"** One or two characters are doubtful, and the service has a next
  best reading for them. Both readings are offered with the differing characters
  marked, and none is selected. A second reading of a product code is only
  offered when the catalogue has it, and is never filled in by itself. The same
  question appears when the text gave two readings one or two characters apart.
- **Hard to read.** Too many characters are doubtful to choose from, or there is
  no next best reading.

A character is doubtful when the service was less than
`DEVICE_LABEL_OCR_LOW_CONFIDENCE` (default 0.97) certain of it. The least certain
character decides for the whole value. The score of a line is an average, in
which one doubtful character disappears among good ones.

**New photo** opens the camera again. The button is at the bottom of the review,
and in the message when nothing was recognised.

A serial is also flagged when its length differs from the serials of the
matched model's devices already in the system: "devices of this model have
10-character serials; this one has 9". This needs at least five known serials
of the model, nine in ten of them of one length (the newest 500 count); with
fewer, or with varying lengths, there is no check. A marked or flagged serial
is never preselected.

Measured on 2026-12-30 on nine real labels of different makes, photographed at
work, and ten worse versions of each: farther away, blurred, shaken, dark, tilted
and compressed. 88 of the 99 pictures show a serial. "Before" is the line's
average score with a limit of 0.95 and without codes.

| Serial | Before | Now |
| --- | --- | --- |
| Right, filled in without a warning | 34 | 45 |
| The right one is among the readings to choose from | 4 | 6 |
| Wrong, with a warning | 16 | 19 |
| Not read | 20 | 18 |
| **Wrong, without a warning** | **14** | **0** |

Of the eight photos as they were taken, six were right before, and two were wrong
without a warning. Now all eight are right. Of the 44 pictures with a product code
from the catalogue, 27 gave the right product before and 30 do now; nine of those 30
ask to compare it with the photo.

The least certain character of a wrong serial never scored higher than 0.943. With a
limit between 0.95 and 0.98 no wrong serial went without a warning, and the number of
right ones was the same; 0.97 leaves room on both sides. Measure again on real photos
before changing it.

Applying a model waits for its custom fields before filling mobile identifiers.
If the fields fail to arrive, review the warning and fill missing values
manually. A newer photo supersedes earlier OCR responses. Review the
resulting form before saving.

Product IDs are matched at request time against every active
`model_numbers.code`. Adding a normal catalogue model-number record therefore
makes that code discoverable without OCR-specific configuration. The matcher
preserves meaningful punctuation and accepts exact codes only; it does not
silently convert lookalikes such as `O` and `0`.

### Codes on the label

The service also reads the codes on the photo with
[zxing-cpp](https://github.com/zxing-cpp/zxing-cpp). The photo is not sent anywhere
for that.

- **HP's small square code** (Data Matrix) holds the serial and the product number. It
  repairs its own damage, so it is read right or not at all. Its serial is filled in,
  and its product number is looked up in the catalogue. Another serial in the text is
  still offered when it was announced and read clearly, such as a sticker of a second
  device.
- **Stripes** (Code 128 and Code 39) hold a serial on most other makes, but also MAC
  addresses and part numbers, and nothing in them says which. They only count when they
  are the serial that was read as text, or at most two characters away from it. A leading
  `S`, the standard mark for a serial, is left out when the rest fits the text better.

The check inside stripes is weak or missing: on a poor photo a wrong text gets through
now and then. The service therefore cuts the spot out again in other sizes, and drops
the code unless that gives the same text twice. On 126 differently cleaned versions of
seven hard pictures this dropped all 19 wrong readings and 4 of 1,084 right ones.

The square code is looked for in five versions of the photo, stripes also around the
lines that announce a serial, enlarged and cleaned. This takes one to two seconds per
photo. When reading a code fails, the text is still used.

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

Compare the printed S/N and product code with the suggestions, unless they were
read from the code on the label. The app presents serial and product
suggestions before the full text on mobile. Expand **Tekst op
het label** or tap a box to review the individual text lines. A regulatory
model is retained in the text but cannot stand in for the product code.
When the exact product code is visible but unavailable, check active
`model_numbers.code` records in the database served by that hostname.

## Runtime

The sidecar is under `services/device-label-ocr/` and uses:

- PP-OCRv6 small text detection;
- PP-OCRv6 medium text recognition;
- Paddle2ONNX conversion and OpenVINO CPU inference;
- zxing-cpp for the codes on the label;
- one pre-warmed engine with four CPU threads.

The text detector limits its longest side to 1536 pixels. Recognition still
uses the original crops and the returned boxes use the uploaded image size.
The review shows elapsed time while waiting. The browser timeout allows
20 seconds beyond the configured service timeout for transfer and processing.

**Photos wait their turn.** The engine reads one photo at a time, first come,
first served; the others wait in the service. A photo whose sender stopped waiting
is skipped, so it doesn't hold up the next one. The wait counts towards
`DEVICE_LABEL_OCR_TIMEOUT` (100 seconds). Keep that under the 120 seconds after which
the web servers in front of the app give up. Every waiting scan also occupies a PHP
worker of the app, so the production image allows 20 of them instead of 5.

`DEVICE_LABEL_OCR_CONCURRENCY` starts more engines, which read photos side by
side. Each engine holds on to about 2 GB: two engines with two phone photos at
once went over a 4 GB limit and were stopped by the system. Readiness is delayed
until all engines have loaded and completed a representative warm-up scan.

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
  serial or only a misread product. The time depends on the photo: on PX13 the
  reference label takes 1.5 to 3 s; of nine photos straight from a phone, seven
  took 3 to 12 s and two took 19 and 27 s, codes included. One engine peaked at 2.8 GB
  over 20 photos, within the 4 GB limit. `DEVICE_LABEL_OCR_DETECTION_PASSES=1` returns
  to a single pass without levelling, for a host that is too slow.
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
DEVICE_LABEL_OCR_TIMEOUT=100
DEVICE_LABEL_OCR_CONNECT_TIMEOUT=2
DEVICE_LABEL_OCR_RATE_LIMIT=10
DEVICE_LABEL_OCR_LOW_CONFIDENCE=0.97
DEVICE_LABEL_OCR_DETECTION_MODEL=PP-OCRv6_small_det
DEVICE_LABEL_OCR_RECOGNITION_MODEL=PP-OCRv6_medium_rec
DEVICE_LABEL_OCR_DOC_ORIENTATION_MODEL=PP-LCNet_x1_0_doc_ori
DEVICE_LABEL_OCR_TEXTLINE_ORIENTATION_MODEL=PP-LCNet_x1_0_textline_ori
DEVICE_LABEL_OCR_CPU_THREADS=4
DEVICE_LABEL_OCR_CONCURRENCY=1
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
- a serial from a code on the label says so and has no warning;
- a blurred or badly lit serial or product code asks "6 or 5?" or is marked hard
  to read, with its line of the photo upright beside it;
- New photo opens the camera again, from the bottom of the review and from the
  message that nothing was recognised;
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
- photos sent at the same moment are read one after the other, and everyone gets
  an answer;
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
