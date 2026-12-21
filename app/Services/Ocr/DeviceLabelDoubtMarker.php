<?php

namespace App\Services\Ocr;

/**
 * Marks serials and product codes the operator should compare with the photo.
 *
 * Recognition confidence alone misses most misread characters: on blurred,
 * dark and compressed photos a code with one wrong or missing character still
 * scores 0.94-0.99. A misread usually turns up next to the right reading,
 * though, and two readings one or two characters apart are one value read
 * two ways.
 */
class DeviceLabelDoubtMarker
{
    public const LOW_CONFIDENCE = 'low_confidence';

    public const SIMILAR_READING = 'similar_reading';

    /**
     * @param  array<int, array{value: string, confidence: float}>  $candidates  one kind of identifier
     * @return array<int, array> the same candidates, in the same order, some with `uncertain`
     */
    public function mark(array $candidates): array
    {
        $threshold = (float) config('device_label_ocr.low_confidence', 0.95);
        $values = array_map(fn (array $candidate): string => $this->normalize($candidate['value']), $candidates);

        foreach ($candidates as $index => $candidate) {
            foreach ($values as $otherIndex => $other) {
                if ($otherIndex !== $index && $this->readAlike($values[$index], $other)) {
                    $candidates[$index]['uncertain'] = self::SIMILAR_READING;

                    continue 2;
                }
            }
            if ($candidate['confidence'] < $threshold) {
                $candidates[$index]['uncertain'] = self::LOW_CONFIDENCE;
            }
        }

        return $candidates;
    }

    private function readAlike(string $value, string $other): bool
    {
        return $value !== $other && min(strlen($value), strlen($other)) >= 5 && levenshtein($value, $other) <= 2;
    }

    private function normalize(string $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
    }
}
