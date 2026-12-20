<?php

namespace App\Services\Ocr;

class DeviceLabelCandidateExtractor
{
    private const TOKEN = '/^[#\s-]*([\pL\pN][\pL\pN._\/#-]{2,254})(?![\pL\pN._\/#-]|[:=])/u';

    /**
     * Wordings that announce a serial number. Longer forms come first so the
     * whole wording is consumed. Short forms (SN, Ser. No.) must stand alone,
     * so "HSN-Q27C" or "SN850X" don't count.
     */
    private const SERIAL_LABEL = '(?:'
        . 'serial\s*(?:number|num\.?|no\.?|nr\.?|\#)|serial'
        . '|serien?\s*nummer'                          // Dutch, German
        . '|serien?[\s-]*nr\.?'                        // Serie nr, Serien-Nr.
        . '|n[°ºo]\.?\s*de\s*s[ée]rie|num[ée]ro\s*de\s*s[ée]rie' // French
        . '|(?<![\pL\pN])ser\.?\s*(?:no|nr)\.?(?![\pL\pN])'      // Ser. No.
        . '|s\s*\/\s*n'
        . '|(?<![\pL\pN])s\.?n\.?(?![\pL\pN])'                   // SN, S.N.
        . '|service\s+tag'
        . ')';

    // "ProdID" is common on etched HP labels.
    private const PRODUCT_LABEL = '(?:product(?:\s*(?:id|code|number|no\.?))?|prod\.?\s*id|p\s*\/\s*n|pid|mtm|'
        . 'type(?=\s*[:=])|model(?:\s*(?:number|no\.?))?)';

    // Capture the wording separately so that the next field always closes the current value.
    // A translated heading can end in "/Regulatory Model" or "/Product Code".
    // Keep the slash guard for short tokens embedded in part numbers. A wording ending in "ID" may be
    // followed by a hyphen: OCR often reads the gap on etched labels as one ("ProdID-2E9F9EA#ABH").
    private const FIELD = '/(?:(?<![\pL\pN._\/#-])|(?<=\/)(?=(?:regulatory\s+model|product\s+code)\b))(?:'
        . '(?<serial>' . self::SERIAL_LABEL . ')'
        . '|regulatory\s+model(?:\s*(?:number|no\.?))?'
        . '|(?<product>' . self::PRODUCT_LABEL . ')'
        . '|(?<imei>imei(?:\s*[12])?)|(?<eid>eid)'
        . '|(?:mac(?:\s+address)?|uuid|iccid|ssid|sku|date|vid|fcc\s*id)(?=\s*[:=])'
        . ')(?:(?![\pL\pN._\/#-])|(?<=id)(?=-))(?:\s*\([^()]{1,60}\))?\s*[:=]?\s*/iu';

    // A line that is nothing but a serial-shaped code: upper-case letters and digits, both present.
    private const UNLABELLED_SERIAL = '/^(?=[A-Z0-9]*\d)(?=[A-Z0-9]*[A-Z])[A-Z0-9]{8,16}$/';
    private const MAC_WITHOUT_SEPARATORS = '/^[0-9A-F]{12}$/';
    private const UNLABELLED_MIN_CONFIDENCE = 0.8;

