<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\ComponentDefinition;
use App\Models\ComponentEvent;
use App\Models\ComponentInstance;
use App\Models\TestAudit;
use App\Models\TestResult;
use App\Models\TestType;
use App\Models\WorkflowLegacyAttestation;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tells whether a check that was answered earlier still says something about
 * the device as it is now.
 *
 * An answer stops counting only when the device changed in a way that concerns
 * that one step: a part that belongs to the step was taken out or put in, or
 * the value it was answered for became a different one. Wording, order, labels,
 * catalogue edits and the registered condition of a part never cancel finished
 * work.
 *
 * To see which parts moved, every answer keeps the ids of the parts that made
 * the device differ from its original state at that moment: original parts that
 * were out and other parts that were in. The difference between two of those
 * lists is exactly what moved in between, and putting the same part back makes
 * them equal again. Answers from before those lists existed are compared with
 * the recorded part movements instead.
 *
 * One instance describes one device at one moment. Do not keep it around.
 */
class WorkflowCheckValidity
{
    public const CHANGED_COMPONENT = 'component_changed';
    public const CHANGED_VALUE = 'value_changed';
    public const CHANGED_MODEL_NUMBER = 'model_number_changed';

    /** Events that put a part into a device or take it out. */
    private const MOVE_EVENTS = [
        'created',
        'extracted',
        'installed',
        'removed_to_tray',
        'moved_to_stock',
        'moved_with_parent',
        'marked_destruction_pending',
        'destroyed_recycled',
    ];

    /** @var array{missing: array<int, int>, added: array<int, int>}|null */
    private ?array $deviations = null;

    /** @var Collection<int, ComponentEvent>|null */
    private ?Collection $moves = null;

    /** @var array<int, Collection<int|string, mixed>> */
    private array $answerTimes = [];

    /** @var array<int, array{definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>}> */
    private array $componentLinks = [];

    public function __construct(private readonly Asset $asset)
    {
    }

    /**
     * Ids of the parts that make this device differ from its original state.
     *
     * @return array<int, int>
     */
    public function snapshot(): array
    {
        $ids = array_merge(...array_values($this->deviations()));
        sort($ids);

        return $ids;
    }

    /**
     * Whether an original part that this step is about is out of the device.
     */
    public function missesPartOf(TestType $item): bool
    {
        return $this->anyBelongsTo($this->deviations()['missing'], $item);
    }

    /**
     * Why an answered check no longer counts, or null when it still does.
     */
    public function resultChange(TestResult $result, TestType $item, ?string $expectedValue): ?string
    {
        $moved = $result->component_snapshot === null
            ? $this->movedSince($this->answeredAt($result))
            : $this->movedSinceSnapshot($result->component_snapshot);

        return $this->changeFor($item, $moved, $result->expected_value, $expectedValue);
    }

    /**
     * Why accepted work from before Snipe-IT no longer counts, or null.
     */
    public function attestationChange(
        WorkflowLegacyAttestation $attestation,
        TestType $item,
        ?string $expectedValue
    ): ?string {
        if ((int) $attestation->model_number_id !== (int) $this->asset->getAttribute('model_number_id')) {
            return self::CHANGED_MODEL_NUMBER;
        }

        $moved = $attestation->component_snapshot === null
            ? $this->movedSince($attestation->accepted_at ?? $attestation->created_at)
            : $this->movedSinceSnapshot($attestation->component_snapshot);

        return $this->changeFor($item, $moved, $attestation->expected_value, $expectedValue);
    }

    /**
     * Original parts that are out and other parts that are in.
     *
     * @return array{missing: array<int, int>, added: array<int, int>}
     */
    private function deviations(): array
    {
        if ($this->deviations !== null) {
            return $this->deviations;
        }

        // Company scoping and soft deletes must not influence what counts, or
        // the answer would depend on who is looking.
        $components = $this->asset->exists
            ? ComponentInstance::withoutGlobalScopes()
                ->where(fn ($query) => $query
                    ->where('current_asset_id', $this->asset->id)
                    ->orWhere('source_asset_id', $this->asset->id))
                ->get()
            : collect();
        $ids = fn (Collection $parts): array => $parts->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        return $this->deviations = [
            'missing' => $ids($components->filter(fn (ComponentInstance $component): bool =>
                $this->isOriginalPart($component) && ! $this->isInside($component))),
            'added' => $ids($components->filter(fn (ComponentInstance $component): bool =>
                ! $this->isOriginalPart($component) && $this->isInside($component))),
        ];
    }

    /**
     * @param array<int, int> $movedComponentIds
     */
    private function changeFor(
        TestType $item,
        array $movedComponentIds,
        ?string $recordedValue,
        ?string $expectedValue
    ): ?string {
        if ($this->anyBelongsTo($movedComponentIds, $item)) {
            return self::CHANGED_COMPONENT;
        }

        // Filling in a specification that was still empty contradicts nothing.
        return (string) $recordedValue !== '' && (string) $recordedValue !== (string) $expectedValue
            ? self::CHANGED_VALUE
            : null;
    }

