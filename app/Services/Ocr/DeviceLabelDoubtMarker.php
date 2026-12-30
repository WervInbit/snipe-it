<?php

namespace App\Services\Ocr;

/**
 * Marks serials and product codes the operator should compare with the photo,
 * and offers the other way to read them.
 *
 * A misread character is usually one the service was less certain of, with
 * the right one as its next best. A misread also often turns up next to the
 * right reading, and two readings one or two characters apart are one value
 * read two ways.
 */
class DeviceLabelDoubtMarker
{
    public const LOW_CONFIDENCE = 'low_confidence';

    public const SIMILAR_READING = 'similar_reading';

    /** With more doubtful characters than this, a value is too poor to choose from. */
    private const MAX_DOUBTFUL_CHARACTERS = 2;

    /**
     * @param  array<int, array{value: string, confidence: float}>  $candidates  one kind of identifier
     * @return array<int, array> the same candidates, in the same order, some with `uncertain`
     */
    public function mark(array $candidates): array
    {
        foreach ($candidates as $index => $candidate) {
            if (! empty($candidate['from_code'])) {
                continue;
            }
            if ($this->hasOtherReading($candidate, $candidates)) {
                $candidates[$index]['uncertain'] = self::SIMILAR_READING;
            } elseif ($this->isDoubtful($candidate)) {
                $candidates[$index]['uncertain'] = self::LOW_CONFIDENCE;
            }
        }

        return $candidates;
    }

    /**
     * Puts the other way to read a doubtful value after it, unless the photo
     * already gave two readings.
     *
     * @param  array<int, array>  $candidates  one kind of identifier
     * @return array<int, array>
     */
    public function withSecondReadings(array $candidates): array
    {
        $all = [];
        foreach ($candidates as $candidate) {
            $all[] = $candidate;
            if (! $this->hasOtherReading($candidate, $candidates)) {
                array_push($all, ...$this->secondReadings($candidate));
            }
        }

        return $all;
    }

    /**
     * A doubtful value with its doubtful characters replaced by the service's
     * next best ones, such as 5 for 6.
     *
     * @return array<int, array> candidates like the given one, with `second_reading`
     */
    public function secondReadings(array $candidate): array
    {
        $characters = $candidate['characters'] ?? [];
        $doubtful = array_filter($characters, fn (array $character): bool => $character[0] < $this->threshold());
        if ($doubtful === [] || count($doubtful) > self::MAX_DOUBTFUL_CHARACTERS) {
            return [];
        }

        $original = mb_str_split($candidate['value']);
        $readings = [[$original, array_column($characters, 0)]];
        foreach ($doubtful as $position => [, $next, $certainty]) {
            if (! preg_match('/^[A-Z0-9]$/i', $next)) {
                continue;
            }
            foreach ($readings as [$value, $certainties]) {
                $value[$position] = mb_strtoupper($next);
                $certainties[$position] = $certainty;
                $readings[] = [$value, $certainties];
            }
        }

        return array_map(fn (array $reading): array => [
            ...array_diff_key($candidate, ['characters' => true]),
            'value' => implode('', $reading[0]),
            'confidence' => round(min($reading[1]), 4),
            'second_reading' => true,
        ], array_slice($readings, 1));
    }

    public function isDoubtful(array $candidate): bool
    {
        return $candidate['confidence'] < $this->threshold();
    }

    public function isSame(string $value, string $other): bool
    {
        return $this->normalize($value) === $this->normalize($other);
    }

    /** One value read two ways: one or two characters apart. */
    public function readAlike(string $value, string $other): bool
    {
        [$value, $other] = [$this->normalize($value), $this->normalize($other)];

        return $value !== $other && min(strlen($value), strlen($other)) >= 5 && levenshtein($value, $other) <= 2;
    }

    private function hasOtherReading(array $candidate, array $candidates): bool
    {
        foreach ($candidates as $other) {
            if ($this->readAlike($candidate['value'], $other['value'])) {
                return true;
            }
        }

        return false;
    }

    private function threshold(): float
    {
        return (float) config('device_label_ocr.low_confidence');
    }

    private function normalize(string $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
    }
}
