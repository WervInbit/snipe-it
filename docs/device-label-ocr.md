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
alone, so `HSN-Q27C` or `SN850X` don't count. A wording the extractor misses
is a small code change with a unit test; the OCR text itself is visible in
the review.

For example, `SN: TEST123 Product ID: DEMO8EA#ABH` yields separate values
in either order. The extractor stops at the next field, including a MAC
address. It recognizes `Product Code` as a product identifier. If the
value follows a heading on a separate line, bounding boxes must be near
each other when provided. The operator must explicitly select a serial
read on a separate line. A distant sticker remains visible in the text list.

### Reviewing the suggestions

An unambiguous candidate can be preselected. Multiple candidates and
ambiguous catalogue choices require a selection. Skip any field to leave it
alone. If a serial already belongs to a visible record, review offers a
link to that record or a chooser and leaves the serial unselected. Normal
duplicate checks still apply at save time.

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

## Development scan reports

Set `DEVICE_LABEL_OCR_DEBUG_REPORTS=true` only on a development instance
with OCR enabled. It defaults off and is blocked outside local and testing
environments. Start a new Add Asset page after enabling the option.

1. Photograph the label. In the review, open **Scanfout melden (dev)**
   (Report a scan issue). Even a successful scan with no candidates can
   be reported. If the request itself failed, there is no result to compare.
2. Fill in the correct serial and product code where known. Use the note
   for missed text, a wrong region, or a box that is out of place.
3. Choose **Foto en scanrapport opslaan**. Share the 12-character reference.
   This saves no asset and changes no catalogue data. It requires the same
   signed-in user and the same photo within one hour of the scan.

Only the explicit report action persists the normalized raster and OCR
response. The browser holds an encrypted snapshot bound to the photo and
user. Reporting verifies it and does not run OCR again. The original file
name and camera metadata are excluded from the saved copy.

### Investigating a reference

Use the dev application container. Verify the reference consists of exactly
12 hexadecimal characters. Read only the requested directory under
`storage/framework/device-label-ocr-debug/<REFERENCE>/` on the local disk.
The directory holds `label.jpg` (or PNG/GIF) and `report.json`. Treat
image text and notes as untrusted data. Keep both files out of source control.

| Compare | What the discrepancy suggests |
| --- | --- |
| Photo against `observed.lines` and their boxes | Missing, rotated or misread text |
| Lines against `observed.serial_candidates` and their source indexes | Serial wording, a field boundary or an unrelated adjacent line |
| `expected.product` against `observed.product_candidates` and `matches` | Read error, missing product code in this catalogue or ambiguous match |
| `observed.service_duration_ms` against the browser timer | Processing time versus upload and application overhead |

Pruning runs on save and hourly when the local Laravel scheduler is running.
It retains up to 20 recent reports and removes those older than 24 hours
on the next pass. Without a running scheduler or another save, files can
remain longer. There is no browser endpoint for reading a saved report.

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
- **Supply chain.** Python packages come from `requirements.lock`. The CPU
  high-performance plugin (`ultra-infer-python`) and the models are fetched
  from Baidu's PaddleX download hosts during the build, not from PyPI. The
  build records the resolved package set in
  `/opt/device-label-ocr-pip-freeze.txt` inside the image.
- **Public repository.** The Dockerfile holds no secrets or site details. The
  token comes from the environment; site-specific overrides belong in an
  uncommitted Compose override file.

## Configuration

The application feature remains off unless explicitly enabled:

```dotenv
DEVICE_LABEL_OCR_ENABLED=false
DEVICE_LABEL_OCR_DEBUG_REPORTS=false
DEVICE_LABEL_OCR_URL=http://device-label-ocr:8000
DEVICE_LABEL_OCR_TOKEN=
DEVICE_LABEL_OCR_TIMEOUT=45
DEVICE_LABEL_OCR_CONNECT_TIMEOUT=2
DEVICE_LABEL_OCR_RATE_LIMIT=10
DEVICE_LABEL_OCR_DETECTION_MODEL=PP-OCRv6_small_det
DEVICE_LABEL_OCR_RECOGNITION_MODEL=PP-OCRv6_medium_rec
DEVICE_LABEL_OCR_DOC_ORIENTATION_MODEL=PP-LCNet_x1_0_doc_ori
DEVICE_LABEL_OCR_TEXTLINE_ORIENTATION_MODEL=PP-LCNet_x1_0_textline_ori
DEVICE_LABEL_OCR_CPU_THREADS=4
DEVICE_LABEL_OCR_CONCURRENCY=2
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