    /**
     * @param  array<int, array{text: string, confidence: float, box?: array}>  $lines
     * @return array{
     *   serial_candidates: array<int, array>,
     *   product_label_candidates: array<int, array>,
     *   imei_candidates: array<int, array>,
     *   eid_candidates: array<int, array>
     * }
     */
    public function extract(array $lines, int $rotation = 0): array
    {
        $serials = [];
        $products = [];
        $imeis = [];
        $eids = [];

        foreach ($lines as $index => $line) {
            preg_match_all(self::FIELD, $line['text'], $fields, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($fields as $position => $field) {
                [$wording, $start] = $field[0];
                $next = $fields[$position + 1][0][1] ?? null;
                $offset = $start + strlen($wording);
                $tail = trim(substr($line['text'], $offset, $next === null ? null : $next - $offset));
                $sourceIndex = $index;
                if ($tail === '' && $next === null && isset($lines[$index + 1])) {
                    if (!$this->isAdjacent($line['box'] ?? [], $lines[$index + 1]['box'] ?? [], $rotation)) {
                        continue;
                    }
                    $following = trim($lines[$index + 1]['text']);
                    if (preg_match(self::FIELD, $following, $match, PREG_OFFSET_CAPTURE)) {
                        $following = trim(substr($following, 0, $match[0][1]));
                    }
                    $tail = $following;
                    $sourceIndex++;
                }

                $source = $lines[$sourceIndex];
                $confidence = min($line['confidence'], $source['confidence']);
                if (isset($field['imei']) && $field['imei'][1] >= 0) {
                    foreach ($this->digits($tail, 15) as $digits) {
                        $candidate = $this->candidate($digits, $confidence, $sourceIndex, $source['text']);
                        $candidate['valid'] = $this->passesLuhn($digits);
                        $this->addUnique($imeis, $candidate);
                    }
                } elseif (isset($field['eid']) && $field['eid'][1] >= 0) {
                    foreach ($this->digits($tail, 32) as $digits) {
                        $candidate = $this->candidate($digits, $confidence, $sourceIndex, $source['text']);
                        $candidate['valid'] = true;
                        $this->addUnique($eids, $candidate);
                    }
                } elseif (preg_match(self::TOKEN, $tail, $token)) {
                    $candidate = $this->candidate($token[1], $confidence, $sourceIndex, $source['text']);
                    if (isset($field['serial']) && $field['serial'][1] >= 0) {
                        if ($sourceIndex !== $index) {
                            $candidate['separate_line'] = true;
                        }
                        $this->addUnique($serials, $candidate);
                    } elseif (isset($field['product']) && $field['product'][1] >= 0) {
                        $this->addUnique($products, $candidate);
                    }
                }
            }
        }

        if (! $serials) {
            $this->addUnlabelledSerials($serials, $lines, $products);
        }

        return [
            'serial_candidates' => array_values($serials),
            'product_label_candidates' => array_values($products),
            'imei_candidates' => array_values($imeis),
            'eid_candidates' => array_values($eids),
        ];
    }

    /**
     * When no serial wording was read (faint or etched "S N #"), offer lines that look like a serial on their
     * own. They are marked unlabelled so the review never selects one without the operator's choice.
     */
    private function addUnlabelledSerials(array &$serials, array $lines, array $products): void
    {
        foreach ($lines as $index => $line) {
            $text = trim($line['text']);
            if (
                $line['confidence'] < self::UNLABELLED_MIN_CONFIDENCE
                || ! preg_match(self::UNLABELLED_SERIAL, $text)
                || preg_match(self::MAC_WITHOUT_SEPARATORS, $text)
                || isset($products[mb_strtoupper($text)])
            ) {
                continue;
            }
            $candidate = $this->candidate($text, $line['confidence'], $index, $line['text']);
            $candidate['unlabelled'] = true;
            $this->addUnique($serials, $candidate);
        }
    }

    // OCR reading order can jump to an unrelated sticker. Use line height
    // as the distance unit so the check is independent of photo resolution.
    private function isAdjacent(array $heading, array $value, int $rotation): bool
    {
        if (!$heading || !$value) {
            // Older OCR services omit boxes. Split serials still need an explicit choice.
            return true;
        }

        [$left, $top, $right, $bottom] = $this->bounds($heading, $rotation);
        [$x1, $y1, $x2, $y2] = $this->bounds($value, $rotation);
        $height = max(1, $bottom - $top);
        $sameRow = min($bottom, $y2) - max($top, $y1) >= 0.4 * $height;
        if ($sameRow) {
            return $x1 >= $right - $height && $x1 <= $right + 5 * $height;
        }

        return $y1 >= $bottom - 0.4 * $height && $y1 <= $bottom + 2 * $height
            && $x1 <= $right + $height && $x2 >= $left - $height;
    }

    /** @return array{float, float, float, float} */
    private function bounds(array $box, int $rotation): array
    {
        // Compare in reading orientation. Both boxes share the same origin.
        $points = array_map(static fn (array $point): array => match ($rotation) {
            90 => [-$point[1], $point[0]],
            180 => [-$point[0], -$point[1]],
            270 => [$point[1], -$point[0]],
            default => $point,
        }, $box);
        $x = array_column($points, 0);
        $y = array_column($points, 1);

        return [min($x), min($y), max($x), max($y)];
    }

    /** @return \Generator<int, string> */
    private function digits(string $tail, int $length): \Generator
    {
        preg_match_all('/(?:\d[\h-]*){' . $length . ',}/u', $tail, $matches);
        foreach ($matches[0] ?? [] as $raw) {
            $digits = preg_replace('/\D/u', '', $raw) ?? '';
            if (strlen($digits) === $length) {
                yield $digits;
            }
        }
    }

    private function candidate(string $value, float $confidence, int $lineIndex, string $source): array
    {
        return [
            'value' => $value,
            'confidence' => round($confidence, 4),
            'line_index' => $lineIndex,
            'source' => $source,
        ];
    }

    private function addUnique(array &$candidates, array $candidate): void
    {
        $key = mb_strtoupper($candidate['value']);
        if (! isset($candidates[$key]) || $candidate['confidence'] > $candidates[$key]['confidence']) {
            $candidates[$key] = $candidate;
        }
    }

    private function passesLuhn(string $digits): bool
    {
        $sum = 0;
        $parity = strlen($digits) % 2;

        foreach (str_split($digits) as $index => $digit) {
            $value = (int) $digit;
            if ($index % 2 === $parity) {
                $value *= 2;
                if ($value > 9) {
                    $value -= 9;
                }
            }
            $sum += $value;
        }

        return $sum % 10 === 0;
    }
}
