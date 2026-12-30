<?php

namespace Tests\Feature\Assets;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\ComponentInstance;
use App\Models\ModelNumber;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowProgressionService;
use App\Services\WorkflowReadinessService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SwapsComponents;
use Tests\TestCase;

/**
 * What was done stays done: nothing that changes afterwards opens a finished
 * workflow again. What a replaced component needs instead is in
 * PostSwapComponentCheckTest.
 */
class FinishedChecksStayFinishedTest extends TestCase
{
    use SwapsComponents;

    private Category $batteries;

    private AttributeDefinition $storage;

    private ModelNumberComponentTemplate $battery;

    private WorkflowProfile $profile;

    /** @var array<string, WorkflowProfileItem> */
    private array $steps = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->refurbisher = $this->userInRole('Refurbisher');

        $category = Category::factory()->create();
        $this->storage = AttributeDefinition::create([
            'key' => 'storage_'.Str::random(6),
            'label' => 'Storage',
            'datatype' => AttributeDefinition::DATATYPE_TEXT,
            'required_for_category' => false,
            'allow_custom_values' => true,
            'allow_asset_override' => true,
        ]);
        $this->storage->categories()->sync([$category->id]);

        $model = AssetModel::factory()->create(['category_id' => $category->id]);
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
        $this->batteries = $this->battery->componentDefinition->category;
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
            'battery' => $this->addComponentStep($this->profile, 'Battery', $this->batteries),
            'keyboard' => $this->addStep($this->profile, 'Keyboard'),
            'storage' => $this->addStep($this->profile, 'Storage', ['attribute_definition_id' => $this->storage->id]),
        ];
    }

    public function test_editing_texts_order_and_labels_leaves_finished_checks_and_the_list_alone(): void
    {
        $run = $this->finish();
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
        $this->assertNull($this->overview()['open_check']);

        $this->refreshList();
        $this->assertListSaysReady(true);
    }

    public function test_cosmetic_edits_in_the_settings_do_not_clear_the_list(): void
    {
        $this->finish();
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

    public function test_a_finished_list_never_gets_a_step_that_is_added_later(): void
    {
        $run = $this->finish();
        $before = $run->fresh()->only(['finished_at', 'finished_steps', 'passed_at']);
        $this->travel(5)->minutes();

        $this->addStep($this->profile, 'Webcam');
        $this->addStep($this->profile, 'Sticker', [], false);
        $this->refreshList();

        $this->assertFinished($run);
        $this->assertNull($this->overview()['open_check']);
        $this->assertListSaysReady(true);
        $this->openList($run)
            ->assertOk()
            ->assertDontSee('Webcam')
            ->assertDontSee('Sticker');
        $this->assertSame(3, $run->results()->count());
        $this->assertEquals($before, $run->fresh()->only(['finished_at', 'finished_steps', 'passed_at']));
    }

    public function test_a_list_that_is_not_finished_gets_a_new_step(): void
    {
        $run = $this->startWorkflow($this->profile);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_PASS);

        $webcam = $this->addStep($this->profile, 'Webcam');

        // Opening the checklist puts the new step into the same run.
        $this->openList($run)->assertOk()->assertSee('Webcam');
        $this->assertSame(4, $run->results()->count());

        $this->answer($run, $this->steps['storage'], TestResult::STATUS_PASS);
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $this->rowOf($this->profile)['state']);
        $this->answer($run, $webcam, TestResult::STATUS_PASS);

        $this->assertFinished($run);
        $this->assertListSaysReady(true);
        $this->assertSame(1, TestRun::query()->where('asset_id', $this->asset->id)->count());
    }

    public function test_a_list_with_a_failure_is_not_finished_and_gets_the_new_step(): void
    {
        $run = $this->startWorkflow($this->profile);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_FAIL);
        $this->answer($run, $this->steps['storage'], TestResult::STATUS_PASS);
        $this->assertNotNull($run->fresh()->finished_at);
        $this->assertNull($run->fresh()->passed_at);

        $webcam = $this->addStep($this->profile, 'Webcam');
        $this->openList($run)->assertOk()->assertSee('Webcam');

        // Repairing what failed is not enough any more.
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_PASS);
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $this->rowOf($this->profile)['state']);
        $this->answer($run, $webcam, TestResult::STATUS_PASS);
        $this->assertFinished($run);
        $this->assertListSaysReady(true);
    }

    public function test_the_next_run_of_a_workflow_has_the_new_step(): void
    {
        $this->finish();
        $this->addStep($this->profile, 'Webcam');
        $this->travel(5)->minutes();

        $this->actingAs($this->userInRole('Supervisor'))
            ->post(route('test-runs.store', $this->asset), [
                'workflow_profile_id' => $this->profile->id,
                'confirm_workflow_override' => '1',
                'workflow_override_reason' => 'Check everything again.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['Battery' => 'pending', 'Keyboard' => 'pending', 'Storage' => 'pending', 'Webcam' => 'pending'],
            $this->statesOf($this->profile)
        );
    }

    public function test_removing_a_step_completes_a_run_that_was_only_waiting_for_it(): void
    {
        $run = $this->startWorkflow($this->profile);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->answer($run, $this->steps['storage'], TestResult::STATUS_PASS);
        $this->assertSame(WorkflowProgressionService::STATE_IN_PROGRESS, $this->rowOf($this->profile)['state']);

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
        $this->assertFinished($run);
        $this->assertNotNull($run->fresh()->passed_at);

        // The open row of the removed step is not shown any more.
        $openRow = $run->results()
            ->where('workflow_item_id', $this->steps['keyboard']->workflow_item_id)
            ->value('id');
        $this->openList($run)->assertOk()->assertDontSee('data-result-id="'.$openRow.'"', false);
    }

    public function test_the_condition_of_a_part_cancels_nothing(): void
    {
        $battery = $this->takeOriginalOut($this->battery);
        $this->place($battery);
        $run = $this->finish();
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
            $this->assertNull($this->overview()['open_check']);
            $this->assertTrue($checkedAt->equalTo($this->asset->fresh()->workflow_readiness_checked_at));
        }
    }

    public function test_a_part_that_belongs_to_no_step_asks_for_nothing(): void
    {
        $run = $this->finish();
        $this->travel(5)->minutes();

        $this->place($this->newComponent(Category::factory()->forComponents()->create()))
            ->assertSessionMissing('component_check.asset_id');

        $this->assertFinished($run);
        $this->assertNull($this->overview()['open_check']);
        $this->refreshList();
        $this->assertListSaysReady(true);
    }

    public function test_a_part_that_was_out_before_testing_is_not_asked_for(): void
    {
        $this->takeOriginalOut($this->battery);
        $run = $this->finish();

        $this->assertSame(2, $run->results()->count());
        $this->assertSame(['Keyboard' => 'passed', 'Storage' => 'passed'], $this->statesOf($this->profile));
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_filling_in_an_empty_specification_asks_for_nothing(): void
    {
        $specification = ModelNumberAttribute::query()->where('attribute_definition_id', $this->storage->id);
        $specification->update(['value' => null]);
        $run = $this->finish();
        $this->assertNull($this->lineOf($run, $this->steps['storage'])->expected_value);

        $specification->update(['value' => '512 GB']);

        $this->assertFinished($run);
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_another_model_number_still_asks_for_new_checks(): void
    {
        $run = $this->finish();

        $asset = $this->asset->fresh();
        $asset->model_number_id = ModelNumber::factory()->create(['model_id' => $asset->model_id])->id;
        $asset->save();
        $asset->refreshTestCompletionFlag();

        $row = $this->rowOf($this->profile);
        $this->assertSame(WorkflowProgressionService::STATE_STALE, $row['state']);
        $this->assertTrue($row['repeat_override_required']);
        $this->assertListSaysReady(false);
        $this->assertNull($this->overview()['open_check']);
        $this->assertNotNull($run->fresh()->finished_at);
    }

    public function test_a_later_mistake_in_a_finished_list_does_not_open_the_rest(): void
    {
        $run = $this->finish();
        $this->travel(5)->minutes();
        $this->takeOriginalOut($this->battery);
        $this->placeNew($this->batteries);

        // Found later: the keyboard is broken after all.
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_FAIL);

        $this->assertSame(
            ['Battery' => 'passed', 'Keyboard' => 'failed', 'Storage' => 'passed'],
            $this->statesOf($this->profile)
        );
        $this->openList($run)
            ->assertOk()
            ->assertViewHas('progress', fn (array $progress): bool => $progress['remaining'] === 0
                && $progress['total'] === 3);
        $this->assertSame(3, $run->results()->count());
        // The new battery still has its own check.
        $this->assertSame(['Battery'], $this->overview()['open_check']['entries']->pluck('item.name')->all());

        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_PASS);
        $this->assertFinished($run);
    }

    public function test_a_sold_device_is_not_asked_for_changed_specifications(): void
    {
        $run = $this->finish();
        $this->changeStatus(Statuslabel::LIFECYCLE_SOLD);

        $this->addStep($this->profile, 'Webcam');
        ModelNumberAttribute::query()
            ->where('attribute_definition_id', $this->storage->id)
            ->update(['value' => '1 TB']);

        $this->refreshList();
        $this->assertFinished($run);
        $this->assertNull($this->overview()['open_check']);
        $this->assertListSaysReady(true);

        // Back in the workshop the specification counts again. The step that was
        // added later still belongs to work that was not done yet.
        $openPoints = implode(' ', $this->changeStatus(Statuslabel::LIFECYCLE_READY_FOR_SALE));
        $this->assertStringContainsString('Post-Swap Component Check: Storage', $openPoints);
        $this->assertStringNotContainsString('Webcam', $openPoints);
        $this->assertStringNotContainsString('Diagnostics', $openPoints);
        $this->refreshList();
        $this->assertFinished($run);
        $this->assertListSaysReady(false);
    }

    public function test_a_replaced_run_stays_as_it_was_recorded(): void
    {
        $old = $this->finish();
        $finishedAt = $old->fresh()->finished_at;
        $this->travel(5)->minutes();
        $this->takeOriginalOut($this->battery);
        $this->placeNew($this->batteries);

        $new = TestRun::factory()->create([
            'asset_id' => $this->asset->id,
            'workflow_profile_id' => $this->profile->id,
            'readiness_context_hash' => $old->fresh()->readiness_context_hash,
            'started_at' => now(),
            'finished_at' => null,
        ]);
        $this->assertTrue($new->isLatest());
        $this->assertFalse($old->isLatest());

        $this->openList($old)->assertOk()->assertDontSee('data-testid="check-notice"', false);
        $this->saveLine($old, $this->lineOf($old, $this->steps['keyboard']), ['note' => 'Seen later'])->assertOk();

        $this->assertSame(3, $old->results()->count());
        $this->assertTrue($finishedAt->equalTo($old->fresh()->finished_at));
    }

    public function test_the_background_refresh_only_touches_cleared_devices_and_leaves_no_trace(): void
    {
        $this->finish();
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
        $this->finish();
        $other = Asset::factory()->create();
        DB::table('assets')->update(['workflow_readiness_checked_at' => null, 'tests_completed_ok' => true]);
        $readiness = app(WorkflowReadinessService::class);
        $this->partialMock(WorkflowReadinessService::class, function ($mock) use ($readiness) {
            $mock->shouldReceive('summary')->andReturnUsing(function (Asset $asset, $profiles) use ($readiness) {
                throw_if($asset->is($this->asset), \RuntimeException::class, 'broken');

                return $readiness->summary($asset, $profiles);
            });
        });

        $this->assertSame(1, Artisan::call('workflow:refresh-readiness-cache', ['--stale' => true]));

        $this->assertListSaysReady(false);
        $this->assertNotNull($this->asset->fresh()->workflow_readiness_checked_at);
        $this->assertNotNull($other->fresh()->workflow_readiness_checked_at);
        $this->assertSame(0, Artisan::call('workflow:refresh-readiness-cache', ['--stale' => true]));
    }

    private function finish(): TestRun
    {
        $run = $this->finishWorkflow($this->profile);

        $this->assertFinished($run);
        $this->assertListSaysReady(true);

        return $run;
    }

    private function assertFinished(TestRun $run): void
    {
        $row = $this->rowOf($this->profile);

        $this->assertSame($run->id, $row['run']->id);
        $this->assertSame(WorkflowProgressionService::STATE_COMPLETED_SUCCESSFULLY, $row['state']);
        $this->assertNotNull($run->fresh()->finished_at);
    }
}
