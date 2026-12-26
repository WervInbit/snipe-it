<?php

namespace Tests\Feature\Assets;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentInstance;
use App\Models\ModelNumber;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\Statuslabel;
use App\Models\TestAudit;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestType;
use App\Models\User;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowItemEvidenceService;
use App\Services\WorkflowProgressionService;
use App\Services\WorkflowReadinessService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Finished checks only have to be done again when the device changed in a way
 * that concerns that one check.
 */
class FinishedChecksStayFinishedTest extends TestCase
{
    private User $refurbisher;

    private Category $category;

    private Asset $asset;

    private AttributeDefinition $storage;

    private ModelNumberComponentTemplate $battery;

    private WorkflowProfile $profile;

    /** @var array<string, WorkflowProfileItem> */
    private array $steps = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);

        // What the Refurbisher role may do with checks and parts.
        $this->refurbisher = User::factory()->create([
            'permissions' => json_encode(array_fill_keys([
                'assets.view',
                'tests.execute',
                'tests.edit_runs',
                'components.view',
                'components.install',
                'components.move',
                'components.update',
            ], '1')),
        ]);

        $this->category = Category::factory()->create();
        $this->storage = AttributeDefinition::create([
            'key' => 'storage_'.Str::random(6),
            'label' => 'Storage',
            'datatype' => AttributeDefinition::DATATYPE_TEXT,
            'required_for_category' => false,
            'allow_custom_values' => true,
            'allow_asset_override' => true,
        ]);
        $this->storage->categories()->sync([$this->category->id]);

        $model = AssetModel::factory()->create(['category_id' => $this->category->id]);
        $modelNumber = $model->ensurePrimaryModelNumber();
        ModelNumberAttribute::create([
            'model_number_id' => $modelNumber->id,
            'attribute_definition_id' => $this->storage->id,
            'value' => '512 GB',
        ]);
        $this->battery = ModelNumberComponentTemplate::factory()->create([
            'model_number_id' => $modelNumber->id,
            'expected_name' => 'Battery',
        ]);
        $this->asset = Asset::factory()->create([
            'model_id' => $model->id,
            'model_number_id' => $modelNumber->id,
        ]);

        $this->profile = WorkflowProfile::factory()->create([
            'name' => 'Diagnostics',
            'is_default' => true,
            'blocks_sale_readiness' => true,
        ]);
        $this->steps = [
            // Like the real battery step: only for devices that have a battery.
            'battery' => $this->addStep('Battery', 0, ['applies_to_all' => false]),
            'keyboard' => $this->addStep('Keyboard', 1),
            'storage' => $this->addStep('Storage', 2, ['attribute_definition_id' => $this->storage->id]),
        ];
        $this->steps['battery']->item->componentCategories()->sync([
            $this->battery->componentDefinition->category_id,
        ]);
    }

    public function test_editing_texts_order_and_labels_leaves_finished_checks_and_the_list_alone(): void
    {
        $run = $this->finishRun();
        $this->travel(5)->minutes();

        $this->steps['keyboard']->item->update([
            'name' => 'Keyboard and touchpad',
            'instructions' => 'Press every key twice.',
            'tooltip' => 'Every key',
            'display_order' => 90,
        ]);
        $this->steps['keyboard']->update([
            'sort_order' => 90,
            'result_label_mode' => WorkflowProfileItem::LABEL_MODE_DONE_NOT_DONE,
        ]);
        $this->profile->update(['name' => 'Standard Diagnostics', 'description' => 'New text', 'display_order' => 9]);
        $this->storage->update(['label' => 'Storage size']);

        $this->assertFinished($run);

        $this->refreshList();
        $this->assertListSaysReady(true);
    }

    public function test_cosmetic_edits_in_the_settings_do_not_clear_the_list(): void
    {
        $this->finishRun();
        $admin = User::factory()->superuser()->create();
        $checkedAt = $this->asset->fresh()->workflow_readiness_checked_at;
        $this->assertNotNull($checkedAt);
        $this->travel(5)->minutes();

        $item = $this->steps['battery']->item;
        $this->actingAs($admin)->put(route('settings.testtypes.update', $item), [
            'name' => 'Battery health',
            'instructions' => 'Read the wear level.',
            'component_category_ids' => $item->componentCategories->pluck('id')->all(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Battery health', $item->fresh()->name);
        $this->assertTrue($checkedAt->equalTo($this->asset->fresh()->workflow_readiness_checked_at));
        $this->assertListSaysReady(true);

        // Linking the step to something else can change which checks count.
        $this->actingAs($admin)->put(route('settings.testtypes.update', $item), [
            'name' => 'Battery health',
            'instructions' => 'Read the wear level.',
            'component_category_ids' => [
                ...$item->componentCategories->pluck('id')->all(),
                Category::factory()->forComponents()->create()->id,
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull($this->asset->fresh()->workflow_readiness_checked_at);
    }

    public function test_a_new_required_step_only_asks_for_that_step(): void
    {
        $run = $this->finishRun();
        $new = $this->addStep('Webcam', 3);

        $this->assertNull($this->asset->fresh()->workflow_readiness_checked_at);
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $this->row()['state']);
        $this->assertTrue($this->row()['can_continue']);
        $this->assertSame(
            ['Battery' => 'passed', 'Keyboard' => 'passed', 'Storage' => 'passed', 'Webcam' => 'pending'],
            $this->states()
        );

        $this->refreshList();
        $this->assertListSaysReady(false);

        // Opening the checklist puts the new step into the same run.
        $this->actingAs($this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $run->id]))
            ->assertOk()
            ->assertSee('Webcam');
        $this->assertSame(4, $run->results()->count());

        $this->answer($run, $new, TestResult::STATUS_PASS);

        $this->assertFinished($run);
        $this->assertListSaysReady(true);
        $this->assertSame(1, TestRun::query()->where('asset_id', $this->asset->id)->count());
    }

    public function test_an_optional_new_step_does_not_reopen_the_work(): void
    {
        $run = $this->finishRun();
        $this->addStep('Sticker', 3, [], false);

        $this->refreshList();
        $this->assertFinished($run);
        $this->assertListSaysReady(true);
    }

    public function test_removing_a_step_completes_a_run_that_was_only_waiting_for_it(): void
    {
        $run = $this->startRun();
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->answer($run, $this->steps['storage'], TestResult::STATUS_PASS);
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $this->row()['state']);

        $this->actingAs(User::factory()->superuser()->create())
            ->put(route('settings.workflow-profiles.items.update', $this->profile), [
                'items' => collect($this->steps)->except('keyboard')->mapWithKeys(
                    fn (WorkflowProfileItem $step): array => [$step->workflow_item_id => [
                        'enabled' => '1',
                        'is_required' => '1',
                        'sort_order' => $step->sort_order,
                        'result_label_mode' => WorkflowProfileItem::LABEL_MODE_PASS_FAIL,
                    ]]
                )->all(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNull($this->asset->fresh()->workflow_readiness_checked_at);
        $this->refreshList();
        $this->assertListSaysReady(true);
        $this->assertSame(WorkflowProgressionService::STATE_COMPLETED_SUCCESSFULLY, $this->row()['state']);

        // The open row of the removed step is not shown any more.
        $this->actingAs($this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $run->id]))
            ->assertOk()
            ->assertDontSee('data-result-id="'.$run->results()->where('workflow_item_id', $this->steps['keyboard']->workflow_item_id)->value('id').'"', false);
    }

    public function test_a_battery_swap_reopens_only_the_battery_and_the_refurbisher_can_finish_it(): void
    {
        $run = $this->finishRun();
        $this->travel(5)->minutes();

        $this->takeBatteryOut();
        $this->putNewBatteryIn();

        $this->assertSame(
            ['Battery' => 'pending', 'Keyboard' => 'passed', 'Storage' => 'passed'],
            $this->states()
        );
        $row = $this->row();
        $this->assertSame($run->id, $row['run']->id);
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $row['state']);
        $this->assertTrue($row['can_continue']);
        $this->assertFalse($row['repeat_override_required']);
        $this->refreshList();
        $this->assertListSaysReady(false);

        $battery = $this->resultOf($run, $this->steps['battery']);
        $this->actingAs($this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $run->id]))
            ->assertOk()
            ->assertSee(trans('tests.check_again_component'))
            ->assertViewHas('progress', fn (array $progress): bool => $progress['remaining'] === 1
                && $progress['completed'] === 2);
        $this->actingAs($this->refurbisher)
            ->get(route('test-runs.index', $this->asset))
            ->assertOk()
            ->assertSee(trans('tests.check_again'));

        $this->travel(5)->minutes();
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);

        $this->assertFinished($run);
        $this->assertListSaysReady(true);
        $this->assertTrue($run->fresh()->finished_at->isSameSecond(now()));
        // The history shows that the old answer was replaced by a new one.
        $this->assertSame(
            [['pass', 'nvt'], ['nvt', 'pass']],
            TestAudit::query()
                ->where('auditable_type', TestResult::class)
                ->where('auditable_id', $battery->id)
                ->where('field', 'status')
                ->orderByDesc('id')
                ->take(2)
                ->get()
                ->reverse()
                ->map(fn (TestAudit $audit): array => [$audit->before, $audit->after])
                ->values()
                ->all()
        );
    }

    public function test_putting_the_same_part_back_keeps_the_check(): void
    {
        $run = $this->finishRun();
        $this->travel(5)->minutes();

        $battery = $this->takeBatteryOut();
        $this->assertSame('pending', $this->states()['Battery']);

        $this->travel(5)->minutes();
        $this->install($battery);

        $this->assertFinished($run);
        $this->refreshList();
        $this->assertListSaysReady(true);
    }

    public function test_a_part_that_was_taken_out_and_not_replaced_leaves_its_check_open(): void
    {
        $run = $this->finishRun();
        $this->travel(5)->minutes();
        $this->takeBatteryOut();

        $this->assertSame(
            ['Battery' => 'pending', 'Keyboard' => 'passed', 'Storage' => 'passed'],
            $this->states()
        );
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $this->row()['state']);
        $this->refreshList();
        $this->assertListSaysReady(false);
        $this->actingAs($this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $run->id]))
            ->assertOk()
            ->assertSee(trans('tests.check_again_component'));

        // What is answered with the part out counts, and does not disappear.
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->assertSame('failed', $this->states()['Battery']);
        $this->assertSame(WorkflowProgressionService::STATE_COMPLETED_WITH_ISSUES, $this->row()['state']);
        $this->assertListSaysReady(false);

        // A battery that goes in afterwards has to be checked again.
        $this->travel(5)->minutes();
        $this->putNewBatteryIn();
        $this->assertSame('pending', $this->states()['Battery']);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->assertFinished($run);
        $this->assertListSaysReady(true);
    }

    public function test_a_part_that_was_out_before_testing_is_not_asked_for(): void
    {
        $this->takeBatteryOut();
        unset($this->steps['battery']);

        $run = $this->finishRun();

        $this->assertSame(2, $run->results()->count());
        $this->assertSame(['Keyboard' => 'passed', 'Storage' => 'passed'], $this->states());
    }

    public function test_the_condition_of_a_part_cancels_nothing(): void
    {
        $battery = $this->takeBatteryOut();
        $this->install($battery);
        $run = $this->finishRun();
        $checkedAt = $this->asset->fresh()->workflow_readiness_checked_at;
        $this->travel(5)->minutes();

        foreach ([ComponentInstance::CONDITION_BROKEN, ComponentInstance::CONDITION_GOOD] as $condition) {
            $this->actingAs($this->refurbisher)
                ->post(route('hardware.components.condition.update', [$this->asset, $battery]), [
                    'condition_code' => $condition,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame($condition, $battery->fresh()->condition_code);
            $this->assertFinished($run);
            $this->assertTrue($checkedAt->equalTo($this->asset->fresh()->workflow_readiness_checked_at));
        }
    }

    public function test_a_failed_check_is_open_again_after_its_part_was_replaced(): void
    {
        $run = $this->startRun();
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_PASS);
        $this->answer($run, $this->steps['storage'], TestResult::STATUS_PASS);
        $this->assertSame(WorkflowProgressionService::STATE_COMPLETED_WITH_ISSUES, $this->row()['state']);
        $this->travel(5)->minutes();

        $this->takeBatteryOut();
        $this->putNewBatteryIn();

        $this->assertSame('pending', $this->states()['Battery']);
        $summary = $this->asset->fresh()->latestTestIssueSummary();
        $this->assertTrue($summary['failed']->isEmpty());
        $this->assertCount(1, $summary['incomplete']);
    }

    public function test_a_part_that_belongs_to_no_step_reopens_nothing(): void
    {
        $run = $this->finishRun();
        $this->travel(5)->minutes();

        $this->install(ComponentInstance::factory()->inTray($this->refurbisher)->create());

        $this->assertFinished($run);
    }

    public function test_a_changed_specification_reopens_only_its_step_and_shows_the_new_value(): void
    {
        $run = $this->finishRun();
        ModelNumberAttribute::query()
            ->where('attribute_definition_id', $this->storage->id)
            ->update(['value' => '1 TB']);

        $this->assertSame(
            ['Battery' => 'passed', 'Keyboard' => 'passed', 'Storage' => 'pending'],
            $this->states()
        );
        $this->actingAs($this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $run->id]))
            ->assertOk()
            ->assertSee(trans('tests.check_again_specification'))
            ->assertViewHas('results', fn ($results): bool => $results->firstWhere(
                'id',
                $this->resultOf($run, $this->steps['storage'])->id
            )['expected'] === '1 TB');

        $this->answer($run, $this->steps['storage'], TestResult::STATUS_PASS);

        $this->assertFinished($run);
        $this->assertSame('1 TB', $this->resultOf($run, $this->steps['storage'])->expected_value);
    }

    public function test_filling_in_an_empty_specification_reopens_nothing(): void
    {
        $specification = ModelNumberAttribute::query()->where('attribute_definition_id', $this->storage->id);
        $specification->update(['value' => null]);
        $run = $this->finishRun();
        $this->assertNull($this->resultOf($run, $this->steps['storage'])->expected_value);

        $specification->update(['value' => '512 GB']);

        $this->assertFinished($run);
    }

    public function test_another_model_number_still_asks_for_new_checks(): void
    {
        $this->finishRun();

        $asset = $this->asset->fresh();
        $asset->model_number_id = ModelNumber::factory()->create(['model_id' => $asset->model_id])->id;
        $asset->save();
        $asset->refreshTestCompletionFlag();

        $this->assertSame(WorkflowProgressionService::STATE_STALE, $this->row()['state']);
        $this->assertListSaysReady(false);
    }

    public function test_checks_finished_before_the_update_follow_the_same_rule(): void
    {
        $this->takeBatteryOut();
        $this->putNewBatteryIn();
        $this->travel(5)->minutes();
        $run = $this->finishRun();
        // Before the update no parts were remembered and the run carried the
        // fingerprint of a definition that no longer exists.
        DB::table('workflow_results')->update(['component_snapshot' => null]);
        DB::table('workflow_runs')->update(['readiness_context_hash' => hash('sha256', 'older definition')]);
        DB::table('assets')->update(['workflow_readiness_checked_at' => null, 'tests_completed_ok' => false]);

        $this->refreshList();
        $this->assertFinished($run);
        $this->assertListSaysReady(true);

        $this->travel(5)->minutes();
        $this->takeOut(ComponentInstance::query()->where('current_asset_id', $this->asset->id)->sole());
        $this->putNewBatteryIn();

        $this->assertSame(
            ['Battery' => 'pending', 'Keyboard' => 'passed', 'Storage' => 'passed'],
            $this->states()
        );
    }

    public function test_a_sold_device_is_not_asked_for_steps_that_were_added_later(): void
    {
        $run = $this->finishRun();
        $this->changeStatus(Statuslabel::LIFECYCLE_SOLD);

        $this->addStep('Webcam', 3);
        ModelNumberAttribute::query()
            ->where('attribute_definition_id', $this->storage->id)
            ->update(['value' => '1 TB']);

        $this->refreshList();
        $this->assertFinished($run);
        $this->assertListSaysReady(true);

        // Back in the workshop the device follows the current workflow again.
        $openPoints = implode(' ', $this->changeStatus(Statuslabel::LIFECYCLE_READY_FOR_SALE));
        $this->assertStringContainsString('Webcam', $openPoints);
        $this->assertStringContainsString('Storage', $openPoints);
        $this->assertStringNotContainsString('Keyboard', $openPoints);
        $this->refreshList();
        $this->assertSame(
            ['Battery' => 'passed', 'Keyboard' => 'passed', 'Storage' => 'pending', 'Webcam' => 'pending'],
            $this->states()
        );
        $this->assertListSaysReady(false);
    }

    public function test_an_open_check_stays_visible_when_the_device_is_sold_anyway(): void
    {
        $run = $this->finishRun();
        $this->travel(5)->minutes();
        $this->takeBatteryOut();
        $this->putNewBatteryIn();
        $this->assertNotNull($run->fresh()->finished_at);

        $this->changeStatus(Statuslabel::LIFECYCLE_SOLD);

        $this->assertNull($run->fresh()->finished_at);
        $this->assertSame('pending', $this->states()['Battery']);
        $this->refreshList();
        $this->assertListSaysReady(false);
    }

    public function test_a_replaced_run_stays_as_it_was_recorded(): void
    {
        $old = $this->finishRun();
        $finishedAt = $old->fresh()->finished_at;
        $this->travel(5)->minutes();
        $this->takeBatteryOut();
        $this->putNewBatteryIn();

        $new = TestRun::factory()->create([
            'asset_id' => $this->asset->id,
            'workflow_profile_id' => $this->profile->id,
            'readiness_context_hash' => $old->fresh()->readiness_context_hash,
            'started_at' => now(),
            'finished_at' => null,
        ]);
        $this->assertTrue($new->isLatest());
        $this->assertFalse($old->isLatest());

        $this->actingAs($this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $old->id]))
            ->assertOk()
            ->assertDontSee(trans('tests.check_again_component'));
        $this->actingAs($this->refurbisher)
            ->postJson(route('test-results.partial-update', [
                $this->asset,
                $old,
                $this->resultOf($old, $this->steps['keyboard']),
            ]), ['note' => 'Seen later'])
            ->assertOk();

        $this->assertSame(3, $old->results()->count());
        $this->assertTrue($finishedAt->equalTo($old->fresh()->finished_at));
    }

    public function test_the_background_refresh_only_touches_cleared_devices_and_leaves_no_trace(): void
    {
        $this->finishRun();
        $verified = $this->asset->fresh();
        $cleared = Asset::factory()->create();
        DB::table('assets')->where('id', $cleared->id)->update([
            'workflow_readiness_checked_at' => null,
            'updated_at' => '2026-01-02 03:04:05',
        ]);
        $history = $cleared->assetlog()->count();
        $this->travel(5)->minutes();

        $this->refreshList();

        $this->assertTrue($verified->workflow_readiness_checked_at->equalTo(
            $this->asset->fresh()->workflow_readiness_checked_at
        ));
        $cleared->refresh();
        $this->assertNotNull($cleared->workflow_readiness_checked_at);
        $this->assertSame('2026-01-02 03:04:05', $cleared->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame($history, $cleared->assetlog()->count());
    }

    public function test_a_device_that_cannot_be_judged_is_not_ready_and_does_not_stop_the_others(): void
    {
        $this->finishRun();
        $other = Asset::factory()->create();
        DB::table('assets')->update(['workflow_readiness_checked_at' => null, 'tests_completed_ok' => true]);
        $this->partialMock(WorkflowReadinessService::class, function ($mock) {
            $mock->shouldReceive('summary')->andReturnUsing(function (Asset $asset, $profiles) {
                throw_if($asset->is($this->asset), \RuntimeException::class, 'broken');

                return (new WorkflowReadinessService(app(WorkflowItemEvidenceService::class)))
                    ->summary($asset, $profiles);
            });
        });

        $this->assertSame(1, Artisan::call('workflow:refresh-readiness-cache', ['--stale' => true]));

        $this->assertListSaysReady(false);
        $this->assertNotNull($this->asset->fresh()->workflow_readiness_checked_at);
        $this->assertNotNull($other->fresh()->workflow_readiness_checked_at);
        $this->assertSame(0, Artisan::call('workflow:refresh-readiness-cache', ['--stale' => true]));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function addStep(string $name, int $order, array $attributes = [], bool $required = true): WorkflowProfileItem
    {
        $item = TestType::factory()->create($attributes + ['name' => $name, 'applies_to_all' => true]);

        return WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $this->profile->id,
            'workflow_item_id' => $item->id,
            'sort_order' => $order,
            'is_required' => $required,
        ]);
    }

    private function startRun(): TestRun
    {
        $this->actingAs($this->refurbisher)
            ->post(route('test-runs.store', $this->asset), ['workflow_profile_id' => $this->profile->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return TestRun::query()->where('asset_id', $this->asset->id)->latest('id')->firstOrFail();
    }

    private function finishRun(): TestRun
    {
        $run = $this->startRun();
        foreach ($this->steps as $step) {
            $this->answer($run, $step, TestResult::STATUS_PASS);
        }

        $this->assertFinished($run);
        $this->assertListSaysReady(true);

        return $run;
    }

    private function answer(TestRun $run, WorkflowProfileItem $step, string $status): void
    {
        $this->actingAs($this->refurbisher)
            ->postJson(route('test-results.partial-update', [$this->asset, $run, $this->resultOf($run, $step)]), [
                'status' => $status,
            ])
            ->assertOk()
            ->assertJsonPath('status', $status);
    }

    private function resultOf(TestRun $run, WorkflowProfileItem $step): TestResult
    {
        return $run->results()->where('workflow_item_id', $step->workflow_item_id)->sole();
    }

    private function takeBatteryOut(): ComponentInstance
    {
        $this->actingAs($this->refurbisher)
            ->post(route('hardware.components.expected.tray', [$this->asset, $this->battery]))
            ->assertRedirect()
            ->assertSessionHas('success');

        return ComponentInstance::query()->latest('id')->firstOrFail();
    }

    private function takeOut(ComponentInstance $component): void
    {
        $this->actingAs($this->refurbisher)
            ->post(route('components.remove_to_tray', $component))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    private function putNewBatteryIn(): ComponentInstance
    {
        // Another battery: same kind of part, not the same product.
        $battery = ComponentInstance::factory()->inTray($this->refurbisher)->create([
            'component_definition_id' => ComponentDefinition::factory()->create([
                'category_id' => $this->battery->componentDefinition->category_id,
            ])->id,
        ]);
        $this->install($battery);

        return $battery;
    }

    private function install(ComponentInstance $component): void
    {
        $this->actingAs($this->refurbisher)
            ->post(route('hardware.components.install', $this->asset), [
                'component_id' => $component->id,
                'condition_warning_confirmed' => '1',
                'lifecycle_warning_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame($this->asset->id, $component->fresh()->current_asset_id);
    }

    /**
     * @return array<int, string> The open points the confirmation window listed.
     */
    private function changeStatus(string $stage): array
    {
        $status = Statuslabel::factory()->create([
            'name' => $stage.' '.Str::random(6),
            'lifecycle_stage' => $stage,
        ]);
        $payload = [
            'status_id' => $status->id,
            'status_override_reason' => 'Agreed with the customer.',
            'locked_status_identifier' => $this->asset->asset_tag,
            'ack_failed_tests' => '1',
            'ack_component_issues' => '1',
        ];
        $this->actingAs(User::factory()->superuser()->create());

        $guard = $this->patchJson(route('hardware.status.update', $this->asset), $payload)
            ->assertStatus(409)
            ->json('guard');
        $this->patchJson(route('hardware.status.update', $this->asset), $payload + [
            'status_confirmation_hash' => $guard['confirmation_hash'],
        ])->assertOk();
        $this->assertSame($status->id, $this->asset->fresh()->status_id);

        return $guard['workflow_issues'];
    }

    private function refreshList(): void
    {
        $this->assertSame(0, Artisan::call('workflow:refresh-readiness-cache', ['--stale' => true]));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return app(WorkflowProgressionService::class)->forProfile($this->asset->fresh(), $this->profile);
    }

    /**
     * @return array<string, string>
     */
    private function states(): array
    {
        return app(WorkflowItemEvidenceService::class)
            ->forProfile($this->asset->fresh(), $this->profile->fresh())['entries']
            ->mapWithKeys(fn (array $entry): array => [$entry['item']->name => $entry['state']])
            ->all();
    }

    private function assertFinished(TestRun $run): void
    {
        $row = $this->row();
        $this->assertSame($run->id, $row['run']->id);
        $this->assertSame(WorkflowProgressionService::STATE_COMPLETED_SUCCESSFULLY, $row['state']);
        $this->assertSame([], $row['reopened_result_ids']);
        $this->assertTrue($this->asset->fresh()->liveTestsCompletedOk());
        $this->assertNotNull($run->fresh()->finished_at);
    }

    private function assertListSaysReady(bool $ready): void
    {
        $asset = $this->asset->fresh();
        $this->assertSame($ready, (bool) $asset->tests_completed_ok);
        $this->assertNotNull($asset->workflow_readiness_checked_at);
    }
}
