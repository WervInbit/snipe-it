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
        . '|s\s*\/\s*n(?:\s*\#)?'
        . '|(?<![\pL\pN])s\s?n\s*\#'                          // SN#, "S N #" on etched HP labels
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
        . ')(?:(?![\pL\pN._\/#-])|(?<=id)(?=-)|(?<=\#))(?:\s*\([^()]{1,60}\))?\s*[:=]?\s*/iu';

    // A line that is nothing but a serial-shaped code: upper-case letters and digits, both present.
    private const UNLABELLED_SERIAL = '/^(?=[A-Z0-9]*\d)(?=[A-Z0-9]*[A-Z])[A-Z0-9]{8,16}$/';
    private const MAC_WITHOUT_SEPARATORS = '/^[0-9A-F]{12}$/';
    private const UNLABELLED_MIN_CONFIDENCE = 0.8;

    // Intel Core names ("i5-1135G7"; OCR may read the i as 1 or l). They sit beside "Model" in the
    // tables on HP labels and are never a product number.
    private const CPU_NAME = '/^[il1|][3579]-\d{4,5}[A-Z]{0,2}\d?$/i';

    // HP product numbers end in a localisation option after "#" ("2E9F9EA#ABH"). The shape is
    // distinctive enough to offer when the "ProdID" wording was cut off or not read.
    private const HP_PRODUCT_NUMBER = '/(?<![\pL\pN#])((?=[A-Z0-9]*\d)(?=[A-Z0-9]*[A-Z])[A-Z0-9]{5,8}#[A-Z0-9]{3})(?![\pL\pN#])/u';

    // Tilts beyond this are not a hand-held photo of a level label; compare them unturned.
    private const MAX_SLANT_DEGREES = 30;

    /**
     * @param  array<int, array{text: string, confidence: float, box?: array, characters?: array|null}>  $lines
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
                if (isset($field['imei']) && $field['imei'][1] >= 0) {
                    foreach ($this->digits($tail, 15) as $digits) {
                        $candidate = $this->candidate($digits, $sourceIndex, $source, $line['confidence']);
                        $candidate['valid'] = $this->passesLuhn($digits);
                        $this->addUnique($imeis, $candidate);
                    }
                } elseif (isset($field['eid']) && $field['eid'][1] >= 0) {
                    foreach ($this->digits($tail, 32) as $digits) {
                        $candidate = $this->candidate($digits, $sourceIndex, $source, $line['confidence']);
                        $candidate['valid'] = true;
                        $this->addUnique($eids, $candidate);
                    }
                } elseif (preg_match(self::TOKEN, $tail, $token)) {
                    $candidate = $this->candidate($token[1], $sourceIndex, $source, $line['confidence']);
                    if (isset($field['serial']) && $field['serial'][1] >= 0) {
                        if ($sourceIndex !== $index) {
                            $candidate['separate_line'] = true;
                        }
                        $this->addUnique($serials, $candidate);
                    } elseif (isset($field['product']) && $field['product'][1] >= 0) {
                        if (! preg_match(self::CPU_NAME, $token[1])) {
                            $this->addUnique($products, $candidate);
                        }
                    }
                }
            }
        }

        $this->addHpProductNumbers($products, $lines);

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
            // A leading "#" is the end of a faint "S N #" wording.
            $text = ltrim(trim($line['text']), '#');
            if (
                $line['confidence'] < self::UNLABELLED_MIN_CONFIDENCE
                || ! preg_match(self::UNLABELLED_SERIAL, $text)
                || preg_match(self::MAC_WITHOUT_SEPARATORS, $text)
                || isset($products[mb_strtoupper($text)])
            ) {
                continue;
            }
            $candidate = $this->candidate($text, $index, $line);
            $candidate['unlabelled'] = true;
            $this->addUnique($serials, $candidate);
        }
    }

    /**
     * HP product numbers anywhere on the label, also without the "ProdID" wording. Faint reads are left
     * out: a misread number would be offered as a product to add.
     */
    private function addHpProductNumbers(array &$products, array $lines): void
    {
        foreach ($lines as $index => $line) {
            if ($line['confidence'] < self::UNLABELLED_MIN_CONFIDENCE
                || ! preg_match_all(self::HP_PRODUCT_NUMBER, $line['text'], $matches)) {
                continue;
            }
            foreach ($matches[1] as $value) {
                $this->addUnique($products, $this->candidate($value, $index, $line));
            }
        }
    }

    // OCR reading order can jump to an unrelated sticker. Use line height
    // as the distance unit so the check is independent of photo resolution.
    // Rows are measured along the heading's own slant, so a hand-held, tilted
    // photo does not put the next row's value beside the heading.
    private function isAdjacent(array $heading, array $value, int $rotation): bool
    {
        if (!$heading || !$value) {
            // Older OCR services omit boxes. Split serials still need an explicit choice.
            return true;
        }

        $slant = $this->slant($heading, $rotation);
        [$left, $top, $right, $bottom] = $this->bounds($heading, $rotation, $slant);
        [$x1, $y1, $x2, $y2] = $this->bounds($value, $rotation, $slant);
        $height = max(1, $bottom - $top);
        $sameRow = min($bottom, $y2) - max($top, $y1) >= 0.4 * $height;
        if ($sameRow) {
            return $x1 >= $right - $height && $x1 <= $right + 5 * $height;
        }

        // A value on the next line starts under the heading, not in the column to its right.
        return $y1 >= $bottom - 0.4 * $height && $y1 <= $bottom + 2 * $height
            && $x1 <= $right && $x2 >= $left - $height;
    }

    /** @return array<int, array{float, float}> */
    private function readingPoints(array $box, int $rotation): array
    {
        // Compare in reading orientation. Both boxes share the same origin.
        return array_map(static fn (array $point): array => match ($rotation) {
            90 => [-$point[1], $point[0]],
            180 => [-$point[0], -$point[1]],
            270 => [$point[1], -$point[0]],
            default => [$point[0], $point[1]],
        }, array_values($box));
    }

    /** Angle of a line's top edge in reading orientation, in radians; 0 for steep or odd boxes. */
    private function slant(array $box, int $rotation): float
    {
        $points = $this->readingPoints($box, $rotation);
        if (count($points) < 2) {
            return 0.0;
        }
        $angle = atan2($points[1][1] - $points[0][1], $points[1][0] - $points[0][0]);
        if ($angle > M_PI / 2) {
            $angle -= M_PI;
        } elseif ($angle < -M_PI / 2) {
            $angle += M_PI;
        }

        return abs($angle) <= deg2rad(self::MAX_SLANT_DEGREES) ? $angle : 0.0;
    }

    /** @return array{float, float, float, float} */
    private function bounds(array $box, int $rotation, float $slant = 0.0): array
    {
        $cos = cos($slant);
        $sin = sin($slant);
        $points = array_map(
            static fn (array $point): array => [
                $point[0] * $cos + $point[1] * $sin,
                $point[1] * $cos - $point[0] * $sin,
            ],
            $this->readingPoints($box, $rotation),
        );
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

    /** A value read from a line; `$heading` is the score of the line that announced it. */
    private function candidate(string $value, int $lineIndex, array $line, float $heading = 1.0): array
    {
        $reading = DeviceLabelReading::of($value, $line);
        $candidate = [
            'value' => $value,
            'confidence' => $reading['confidence'],
            'line_index' => $lineIndex,
            'source' => $line['text'],
        ];
        if ($reading['characters'] === null) {
            return [...$candidate, 'confidence' => round(min($reading['confidence'], $heading), 4)];
        }

        return [...$candidate, 'characters' => $reading['characters']];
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
