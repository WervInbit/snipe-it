<?php

namespace Tests\Support;

use App\Models\Asset;
use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentInstance;
use App\Models\Group;
use App\Models\ModelNumberComponentTemplate;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestType;
use App\Models\User;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowItemEvidenceService;
use App\Services\WorkflowProgressionService;
use Database\Seeders\ProductionPermissionGroupSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Plays what people do on the website with the checks and components of one
 * device: fill in a list, take a component out, place another one.
 */
trait SwapsComponents
{
    protected Asset $asset;

    /** Whoever does the work. */
    protected User $refurbisher;

    protected function userInRole(string $role): User
    {
        if (! Group::query()->where('name', $role)->exists()) {
            $this->seed(ProductionPermissionGroupSeeder::class);
        }

        $user = User::factory()->create(['permissions' => '{}']);
        $user->groups()->attach(Group::query()->where('name', $role)->firstOrFail());

        return $user->fresh();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    protected function addStep(
        WorkflowProfile $profile,
        string $name,
        array $attributes = [],
        bool $required = true
    ): WorkflowProfileItem {
        $item = TestType::factory()->create($attributes + ['name' => $name, 'applies_to_all' => true]);

        return $this->addExistingStep($profile, $item, $required);
    }

    /**
     * A step that only applies to devices with a component of this category,
     * like the real battery step.
     */
    protected function addComponentStep(
        WorkflowProfile $profile,
        string $name,
        Category $category,
        bool $required = true
    ): WorkflowProfileItem {
        $step = $this->addStep($profile, $name, ['applies_to_all' => false], $required);
        $step->item->componentCategories()->sync([$category->id]);

        return $step;
    }

    protected function addExistingStep(WorkflowProfile $profile, TestType $item, bool $required = true): WorkflowProfileItem
    {
        return WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $profile->id,
            'workflow_item_id' => $item->id,
            'sort_order' => $profile->items()->count(),
            'is_required' => $required,
        ]);
    }

    protected function startWorkflow(WorkflowProfile $profile): TestRun
    {
        $this->actingAs($this->refurbisher)
            ->post(route('test-runs.store', $this->asset), ['workflow_profile_id' => $profile->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return TestRun::query()
            ->where('asset_id', $this->asset->id)
            ->where('workflow_profile_id', $profile->id)
            ->latest('id')
            ->firstOrFail();
    }

    protected function finishWorkflow(WorkflowProfile $profile): TestRun
    {
        $this->travel(1)->minutes();
        $run = $this->startWorkflow($profile);

        foreach ($run->results()->orderBy('sort_order')->get() as $line) {
            $this->answerLine($run, $line, TestResult::STATUS_PASS);
        }

        $this->assertNotNull($run->fresh()->finished_at, $profile->name.' is not finished.');

        return $run->fresh();
    }

    /**
     * Fill in the open line of a step.
     */
    protected function answer(TestRun $run, WorkflowProfileItem $step, string $status): void
    {
        $this->answerLine($run, $this->lineOf($run, $step), $status);
    }

    protected function answerLine(TestRun $run, TestResult $line, string $status): void
    {
        $this->saveLine($run, $line, ['status' => $status])
            ->assertOk()
            ->assertJsonPath('status', $status)
            ->assertJsonPath('saved', true);
    }

    /**
     * @param array<string, mixed> $fields
     */
    protected function saveLine(TestRun $run, TestResult $line, array $fields): TestResponse
    {
        return $this->actingAs($this->refurbisher)
            ->postJson(route('test-results.partial-update', [$this->asset, $run, $line]), $fields);
    }

    /**
     * The line that is filled in now, and not one about a component that was
     * replaced.
     */
    protected function lineOf(TestRun $run, WorkflowProfileItem $step): TestResult
    {
        return $run->results()
            ->where('workflow_item_id', $step->workflow_item_id)
            ->whereNull('replaced_at')
            ->sole();
    }

    protected function openList(TestRun $run, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->refurbisher)
            ->get(route('test-results.active', [$this->asset, 'run' => $run->id]));
    }

    /**
     * Take out a component that came with the device and has no record yet.
     */
    protected function takeOriginalOut(ModelNumberComponentTemplate $template): ComponentInstance
    {
        $this->travel(1)->minutes();
        $this->actingAs($this->refurbisher)
            ->post(route('hardware.components.expected.tray', [$this->asset, $template]))
            ->assertRedirect()
            ->assertSessionHas('success');

        return ComponentInstance::query()->latest('id')->firstOrFail();
    }

    protected function takeOut(ComponentInstance $component): void
    {
        $this->travel(1)->minutes();
        $this->actingAs($this->refurbisher)
            ->post(route('components.remove_to_tray', $component))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    /**
     * Another component of the same kind, not the same product.
     *
     * @param array<string, mixed> $attributes
     */
    protected function newComponent(Category $category, array $attributes = []): ComponentInstance
    {
        return ComponentInstance::factory()->inTray($this->refurbisher)->create($attributes + [
            'component_definition_id' => ComponentDefinition::factory()->create(['category_id' => $category->id])->id,
        ]);
    }

    protected function place(ComponentInstance $component): TestResponse
    {
        $this->travel(1)->minutes();
        $response = $this->actingAs($this->refurbisher)
            ->post(route('hardware.components.install', $this->asset), [
                'component_id' => $component->id,
                'condition_warning_confirmed' => '1',
                'lifecycle_warning_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame($this->asset->id, $component->fresh()->current_asset_id);

        return $response;
    }

    protected function placeNew(Category $category): ComponentInstance
    {
        $component = $this->newComponent($category);
        $this->place($component);

        return $component;
    }

    /**
     * Place a component that is not in the catalogue: "Custom Component" with
     * only a name.
     */
    protected function placeCustom(string $name): ComponentInstance
    {
        $this->travel(1)->minutes();
        $this->actingAs($this->refurbisher)
            ->post(route('hardware.components.register', $this->asset), [
                'creation_mode' => 'custom',
                'display_name' => $name,
                'condition_code' => ComponentInstance::CONDITION_UNKNOWN,
                'condition_warning_confirmed' => '1',
                'lifecycle_warning_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        return ComponentInstance::query()->where('display_name', $name)->sole();
    }

    /**
     * @return array<int, string> The open points about checks that the sale window listed.
     */
    protected function changeStatus(string $stage, ?User $user = null): array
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
        $this->actingAs($user ?? User::factory()->superuser()->create());

        $guard = $this->patchJson(route('hardware.status.update', $this->asset), $payload)
            ->assertStatus(409)
            ->json('guard');
        $this->patchJson(route('hardware.status.update', $this->asset), $payload + [
            'status_confirmation_hash' => $guard['confirmation_hash'],
        ])->assertOk();
        $this->assertSame($status->id, $this->asset->fresh()->status_id);

        return $guard['workflow_issues'];
    }

    /**
     * What the server does every minute.
     */
    protected function refreshList(): void
    {
        $this->assertSame(0, Artisan::call('workflow:refresh-readiness-cache', ['--stale' => true]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function overview(): array
    {
        return app(WorkflowProgressionService::class)->overview($this->asset->fresh());
    }

    /**
     * @return array<string, mixed>
     */
    protected function rowOf(WorkflowProfile $profile): array
    {
        return app(WorkflowProgressionService::class)->forProfile($this->asset->fresh(), $profile);
    }

    /**
     * @return array<string, string>
     */
    protected function statesOf(WorkflowProfile $profile): array
    {
        return app(WorkflowItemEvidenceService::class)
            ->forProfile($this->asset->fresh(), $profile->fresh())['entries']
            ->mapWithKeys(fn (array $entry): array => [$entry['item']->name => $entry['state']])
            ->all();
    }

    protected function assertListSaysReady(bool $ready): void
    {
        $this->assertSame($ready, (bool) $this->asset->fresh()->tests_completed_ok);
    }
}
