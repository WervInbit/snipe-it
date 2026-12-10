<?php

namespace App\Services\Ocr;

use App\Exceptions\DeviceLabelOcrException;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeviceLabelOcrClient
{
    /**
     * @return array{lines: array<int, array{text: string, confidence: float, box: array}>, duration_ms: int|null}
     */
    public function recognize(string $contents, string $mime, string $extension): array
    {
        $request = Http::acceptJson()
            ->connectTimeout((int) config('device_label_ocr.connect_timeout'))
            ->timeout((int) config('device_label_ocr.timeout'));

        $token = trim((string) config('device_label_ocr.token'));
        if ($token !== '') {
            $request = $request->withToken($token);
        }

        try {
            $response = $request
                ->attach('image', $contents, 'device-label.' . $extension, ['Content-Type' => $mime])
                ->post(config('device_label_ocr.url') . '/v1/ocr');
        } catch (Throwable $exception) {
            throw new DeviceLabelOcrException('The OCR service is unavailable.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new DeviceLabelOcrException('The OCR service rejected the image.');
        }

        $payload = $response->json();
        if (! is_array($payload) || ! isset($payload['lines']) || ! is_array($payload['lines'])) {
            throw new DeviceLabelOcrException('The OCR service returned an invalid response.');
        }

        $lines = [];
        foreach (array_slice($payload['lines'], 0, 250) as $line) {
            if (! is_array($line)) {
                continue;
            }

            $text = trim((string) ($line['text'] ?? ''));
            if ($text === '') {
                continue;
            }

            $lines[] = [
                'text' => mb_substr($text, 0, 500),
                'confidence' => max(0.0, min(1.0, (float) ($line['confidence'] ?? 0))),
                'box' => is_array($line['box'] ?? null) ? $line['box'] : [],
            ];
        }

        return [
            'lines' => $lines,
            'duration_ms' => isset($payload['duration_ms']) ? max(0, (int) $payload['duration_ms']) : null,
        ];
    }
}
