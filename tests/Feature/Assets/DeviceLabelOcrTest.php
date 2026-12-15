<?php

namespace Tests\Feature\Assets;

use App\Models\AssetModel;
use App\Models\Asset;
use App\Models\ModelNumber;
use App\Models\User;
use App\Services\Ocr\DeviceLabelOcrReports;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeviceLabelOcrTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('device_label_ocr.enabled', true);
        config()->set('device_label_ocr.url', 'http://device-label-ocr.test');
        config()->set('device_label_ocr.token', 'test-token');
        ini_set('memory_limit', '-1');
    }

    public function test_create_page_hides_ocr_when_feature_is_disabled(): void
    {
        config()->set('device_label_ocr.enabled', false);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))
            ->assertOk()
            ->assertDontSee('id="device-label-ocr"', false);
    }

    public function test_create_page_shows_review_only_ocr_control_when_enabled(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))
            ->assertOk()
            ->assertSee('id="device-label-ocr"', false)
            ->assertSee('capture="environment"', false)
            ->assertSee('device-label-ocr.js');
    }

    public function test_endpoint_requires_asset_create_permission(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->withHeader('Accept', 'application/json')
            ->post(route('hardware.device-label-ocr'), [
                'image' => UploadedFile::fake()->image('label.jpg'),
            ])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_disabled_endpoint_fails_closed_without_calling_service(): void
    {
        config()->set('device_label_ocr.enabled', false);
        Http::fake();

        $this->actingAs(User::factory()->superuser()->create())
            ->withHeader('Accept', 'application/json')
            ->post(route('hardware.device-label-ocr'), [
                'image' => UploadedFile::fake()->image('label.jpg'),
            ])
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_exact_live_catalogue_code_resolves_peer_model_number_without_primary_fallback(): void
    {
        $model = AssetModel::factory()->withoutModelNumber()->create(['name' => 'HP ProBook 450 G8']);
        $primary = ModelNumber::factory()->create([
            'model_id' => $model->id,
            'code' => '2E9F8EA#ABH',
            'label' => 'Base variant',
        ]);
        $peer = ModelNumber::factory()->create([
            'model_id' => $model->id,
            'code' => '2X8A5EA#ABH',
            'label' => 'LTE variant',
        ]);
        $model->forceFill(['primary_model_number_id' => $primary->id])->save();
        $this->fakeOcr([
            ['text' => 'Product ID: 2X8A5EA#ABH', 'confidence' => 0.99, 'box' => []],
            ['text' => 'Serial: DEMO1234XY', 'confidence' => 0.98, 'box' => []],
        ]);

        $response = $this->scan();

        $response->assertOk()
            ->assertJsonPath('product_candidates.0.value', '2X8A5EA#ABH')
            ->assertJsonPath('product_candidates.0.matches.0.model_number_id', $peer->id)
            ->assertJsonPath('serial_candidates.0.value', 'DEMO1234XY');
        $this->assertNotSame($primary->id, $response->json('product_candidates.0.matches.0.model_number_id'));
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_unknown_labeled_product_is_returned_without_selecting_a_catalogue_item(): void
    {
        ModelNumber::factory()->create(['code' => 'KNOWN-100']);
        $this->fakeOcr([
            ['text' => 'Product Number: FUTURE-200', 'confidence' => 0.94, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.value', 'FUTURE-200')
            ->assertJsonCount(0, 'product_candidates.0.matches');
    }

    public function test_duplicate_catalogue_code_is_reported_as_ambiguous(): void
    {
        ModelNumber::factory()->create(['code' => 'DUP-200']);
        ModelNumber::factory()->create(['code' => 'DUP-200']);
        $this->fakeOcr([
            ['text' => 'P/N: DUP-200', 'confidence' => 0.94, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonCount(2, 'product_candidates.0.matches');
    }

    public function test_product_code_is_not_matched_inside_a_longer_code(): void
    {
        ModelNumber::factory()->create(['code' => 'ABC-100']);
        $this->fakeOcr([
            ['text' => 'Product ID: ABC-100-PLUS', 'confidence' => 0.94, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.value', 'ABC-100-PLUS')
            ->assertJsonCount(0, 'product_candidates.0.matches');
    }

    public function test_service_failure_returns_generic_503_and_does_not_save_upload(): void
    {
        Http::fake([
            'http://device-label-ocr.test/*' => Http::response(['detail' => 'internal model path'], 500),
        ]);

        $this->scan()
            ->assertStatus(503)
            ->assertJsonPath('message', trans('device_label_ocr.service_unavailable'))
            ->assertJsonMissing(['detail' => 'internal model path']);
    }

    public function test_non_raster_upload_is_rejected_before_service_call(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->superuser()->create())
            ->withHeader('Accept', 'application/json')
            ->post(route('hardware.device-label-ocr'), [
                'image' => UploadedFile::fake()->createWithContent('label.jpg', 'not a raster'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        Http::assertNothingSent();
    }

    public function test_all_lines_and_photo_size_are_returned_for_the_review(): void
    {
        Http::fake([
            'http://device-label-ocr.test/v1/ocr' => Http::response([
                'lines' => [
                    [
                        'text' => 'Memory: 16GB DDR4',
                        'confidence' => 0.97,
                        'box' => [[10, 20], [200, 20], [200, 40], [10, 40], ['x', 1], 'junk'],
                    ],
                    ['text' => 'Made in China', 'confidence' => 0.91, 'box' => [[1, 2]]],
                ],
                'image' => ['width' => 800, 'height' => 600, 'rotation' => 45],
                'duration_ms' => 120,
            ]),
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('lines.0.text', 'Memory: 16GB DDR4')
            ->assertJsonPath('lines.0.box', [[10, 20], [200, 20], [200, 40], [10, 40]])
            ->assertJsonPath('lines.1.box', [])
            ->assertJsonPath('image', ['width' => 800, 'height' => 600, 'rotation' => 0]);
    }

    public function test_review_works_without_photo_size_from_an_older_service(): void
    {
        $this->fakeOcr([
            ['text' => 'Serial: DEMO1234XY', 'confidence' => 0.98, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('image', null)
            ->assertJsonPath('lines.0.text', 'Serial: DEMO1234XY');
    }

    public function testExistingSerialLinksAreVisibleOnlyForLiveRecordsAndDuplicatesOpenAChooser(): void
    {
        $first = Asset::factory()->create(['serial' => 'DEMO-123']);
        Asset::factory()->create(['serial' => 'DEMO-456'])->delete();
        $this->fakeOcr([
            ['text' => 'S/N: demo-123', 'confidence' => 0.96, 'box' => []],
            ['text' => 'S/N: DEMO-456', 'confidence' => 0.96, 'box' => []],
        ]);
        $this->scan()->assertOk()->assertJsonPath('serial_candidates.0.existing_url', route('hardware.show', $first))
            ->assertJsonMissingPath('serial_candidates.1.existing_url');
        Asset::factory()->make(['serial' => 'DEMO-123'])->allowDuplicateSerial()->save();
        $this->scan()->assertJsonPath('serial_candidates.0.existing_url', route('identifiers.choose', [
            'field' => 'serial', 'value' => 'DEMO-123',
        ]));
    }

    public function testDebugReportsAreOptInAndDoNotRerunOcrOrCreateAnAsset(): void
    {
        Storage::fake('local');
        config()->set('device_label_ocr.debug_reports', true);
        $this->fakeOcr([['text' => 'S/N: DEMO10', 'confidence' => 0.9, 'box' => []]]);
        $before = Asset::count();
        $scan = $this->scan()->assertOk()->json('debug_scan');
        $disk = Storage::disk('local');
        $this->assertSame([], $disk->allFiles(DeviceLabelOcrReports::DIRECTORY));
        $result = $this->post(route('hardware.device-label-ocr.debug'), [
            'image' => UploadedFile::fake()->image('label.jpg', 800, 600),
            'scan' => $scan,
            'serial' => 'DEMO1O',
            'product' => 'SAMPLE-5000',
        ])->assertCreated();
        $directory = DeviceLabelOcrReports::DIRECTORY . '/' . $result->json('reference');
        $report = json_decode($disk->get($directory . '/report.json'), true);
        $disk->assertExists($directory . '/label.jpg');
        $this->assertSame('DEMO1O', $report['expected']['serial']);
        $this->assertSame('DEMO10', $report['observed']['serial_candidates'][0]['value']);
        $this->assertSame(731, $report['observed']['service_duration_ms']);
        $this->assertSame($before, Asset::count());
        Http::assertSentCount(1);
        touch($disk->path($directory . '/report.json'), time() - 90000);
        clearstatcache();
        DeviceLabelOcrReports::prune();
        $disk->assertMissing($directory . '/label.jpg');
    }

    public function testDebugReportRejectsAMismatchedPhotoUserAndModifiedToken(): void
    {
        Storage::fake('local');
        config()->set('device_label_ocr.debug_reports', true);
        $this->fakeOcr([]);
        $scan = $this->scan()->assertOk()->json('debug_scan');
        $url = route('hardware.device-label-ocr.debug');
        $this->post($url, ['scan' => $scan, 'image' => UploadedFile::fake()->image('x.jpg', 99, 99)])
            ->assertStatus(422);
        $this->post($url, ['scan' => 'invalid', 'image' => UploadedFile::fake()->image('x.jpg', 800, 600)])
            ->assertStatus(422);
        $this->actingAs(User::factory()->superuser()->create())->post($url, [
            'scan' => $scan, 'image' => UploadedFile::fake()->image('x.jpg', 800, 600),
        ])->assertStatus(422);
        $this->actingAs(User::factory()->create())->post($url, [])->assertForbidden();
        $this->assertSame([], Storage::disk('local')->allFiles(DeviceLabelOcrReports::DIRECTORY));
    }

    public function testDebugReportsDefaultOffAndRemainUnavailableOutsideDevelopment(): void
    {
        $this->fakeOcr([]);
        $this->scan()->assertOk()->assertJsonMissingPath('debug_scan');
        $this->post(route('hardware.device-label-ocr.debug'), [])->assertNotFound();
        config()->set('device_label_ocr.debug_reports', true);
        $this->app->instance('env', 'production');
        try {
            $this->assertFalse(DeviceLabelOcrReports::enabled());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    private function scan()
    {
        return $this->actingAs(User::factory()->superuser()->create())
            ->withHeader('Accept', 'application/json')
            ->post(route('hardware.device-label-ocr'), [
                'image' => UploadedFile::fake()->image('label.jpg', 800, 600),
            ]);
    }

    private function fakeOcr(array $lines): void
    {
        Http::fake([
            'http://device-label-ocr.test/v1/ocr' => Http::response([
                'lines' => $lines,
                'duration_ms' => 731,
            ]),
        ]);
    }
}
