<?php

namespace Tests\Unit\Services;

use App\Services\Ocr\DeviceLabelCodes;
use Tests\TestCase;

class DeviceLabelCodesTest extends TestCase
{
    private const HP_LABEL = ['format' => 'DataMatrix', 'text' => '5CD1234567,DEMO9EA#ABH,HP ProBook 450 G8,1y1y0y'];

    private function serials(array $serials, array $codes): array
    {
        return app(DeviceLabelCodes::class)->serials($serials, $codes);
    }

    private function text(string $value, float $confidence = 0.99, array $more = []): array
    {
        return ['value' => $value, 'confidence' => $confidence, 'line_index' => 3, 'source' => 'S/N: ' . $value, ...$more];
    }

    private function stripes(string ...$texts): array
    {
        return array_map(fn (string $text): array => ['format' => 'Code128', 'text' => $text], $texts);
    }

    public function test_without_codes_the_text_stays_as_it_is(): void
    {
        $serials = [$this->text('5CD1234567'), $this->text('OTHER12345', 0.6, ['unlabelled' => true])];

        $this->assertSame($serials, $this->serials($serials, []));
    }

    public function test_hps_square_code_goes_before_the_text(): void
    {
        $expected = [['value' => '5CD1234567', 'confidence' => 1.0, 'line_index' => null, 'source' => '5CD1234567', 'from_code' => true]];

        $this->assertSame($expected, $this->serials([], [self::HP_LABEL]));
        $this->assertSame($expected, $this->serials([$this->text('5CD1234567')], [self::HP_LABEL]));
        $this->assertSame($expected, $this->serials([$this->text('SCD1234S67'), $this->text('CD1234567')], [self::HP_LABEL]));
    }

    public function test_beside_hps_square_code_only_a_clear_and_announced_serial_counts(): void
    {
        $serials = [
            $this->text('BATTERY77', 0.99),
            $this->text('GUESS12345', 0.99, ['unlabelled' => true]),
            $this->text('BLUR99XX11', 0.60),
        ];

        $this->assertSame(['5CD1234567', 'BATTERY77'], array_column($this->serials($serials, [self::HP_LABEL]), 'value'));
    }

    public function test_two_square_codes_are_two_serials(): void
    {
        $other = ['format' => 'DataMatrix', 'text' => '5CD7654321,DEMO9EA#ABH,HP ProBook 450 G8,1y1y0y'];

        $this->assertSame(['5CD1234567', '5CD7654321'], array_column($this->serials([], [self::HP_LABEL, $other, self::HP_LABEL]), 'value'));
        $this->assertCount(2, app(DeviceLabelCodes::class)->products([self::HP_LABEL, $other]));
    }

    public function test_other_square_codes_say_nothing(): void
    {
        $codes = [
            ['format' => 'DataMatrix', 'text' => '5CD1234567'],
            ['format' => 'DataMatrix', 'text' => 'https://example.test/5CD1234567,DEMO9EA#ABH,'],
            ['format' => 'DataMatrix', 'text' => '5CD1234567,DEMO9EA#ABH'],
        ];

        $this->assertSame([], $this->serials([], $codes));
        $this->assertSame([], app(DeviceLabelCodes::class)->products($codes));
        $this->assertSame([$this->text('5CD1234S67')], $this->serials([$this->text('5CD1234S67')], $codes));
    }

    public function test_stripes_correct_the_serial_they_resemble(): void
    {
        $stripes = $this->stripes('L12345-001', '0A1B2C3D4E5F', 'K7N0CX05123456');
        $expected = [['value' => 'K7N0CX05123456', 'confidence' => 1.0, 'line_index' => 3, 'source' => 'K7N0CX05123456', 'from_code' => true]];

        foreach (['K7N0CX05123456', 'k7n0cx05123456', 'K7N0CX06123456', 'K7NOCX06123456', '7N0CX05123456'] as $read) {
            $this->assertSame($expected, $this->serials([$this->text($read)], $stripes), $read);
        }
    }

    public function test_stripes_that_resemble_no_serial_are_left_out(): void
    {
        $this->assertSame([], $this->serials([], $this->stripes('K7N0CX05123456')));
        $serials = [$this->text('K7N0CX05123456')];

        $this->assertSame($serials, $this->serials($serials, $this->stripes('0A1B2C3D4E5F', 'K7N0CX05123', 'L12345-001')));
    }

    public function test_the_mark_for_a_serial_in_front_of_stripes_is_no_part_of_it(): void
    {
        foreach (['PF1ABCDE', 'PF1A8CDE'] as $read) {
            $this->assertSame(['PF1ABCDE'], array_column($this->serials([$this->text($read)], $this->stripes('SPF1ABCDE')), 'value'), $read);
        }
        // A serial that starts with S itself.
        foreach (['SPF1ABCDE', '5PF1ABCDE'] as $read) {
            $this->assertSame(['SPF1ABCDE'], array_column($this->serials([$this->text($read)], $this->stripes('SPF1ABCDE')), 'value'), $read);
        }
    }

    public function test_stripes_prove_the_characters_but_not_that_it_is_the_serial(): void
    {
        $found = $this->serials([$this->text('9XY123A45B', 0.9, ['unlabelled' => true])], $this->stripes('9XY123A45B'));
        $this->assertTrue($found[0]['from_code'] && $found[0]['unlabelled']);

        $found = $this->serials([$this->text('9XY123A45B', 0.9, ['separate_line' => true])], $this->stripes('9XY123A45B'));
        $this->assertTrue($found[0]['from_code'] && $found[0]['separate_line']);

        // Announced on its own line elsewhere on the label.
        $found = $this->serials([
            $this->text('9XY123A458', 0.9, ['separate_line' => true]),
            $this->text('9XY123A45B'),
        ], $this->stripes('9XY123A45B'));
        $this->assertCount(1, $found);
        $this->assertArrayNotHasKey('separate_line', $found[0]);
    }

    public function test_two_stripes_that_fit_equally_well_are_both_offered(): void
    {
        $found = $this->serials([$this->text('ABC1234560')], $this->stripes('ABC1234561', 'ABC1234562', 'ABC1234533'));

        $this->assertSame(['ABC1234561', 'ABC1234562'], array_column($found, 'value'));
    }

    public function test_plain_numbers_stay_text(): void
    {
        $this->assertSame(['123456789012'], array_column($this->serials([$this->text('123456789012')], $this->stripes('123456789012')), 'value'));
    }

    public function test_product_number_from_hps_square_code(): void
    {
        $products = app(DeviceLabelCodes::class)->products([self::HP_LABEL, ...$this->stripes('DEMO8EA#ABH')]);

        $this->assertSame(['DEMO9EA#ABH'], array_column($products, 'value'));
        $this->assertTrue($products[0]['from_code']);
    }
}
