<?php

return [
    'enabled' => filter_var(env('DEVICE_LABEL_OCR_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'debug_reports' => filter_var(env('DEVICE_LABEL_OCR_DEBUG_REPORTS', false), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) env('DEVICE_LABEL_OCR_URL', 'http://device-label-ocr:8000'), '/'),
    'token' => (string) env('DEVICE_LABEL_OCR_TOKEN', ''),
    'timeout' => max(1, (int) env('DEVICE_LABEL_OCR_TIMEOUT', 45)),
    'connect_timeout' => max(1, (int) env('DEVICE_LABEL_OCR_CONNECT_TIMEOUT', 2)),
    'rate_limit' => max(1, (int) env('DEVICE_LABEL_OCR_RATE_LIMIT', 10)),
];
