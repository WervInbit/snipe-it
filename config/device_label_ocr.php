<?php

return [
    'enabled' => filter_var(env('DEVICE_LABEL_OCR_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'share_photos' => filter_var(env('DEVICE_LABEL_OCR_SHARE_PHOTOS', false), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) env('DEVICE_LABEL_OCR_URL', 'http://device-label-ocr:8000'), '/'),
    'token' => (string) env('DEVICE_LABEL_OCR_TOKEN', ''),
    // Photos are read one at a time, so this includes the wait for earlier ones.
    'timeout' => max(1, (int) env('DEVICE_LABEL_OCR_TIMEOUT', 100)),
    'connect_timeout' => max(1, (int) env('DEVICE_LABEL_OCR_CONNECT_TIMEOUT', 2)),
    'rate_limit' => max(1, (int) env('DEVICE_LABEL_OCR_RATE_LIMIT', 10)),
    // A serial or product code with a character read with less certainty is
    // marked "hard to read", or offered in both readings.
    'low_confidence' => min(1.0, max(0.0, (float) env('DEVICE_LABEL_OCR_LOW_CONFIDENCE', 0.97))),
];
