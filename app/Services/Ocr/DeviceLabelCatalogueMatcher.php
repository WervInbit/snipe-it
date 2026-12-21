<?php

namespace App\Services\Ocr;

use App\Models\ModelNumber;
use Illuminate\Support\Collection;

class DeviceLabelCatalogueMatcher
{
    /**
     * @param  array<int, array{text: string, confidence: float, box: array}>  $lines
     * @param  array<int, array{value: string, confidence: float, line_index: int, source: string}>  $labeledCandidates
     * @return array<int, array>
     */
    public function match(array $lines, array $labeledCandidates): array
    {
        $modelNumbers = ModelNumber::query()
            ->active()
            ->whereNotNull('code')
            ->where('code', '!=', '')
            ->with(['model.manufacturer', 'model.fieldset.fields'])
            ->get();

        $candidates = [];
        $modelNumbersByCode = $modelNumbers->groupBy(
            fn (ModelNumber $number) => $this->normalize($number->code)
        );
        foreach ($modelNumbersByCode as $code => $matches) {
            $evidence = $this->findEvidence($lines, $code);
            if ($evidence === null) {
                continue;
            }

            $candidates[$code] = [
                'value' => $matches->first()->code,
                'confidence' => $evidence['confidence'],
                'line_index' => $evidence['line_index'],
                'source' => $evidence['source'],
                'matches' => $matches->map(fn (ModelNumber $number) => $this->serializeMatch($number))->values()->all(),
            ];
        }

        foreach ($labeledCandidates as $candidate) {
            $key = $this->normalize($candidate['value']);
            if (isset($candidates[$key])) {
                if ($candidate['confidence'] > $candidates[$key]['confidence']) {
                    $candidates[$key]['confidence'] = $candidate['confidence'];
                    $candidates[$key]['line_index'] = $candidate['line_index'];
                    $candidates[$key]['source'] = $candidate['source'];
                }
                continue;
            }

            /** @var Collection<int, ModelNumber> $exactMatches */
            $exactMatches = $modelNumbers->filter(fn (ModelNumber $number) => $this->normalize($number->code) === $key);
            $candidates[$key] = [
                ...$candidate,
                'matches' => $exactMatches
                    ->map(fn (ModelNumber $number) => $this->serializeMatch($number))
                    ->values()
                    ->all(),
            ];
        }

        return collect($this->markDoubtful(array_values($candidates)))
            ->sortByDesc('confidence')
            ->values()
            ->all();
    }

    /**
     * Mark codes the operator should compare with the photo. Recognition
     * confidence alone misses most misread characters, but a misread code
     * usually turns up next to the right one: two readings one or two
     * characters apart are the same code read two ways.
     */
    private function markDoubtful(array $candidates): array
    {
        $threshold = (float) config('device_label_ocr.low_confidence', 0.95);
        $codes = array_map(fn (array $candidate): string => $this->normalize($candidate['value']), $candidates);

        foreach ($candidates as $index => $candidate) {
            foreach ($codes as $otherIndex => $other) {
                if ($otherIndex !== $index && $this->readAlike($codes[$index], $other)) {
                    $candidates[$index]['uncertain'] = 'similar_reading';

                    continue 2;
                }
            }
            if ($candidate['confidence'] < $threshold) {
                $candidates[$index]['uncertain'] = 'low_confidence';
            }
        }

        return $candidates;
    }

    private function readAlike(string $code, string $other): bool
    {
        return min(strlen($code), strlen($other)) >= 5 && levenshtein($code, $other) <= 2;
    }

    private function findEvidence(array $lines, string $normalizedCode): ?array
    {
        if ($normalizedCode === '') {
            return null;
        }

        $escapedParts = array_map(
            fn (string $part): string => preg_quote($part, '/'),
            preg_split('/\s+/u', $normalizedCode) ?: []
        );
        $pattern = '/(?<![\pL\pN#\/_-])' . implode('\\s+', $escapedParts) . '(?![\pL\pN#\/_-])/iu';
        $best = null;

        foreach ($lines as $index => $line) {
            $normalizedLine = $this->normalize($line['text']);
            // Compliance identifiers may name a whole family. Keep the line
            // visible in review while excluding it from unlabelled matches.
            if (preg_match('/\bREGULATORY MODEL\b/u', $normalizedLine)) {
                continue;
            }
            if (preg_match($pattern, $normalizedLine) !== 1) {
                continue;
            }

            if ($best === null || $line['confidence'] > $best['confidence']) {
                $best = [
                    'confidence' => round($line['confidence'], 4),
                    'line_index' => $index,
                    'source' => $line['text'],
                ];
            }
        }

        return $best;
    }

    private function serializeMatch(ModelNumber $number): array
    {
        $model = $number->model;
        $customFields = $model?->fieldset?->fields ?? collect();
        $targets = [];
        foreach ($customFields as $field) {
            $name = mb_strtoupper(trim((string) $field->name));
            if ($name === 'IMEI') {
                $targets['imei'] = $field->db_column_name();
            } elseif ($name === 'EID') {
                $targets['eid'] = $field->db_column_name();
            }
        }

        $numberLabel = $number->label ?: $number->code;
        $display = trim(($model?->name ?? '') . ($numberLabel ? ' — ' . $numberLabel : ''));

        return [
            'model_id' => $number->model_id,
            'model_number_id' => $number->id,
            'selectlist_id' => $number->model_id . ':' . $number->id,
            'display' => $display,
            'model' => $model?->name,
            'manufacturer' => $model?->manufacturer?->name,
            'code' => $number->code,
            'custom_field_targets' => $targets,
        ];
    }

    private function normalize(string $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
    }
}
