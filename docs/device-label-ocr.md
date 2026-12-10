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

Product IDs are matched at request time against every active
`model_numbers.code`. Adding a normal catalogue model-number record therefore
makes that code discoverable without OCR-specific configuration. The matcher
preserves meaningful punctuation and accepts exact codes only; it does not
silently convert lookalikes such as `O` and `0`.

## Request path and trust boundary

1. The authenticated Add Asset page sends the selected image to Laravel.
2. Laravel checks asset-create permission and rate limits the route.
3. `SafeRasterImageService` decodes and re-encodes the upload before it crosses
   the application boundary.
4. Laravel sends the normalized raster to the internal OCR service with a
   bearer token.
5. Laravel extracts identifier candidates and performs live catalogue matching.
6. The browser shows the original preview, recognized source line, confidence,
   exact catalogue choices, and validity warnings.
7. The operator explicitly chooses values and applies them to the normal form.
   Normal form validation remains authoritative when the asset is saved.

The service has no published port in the normal Compose topology. Uploaded
images and recognized text are not persisted by this feature or written to
ordinary application logs. Service failures fall back to manual entry.

## Runtime

The sidecar is under `services/device-label-ocr/` and uses:

- PP-OCRv6 small text detection;
- PP-OCRv6 medium text recognition;
- Paddle2ONNX conversion and OpenVINO CPU inference;
- two independent, pre-warmed engine instances by default;
- four CPU threads per engine by default.

Separate engines are intentional: inference predictors are not shared across
concurrent requests. Readiness is delayed until all configured engines have
loaded and completed a representative warm-up scan. Model files and converted
artifacts live in the `device_label_ocr_models` volume.

## Configuration

The application feature remains off unless explicitly enabled:

```dotenv
DEVICE_LABEL_OCR_ENABLED=false
DEVICE_LABEL_OCR_URL=http://device-label-ocr:8000
DEVICE_LABEL_OCR_TOKEN=
DEVICE_LABEL_OCR_TIMEOUT=45
DEVICE_LABEL_OCR_CONNECT_TIMEOUT=2
DEVICE_LABEL_OCR_RATE_LIMIT=10
DEVICE_LABEL_OCR_DETECTION_MODEL=PP-OCRv6_small_det
DEVICE_LABEL_OCR_RECOGNITION_MODEL=PP-OCRv6_medium_rec
DEVICE_LABEL_OCR_CPU_THREADS=4
DEVICE_LABEL_OCR_CONCURRENCY=2
DEVICE_LABEL_OCR_PRELOAD=true
```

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
- no upload or OCR text appears in persistent storage or ordinary logs.

Production should remain disabled until this checklist passes and the active
production release has completed. Enabling later is a configuration and
service deployment change; this feature requires no database migration.

## Recovery and troubleshooting

- If health is unavailable, inspect the sidecar status and logs. A first start
  can take longer while models are downloaded and converted.
- If logs show the Paddle backend instead of OpenVINO, verify that the image was
  built from the current Dockerfile with both Paddle2ONNX and `hpi-cpu`.
- If `model_loaded` is false, wait for warm-up to finish. Do not send operator
  traffic until health is ready.
- If the application returns a generic unavailable message, verify its internal
  URL and token. Do not expose the sidecar port to work around routing.
- If a product is not matched, verify the recognized punctuation and the active
  `model_numbers.code` value. Add or correct catalogue data through the normal
  model-number workflow rather than adding an OCR exception.
