# Agent Addendum - 2026-12-10 - Device Label OCR

## Session scope

- Add an optional `Scan device label` action to new-asset intake without
  replacing or changing the existing QR scanner.
- Extract proposals for serial number, product ID/model number, IMEI and EID
  from a device-label photo, then require operator review before applying any
  value to the form.
- Resolve product IDs against all active `model_numbers.code` records so new
  catalogue entries work without product-specific OCR configuration.
- Prepare the feature for development testing only. Do not change production,
  production data, or NUC services while the concurrent deployment is active.

## Safety and correctness boundaries

- The feature is disabled by default and fails back to ordinary manual entry.
- The browser uploads through an authenticated Laravel route; the OCR service
  is internal and receives only a safely decoded and re-encoded raster.
- Uploaded images and recognized text are not persisted or written to normal
  application logs.
- OCR never submits or saves an asset. Product matches must be exact or
  explicitly reviewed; ambiguous and unknown codes remain operator choices.
- Meaningful product-code punctuation such as `#`, `-`, and `/` is preserved.
  OCR does not silently substitute lookalike characters such as `O` and `0`.

## Acceptance target

- Focused PHP tests cover authorization, upload validation, service failure,
  identifier extraction, exact live-catalogue matching, ambiguity and unknown
  products.
- OCR-service tests cover its stable HTTP response contract without requiring
  Laravel or a database.
- Development UI testing confirms capture/upload, review, product selection,
  custom-field population, duplicate-serial feedback, and unaffected manual
  and QR entry.

## Implemented checkpoint

- Application code, sidecar code, translations, tests and Compose wiring live
  on the isolated `codex/device-label-ocr-dev` branch. Production remains
  disabled and unchanged.
- The service uses PP-OCRv6 small text detection and medium text recognition.
  Paddle2ONNX and the CPU high-performance plugin are baked into the image so
  Intel OpenVINO is used instead of the much slower Paddle fallback.
- Two independent warmed OCR engines provide safe concurrent inference. Each
  engine is limited to four CPU threads through the supported PaddleX setting.
- The supplied Cisco label returned 21 OCR lines in 4.6 seconds, including the
  correct model and serial. A two-request concurrency check completed both
  requests successfully in 5.6-6.3 seconds.
- A separate local development UI is available at `http://localhost:8011` for
  authenticated operator testing. It shares development data only, has its own
  cache/container, runs no migrations, and leaves the existing app/web/database
  containers running.
- Automated status: Laravel OCR tests pass 14 tests / 43 assertions; service
  tests pass 3 tests. The remaining gate is interactive capture/review/form
  population acceptance, especially IMEI/EID fields and mobile camera input.

See `docs/device-label-ocr.md` for the maintained architecture and operation
notes.
