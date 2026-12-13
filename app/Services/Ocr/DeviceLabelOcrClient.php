<?php

namespace App\Services\Ocr;

use App\Exceptions\DeviceLabelOcrException;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeviceLabelOcrClient
{
    /**
     * @return array{
     *     lines: array<int, array{text: string, confidence: float, box: array<int, array{0: float, 1: float}>}>,
     *     image: array{width: int, height: int, rotation: int}|null,
     *     duration_ms: int|null
     * }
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
                'box' => $this->box($line['box'] ?? null),
            ];
        }

        return [
            'lines' => $lines,
            'image' => $this->image($payload['image'] ?? null),
            'duration_ms' => isset($payload['duration_ms']) ? max(0, (int) $payload['duration_ms']) : null,
        ];
    }

    /**
     * A text line's polygon in the uploaded photo's pixels: up to eight
     * numeric [x, y] points; anything else is dropped.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    private function box(mixed $box): array
    {
        if (! is_array($box)) {
            return [];
        }

        $points = [];
        foreach (array_slice(array_values($box), 0, 8) as $point) {
            if (! is_array($point) || ! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null)) {
                continue;
            }
            $points[] = [round((float) $point[0], 1), round((float) $point[1], 1)];
        }

        return count($points) >= 3 ? $points : [];
    }

    /**
     * The photo's size as the service read it, so the browser can draw the
     * boxes over the photo it sent. Null when the service doesn't report it.
     *
     * @return array{width: int, height: int, rotation: int}|null
     */
    private function image(mixed $image): ?array
    {
        if (! is_array($image)) {
            return null;
        }

        $width = filter_var($image['width'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20000]]);
        $height = filter_var($image['height'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20000]]);
        if ($width === false || $height === false) {
            return null;
        }

        $rotation = (int) ($image['rotation'] ?? 0);

        return [
            'width' => $width,
            'height' => $height,
            'rotation' => in_array($rotation, [0, 90, 180, 270], true) ? $rotation : 0,
        ];
    }
}
