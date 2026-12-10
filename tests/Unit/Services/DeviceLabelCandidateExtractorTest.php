<?php

namespace Tests\Unit\Services;

use App\Services\Ocr\DeviceLabelCandidateExtractor;
use PHPUnit\Framework\TestCase;

class DeviceLabelCandidateExtractorTest extends TestCase
{
    public function test_extracts_labeled_identifiers_without_lookalike_substitution(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Product ID: 2X8A5EA#ABH', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Serial Number: 5CD142FFM3', 'confidence' => 0.97, 'box' => []],
            ['text' => 'IMEI: 490154203237518', 'confidence' => 0.96, 'box' => []],
            ['text' => 'EID: 89049032000000000000000000000001', 'confidence' => 0.95, 'box' => []],
        ]);

        $this->assertSame('2X8A5EA#ABH', $result['product_label_candidates'][0]['value']);
        $this->assertSame('5CD142FFM3', $result['serial_candidates'][0]['value']);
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
    }

    public function test_uses_value_after_multilingual_label_qualifiers(): void
    {
        $result = (new DeviceLabelCandidateExtractor())->extract([
            ['text' => 'Model (Modèle, 型號): CW9164I-E', 'confidence' => 0.93, 'box' => []],
            ['text' => 'Cisco S/N (N/S): FGL2752LJF3', 'confidence' => 0.98, 'box' => []],
        ]);

        $this->assertSame('CW9164I-E', $result['product_label_candidates'][0]['value']);
        $this->assertSame('FGL2752LJF3', $result['serial_candidates'][0]['value']);
    }
}
