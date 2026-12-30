<?php

namespace App\Services\Ocr;

use App\Models\ModelNumber;
use Illuminate\Support\Collection;

class DeviceLabelCatalogueMatcher
{
    public function __construct(private DeviceLabelDoubtMarker $doubt, private DeviceLabelCodes $codes)
    {
    }

    /**
     * @param  array<int, array{text: string, confidence: float, box: array, characters?: array|null}>  $lines
     * @param  array<int, array{value: string, confidence: float, line_index: int|null, source: string}>  $labeledCandidates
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
                ...$evidence,
                'matches' => $this->matches($matches),
            ];
        }

        foreach ($labeledCandidates as $candidate) {
            $key = $this->normalize($candidate['value']);
            if (isset($candidates[$key])) {
                if (! empty($candidate['from_code']) || $candidate['confidence'] > $candidates[$key]['confidence']) {
                    unset($candidates[$key]['characters']);
                    $candidates[$key] = [...$candidates[$key], ...array_diff_key($candidate, ['value' => true])];
                }
                continue;
            }

            $candidates[$key] = [...$candidate, 'matches' => $this->matches($modelNumbersByCode->get($key))];
        }

        $candidates = $this->codes->withoutMisreads(array_values($candidates));

        // The other way to read a doubtful code only counts when the
        // catalogue has it: nothing else can be chosen.
        $candidates = array_filter(array_map(
            fn (array $candidate): array => empty($candidate['second_reading'])
                ? $candidate
                : [...$candidate, 'matches' => $this->matches($modelNumbersByCode->get($this->normalize($candidate['value'])))],
            $this->doubt->withSecondReadings($candidates)
        ), fn (array $candidate): bool => empty($candidate['second_reading']) || $candidate['matches'] !== []);

        return collect($candidates)
            ->sortByDesc('confidence')
            ->values()
            ->all();
    }

    /** @param  Collection<int, ModelNumber>|null  $numbers */
    private function matches(?Collection $numbers): array
    {
        return ($numbers ?? collect())->map(fn (ModelNumber $number) => $this->serializeMatch($number))->values()->all();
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

            $reading = DeviceLabelReading::of(preg_match($pattern, $line['text'], $match) ? $match[0] : '', $line);
            if ($best === null || $reading['confidence'] > $best['confidence']) {
                $best = [
                    'confidence' => $reading['confidence'],
                    'line_index' => $index,
                    'source' => $line['text'],
                    'characters' => $reading['characters'],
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
