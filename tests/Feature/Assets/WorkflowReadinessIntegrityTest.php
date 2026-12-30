<?php

namespace Tests\Feature\Assets;

use App\Http\Transformers\AssetsTransformer;
use App\Models\Asset;
use App\Models\ComponentDefinition;
use App\Models\ComponentInstance;
use App\Models\ModelNumber;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestType;
use App\Models\User;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowRunDefinitionService;
use App\Services\WorkflowReadinessService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkflowReadinessIntegrityTest extends TestCase
{
    public function test_finished_current_run_with_exactly_one_pass_per_required_item_is_ready(): void
    {
        [$asset, $profile, $profileItems, $hash] = $this->workflow(2);
        $run = $this->createWorkflowRun($asset, $profile, $hash);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $this->createWorkflowResult($run, $profileItems[1], TestResult::STATUS_PASS);

        $asset->refreshTestCompletionFlag();

        $asset->refresh();
        $this->assertTrue((bool) $asset->tests_completed_ok);
        $this->assertNotNull($asset->workflow_readiness_checked_at);
        $this->assertSame('actual', $asset->workflow_readiness_basis);
    }

    public function test_workflow_configuration_change_invalidates_persisted_readiness_metadata(): void
    {
        [$asset, $profile, $profileItems, $hash] = $this->workflow();
        $run = $this->createWorkflowRun($asset, $profile, $hash);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $asset->refreshTestCompletionFlag();

        $this->assertTrue((bool) $asset->fresh()->tests_completed_ok);

        $profileItems[0]->update(['is_required' => false]);

        $asset->refresh();
        $this->assertFalse((bool) $asset->tests_completed_ok);
        $this->assertNull($asset->workflow_readiness_checked_at);
        $this->assertNull($asset->workflow_readiness_basis);
    }

    public function test_model_number_deletion_invalidates_readiness_before_foreign_keys_are_cleared(): void
    {
        $asset = Asset::factory()->create();
        $modelNumber = $asset->modelNumber;
        $asset->forceFill([
            'tests_completed_ok' => true,
            'workflow_readiness_checked_at' => now(),
            'workflow_readiness_basis' => 'actual',
        ])->saveQuietly();

        $modelNumber->delete();

        $asset->refresh();
        $this->assertNull($asset->model_number_id);
        $this->assertFalse((bool) $asset->tests_completed_ok);
        $this->assertNull($asset->workflow_readiness_checked_at);
        $this->assertNull($asset->workflow_readiness_basis);
    }

    public function test_readiness_rebuild_command_refreshes_stale_assets_without_audit_history(): void
    {
        [$asset, $profile, $profileItems, $hash] = $this->workflow();
        $run = $this->createWorkflowRun($asset, $profile, $hash);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $asset->forceFill([
            'tests_completed_ok' => false,
            'workflow_readiness_checked_at' => null,
            'workflow_readiness_basis' => null,
        ])->saveQuietly();
        $historyCount = $asset->assetlog()->count();

        $this->assertSame(0, Artisan::call('workflow:refresh-readiness-cache', ['--chunk' => 1]));

        $asset->refresh();
        $this->assertTrue((bool) $asset->tests_completed_ok);
        $this->assertNotNull($asset->workflow_readiness_checked_at);
        $this->assertSame('actual', $asset->workflow_readiness_basis);
        $this->assertSame($historyCount, $asset->assetlog()->count());
    }

    public function test_empty_partial_duplicate_and_nvt_runs_fail_closed(): void
    {
        foreach (['empty', 'partial', 'duplicate', 'nvt', 'wrong_profile_item'] as $scenario) {
            [$asset, $profile, $profileItems, $hash] = $this->workflow(2);
            $run = $this->createWorkflowRun($asset, $profile, $hash);

            if ($scenario !== 'empty') {
                $this->createWorkflowResult(
                    $run,
                    $profileItems[0],
                    $scenario === 'nvt' ? TestResult::STATUS_NVT : TestResult::STATUS_PASS
                );
            }
            if ($scenario === 'duplicate') {
                $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
                $this->createWorkflowResult($run, $profileItems[1], TestResult::STATUS_PASS);
            } elseif ($scenario === 'wrong_profile_item') {
                $run->results()->delete();
                $wrongResult = $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
                $wrongResult->forceFill(['workflow_profile_item_id' => null])->saveQuietly();
                $this->createWorkflowResult($run, $profileItems[1], TestResult::STATUS_PASS);
            }

            $asset->refreshTestCompletionFlag();

            $this->assertFalse((bool) $asset->fresh()->tests_completed_ok, $scenario);
        }
    }

    public function test_newer_open_run_masks_an_older_passing_run(): void
    {
        [$asset, $profile, $profileItems, $hash] = $this->workflow();
        $passingRun = $this->createWorkflowRun($asset, $profile, $hash, now()->subHour());
        $this->createWorkflowResult($passingRun, $profileItems[0], TestResult::STATUS_PASS);

        $unfinishedRun = $this->createWorkflowRun($asset, $profile, $hash, null);
        $this->createWorkflowResult($unfinishedRun, $profileItems[0], TestResult::STATUS_NVT);

        $asset->refreshTestCompletionFlag();

        $this->assertFalse((bool) $asset->fresh()->tests_completed_ok);
        $this->assertSame($unfinishedRun->id, $asset->latestTestIssueSummary()['run']->id);
    }

    public function test_completely_answered_run_counts_when_its_finish_time_was_never_stored(): void
    {
        [$asset, $profile, $profileItems, $hash] = $this->workflow();
        $run = $this->createWorkflowRun($asset, $profile, $hash, null);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);

        $asset->refreshTestCompletionFlag();

        $this->assertTrue((bool) $asset->fresh()->tests_completed_ok);
    }

    public function test_model_change_new_step_and_legacy_null_hash_invalidate_readiness(): void
    {
        foreach (['model', 'new_step', 'null_hash'] as $scenario) {
            WorkflowProfile::query()->update(['is_active' => false]);
            [$asset, $profile, $profileItems, $hash] = $this->workflow();
            $run = $this->createWorkflowRun($asset, $profile, $scenario === 'null_hash' ? null : $hash);
            $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);

            if ($scenario === 'model') {
                $asset->model_number_id = ModelNumber::factory()->create()->id;
                $asset->save();
            } elseif ($scenario === 'new_step') {
                WorkflowProfileItem::factory()->create([
                    'workflow_profile_id' => $profile->id,
                    'workflow_item_id' => TestType::factory()->create(['applies_to_all' => true])->id,
                    'is_required' => true,
                ]);
            }

            $asset->refreshTestCompletionFlag();

            $this->assertFalse((bool) $asset->fresh()->tests_completed_ok, $scenario);
        }
    }

    public function test_unsaved_model_number_candidate_is_used_for_live_readiness(): void
    {
        [$asset, $profile, $profileItems, $hash] = $this->workflow();
        $run = $this->createWorkflowRun($asset, $profile, $hash);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $asset->model_number_id = ModelNumber::factory()->create()->id;

        $profiles = WorkflowProfile::query()->whereKey($profile->id)->get();

        $this->assertFalse(app(WorkflowReadinessService::class)->isReady($asset, $profiles));
    }

    public function test_removed_and_swapped_parts_invalidate_only_the_steps_they_belong_to(): void
    {
        foreach (['condition', 'unrelated_swap', 'lifecycle', 'same_definition_swap'] as $scenario) {
            WorkflowProfile::query()->update(['is_active' => false]);
            [$asset, $profile, $profileItems] = $this->workflow();
            $definition = ComponentDefinition::factory()->create();
            $profileItems[0]->item->componentDefinitions()->sync([
                $scenario === 'unrelated_swap'
                    ? ComponentDefinition::factory()->create()->id
                    : $definition->id,
            ]);
            $component = ComponentInstance::factory()
                ->installed($asset->id)
                ->create(['component_definition_id' => $definition->id]);
            $hash = app(WorkflowRunDefinitionService::class)
                ->forProfile($asset, $profile)['readiness_context_hash'];
            $run = $this->createWorkflowRun($asset, $profile, $hash);
            $result = $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
            $result->update([
                'component_snapshot' => app(WorkflowRunDefinitionService::class)
                    ->describeDevice($asset)['validity']
                    ->snapshot(),
            ]);

            if ($scenario === 'condition') {
                $component->update([
                    'condition_status' => ComponentInstance::CONDITION_STATUS_DAMAGED,
                    'condition_code' => ComponentInstance::CONDITION_BROKEN,
                ]);
            } else {
                $component->update([
                    'status' => ComponentInstance::STATUS_IN_STOCK,
                    'lifecycle_status' => ComponentInstance::LIFECYCLE_IN_STOCK,
                    'current_asset_id' => null,
                    'root_asset_id' => null,
                ]);

                if (in_array($scenario, ['same_definition_swap', 'unrelated_swap'], true)) {
                    ComponentInstance::factory()
                        ->installed($asset->id)
                        ->create(['component_definition_id' => $definition->id]);
                }
            }

            $asset->refreshTestCompletionFlag();

            $this->assertSame(
                in_array($scenario, ['condition', 'unrelated_swap'], true),
                (bool) $asset->fresh()->tests_completed_ok,
                $scenario
            );
        }
    }

    public function test_item_text_and_link_edits_keep_a_finished_check_while_the_item_stays_applicable(): void
    {
        foreach (['instructions', 'component_pivot'] as $scenario) {
            WorkflowProfile::query()->update(['is_active' => false]);
            [$asset, $profile, $profileItems, $hash] = $this->workflow();
            $run = $this->createWorkflowRun($asset, $profile, $hash);
            $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
            $item = $profileItems[0]->item()->firstOrFail();

            if ($scenario === 'instructions') {
                $item->update(['instructions' => 'Use the revised V1 procedure.']);
            } else {
                $item->componentDefinitions()->attach(ComponentDefinition::factory()->create()->id);
            }

            $asset->refreshTestCompletionFlag();

            $this->assertTrue((bool) $asset->fresh()->tests_completed_ok, $scenario);
        }
    }

    public function test_sale_transition_uses_live_readiness_when_cached_flag_is_true(): void
    {
        [$asset, $profile, $profileItems] = $this->workflow();
        $run = $this->createWorkflowRun($asset, $profile, null);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $asset->forceFill(['tests_completed_ok' => true])->saveQuietly();

        $ready = Statuslabel::factory()->rtd()->create([
            'name' => 'Ready for Sale ' . Str::uuid(),
            'lifecycle_stage' => Statuslabel::LIFECYCLE_READY_FOR_SALE,
            'default_label' => 0,
        ]);
        $user = User::factory()->superuser()->create();
        $originalStatusId = $asset->status_id;

        $this->actingAs($user)
            ->patchJson(route('hardware.status.update', $asset), [
                'status_id' => $ready->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('guard.has_issues', true);

        $this->assertSame($originalStatusId, $asset->fresh()->status_id);
    }

    public function test_full_edit_checks_the_candidate_model_number_before_persisting_it(): void
    {
        [$asset, $profile, $profileItems] = $this->workflow();
        $currentModelNumber = ModelNumber::factory()->create(['model_id' => $asset->model_id]);
        $candidateModelNumber = ModelNumber::factory()->create(['model_id' => $asset->model_id]);
        $asset->model_number_id = $currentModelNumber->id;
        $asset->save();
        $hash = app(WorkflowRunDefinitionService::class)
            ->forProfile($asset, $profile)['readiness_context_hash'];
        $run = $this->createWorkflowRun($asset, $profile, $hash);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $asset->refreshTestCompletionFlag();
        $this->assertTrue((bool) $asset->fresh()->tests_completed_ok);

        $ready = Statuslabel::factory()->rtd()->create([
            'name' => 'Ready for Sale ' . Str::uuid(),
            'lifecycle_stage' => Statuslabel::LIFECYCLE_READY_FOR_SALE,
            'default_label' => 0,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->from(route('hardware.edit', $asset))
            ->put(route('hardware.update', $asset), [
                'asset_tags' => $asset->asset_tag,
                'model_id' => $asset->model_id,
                'model_number_id' => $candidateModelNumber->id,
                'status_id' => $ready->id,
            ])
            ->assertRedirect(route('hardware.edit', $asset))
            ->assertSessionHas('requires_ack_failed_tests');

        $this->assertSame($currentModelNumber->id, $asset->fresh()->model_number_id);
    }

    public function test_api_model_number_change_invalidates_cached_readiness(): void
    {
        $asset = Asset::factory()->create();
        $newModelNumber = ModelNumber::factory()->create();
        $asset->forceFill(['tests_completed_ok' => true])->saveQuietly();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->patchJson(route('api.assets.update', $asset), [
                'model_id' => $newModelNumber->model_id,
                'model_number_id' => $newModelNumber->id,
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertFalse((bool) $asset->fresh()->tests_completed_ok);
    }

    public function test_asset_transformer_does_not_render_stale_cached_readiness_as_green(): void
    {
        [$asset, $profile, $profileItems] = $this->workflow();
        $run = $this->createWorkflowRun($asset, $profile, null);
        $this->createWorkflowResult($run, $profileItems[0], TestResult::STATUS_PASS);
        $asset->forceFill([
            'tests_completed_ok' => true,
            'test_runs_count' => 1,
        ]);

        $payload = app(AssetsTransformer::class)->transformAsset($asset);

        $this->assertFalse($payload['tests_completed_ok']);
        $this->assertSame('attention', $payload['test_workflow_status']);
    }

    /**
     * @return array{Asset, WorkflowProfile, array<int, WorkflowProfileItem>, string}
     */
    private function workflow(int $itemCount = 1): array
    {
        $asset = Asset::factory()->create();
        $profile = WorkflowProfile::factory()->create([
            'blocks_sale_readiness' => true,
            'is_active' => true,
        ]);
        $profileItems = [];

        for ($index = 0; $index < $itemCount; $index++) {
            $item = TestType::factory()->create([
                'applies_to_all' => true,
                // Deliberately disagree: the profile item is authoritative.
                'is_required' => false,
                'display_order' => $index,
            ]);
            $profileItems[] = WorkflowProfileItem::factory()->create([
                'workflow_profile_id' => $profile->id,
                'workflow_item_id' => $item->id,
                'sort_order' => $index,
                'is_required' => true,
            ]);
        }

        $hash = app(WorkflowRunDefinitionService::class)
            ->forProfile($asset, $profile)['readiness_context_hash'];

        return [$asset, $profile, $profileItems, $hash];
    }

    private function createWorkflowRun(
        Asset $asset,
        WorkflowProfile $profile,
        ?string $hash,
        mixed $finishedAt = false
    ): TestRun {
        return TestRun::factory()->create([
            'asset_id' => $asset->id,
            'model_number_id' => $asset->model_number_id,
            'workflow_profile_id' => $profile->id,
            'readiness_context_hash' => $hash,
            'started_at' => now()->subMinute(),
            'finished_at' => $finishedAt === false ? now() : $finishedAt,
        ]);
    }

    private function createWorkflowResult(TestRun $run, WorkflowProfileItem $profileItem, string $status): TestResult
    {
        return TestResult::factory()->create([
            'workflow_run_id' => $run->id,
            'workflow_item_id' => $profileItem->workflow_item_id,
            'workflow_profile_item_id' => $profileItem->id,
            'status' => $status,
            // The current profile item, not this snapshot, controls readiness.
            'is_required' => false,
        ]);
    }
}
