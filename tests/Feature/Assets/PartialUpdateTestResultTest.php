<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\TestRun;
use App\Models\TestResult;
use App\Models\TestResultPhoto;
use App\Models\TestType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PartialUpdateTestResultTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Storage::fake(config('filesystems.default'));
    }

    private function makeRun(): array
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->create([
            'permissions' => json_encode([
                'assets.view' => '1',
                'tests.execute' => '1',
                'tests.edit_runs' => '1',
            ]),
        ]);
        $run = TestRun::factory()
            ->for($asset)
            ->for($user)
            ->create([
                'finished_at' => null,
            ]);

        $type = TestType::factory()->create();
        $result = TestResult::factory()
            ->for($run)
            ->for($type, 'type')
            ->create(['status' => TestResult::STATUS_NVT]);

        return [$asset, $run, $result, $user];
    }

    private function makeRunForUser(User $user): array
    {
        $asset = Asset::factory()->create();
        $run = TestRun::factory()
            ->for($asset)
            ->for($user)
            ->create([
                'finished_at' => now()->subDay(),
            ]);

        $type = TestType::factory()->create();
        $result = TestResult::factory()
            ->for($run)
            ->for($type, 'type')
            ->create(['status' => TestResult::STATUS_NVT]);

        return [$asset, $run, $result];
    }

    public function test_status_can_be_updated_via_partial_endpoint(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $response = $this->actingAs($user, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['status' => TestResult::STATUS_PASS]
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'status' => TestResult::STATUS_PASS,
                'message' => trans('general.saved'),
            ]);

        $result->refresh();
        $run->refresh();

        $this->assertSame(TestResult::STATUS_PASS, $result->status);
        $this->assertNotNull($run->finished_at);
    }

    public function test_status_can_be_cleared_via_partial_endpoint(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $result->update(['status' => TestResult::STATUS_FAIL]);

        $response = $this->actingAs($user, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['status' => '']
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'status' => TestResult::STATUS_NVT,
                'message' => trans('general.saved'),
            ]);

        $result->refresh();
        $this->assertSame(TestResult::STATUS_NVT, $result->status);
        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_note_updates_are_persisted(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();

        $note = 'Battery requires replacement cycle follow-up.';

        $response = $this->actingAs($user, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['note' => $note]
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'note' => $note,
                'message' => trans('general.saved'),
            ]);

        $result->refresh();
        $this->assertSame($note, $result->note);
        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_photo_can_be_uploaded_and_path_is_stored(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();

        $file = UploadedFile::fake()->image('diagnostic.jpg', 800, 600);

        $response = $this->actingAs($user, 'web')->post(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['photo' => $file],
            ['HTTP_ACCEPT' => 'application/json']
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'message' => trans('general.saved'),
            ])
            ->assertJsonStructure(['photo' => ['id', 'url'], 'photos']);

        $payload = $response->json();
        $photoId = $payload['photo']['id'];

        $result->refresh();
        $photoRecord = TestResultPhoto::where('workflow_result_id', $result->id)->first();
        $this->assertNotNull($photoRecord);
        $this->assertSame($photoId, $photoRecord->id);
        Storage::disk(config('filesystems.default'))->assertExists($photoRecord->path);
        $this->assertFalse(File::exists(public_path($photoRecord->path)));
    }

    public function test_photo_can_be_removed(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $file = UploadedFile::fake()->image('camera-check.jpg', 640, 480);

        $uploadResponse = $this->actingAs($user, 'web')->post(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['photo' => $file],
            ['HTTP_ACCEPT' => 'application/json']
        );
        $uploadResponse->assertOk();
        $photoId = $uploadResponse->json('photo.id');

        $result->refresh();
        $photoRecord = $result->photos()->find($photoId);
        $this->assertNotNull($photoRecord);
        $photoPath = $photoRecord->path;
        Storage::disk(config('filesystems.default'))->assertExists($photoPath);

        $response = $this->actingAs($user, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['remove_photo_id' => $photoId]
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'removed_photo_id' => $photoId,
                'message' => trans('general.saved'),
            ]);

        $result->refresh();
        $this->assertNull($result->photos()->find($photoId));
        Storage::disk(config('filesystems.default'))->assertMissing($photoPath);
    }

    public function test_multiple_photos_can_be_uploaded_and_removed_individually(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();

        $files = [
            UploadedFile::fake()->image('first.jpg', 400, 400),
            UploadedFile::fake()->image('second.jpg', 400, 400),
        ];

        $photoIds = [];
        foreach ($files as $file) {
            $uploadResponse = $this->actingAs($user, 'web')->post(
                route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
                ['photo' => $file],
                ['HTTP_ACCEPT' => 'application/json']
            );
            $uploadResponse->assertOk();
            $photoIds[] = $uploadResponse->json('photo.id');
        }

        $this->assertCount(2, $result->fresh()->photos);

        $firstPhoto = TestResultPhoto::find($photoIds[0]);
        $firstPath = $firstPhoto->path;
        Storage::disk(config('filesystems.default'))->assertExists($firstPath);

        $deleteResponse = $this->actingAs($user, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['remove_photo_id' => $photoIds[0]]
        );

        $deleteResponse->assertOk()->assertJsonFragment([
            'removed_photo_id' => $photoIds[0],
        ]);

        $result->refresh();
        $this->assertNull(TestResultPhoto::find($photoIds[0]));
        $remainingPhoto = TestResultPhoto::find($photoIds[1]);
        $this->assertNotNull($remainingPhoto);
        Storage::disk(config('filesystems.default'))->assertExists($remainingPhoto->path);
        Storage::disk(config('filesystems.default'))->assertMissing($firstPath);
    }

    public function test_asset_editor_can_update_foreign_run_via_partial_endpoint(): void
    {
        $owner = User::factory()->create([
            'permissions' => json_encode([
                'tests.execute' => '1',
                'assets.view' => '1',
            ]),
        ]);

        [$asset, $run, $result] = $this->makeRunForUser($owner);

        $editor = User::factory()->create([
            'permissions' => json_encode([
                'tests.execute' => '1',
                'assets.view' => '1',
                'assets.edit' => '1',
                'tests.edit_runs' => '1',
            ]),
        ]);

        $response = $this->actingAs($editor, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['status' => TestResult::STATUS_FAIL]
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'status' => TestResult::STATUS_FAIL,
                'message' => trans('general.saved'),
            ]);

        $result->refresh();
        $this->assertSame(TestResult::STATUS_FAIL, $result->status);
    }

    public function test_run_owner_with_explicit_edit_permission_can_update_results_without_refurbisher_role(): void
    {
        $user = User::factory()->create([
            'permissions' => json_encode([
                'tests.execute' => '1',
                'tests.edit_runs' => '1',
                'assets.view' => '1',
            ]),
        ]);

        [$asset, $run, $result] = $this->makeRunForUser($user);

        $response = $this->actingAs($user, 'web')->postJson(
            route('test-results.partial-update', [$asset->id, $run->id, $result->id]),
            ['status' => TestResult::STATUS_PASS]
        );

        $response
            ->assertOk()
            ->assertJsonFragment([
                'status' => TestResult::STATUS_PASS,
                'message' => trans('general.saved'),
            ]);

        $result->refresh();
        $this->assertSame(TestResult::STATUS_PASS, $result->status);
    }

    public function test_only_what_was_stored_is_called_saved(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $url = route('test-results.partial-update', [$asset, $run, $result]);

        $this->actingAs($user)->postJson($url, ['status' => 'pass'])->assertOk()->assertJson(['saved' => true]);
        $this->actingAs($user)->postJson($url, ['status' => 'maybe'])->assertOk()->assertJson(['saved' => false]);
        $this->actingAs($user)->postJson($url)->assertOk()->assertJson(['saved' => false]);

        $this->assertSame(TestResult::STATUS_PASS, $result->fresh()->status);
    }

    public function test_answers_of_someone_else_are_not_stored_under_my_name(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $url = route('test-results.partial-update', [$asset, $run, $result]);

        $this->actingAs($user)
            ->postJson($url, ['status' => 'pass', 'entered_by' => $user->id + 1])
            ->assertStatus(409)
            ->assertJson(['message' => trans('tests.entered_by_someone_else')]);
        $this->assertSame(TestResult::STATUS_NVT, $result->fresh()->status);

        $this->actingAs($user)
            ->postJson($url, ['status' => 'pass', 'entered_by' => $user->id])
            ->assertOk()
            ->assertJson(['saved' => true]);
    }

    public function test_a_photo_that_is_sent_again_is_stored_once(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $url = route('test-results.partial-update', [$asset, $run, $result]);
        $send = fn (string $key) => $this->actingAs($user)
            ->post($url, ['photo' => UploadedFile::fake()->image('kras.jpg'), 'photo_key' => $key])
            ->assertOk()
            ->assertJson(['saved' => true])
            ->json('photo.id');

        $first = $send('first');
        $this->assertSame($first, $send('first'));
        $this->assertNotSame($first, $send('second'));

        $this->assertSame(2, $result->photos()->count());
        $this->assertCount(2, Storage::allFiles('private_uploads/workflow_evidence/results/'.$result->id));
    }

    public function test_removing_a_photo_that_is_already_gone_is_fine(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();

        $this->actingAs($user)
            ->postJson(route('test-results.partial-update', [$asset, $run, $result]), ['remove_photo_id' => 987])
            ->assertOk()
            ->assertJson(['saved' => true, 'removed_photo_id' => 987]);
    }

    public function test_a_photo_that_cannot_be_stored_comes_with_a_reason(): void
    {
        [$asset, $run, $result, $user] = $this->makeRun();
        $url = route('test-results.partial-update', [$asset, $run, $result]);

        $this->actingAs($user)
            ->post($url, ['photo' => UploadedFile::fake()->create('kras.jpg', 10, 'image/jpeg')])
            ->assertStatus(422)
            ->assertJson(['message' => trans('tests.photo_refused')]);

        foreach (range(1, 20) as $number) {
            $result->photos()->create(['path' => 'private_uploads/workflow_evidence/results/'.$number.'.jpg']);
        }

        $this->actingAs($user)
            ->post($url, ['photo' => UploadedFile::fake()->image('kras.jpg')])
            ->assertStatus(422)
            ->assertJson(['message' => trans('tests.photo_limit', ['count' => 20])]);
        $this->assertSame(20, $result->photos()->count());
    }

    public function test_someone_who_is_signed_out_hears_so_and_nothing_is_stored(): void
    {
        [$asset, $run, $result] = $this->makeRun();

        $this->postJson(route('test-results.partial-update', [$asset, $run, $result]), ['status' => 'pass'])
            ->assertUnauthorized();

        $this->assertSame(TestResult::STATUS_NVT, $result->fresh()->status);
    }
}
