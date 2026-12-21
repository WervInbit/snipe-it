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
}
