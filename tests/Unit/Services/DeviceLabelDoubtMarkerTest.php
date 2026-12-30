<?php

namespace Tests\Unit\Services;

use App\Services\Ocr\DeviceLabelDoubtMarker;
use Tests\TestCase;

class DeviceLabelDoubtMarkerTest extends TestCase
{
    private function marks(array $candidates): array
    {
        return array_map(
            fn (array $candidate) => $candidate['uncertain'] ?? null,
            (new DeviceLabelDoubtMarker())->mark($candidates)
        );
    }

    public function test_readings_one_or_two_characters_apart_are_one_value_read_two_ways(): void
    {
        $this->assertSame(['similar_reading', 'similar_reading'], $this->marks([
            ['value' => 'ABC123DEFG', 'confidence' => 0.99],
            ['value' => 'BC123DEFG', 'confidence' => 0.99],
        ]));
        $this->assertSame(['similar_reading', 'similar_reading'], $this->marks([
            ['value' => 'ABC123DEFG', 'confidence' => 0.99],
            ['value' => 'A8C123DEF6', 'confidence' => 0.99],
        ]));
    }

    public function test_different_values_and_short_values_are_not_read_alike(): void
    {
        $this->assertSame([null, null], $this->marks([
            ['value' => 'ABC123DEFG', 'confidence' => 0.99],
            ['value' => 'XYZ987QRST', 'confidence' => 0.99],
        ]));
        $this->assertSame([null, null], $this->marks([
            ['value' => 'AB12', 'confidence' => 0.99],
            ['value' => 'AB13', 'confidence' => 0.99],
        ]));
    }

    public function test_low_confidence_follows_the_setting_and_keeps_the_order(): void
    {
        $candidates = [
            ['value' => 'ABC123DEFG', 'confidence' => 0.97],
            ['value' => 'XYZ987QRST', 'confidence' => 0.93],
        ];

        $this->assertSame([null, 'low_confidence'], $this->marks($candidates));
        config()->set('device_label_ocr.low_confidence', 0.98);
        $this->assertSame(['low_confidence', 'low_confidence'], $this->marks($candidates));
        $this->assertSame(['ABC123DEFG', 'XYZ987QRST'], array_column((new DeviceLabelDoubtMarker())->mark($candidates), 'value'));
    }

    public function test_a_value_from_a_code_is_never_in_doubt(): void
    {
        $this->assertSame([null, null], $this->marks([
            ['value' => 'ABC1234561', 'confidence' => 1.0, 'from_code' => true],
            ['value' => 'ABC1234562', 'confidence' => 1.0, 'from_code' => true],
        ]));
    }

    /**
     * A reading of ABC1236 in which the characters named are doubtful.
     *
     * @param  array<int, array{0: float, 1: string, 2: float}>  $doubtful  by position
     */
    private function reading(array $doubtful): array
    {
        $characters = array_replace(array_fill(0, 7, [0.999, 'X', 0.0001]), $doubtful);

        return ['value' => 'ABC1236', 'confidence' => min(array_column($characters, 0)), 'source' => 'SN ABC1236', 'characters' => $characters];
    }

    private function values(array $candidates): array
    {
        return array_column((new DeviceLabelDoubtMarker())->withSecondReadings($candidates), 'value');
    }

    public function test_a_doubtful_character_gives_a_second_reading(): void
    {
        $found = (new DeviceLabelDoubtMarker())->withSecondReadings([$this->reading([6 => [0.7, '5', 0.28]])]);

        $this->assertSame(['ABC1236', 'ABC1235'], array_column($found, 'value'));
        $this->assertSame(
            ['value' => 'ABC1235', 'confidence' => 0.28, 'source' => 'SN ABC1236', 'second_reading' => true],
            $found[1]
        );
        $this->assertSame(['similar_reading', 'similar_reading'], $this->marks($found));
    }

    public function test_two_doubtful_characters_give_every_combination_and_more_give_none(): void
    {
        $two = [0 => [0.9, 'r', 0.08], 6 => [0.7, '5', 0.28]];

        $this->assertSame(['ABC1236', 'RBC1236', 'ABC1235', 'RBC1235'], $this->values([$this->reading($two)]));
        $this->assertSame(['ABC1236'], $this->values([$this->reading($two + [2 => [0.8, 'G', 0.1]])]));
    }

    public function test_a_certain_value_has_no_second_reading(): void
    {
        $this->assertSame(['ABC1236'], $this->values([$this->reading([])]));
        $this->assertSame(['ABC1236'], $this->values([['value' => 'ABC1236', 'confidence' => 0.6]]));
    }

    public function test_only_a_letter_or_digit_can_be_the_other_character(): void
    {
        foreach (['', '-', '—', 'É'] as $next) {
            $candidates = [$this->reading([6 => [0.7, $next, 0.2]])];
            $this->assertSame(['ABC1236'], $this->values($candidates), $next);
            $this->assertSame(['low_confidence'], $this->marks($candidates), $next);
        }
    }

    public function test_a_photo_that_gave_two_readings_needs_no_other(): void
    {
        $doubtful = $this->reading([6 => [0.7, '5', 0.28]]);

        $this->assertSame(['ABC1236', 'ABC1238'], $this->values([$doubtful, ['value' => 'ABC1238', 'confidence' => 0.8]]));
        $this->assertSame(['ABC1236', 'ABC1235', 'XYZ98765'], $this->values([$doubtful, ['value' => 'XYZ98765', 'confidence' => 0.99]]));
    }
}
