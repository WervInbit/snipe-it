<?php

namespace App\Services\Ocr;

/**
 * How certain the OCR service was of one value in a line of text.
 *
 * The score of a line is an average, in which one doubtful character
 * disappears among good ones. A value is only as certain as its least
 * certain character.
 */
class DeviceLabelReading
{
    /**
     * @param  array{text: string, confidence: float, characters?: array<int, array{0: float, 1: string, 2: float}>|null}  $line
     * @return array{confidence: float, characters: array<int, array{0: float, 1: string, 2: float}>|null}
     */
    public static function of(string $value, array $line): array
    {
        $length = mb_strlen($value);
        $start = mb_stripos($line['text'], $value);
        $characters = $start === false ? [] : array_slice($line['characters'] ?? [], $start, $length);

        // An older service gives no certainty per character, and digits can
        // be put together from separate groups.
        if ($length === 0 || count($characters) !== $length) {
            return ['confidence' => round($line['confidence'], 4), 'characters' => null];
        }

        return ['confidence' => round(min(array_column($characters, 0)), 4), 'characters' => $characters];
    }
}
