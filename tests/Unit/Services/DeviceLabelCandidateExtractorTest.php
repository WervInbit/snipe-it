<?php

namespace Tests\Unit\Services;

use App\Services\Ocr\DeviceLabelCandidateExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[DataProvider('serialWordings')]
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

    #[DataProvider('productIdWordings')]
    public function test_recognises_short_product_id_wordings(string $line): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([['text' => $line, 'confidence' => 0.9]]);
        $this->assertSame(['DEMO9EA#ABH'], array_column($result['product_label_candidates'], 'value'), $line);
    }

    public static function productIdWordings(): array
    {
        return [
            'etched, hyphen read for the gap' => ['ProdID-DEMO9EA#ABH'],
            'no space' => ['ProdID DEMO9EA#ABH'],
            'spaced' => ['Prod ID: DEMO9EA#ABH'],
            'abbreviated' => ['Prod. ID DEMO9EA#ABH'],
            'product id with hyphen' => ['Product ID-DEMO9EA#ABH'],
        ];
    }

    public function test_a_hyphen_after_short_serial_wordings_still_does_not_count(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'SN-8100 HSN-Q27C', 'confidence' => 0.9],
        ]);
        $this->assertSame([], $result['serial_candidates']);
        $this->assertSame([], $result['product_label_candidates']);
    }

    public function test_offers_an_unlabelled_serial_when_the_wording_was_not_read(): void
    {
        // An etched label where "S N #" was too faint to read: only the value survives.
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'HP ProBook 450 G8', 'confidence' => 0.97],
            ['text' => 'NGW Made in China', 'confidence' => 0.97],
            ['text' => 'ProdID-DEMO9EA#ABH', 'confidence' => 0.98],
            ['text' => 'JL', 'confidence' => 0.77],
            ['text' => '9XY123A45B', 'confidence' => 0.97],
            ['text' => 'VVOy', 'confidence' => 0.57],
            ['text' => '35G7', 'confidence' => 0.99],
            ['text' => 'Model', 'confidence' => 1.0],
        ]);

        $this->assertSame(['DEMO9EA#ABH'], array_column($result['product_label_candidates'], 'value'));
        $this->assertSame(['9XY123A45B'], array_column($result['serial_candidates'], 'value'));
        $this->assertTrue($result['serial_candidates'][0]['unlabelled']);
    }

    public function test_unlabelled_lines_are_not_offered_when_a_labelled_serial_exists(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Serial Number: TEST123', 'confidence' => 0.9],
            ['text' => '9XY123A45B', 'confidence' => 0.9],
        ]);
        $this->assertSame(['TEST123'], array_column($result['serial_candidates'], 'value'));
        $this->assertArrayNotHasKey('unlabelled', $result['serial_candidates'][0]);
    }

    public function test_unlabelled_serial_ignores_words_codes_and_plain_numbers(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'WARRANTY', 'confidence' => 0.9],
            ['text' => 'Windows11', 'confidence' => 0.9],
            ['text' => '1234567890', 'confidence' => 0.9],
            ['text' => 'SM-A520F', 'confidence' => 0.9],
            ['text' => 'DEMO8EA#ABH', 'confidence' => 0.9],
            ['text' => 'AB12', 'confidence' => 0.9],
            ['text' => '3C528211AB2C3D4E5F60', 'confidence' => 0.9],
            ['text' => 'Product ID: 9XY123A45B', 'confidence' => 0.9],
        ]);
        $this->assertSame([], $result['serial_candidates']);
    }

    public function test_a_tilted_photo_does_not_pair_a_heading_with_the_next_rows_value(): void
    {
        // Boxes from an HP label photographed about 9 degrees off level: "Model", and next in reading
        // order the value of the row below, which the tilt lifts beside the heading.
        $lines = [
            ['text' => 'Model', 'confidence' => 1, 'box' => [[682, 3099], [1163, 3024], [1190, 3199], [709, 3274]]],
            ['text' => 'DEMO-4500', 'confidence' => 1, 'box' => [[1290, 3200], [2378, 3062], [2411, 3332], [1323, 3469]]],
        ];
        $extractor = new DeviceLabelCandidateExtractor();
        $this->assertSame([], $extractor->extract($lines)['product_label_candidates']);

        // A value on the heading's own tilted row still counts.
        $lines[1]['box'] = [[1635, 2916], [2760, 2785], [2788, 3027], [1662, 3158]];
        $this->assertSame(['DEMO-4500'], array_column($extractor->extract($lines)['product_label_candidates'], 'value'));
    }

    public function test_a_value_on_the_next_line_must_start_under_its_heading(): void
    {
        $lines = [
            ['text' => 'S/N:', 'confidence' => 1, 'box' => [[10, 20], [40, 20], [40, 30], [10, 30]]],
            ['text' => 'ABC123', 'confidence' => 1, 'box' => [[45, 36], [130, 36], [130, 46], [45, 46]]],
        ];
        $extractor = new DeviceLabelCandidateExtractor();
        // It starts in the column to the right: the next row's value, not this heading's.
        $this->assertSame([], $extractor->extract($lines)['serial_candidates']);

        $lines[1]['box'] = [[30, 36], [130, 36], [130, 46], [30, 46]];
        $this->assertSame(['ABC123'], array_column($extractor->extract($lines)['serial_candidates'], 'value'));
    }

    public function test_cpu_names_beside_model_are_not_products(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Model: i5-1135G7', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Model 15-1135G7', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Model: i7-10610U', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Model: DEMO-450G8', 'confidence' => 0.98, 'box' => []],
        ]);
        $this->assertSame(['DEMO-450G8'], array_column($result['product_label_candidates'], 'value'));
    }

    public function test_an_hp_product_number_counts_without_its_wording(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            // "ProdID-" cut off by the text detector.
            ['text' => 'ID 2X8A5EA#ABH', 'confidence' => 0.96, 'box' => []],
            // Too faint to offer as a product to add.
            ['text' => 'DEMO7EA#ABH', 'confidence' => 0.6, 'box' => []],
            ['text' => 'REV#A01', 'confidence' => 0.96, 'box' => []],
            ['text' => 'ABCDEFG#ABH', 'confidence' => 0.96, 'box' => []],
        ]);
        $this->assertSame(['2X8A5EA#ABH'], array_column($result['product_label_candidates'], 'value'));
    }

    public function test_a_hash_after_the_serial_wording_is_its_separator(): void
    {
        $extractor = new DeviceLabelCandidateExtractor();
        foreach (['SN#9XY123A45B', 'S N #9XY123A45B', 'S/N# 9XY123A45B', 'Serial#9XY123A45B'] as $text) {
            $result = $extractor->extract([['text' => $text, 'confidence' => 0.95]]);
            $this->assertSame(['9XY123A45B'], array_column($result['serial_candidates'], 'value'), $text);
            $this->assertArrayNotHasKey('unlabelled', $result['serial_candidates'][0], $text);
        }
    }

    public function test_a_possible_serial_loses_the_hash_of_a_faint_wording(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => '#9XY123A45B', 'confidence' => 0.95],
        ]);
        $this->assertSame(['9XY123A45B'], array_column($result['serial_candidates'], 'value'));
        $this->assertTrue($result['serial_candidates'][0]['unlabelled']);
    }

    public function test_a_serial_has_the_certainty_of_its_own_characters(): void
    {
        $line = fn (string $text, array $doubtful): array => ['text' => $text, 'confidence' => 0.97, 'characters' => array_replace(
            array_fill(0, mb_strlen($text), [0.999, 'X', 0.0001]),
            $doubtful
        )];
        $serial = fn (array ...$lines): array => (new DeviceLabelCandidateExtractor())->extract($lines)['serial_candidates'][0];

        // A doubtful character in the wording says nothing about the serial.
        $this->assertSame(0.999, $serial($line('S/N: DEMO1236', [1 => [0.4, 'I', 0.3]]))['confidence']);
        $this->assertSame(0.7, $serial($line('S/N: DEMO1236', [12 => [0.7, '5', 0.28]]))['confidence']);
        // Not even when it stands on a line of its own.
        $found = $serial($line('Serial number', [0 => [0.4, '5', 0.3]]), $line('DEMO1236', [7 => [0.7, '5', 0.28]]));
        $this->assertSame(0.7, $found['confidence']);
        $this->assertSame([0.7, '5', 0.28], $found['characters'][7]);
        $this->assertTrue($found['separate_line']);
    }
}
