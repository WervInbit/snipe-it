<?php

namespace App\Services\Ocr;

class DeviceLabelCandidateExtractor
{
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

    private const PRODUCT_LABEL = '(?:product\s*(?:id|number|no\.?)|productid|p\s*\/\s*n|'
        . 'model(?:\s*(?:number|no\.?))?)';

    /**
     * @param  array<int, array{text: string, confidence: float, box: array}>  $lines
     * @return array{
     *   serial_candidates: array<int, array>,
     *   product_label_candidates: array<int, array>,
     *   imei_candidates: array<int, array>,
     *   eid_candidates: array<int, array>
     * }
     */
    public function extract(array $lines): array
    {
        $serials = [];
        $products = [];
        $imeis = [];
        $eids = [];

        foreach ($lines as $index => $line) {
            $text = $line['text'];

            $serial = $this->labeledToken($lines, $index, self::SERIAL_LABEL);
            if ($serial !== null) {
                $this->addUnique($serials, $serial);
            }

            $product = $this->labeledToken($lines, $index, self::PRODUCT_LABEL);
            if ($product !== null) {
                $this->addUnique($products, $product);
            }

            if (preg_match('/\bIMEI(?:\s*[12])?\b/iu', $text) === 1) {
                foreach ($this->labeledDigits($lines, $index, 'IMEI(?:\s*[12])?', 15) as $candidate) {
                    $candidate['valid'] = $this->passesLuhn($candidate['value']);
                    $this->addUnique($imeis, $candidate);
                }
            }

            if (preg_match('/\bEID\b/iu', $text) === 1) {
                foreach ($this->labeledDigits($lines, $index, 'EID', 32) as $candidate) {
                    $candidate['valid'] = true;
                    $this->addUnique($eids, $candidate);
                }
            }
        }

        return [
            'serial_candidates' => array_values($serials),
            'product_label_candidates' => array_values($products),
            'imei_candidates' => array_values($imeis),
            'eid_candidates' => array_values($eids),
        ];
    }

    private function labeledToken(array $lines, int $index, string $label): ?array
    {
        $text = $lines[$index]['text'];
        if (preg_match('/' . $label . '/iu', $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $labelOffset = $match[0][1];
        $tailOffset = $labelOffset + strlen($match[0][0]);
        $tail = trim(substr($text, $tailOffset));
        $tail = preg_replace('/^(?:\s*[:=]\s*)/u', '', $tail) ?? $tail;
        $lastSeparator = max((int) strrpos($tail, ':'), (int) strrpos($tail, '='));
        if ($lastSeparator > 0) {
            $tail = trim(substr($tail, $lastSeparator + 1));
        }
        $sourceIndex = $index;

        if ($tail === '' && isset($lines[$index + 1])) {
            $tail = trim($lines[$index + 1]['text']);
            $sourceIndex = $index + 1;
        }

        if (preg_match('/[\pL\pN][\pL\pN._\/#-]{2,}/u', $tail, $valueMatch) !== 1) {
            return null;
        }

        return $this->candidate(
            $valueMatch[0],
            min($lines[$index]['confidence'], $lines[$sourceIndex]['confidence']),
            $sourceIndex,
            $lines[$sourceIndex]['text']
        );
    }

    /** @return array<int, array> */
    private function labeledDigits(array $lines, int $index, string $label, int $length): array
    {
        $text = $lines[$index]['text'];
        preg_match('/' . $label . '/iu', $text, $match, PREG_OFFSET_CAPTURE);
        $tailOffset = ($match[0][1] ?? 0) + strlen($match[0][0] ?? '');
        $tail = trim(substr($text, $tailOffset));
        $tail = preg_replace('/^(?:\s*[12]?\s*[:=]\s*)/u', '', $tail) ?? $tail;
        $sourceIndex = $index;

        if ($tail === '' && isset($lines[$index + 1])) {
            $tail = trim($lines[$index + 1]['text']);
            $sourceIndex = $index + 1;
        }

        preg_match_all('/(?:\d[\h-]*){' . $length . ',}/u', $tail, $matches);
        $candidates = [];
        foreach ($matches[0] ?? [] as $raw) {
            $digits = preg_replace('/\D/u', '', $raw) ?? '';
            if (strlen($digits) !== $length) {
                continue;
            }

            $candidates[] = $this->candidate(
                $digits,
                min($lines[$index]['confidence'], $lines[$sourceIndex]['confidence']),
                $sourceIndex,
                $lines[$sourceIndex]['text']
            );
        }

        return $candidates;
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
