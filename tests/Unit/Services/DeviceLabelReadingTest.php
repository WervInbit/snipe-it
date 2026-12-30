<?php

namespace Tests\Unit\Services;

use App\Services\Ocr\DeviceLabelReading;
use Tests\TestCase;

class DeviceLabelReadingTest extends TestCase
{
    public function test_a_value_is_as_certain_as_its_least_certain_character(): void
    {
        $line = ['text' => 'SN A6C', 'confidence' => 0.93, 'characters' => [
            [0.40, 'M', 0.3], [0.99, 'H', 0.0], [0.99, '', 0.0], [0.99, 'R', 0.0], [0.71, '5', 0.28], [0.98, 'G', 0.01],
        ]];

        $this->assertSame(
            ['confidence' => 0.71, 'characters' => [[0.99, 'R', 0.0], [0.71, '5', 0.28], [0.98, 'G', 0.01]]],
            DeviceLabelReading::of('A6C', $line)
        );
        $this->assertSame(0.71, DeviceLabelReading::of('a6c', $line)['confidence']);
    }

    public function test_the_score_of_the_line_counts_when_the_characters_are_unknown(): void
    {
        $line = ['text' => 'IMEI 12 34', 'confidence' => 0.93456, 'characters' => array_fill(0, 10, [0.5, '', 0.0])];

        $this->assertSame(['confidence' => 0.9346, 'characters' => null], DeviceLabelReading::of('1234', $line));
        $this->assertSame(['confidence' => 0.9346, 'characters' => null], DeviceLabelReading::of('', $line));
        foreach ([null, []] as $characters) {
            $this->assertNull(DeviceLabelReading::of('IMEI', ['characters' => $characters] + $line)['characters']);
        }
        unset($line['characters']);
        $this->assertSame(['confidence' => 0.9346, 'characters' => null], DeviceLabelReading::of('IMEI', $line));
    }
}
