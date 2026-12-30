<?php

namespace App\Services\Ocr;

/**
 * Lets the codes on a label go before the text printed next to them.
 *
 * The service only passes on codes that were read right, while a misread
 * character in the text can look certain. HP's square code says what it
 * holds. Stripes don't, and also hold MAC addresses and part numbers, so they
 * only count when they resemble a serial that was read as text.
 */
class DeviceLabelCodes
{
    private const SQUARE = 'DataMatrix';

    // Serial, product number with localisation option, name and warranty.
    private const HP_LABEL = '/^([A-Z0-9]{8,14}),([A-Z0-9]{5,8}#[A-Z0-9]{3}),/';

    public function __construct(private DeviceLabelDoubtMarker $doubt)
    {
    }

    /**
     * @param  array<int, array>  $serials  read as text
     * @param  array<int, array{format: string, text: string}>  $codes
     * @return array<int, array> serials from a code have `from_code` and come first
     */
    public function serials(array $serials, array $codes): array
    {
        $labels = $this->hpLabels($codes);
        if ($labels !== []) {
            // Another serial in the text only counts when it was announced
            // and read clearly, such as a sticker of a second device.
            $others = array_filter($serials, fn (array $serial): bool => empty($serial['unlabelled'])
                && ! $this->doubt->isDoubtful($serial));

            return $this->withoutMisreads([
                ...array_map(fn (array $label): array => $this->candidate($label['serial']), $labels),
                ...$others,
            ]);
        }

        $stripes = array_column(array_filter($codes, fn (array $code): bool => $code['format'] !== self::SQUARE), 'text');
        $fromCode = [];
        foreach ($serials as $serial) {
            foreach ($this->nearest($serial['value'], $stripes) as $value) {
                // What the text said about the place of the serial stays: a
                // code proves its characters, not that it is the serial.
                $place = array_intersect_key($serial, array_flip(['separate_line', 'unlabelled']));
                $fromCode[$value] = [
                    ...array_intersect_key($fromCode[$value] ?? $place, $place),
                    ...$this->candidate($value, $serial['line_index']),
                ];
            }
        }

        return $this->withoutMisreads([...array_values($fromCode), ...$serials]);
    }

    /**
     * Product numbers from HP's square code, to look up in the catalogue.
     *
     * @param  array<int, array{format: string, text: string}>  $codes
     * @return array<int, array>
     */
    public function products(array $codes): array
    {
        return array_map(fn (array $label): array => $this->candidate($label['product']), $this->hpLabels($codes));
    }

    /**
     * Drops what the text made of a value that a code gives exactly.
     *
     * @param  array<int, array>  $candidates  one kind of identifier
     * @return array<int, array>
     */
    public function withoutMisreads(array $candidates): array
    {
        $fromCode = array_column(array_filter($candidates, fn (array $candidate): bool => ! empty($candidate['from_code'])), 'value');

        return array_values(array_filter($candidates, function (array $candidate) use ($fromCode): bool {
            if (! empty($candidate['from_code'])) {
                return true;
            }
            foreach ($fromCode as $value) {
                if ($this->doubt->isSame($value, $candidate['value']) || $this->doubt->readAlike($value, $candidate['value'])) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** @return array<int, array{serial: string, product: string}> */
    private function hpLabels(array $codes): array
    {
        $labels = [];
        foreach ($codes as $code) {
            if ($code['format'] === self::SQUARE && preg_match(self::HP_LABEL, $code['text'], $match)) {
                $labels[$match[1]] = ['serial' => $match[1], 'product' => $match[2]];
            }
        }

        return array_values($labels);
    }

    /**
     * The stripes that hold the serial read as text, or resemble it closely.
     *
     * @param  array<int, string>  $stripes
     * @return array<int, string>
     */
    private function nearest(string $serial, array $stripes): array
    {
        $distance = fn (string $value): int => levenshtein(mb_strtoupper($value), mb_strtoupper($serial));
        $distances = [];
        foreach ($stripes as $value) {
            // Stripes can start with "S", the standard mark for "a serial
            // follows". Read without it when that fits the text better.
            $unmarked = substr($value, 1);
            if (str_starts_with($value, 'S') && $distance($unmarked) < $distance($value)) {
                $value = $unmarked;
            }
            if ($this->doubt->isSame($value, $serial) || $this->doubt->readAlike($value, $serial)) {
                $distances[$value] = $distance($value);
            }
        }

        return $distances === [] ? [] : array_map('strval', array_keys($distances, min($distances), true));
    }

    private function candidate(string $value, ?int $lineIndex = null): array
    {
        return [
            'value' => $value,
            'confidence' => 1.0,
            'line_index' => $lineIndex,
            'source' => $value,
            'from_code' => true,
        ];
    }
}
