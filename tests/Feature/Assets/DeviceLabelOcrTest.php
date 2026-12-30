<?php

namespace Tests\Feature\Assets;

use App\Models\AssetModel;
use App\Models\Asset;
use App\Models\ModelNumber;
use App\Models\User;
use App\Services\Ocr\DeviceLabelOcrPhotos;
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

    public function test_review_can_say_a_code_was_hard_to_read(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))
            ->assertOk()
            ->assertSee(trans('device_label_ocr.low_confidence'), false)
            ->assertSee(trans('device_label_ocr.similar_reading'), false)
            ->assertSee(trans('device_label_ocr.which_character'), false)
            ->assertSee('serialLength', false);
    }

    public function test_review_offers_a_new_photo(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))
            ->assertOk()
            ->assertSeeInOrder(['device-label-ocr-retake">', trans('device_label_ocr.retake'), 'id="device-label-ocr-apply"'], false);
    }

    public function test_hps_square_code_gives_the_serial_and_the_product(): void
    {
        $number = ModelNumber::factory()->create(['code' => 'DEMO9EA#ABH']);
        // One character off, and in the catalogue as well.
        ModelNumber::factory()->create(['code' => 'DEMO8EA#ABH']);
        $this->fakeOcr([
            ['text' => 'S/N: SCD1234567', 'confidence' => 0.99, 'box' => []],
            ['text' => 'ProdID: DEMO8EA#ABH', 'confidence' => 0.99, 'box' => []],
        ], [['format' => 'DataMatrix', 'text' => '5CD1234567,DEMO9EA#ABH,HP ProBook 450 G8,1y1y0y']]);

        $response = $this->scan()->assertOk()
            ->assertJsonCount(1, 'serial_candidates')
            ->assertJsonPath('serial_candidates.0.value', '5CD1234567')
            ->assertJsonPath('serial_candidates.0.from_code', true)
            ->assertJsonMissingPath('serial_candidates.0.uncertain')
            ->assertJsonCount(1, 'product_candidates')
            ->assertJsonPath('product_candidates.0.value', 'DEMO9EA#ABH')
            ->assertJsonPath('product_candidates.0.from_code', true)
            ->assertJsonPath('product_candidates.0.matches.0.model_number_id', $number->id)
            // The text that was read stays visible.
            ->assertJsonPath('lines.0.text', 'S/N: SCD1234567');
        $this->assertArrayNotHasKey('characters', $response->json('lines.0'));
    }

    public function test_hps_square_code_says_when_the_product_is_not_in_the_catalogue(): void
    {
        ModelNumber::factory()->create(['code' => 'DEMO8EA#ABH']);
        $this->fakeOcr(
            [['text' => 'ProdID: DEMO8EA#ABH', 'confidence' => 0.99, 'box' => []]],
            [['format' => 'DataMatrix', 'text' => '5CD1234567,DEMO9EA#ABH,HP ProBook 450 G8,1y1y0y']]
        );

        $this->scan()->assertOk()
            ->assertJsonCount(1, 'product_candidates')
            ->assertJsonPath('product_candidates.0.value', 'DEMO9EA#ABH')
            ->assertJsonPath('product_candidates.0.matches', []);
    }

    public function test_stripes_correct_a_serial_that_looked_certain(): void
    {
        $this->fakeOcr(
            [['text' => 'SN: K7N0CX06123456', 'confidence' => 0.99, 'box' => []]],
            [['format' => 'Code128', 'text' => '0A1B2C3D4E5F'], ['format' => 'Code39', 'text' => 'K7N0CX05123456']]
        );

        $this->scan()->assertOk()
            ->assertJsonCount(1, 'serial_candidates')
            ->assertJsonPath('serial_candidates.0.value', 'K7N0CX05123456')
            ->assertJsonPath('serial_candidates.0.from_code', true)
            ->assertJsonMissingPath('serial_candidates.0.uncertain');
    }

    public function test_a_serial_from_a_code_is_not_flagged_for_its_length(): void
    {
        $model = AssetModel::factory()->withoutModelNumber()->create();
        ModelNumber::factory()->create(['model_id' => $model->id, 'code' => 'DEMO9EA#ABH']);
        foreach (['DEMO000001', 'DEMO000002', 'DEMO000003', 'DEMO000004', 'DEMO000005'] as $serial) {
            Asset::factory()->create(['model_id' => $model->id, 'serial' => $serial]);
        }
        $this->fakeOcr([], [['format' => 'DataMatrix', 'text' => 'DEMO0000061,DEMO9EA#ABH,HP ProBook 450 G8,1y1y0y']]);

        $this->scan()->assertOk()
            ->assertJsonPath('product_candidates.0.matches.0.model_id', $model->id)
            ->assertJsonPath('serial_candidates.0.value', 'DEMO0000061')
            ->assertJsonMissingPath('serial_candidates.0.expected_length');
    }

    public function test_a_doubtful_character_in_a_serial_gives_a_choice(): void
    {
        $existing = Asset::factory()->create(['serial' => 'DEMO1235']);
        // The average of the line looks certain.
        $this->fakeOcr([$this->line('SN: DEMO1236', 0.98, [11 => [0.76, '5', 0.23]])]);

        $response = $this->scan()->assertOk()
            ->assertJsonCount(2, 'serial_candidates')
            ->assertJsonPath('serial_candidates.0.value', 'DEMO1236')
            ->assertJsonPath('serial_candidates.0.confidence', 0.76)
            ->assertJsonMissingPath('serial_candidates.0.second_reading')
            ->assertJsonMissingPath('serial_candidates.0.existing_url')
            ->assertJsonPath('serial_candidates.1.value', 'DEMO1235')
            ->assertJsonPath('serial_candidates.1.confidence', 0.23)
            ->assertJsonPath('serial_candidates.1.second_reading', true)
            ->assertJsonPath('serial_candidates.1.existing_url', route('hardware.show', $existing));
        $this->assertSame(['similar_reading', 'similar_reading'], array_column($response->json('serial_candidates'), 'uncertain'));
        $this->assertArrayNotHasKey('characters', $response->json('serial_candidates.0'));
    }

    public function test_a_doubtful_character_in_a_product_code_only_gives_a_choice_the_catalogue_has(): void
    {
        ModelNumber::factory()->create(['code' => 'DEMO8EA#ABH']);
        $line = $this->line('ProdID: DEMO8EA#ABH', 0.98, [12 => [0.76, '9', 0.23]]);
        $this->fakeOcr([$line]);

        $this->scan()->assertOk()
            ->assertJsonCount(1, 'product_candidates')
            ->assertJsonPath('product_candidates.0.value', 'DEMO8EA#ABH')
            ->assertJsonPath('product_candidates.0.uncertain', 'low_confidence');

        $other = ModelNumber::factory()->create(['code' => 'DEMO9EA#ABH']);

        $this->scan()->assertOk()
            ->assertJsonCount(2, 'product_candidates')
            ->assertJsonPath('product_candidates.0.uncertain', 'similar_reading')
            ->assertJsonPath('product_candidates.1.value', 'DEMO9EA#ABH')
            ->assertJsonPath('product_candidates.1.second_reading', true)
            ->assertJsonPath('product_candidates.1.uncertain', 'similar_reading')
            ->assertJsonPath('product_candidates.1.matches.0.model_number_id', $other->id);
    }

    public function test_unusable_codes_and_characters_are_ignored(): void
    {
        $this->fakeOcr([
            ['text' => 'S/N: DEMO1234XY', 'confidence' => 0.98, 'box' => [], 'characters' => [[0.1, '5', 0.9]]],
            ['text' => 'S/N: OTHER12345', 'confidence' => 0.98, 'box' => [], 'characters' => array_fill(0, 15, 'x')],
        ], ['text', ['format' => 'Code128'], ['text' => 'DEMO1234XZ'], ['format' => 'Code128', 'text' => ['DEMO1234XZ']]]);

        $response = $this->scan()->assertOk();

        $this->assertSame(['DEMO1234XY', 'OTHER12345'], array_column($response->json('serial_candidates'), 'value'));
        $this->assertSame([0.98, 0.98], array_column($response->json('serial_candidates'), 'confidence'));
        $response->assertJsonMissingPath('serial_candidates.0.uncertain')->assertJsonMissingPath('serial_candidates.0.from_code');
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

    public function test_a_product_code_read_with_low_confidence_is_marked_hard_to_read(): void
    {
        ModelNumber::factory()->create(['code' => 'DEMO9EA#ABH']);
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.91, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.matches.0.code', 'DEMO9EA#ABH')
            ->assertJsonPath('product_candidates.0.uncertain', 'low_confidence');
    }

    public function test_a_clearly_read_product_code_is_not_marked(): void
    {
        ModelNumber::factory()->create(['code' => 'DEMO9EA#ABH']);
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.98, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.value', 'DEMO9EA#ABH')
            ->assertJsonMissingPath('product_candidates.0.uncertain');
    }

    public function test_the_hard_to_read_threshold_is_a_setting(): void
    {
        config()->set('device_label_ocr.low_confidence', 0.99);
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.98, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.uncertain', 'low_confidence');
    }

    public function test_one_code_read_two_ways_marks_both_readings(): void
    {
        ModelNumber::factory()->create(['code' => 'DEMO9EA#ABH']);
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.97, 'box' => []],
            ['text' => 'Product ID: DEM09EA#ABH', 'confidence' => 0.98, 'box' => []],
        ]);

        $response = $this->scan()->assertOk()->assertJsonCount(2, 'product_candidates');

        $this->assertSame(['similar_reading', 'similar_reading'], array_column($response->json('product_candidates'), 'uncertain'));
        $this->assertSame(['DEM09EA#ABH', 'DEMO9EA#ABH'], array_column($response->json('product_candidates'), 'value'));
    }

    public function test_different_codes_on_one_label_are_not_read_alike(): void
    {
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.98, 'box' => []],
            ['text' => 'P/N: L12345-001', 'confidence' => 0.98, 'box' => []],
        ]);

        $response = $this->scan()->assertOk()->assertJsonCount(2, 'product_candidates');

        $this->assertSame([], array_filter(array_column($response->json('product_candidates'), 'uncertain')));
    }

    public function test_a_serial_read_with_low_confidence_is_marked_hard_to_read(): void
    {
        $this->fakeOcr([
            ['text' => 'Serial: DEMO1234XY', 'confidence' => 0.91, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('serial_candidates.0.value', 'DEMO1234XY')
            ->assertJsonPath('serial_candidates.0.uncertain', 'low_confidence');
    }

    public function test_one_serial_read_two_ways_marks_both_readings(): void
    {
        $this->fakeOcr([
            ['text' => 'Serial: DEMO1234XY', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Serial: DEMO1234X', 'confidence' => 0.99, 'box' => []],
        ]);

        $response = $this->scan()->assertOk()->assertJsonCount(2, 'serial_candidates');

        $this->assertSame(['similar_reading', 'similar_reading'], array_column($response->json('serial_candidates'), 'uncertain'));
    }

    public function test_a_clearly_read_serial_is_not_marked(): void
    {
        $this->fakeOcr([
            ['text' => 'Serial: DEMO1234XY', 'confidence' => 0.98, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('serial_candidates.0.value', 'DEMO1234XY')
            ->assertJsonMissingPath('serial_candidates.0.uncertain');
    }

    public function test_a_serial_shorter_than_the_models_serials_is_flagged(): void
    {
        $model = AssetModel::factory()->withoutModelNumber()->create();
        ModelNumber::factory()->create(['model_id' => $model->id, 'code' => 'DEMO9EA#ABH']);
        foreach (['DEMO000001', 'DEMO000002', 'DEMO000003', 'DEMO000004', 'DEMO000005'] as $serial) {
            Asset::factory()->create(['model_id' => $model->id, 'serial' => $serial]);
        }
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Serial: EMO000006', 'confidence' => 0.99, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.matches.0.model_id', $model->id)
            ->assertJsonPath('serial_candidates.0.value', 'EMO000006')
            ->assertJsonPath('serial_candidates.0.expected_length', 10);
    }

    public function test_a_serial_of_the_models_usual_length_is_not_flagged(): void
    {
        $model = AssetModel::factory()->withoutModelNumber()->create();
        ModelNumber::factory()->create(['model_id' => $model->id, 'code' => 'DEMO9EA#ABH']);
        foreach (['DEMO000001', 'DEMO000002', 'DEMO000003', 'DEMO000004', 'DEMO000005'] as $serial) {
            Asset::factory()->create(['model_id' => $model->id, 'serial' => $serial]);
        }
        $this->fakeOcr([
            ['text' => 'Product ID: DEMO9EA#ABH', 'confidence' => 0.98, 'box' => []],
            ['text' => 'Serial: DEMO000006', 'confidence' => 0.99, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('serial_candidates.0.value', 'DEMO000006')
            ->assertJsonMissingPath('serial_candidates.0.expected_length');
    }

    public function test_etched_label_without_serial_wording_offers_a_possible_serial_and_the_product(): void
    {
        ModelNumber::factory()->create(['code' => 'DEMO9EA#ABH']);
        $this->fakeOcr([
            ['text' => 'HP ProBook 450 G8', 'confidence' => 0.97, 'box' => []],
            ['text' => 'ProdID-DEMO9EA#ABH', 'confidence' => 0.98, 'box' => []],
            ['text' => '9XY123A45B', 'confidence' => 0.97, 'box' => []],
        ]);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('product_candidates.0.value', 'DEMO9EA#ABH')
            ->assertJsonCount(1, 'product_candidates.0.matches')
            ->assertJsonPath('serial_candidates.0.value', '9XY123A45B')
            ->assertJsonPath('serial_candidates.0.unlabelled', true);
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

    public function testRegulatoryFamilyCodeDoesNotReplaceTheSpecificProduct(): void
    {
        ModelNumber::factory()->create(['code' => 'FAMILY-10']);
        $this->fakeOcr([
            ['text' => 'Produit/Product Code: FAMILY-10-5000', 'confidence' => 0.94, 'box' => []],
            ['text' => 'Type/Regulatory Model: FAMILY-10', 'confidence' => 0.99, 'box' => []],
            ['text' => 'S/N:LAB12345ABC', 'confidence' => 1, 'box' => []],
        ]);
        $this->scan()->assertOk()
            ->assertJsonCount(1, 'product_candidates')
            ->assertJsonPath('product_candidates.0.value', 'FAMILY-10-5000')
            ->assertJsonPath('product_candidates.0.matches', [])
            ->assertJsonPath('lines.1.text', 'Type/Regulatory Model: FAMILY-10')
            ->assertJsonPath('serial_candidates.0.value', 'LAB12345ABC');
    }

    public function testOnlyExplicitlySharedPhotoIsKeptAndReplacedForTheSameUser(): void
    {
        $disk = Storage::fake('local');
        config()->set('device_label_ocr.share_photos', true);
        $this->fakeOcr([]);
        $before = Asset::count();
        $this->scan()->assertOk()->assertJsonMissingPath('debug_scan');
        $this->assertSame([], $disk->allFiles(DeviceLabelOcrPhotos::DIRECTORY));
        $this->get(route('hardware.create'))->assertOk()
            ->assertSee('id="device-label-ocr-share"', false)
            ->assertDontSee('id="device-label-ocr-debug"', false);
        $url = route('hardware.device-label-ocr.share');
        $this->post($url, ['image' => UploadedFile::fake()->image('label.jpg', 800, 600)])
            ->assertExactJson(['shared' => true]);
        $this->post($url, ['image' => UploadedFile::fake()->image('other.png', 640, 480)])
            ->assertOk();
        $files = $disk->allFiles(DeviceLabelOcrPhotos::DIRECTORY);
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.png', $files[0]);
        $this->assertSame(640, getimagesize($disk->path($files[0]))[0]);
        $this->assertSame('private', $disk->getVisibility($files[0]));
        $this->assertSame($before, Asset::count());
        Http::assertSentCount(1);
        touch($disk->path($files[0]), time() - 90000);
        clearstatcache();
        DeviceLabelOcrPhotos::prune();
        $disk->assertMissing($files[0]);
    }

    public function testSharingRequiresCreatePermissionAndAValidPhoto(): void
    {
        $disk = Storage::fake('local');
        config()->set('device_label_ocr.share_photos', true);
        $url = route('hardware.device-label-ocr.share');
        $this->actingAs(User::factory()->create())->postJson($url, [])->assertForbidden();
        $this->actingAs(User::factory()->superuser()->create())->postJson($url, [
            'image' => UploadedFile::fake()->createWithContent('fake.jpg', 'invalid'),
        ])->assertStatus(422);
        $this->assertSame([], $disk->allFiles(DeviceLabelOcrPhotos::DIRECTORY));
    }

    public function testPhotoSharingDefaultsOffAndRemainsUnavailableOutsideDevelopment(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))->assertOk()->assertDontSee('id="device-label-ocr-share"', false);
        $this->postJson(route('hardware.device-label-ocr.share'), [])->assertNotFound();
        config()->set('device_label_ocr.share_photos', true);
        $this->app->instance('env', 'production');
        try {
            $this->assertFalse(DeviceLabelOcrPhotos::enabled());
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

    private function fakeOcr(array $lines, ?array $codes = null): void
    {
        Http::fake([
            'http://device-label-ocr.test/v1/ocr' => Http::response([
                'lines' => $lines,
                'duration_ms' => 731,
                ...($codes === null ? [] : ['codes' => $codes]),
            ]),
        ]);
    }

    /** A line of text in which the characters named, by position, are doubtful. */
    private function line(string $text, float $confidence, array $doubtful): array
    {
        return ['text' => $text, 'confidence' => $confidence, 'box' => [], 'characters' => array_replace(
            array_fill(0, mb_strlen($text), [0.999, 'X', 0.0001]),
            $doubtful
        )];
    }
}
