<?php

namespace Tests\Unit\Services;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Services\Ocr\DeviceLabelSerialLengthCheck;
use Tests\TestCase;

class DeviceLabelSerialLengthCheckTest extends TestCase
{
    private function devices(AssetModel $model, array $serials): void
    {
        foreach ($serials as $serial) {
            Asset::factory()->create(['model_id' => $model->id, 'serial' => $serial]);
        }
    }

    public function test_the_usual_length_is_the_one_nearly_all_devices_of_the_model_share(): void
    {
        $model = AssetModel::factory()->create();
        $this->devices($model, ['DEMO000001', 'DEMO000002', 'DEMO000003', 'DEMO000004', 'DEMO000005']);
        $other = AssetModel::factory()->create();
        $this->devices($other, ['OTHER1', 'OTHER2', 'OTHER3', 'OTHER4', 'OTHER5']);

        $this->assertSame(10, (new DeviceLabelSerialLengthCheck())->usualLength([$model->id]));
    }

    public function test_too_few_devices_or_varying_lengths_give_no_usual_length(): void
    {
        $few = AssetModel::factory()->create();
        $this->devices($few, ['DEMO000001', 'DEMO000002', 'DEMO000003', 'DEMO000004']);
        $mixed = AssetModel::factory()->create();
        $this->devices($mixed, ['DEMO000001', 'DEMO000002', 'DEMO000003', 'DEMO000004', 'DEMO000005', 'DEMO00000006', 'DEMO00000007']);
        $check = new DeviceLabelSerialLengthCheck();

        $this->assertNull($check->usualLength([$few->id]));
        $this->assertNull($check->usualLength([$mixed->id]));
        $this->assertNull($check->usualLength([]));
    }

    public function test_a_serial_of_another_length_gets_the_usual_length(): void
    {
        $check = new DeviceLabelSerialLengthCheck();
        $serials = [['value' => 'DEMO000001'], ['value' => 'EMO000001'], ['value' => ' demo000001 ']];

        $this->assertSame([null, 10, null], array_column(array_map(
            fn (array $serial) => ['expected_length' => $serial['expected_length'] ?? null],
            $check->mark($serials, 10)
        ), 'expected_length'));
        $this->assertSame($serials, $check->mark($serials, null));
    }
}
