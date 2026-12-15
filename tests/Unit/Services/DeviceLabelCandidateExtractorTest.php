<?php

namespace Tests\Unit\Services;

use App\Services\Ocr\DeviceLabelCandidateExtractor;
use PHPUnit\Framework\TestCase;

class DeviceLabelCandidateExtractorTest extends TestCase
{
    public function testCombinedFieldsRetainTheirOwnValuesInEitherOrder(): void
    {
        foreach ([
            'SN: TEST123 Product ID: DEMO8EA#ABH',
            'Product ID: DEMO8EA#ABH SN: TEST123 MAC: AB:CE:01:02:03:04',
            'PID: DEMO8EA#ABH S/N (N/S): TEST123',
            'Serie nr. TEST123 MTM=DEMO8EA#ABH',
            'Type: DEMO8EA#ABH Serial Number: TEST123',
        ] as $text) {
            $result = (new DeviceLabelCandidateExtractor())->extract([compact('text') + ['confidence' => 0.9]]);
            $this->assertSame(['TEST123'], array_column($result['serial_candidates'], 'value'), $text);
            $this->assertSame(['DEMO8EA#ABH'], array_column($result['product_label_candidates'], 'value'), $text);
        }
    }

    public function testAnEmptyFieldDoesNotBorrowTheNextIdentifier(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'S/N:', 'confidence' => 0.9],
            ['text' => 'Product: DEMO8EA#ABH', 'confidence' => 0.9],
            ['text' => 'SN: MAC: AABBCCDDEEFF', 'confidence' => 0.9],
            ['text' => 'IMEI 1: 490154203237518 IMEI 2: 490154203237519 Serial: 123456789012345', 'confidence' => 0.9],
        ]);
        $this->assertSame(['123456789012345'], array_column($result['serial_candidates'], 'value'));
        $this->assertSame([true, false], array_column($result['imei_candidates'], 'valid'));
    }

    public function testCodesContainingLabelWordsAreNotSplit(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Product ID: SN-8100 Serial Number: ABC-MODEL-122', 'confidence' => 1.0],
        ]);
        $this->assertSame('SN-8100', $result['product_label_candidates'][0]['value']);
        $this->assertSame('ABC-MODEL-122', $result['serial_candidates'][0]['value']);
    }

    public function test_extracts_labeled_identifiers_without_lookalike_substitution(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Product ID: 2X8A5EA#ABH', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Serial Number: DEMO1234XY', 'confidence' => 0.97, 'box' => []],
            ['text' => 'IMEI: 490154203237518', 'confidence' => 0.96, 'box' => []],
            ['text' => 'EID: 89049032000000000000000000000001', 'confidence' => 0.95, 'box' => []],
        ]);

        $this->assertSame('2X8A5EA#ABH', $result['product_label_candidates'][0]['value']);
        $this->assertSame('DEMO1234XY', $result['serial_candidates'][0]['value']);
        $this->assertSame('490154203237518', $result['imei_candidates'][0]['value']);
        $this->assertTrue($result['imei_candidates'][0]['valid']);
        $this->assertSame('89049032000000000000000000000001', $result['eid_candidates'][0]['value']);
    }

    public function test_marks_misread_imei_as_invalid_instead_of_correcting_it(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'IMEI: 490154203237519', 'confidence' => 0.91, 'box' => []],
        ]);

        $this->assertSame('490154203237519', $result['imei_candidates'][0]['value']);
        $this->assertFalse($result['imei_candidates'][0]['valid']);
    }

    public function test_uses_the_next_ocr_line_when_a_label_has_no_inline_value(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'S/N:', 'confidence' => 0.99, 'box' => []],
            ['text' => 'ABC-123/XY', 'confidence' => 0.88, 'box' => []],
        ]);

        $this->assertSame('ABC-123/XY', $result['serial_candidates'][0]['value']);
        $this->assertSame(1, $result['serial_candidates'][0]['line_index']);
        $this->assertSame(0.88, $result['serial_candidates'][0]['confidence']);
        $this->assertTrue($result['serial_candidates'][0]['separate_line']);
    }

    public function testProductCodeAndSeparateSerialAreNotConfusedWithADistantSticker(): void
    {
        $extractor = new DeviceLabelCandidateExtractor();
        $lines = [
            ['text' => 'Product Code: SAMPLE-5000', 'confidence' => 1, 'box' => []],
            ['text' => 'S/N:', 'confidence' => 1, 'box' => [[10, 20], [40, 20], [40, 30], [10, 30]]],
            ['text' => 'ABC123', 'confidence' => 1, 'box' => [[310, 50], [400, 50], [400, 60], [310, 60]]],
        ];
        $result = $extractor->extract($lines);
        $this->assertSame('SAMPLE-5000', $result['product_label_candidates'][0]['value']);
        $this->assertSame([], $result['serial_candidates']);
        $lines[2]['box'] = [[50, 20], [130, 20], [130, 30], [50, 30]];
        $this->assertTrue($extractor->extract($lines)['serial_candidates'][0]['separate_line']);
        $lines[2]['box'] = [[10, 36], [130, 36], [130, 46], [10, 46]];
        $this->assertSame('ABC123', $extractor->extract($lines)['serial_candidates'][0]['value']);
        $lines[1]['box'] = [[20, 130], [20, 100], [30, 100], [30, 130]];
        $lines[2]['box'] = [[20, 90], [20, 10], [30, 10], [30, 90]];
        $this->assertSame('ABC123', $extractor->extract($lines, 90)['serial_candidates'][0]['value']);
    }

    public function test_uses_value_after_multilingual_label_qualifiers(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Model (Modèle, 型號): CW9164I-E', 'confidence' => 0.93, 'box' => []],
            ['text' => 'Cisco S/N (N/S): TEST7654XYZ', 'confidence' => 0.98, 'box' => []],
        ]);

        $this->assertSame('CW9164I-E', $result['product_label_candidates'][0]['value']);
        $this->assertSame('TEST7654XYZ', $result['serial_candidates'][0]['value']);
    }

    /**
     * @dataProvider serialWordings
     */
    public function test_recognises_common_serial_wordings(string $line): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => $line, 'confidence' => 0.97, 'box' => []],
        ]);

        $this->assertSame('LAB12345ABC', $result['serial_candidates'][0]['value'] ?? null, $line);
    }

    public static function serialWordings(): array
    {
        return [
            'SN with colon, no space' => ['SN:LAB12345ABC'],
            'SN with space' => ['SN LAB12345ABC'],
            'S.N.' => ['S.N.: LAB12345ABC'],
            'Ser. No.' => ['Ser. No.: LAB12345ABC'],
            'Serial #' => ['Serial #: LAB12345ABC'],
            'Serial Nr' => ['Serial Nr. LAB12345ABC'],
            'Dutch' => ['Serienummer: LAB12345ABC'],
            'Dutch short' => ['Serie nr: LAB12345ABC'],
            'German' => ['Seriennummer: LAB12345ABC'],
            'German short' => ['Serien-Nr.: LAB12345ABC'],
            'French' => ['N° de série: LAB12345ABC'],
        ];
    }

    public function test_sn_inside_other_words_or_codes_is_not_a_serial_wording(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Input: 19.5V 3.33A HSN-Q27C', 'confidence' => 0.97, 'box' => []],
            ['text' => 'WD Black SN850X NVMe', 'confidence' => 0.97, 'box' => []],
            ['text' => 'Snapdragon 8 Gen 2', 'confidence' => 0.97, 'box' => []],
        ]);

        $this->assertSame([], $result['serial_candidates']);
    }
}
