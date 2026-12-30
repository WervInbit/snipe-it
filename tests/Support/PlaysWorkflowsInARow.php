<?php

namespace Tests\Support;

use App\Helpers\Helper;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentEvent;
use App\Models\ComponentInstance;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowProgressionService;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Six workflows in a row that wait for each other, as on production, and what
 * people do with them and see of them.
 */
trait PlaysWorkflowsInARow
{
    use SwapsComponents;

    protected const NAMES = [
        'wipe' => 'Laptop wipen',
        'windows' => 'Windows installeren en updaten',
        'diagnostics' => 'Standard Diagnostics',
        'cleaning' => 'Cleaning',
        'presale' => 'Pre-Sale Check',
        'shipping' => 'Shipping Laptop',
    ];

    protected User $supervisor;

    /** @var array<string, Category> */
    protected array $categories = [];

    /** @var array<string, ModelNumberComponentTemplate> */
    protected array $originals = [];

    protected AttributeDefinition $storage;

    /** @var array<string, WorkflowProfile> */
    protected array $workflows = [];

    /** @var array<string, WorkflowProfileItem> */
    protected array $steps = [];

    protected function setUpWorkflows(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->refurbisher = $this->userInRole('Refurbisher');
        $this->supervisor = $this->userInRole('Supervisor');

        $category = Category::factory()->create();
        $this->storage = AttributeDefinition::create([
            'key' => 'storage_'.Str::random(6),
            'label' => 'Opslag',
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

        foreach (['battery' => 'Battery', 'display' => 'Display'] as $key => $name) {
            $this->categories[$key] = Category::factory()->forComponents()->create(['name' => $name]);
            $this->originals[$key] = ModelNumberComponentTemplate::factory()->create([
                'model_number_id' => $modelNumber->id,
                'component_definition_id' => ComponentDefinition::factory()
                    ->create(['category_id' => $this->categories[$key]->id])->id,
                'expected_name' => $name,
            ]);
        }

        $this->asset = Asset::factory()->create([
            'model_id' => $model->id,
            'model_number_id' => $modelNumber->id,
        ]);

        $previous = null;
        foreach (self::NAMES as $key => $name) {
            $this->workflows[$key] = WorkflowProfile::factory()->create([
                'name' => $name,
                'is_default' => true,
                'blocks_sale_readiness' => $key !== 'shipping',
                'display_order' => count($this->workflows) + 1,
            ]);
            $this->workflows[$key]->prerequisites()->sync($previous ? [$previous->id] : []);
            $previous = $this->workflows[$key];
        }

        $this->steps = [
            'wiped' => $this->addStep($this->workflows['wipe'], 'Schijf gewist'),
            'updated' => $this->addStep($this->workflows['windows'], 'Windows bijgewerkt'),
            'battery' => $this->addComponentStep($this->workflows['diagnostics'], 'Batterij', $this->categories['battery']),
            'display' => $this->addComponentStep($this->workflows['diagnostics'], 'Scherm', $this->categories['display']),
            'keyboard' => $this->addStep($this->workflows['diagnostics'], 'Toetsenbord'),
            'storage' => $this->addStep($this->workflows['diagnostics'], 'Opslag', [
                'attribute_definition_id' => $this->storage->id,
            ]),
            'clean' => $this->addStep($this->workflows['cleaning'], 'Behuizing schoon'),
            'sticker' => $this->addStep($this->workflows['presale'], 'Sticker'),
            'final' => $this->addStep($this->workflows['presale'], 'Eindcontrole'),
            'packed' => $this->addStep($this->workflows['shipping'], 'Verpakt'),
        ];
    }

    /**
     * @return array<string, TestRun>
     */
    protected function finishUpTo(string $last): array
    {
        $runs = [];

        foreach ($this->workflows as $key => $workflow) {
            $runs[$key] = $this->finishWorkflow($workflow);

            if ($key === $last) {
                break;
            }
        }

        return $runs;
    }

    /**
     * Replace the original component by another one.
     */
    protected function swapOriginal(string $kind): ComponentInstance
    {
        $this->takeOriginalOut($this->originals[$kind]);

        return $this->placeNew($this->categories[$kind]);
    }

    /**
     * @return array<string, string>
     */
    protected function unknownCondition(): array
    {
        return [
            'condition_code' => ComponentInstance::CONDITION_UNKNOWN,
            'condition_status' => ComponentInstance::CONDITION_STATUS_NEEDS_ATTENTION,
        ];
    }

    protected function startCheck(?User $user = null): TestRun
    {
        $this->travel(1)->minutes();
        $response = $this->actingAs($user ?? $this->refurbisher)
            ->post(route('test-runs.component-check', $this->asset))
            ->assertSessionMissing('warning')
            ->assertRedirect();
        $run = TestRun::query()->componentChecks()->latest('id')->firstOrFail();
        $response->assertRedirect(route('test-results.active', ['asset' => $this->asset->id, 'run' => $run->id]));

        return $run;
    }

    protected function answerStep(TestRun $run, string $step, string $status): void
    {
        $this->travel(1)->minutes();
        $this->answerLine($run, $run->results()
            ->whereNull('replaced_at')
            ->whereHas('type', fn ($query) => $query->where('name', $step))
            ->sole(), $status);
    }

    /**
     * @return array<int, string>
     */
    protected function linesIn(TestRun $run): array
    {
        return $run->results()->with('type')->get()->pluck('type.name')->all();
    }

    protected function tryToStart(string $workflow): TestResponse
    {
        return $this->actingAs($this->refurbisher)
            ->post(route('test-runs.store', $this->asset), [
                'workflow_profile_id' => $this->workflows[$workflow]->id,
            ]);
    }

    protected function devicePage(User $user): TestResponse
    {
        return $this->actingAs($user)->get(route('hardware.show', $this->asset))->assertOk();
    }

    /**
     * The workflow list from top to bottom: name, state and what it waits for.
     *
     * @return array<int, string>
     */
    protected function listOnScreen(): array
    {
        $overview = $this->overview();
        $checks = $overview['component_checks']->groupBy(
            fn (array $check): int => (int) $check['after_profile_id']
        );
        $line = fn (string $name, string $state, iterable $waitsFor = []): string => $name.': '.$state
            .(collect($waitsFor)->isEmpty() ? '' : ', waits for '.collect($waitsFor)->implode(' and '));
        $checkLines = fn (int $profileId) => $checks->get($profileId, collect())
            ->map(fn (array $check): string => $line($check['title'], $check['state']));

        return $checkLines(0)
            ->concat($overview['workflows']->flatMap(fn (array $row) => collect([
                $line(
                    $row['profile']->name,
                    $row['state'],
                    $row['state'] === WorkflowProgressionService::STATE_NOT_STARTED
                        ? $row['blockers']->pluck('profile_name')
                        : []
                ),
            ])->concat($checkLines((int) $row['profile']->id))))
            ->values()
            ->all();
    }

    /**
     * Everything that was recorded in these lists.
     *
     * @param array<string, TestRun> $runs
     * @return array<int, array<string, mixed>>
     */
    protected function recordedWork(array $runs): array
    {
        return collect($runs)->map(fn (TestRun $run): array => [
            'finished_at' => (string) $run->fresh()->finished_at,
            'passed_at' => (string) $run->fresh()->passed_at,
            'finished_steps' => $run->fresh()->finished_steps,
            'lines' => $run->results()->get()->map(fn (TestResult $line): array => $line->only([
                'id', 'status', 'note', 'expected_value', 'replaced_at', 'updated_at',
            ]))->map(fn (array $line): array => array_map('strval', $line))->all(),
        ])->values()->all();
    }

    /**
     * What the device list and the sale window say about open checks.
     *
     * @param array<int, string> $steps
     * @param array<int, string> $workflows Workflows that were not done yet.
     */
    protected function assertNotReadyFor(array $steps, array $workflows = []): void
    {
        $this->refreshList();
        $this->assertListSaysReady(false);
        $summary = $this->asset->fresh()->latestTestIssueSummary();

        $this->assertSame($workflows, $summary['missing_profiles']->all());
        $this->assertSame(
            $steps,
            $summary['failed']->concat($summary['incomplete'])
                ->filter(fn (string $label): bool => str_contains($label, trans('tests.component_check')))
                ->values()
                ->all()
        );
        $this->assertStringNotContainsString(
            'Standard Diagnostics',
            $summary['failed']->concat($summary['incomplete'])->implode(' ')
        );
    }

    /**
     * When the last component was placed or taken out.
     */
    protected function movedAt(string $type = 'datetime'): string
    {
        $event = ComponentEvent::query()
            ->whereIn('event_type', ['installed', 'removed_to_tray', 'extracted', 'created'])
            ->latest('id')
            ->firstOrFail();

        return (string) Helper::getFormattedDateObject($event->created_at, $type, false);
    }

    /**
     * The day of that, as it stands below the name of a check.
     */
    protected function movedOn(): string
    {
        return $this->movedAt('date');
    }
}