    /**
     * @param array<int, int|string> $snapshot
     * @return array<int, int>
     */
    private function movedSinceSnapshot(array $snapshot): array
    {
        $then = array_map('intval', $snapshot);
        $now = $this->snapshot();

        return array_values(array_merge(array_diff($then, $now), array_diff($now, $then)));
    }

    /**
     * Parts that were inside at the given time and are out now, or the other
     * way round.
     *
     * @return array<int, int>
     */
    private function movedSince(CarbonInterface $since): array
    {
        $this->moves ??= ComponentEvent::query()
            ->whereIn('event_type', self::MOVE_EVENTS)
            ->where(fn ($query) => $query
                ->where('from_asset_id', $this->asset->id)
                ->orWhere('to_asset_id', $this->asset->id))
            ->with(['componentInstance' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('id')
            ->get();

        return $this->moves
            ->filter(fn (ComponentEvent $event): bool => $event->created_at > $since)
            ->groupBy('component_instance_id')
            ->filter(function (Collection $events): bool {
                /** @var ComponentEvent $first */
                $first = $events->first();
                $wasInside = (int) $first->from_asset_id === (int) $this->asset->id
                    // Registering an original part in place moves nothing.
                    || ($first->event_type === 'created'
                        && $first->componentInstance
                        && $this->isOriginalPart($first->componentInstance));
                $isInside = (int) $events->last()->to_asset_id === (int) $this->asset->id;

                return $wasInside !== $isInside;
            })
            ->keys()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    private function answeredAt(TestResult $result): CarbonInterface
    {
        $runId = (int) $result->workflow_run_id;
        $this->answerTimes[$runId] ??= TestAudit::query()
            ->where('auditable_type', TestResult::class)
            ->where('field', 'status')
            ->whereIn('auditable_id', TestResult::query()->where('workflow_run_id', $runId)->select('id'))
            ->groupBy('auditable_id')
            ->selectRaw('auditable_id, MAX(created_at) as answered_at')
            ->pluck('answered_at', 'auditable_id');

        $answeredAt = $this->answerTimes[$runId]->get($result->id);

        return $answeredAt !== null
            ? Carbon::parse($answeredAt)
            : ($result->created_at ?? Carbon::createFromTimestamp(0));
    }

    /**
     * @param array<int, int> $componentIds
     */
    private function anyBelongsTo(array $componentIds, TestType $item): bool
    {
        if ($componentIds === []) {
            return false;
        }

        $definitionIds = $item->componentDefinitions->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $categoryIds = $item->componentCategories->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $attributeId = (int) $item->attribute_definition_id;

        if ($definitionIds === [] && $categoryIds === [] && $attributeId === 0) {
            return false;
        }

        foreach ($componentIds as $componentId) {
            $links = $this->linksOf($componentId);

            if (array_intersect($links['definitions'], $definitionIds) !== []
                || array_intersect($links['categories'], $categoryIds) !== []
                || in_array($attributeId, $links['attributes'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a part is and which specifications of the device it determines,
     * including the parts that normally come inside it: a replaced display also
     * replaced the webcam in its lid.
     *
     * @return array{definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>}
     */
    private function linksOf(int $componentId): array
    {
        if (isset($this->componentLinks[$componentId])) {
            return $this->componentLinks[$componentId];
        }

        $component = ComponentInstance::withoutGlobalScopes()
            ->with('instanceAttributes')
            ->find($componentId);
        $definition = $component?->component_definition_id
            ? ComponentDefinition::withTrashed()
                ->with(['attributeContributions', 'subcomponentTemplates.childComponentDefinition.attributeContributions'])
                ->find($component->component_definition_id)
            : null;
        $definitions = collect([$definition])
            ->concat($definition?->subcomponentTemplates->pluck('childComponentDefinition') ?? [])
            ->filter();

        return $this->componentLinks[$componentId] = [
            'definitions' => $definitions->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'categories' => $definitions->pluck('category_id')->filter()->map(fn ($id): int => (int) $id)->all(),
            'attributes' => $definitions
                ->flatMap(fn (ComponentDefinition $part) => $part->attributeContributions)
                ->concat($component?->instanceAttributes ?? [])
                ->filter(fn ($attribute): bool => (bool) $attribute->resolves_to_spec)
                ->map(fn ($attribute): int => (int) $attribute->attribute_definition_id)
                ->unique()
                ->values()
                ->all(),
        ];
    }

    /**
     * A part that was in this device before anyone registered it separately.
     */
    private function isOriginalPart(ComponentInstance $component): bool
    {
        return (int) $component->source_asset_id === (int) $this->asset->id
            && in_array($component->source_type, [
                ComponentInstance::SOURCE_EXPECTED_BASELINE,
                ComponentInstance::SOURCE_EXTRACTED,
            ], true);
    }

    private function isInside(ComponentInstance $component): bool
    {
        return $component->deleted_at === null
            && (int) $component->current_asset_id === (int) $this->asset->id
            && $component->effectiveLifecycleStatus() === ComponentInstance::LIFECYCLE_ATTACHED;
    }
}
