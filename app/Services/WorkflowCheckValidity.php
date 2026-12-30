<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\ComponentDefinition;
use App\Models\ComponentEvent;
use App\Models\ComponentExpectedSubcomponentState;
use App\Models\ComponentInstance;
use App\Models\TestAudit;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestType;
use App\Models\WorkflowLegacyAttestation;
use App\Services\Components\AssetComponentRosterRow;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tells whether a check that was answered earlier still says something about
 * the device as it is now.
 *
 * An answer is about an earlier state only when the device changed in a way that
 * concerns that one step: a part that belongs to the step was taken out or put
 * in, or the value it was answered for became a different one. Wording, order,
 * labels, catalogue edits and the registered condition of a part never matter.
 *
 * This class only reports the difference. What was finished stays finished, see
 * WorkflowItemEvidenceService and PostSwapCheckResolver.
 *
 * To see which parts moved, every answer keeps the ids of the parts that made
 * the device differ from its original state at that moment: original parts that
 * were out and other parts that were in. The difference between two of those
 * lists is exactly what moved in between, and putting the same part back makes
 * them equal again. Answers from before those lists existed are compared with
 * the recorded part movements instead.
 *
 * The catalogue says which parts belong to a step. It can't say that of a part
 * that was registered with only a name. Such a part can have taken the place of
 * the part of a step, so every answer also keeps for which of them it was given:
 * its stand-ins. For an answer without that list they are worked out from what
 * was in the device at that moment.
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

    /** @var Collection<int, ComponentInstance>|null */
    private ?Collection $components = null;

    /** @var array<int, int>|null */
    private ?array $insideIds = null;

    /** @var array{missing: array<int, int>, added: array<int, int>}|null */
    private ?array $deviations = null;

    /** @var Collection<int, ComponentEvent>|null */
    private ?Collection $moves = null;

    /** @var array<int, Collection<int|string, mixed>> */
    private array $answerTimes = [];

    /** @var array<int, array{kind: int|null, definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>}> */
    private array $componentLinks = [];

    /** @var array<int, ComponentInstance|null> */
    private array $otherComponents = [];

    /** @var array<int, ComponentDefinition|null> */
    private array $definitions = [];

    /** @var array<int, bool> */
    private array $stepsWithPart = [];

    /** @var Collection<int, TestResult>|null */
    private ?Collection $answersWithStandIns = null;

    /** @var Collection<int, array<int, int>>|null */
    private ?Collection $definitionsOfSteps = null;

    /**
     * @param Collection<int, AssetComponentRosterRow> $rosterRows What is in the device now.
     */
    public function __construct(
        private readonly Asset $asset,
        private readonly Collection $rosterRows
    ) {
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
     * The parts that an answer given now is about, although nothing links them
     * to its step.
     *
     * @param Collection<int, WorkflowCheckChange> $changes What happened since each earlier answer of the step.
     * @return array<int, int>
     */
    public function standInsNow(TestType $item, Collection $changes): array
    {
        return $changes->isEmpty()
            ? $this->standInsBefore($item, [])
            : $changes
                ->flatMap(fn (WorkflowCheckChange $change): array => $change->standIns)
                ->unique()
                ->values()
                ->all();
    }

    /**
     * Whether the part that this step was done for is out, and nothing that is
     * known to belong to the step is inside.
     *
     * @param Collection<int, WorkflowCheckChange> $changes What happened since each answer of the step.
     */
    public function componentIsOut(TestType $item, Collection $changes): bool
    {
        return ! $this->hasPartInside($item)
            && ($this->belongingTo($item, $this->deviations()['missing']) !== []
                || array_diff($this->movedIn($changes), $this->insideIds()) !== []);
    }

    /**
     * Whether nothing took the place of that part yet, so there is nothing to
     * check.
     *
     * @param Collection<int, WorkflowCheckChange> $changes What happened since each answer of the step.
     */
    public function componentIsMissing(TestType $item, Collection $changes): bool
    {
        return $changes->every(fn (WorkflowCheckChange $change): bool => $change->standIns === [])
            && array_intersect($this->movedIn($changes), $this->insideIds()) === []
            && $this->componentIsOut($item, $changes);
    }

    /**
     * The names of the parts that are inside now without the catalogue telling
     * that they belong to this step.
     *
     * @param array<int, int> $componentIds
     * @return array<int, string>
     */
    public function namesOfUnlinked(TestType $item, array $componentIds): array
    {
        $inside = array_intersect($componentIds, $this->insideIds());

        return array_values(array_map(
            fn (int $componentId): string => (string) $this->component($componentId)?->display_name,
            array_diff($inside, $this->belongingTo($item, $inside))
        ));
    }

    /**
     * The parts that the catalogue links to this step.
     *
     * @param array<int, int> $componentIds
     * @return array<int, int>
     */
    public function belongingTo(TestType $item, array $componentIds): array
    {
        return array_values(array_filter(
            $componentIds,
            fn (int $componentId): bool => $this->belongsTo($this->linksOf($componentId), $item)
        ));
    }

    /**
     * Which of these parts an answer was about for certain: the ones that belong
     * to the step, and another one when it was the only possibility.
     *
     * @param array<int, int> $componentIds
     * @return array<int, int>
     */
    public function checkedParts(TestType $item, array $componentIds, ?TestResult $answer): array
    {
        $standIns = $answer?->stand_in_components ?? [];

        return [
            ...$this->belongingTo($item, $componentIds),
            ...(count($standIns) === 1 ? array_intersect($standIns, $componentIds) : []),
        ];
    }

    /**
     * Parts of this step that are inside now and were placed after a moment.
     *
     * @return array<int, int>
     */
    public function placedSince(TestType $item, CarbonInterface $since): array
    {
        return $this->belongingTo($item, array_intersect($this->movedSince($since), $this->insideIds()));
    }

    /**
     * When the last of these parts that is inside now was placed.
     *
     * @param array<int, int> $componentIds
     */
    public function placedAt(array $componentIds): ?CarbonInterface
    {
        return $this->lastMove(array_intersect($componentIds, $this->insideIds()), 'to_asset_id')?->created_at;
    }

    /**
     * When the last of these parts that is out now was taken out.
     *
     * @param array<int, int> $componentIds
     */
    public function removedAt(array $componentIds): ?CarbonInterface
    {
        return $this->lastMove(array_diff($componentIds, $this->insideIds()), 'from_asset_id')?->created_at;
    }

    /**
     * Since when nothing of this step is inside. Other parts can have come and
     * gone after the one that was checked.
     *
     * @param array<int, int> $componentIds
     */
    public function missingSince(array $componentIds, TestType $item): ?CarbonInterface
    {
        $moved = $this->moves()->pluck('component_instance_id')->map(fn ($id): int => (int) $id)->unique()->all();
        $standIns = $this->answersWithStandIns()
            ->filter(fn (TestResult $answer): bool => (int) $answer->workflow_item_id === (int) $item->id)
            ->flatMap(fn (TestResult $answer): array => $answer->stand_in_components)
            ->all();

        return $this->removedAt([...$componentIds, ...$this->belongingTo($item, $moved), ...$standIns]);
    }

    /**
     * When the part of this step that is out now got a successor: the first one
     * that was placed after it left, or the moment it left when the other part
     * was already in.
     *
     * @param array<int, int> $componentIds
     */
    public function replacedAt(array $componentIds, TestType $item): ?CarbonInterface
    {
        $removal = $this->lastMove(array_diff($componentIds, $this->insideIds()), 'from_asset_id');
        $successor = $removal
            ? $this->moves()->first(fn (ComponentEvent $event): bool => $event->id > $removal->id
                && $this->isMove($event, 'to_asset_id')
                && $this->belongingTo($item, [(int) $event->component_instance_id]) !== [])
            : null;

        return ($successor ?? $removal)?->created_at;
    }

    /**
     * Which line of a step says something about the device as it is now.
     *
     * A list holds one line per step. When the part of an answered step is
     * replaced, that line stays, marked as replaced, and a new one is added. So
     * more than one line without that mark means the list is damaged.
     *
     * @param Collection<int, TestResult> $lines
     * @return array{line: ?TestResult, change: ?WorkflowCheckChange, conflict: bool}
     */
    public function lineThatCounts(
        Collection $lines,
        TestType $item,
        ?string $expectedValue,
        bool $ignoreValues = false
    ): array {
        $unmarked = $lines->whereNull('replaced_at')->values();

        if ($unmarked->count() > 1) {
            return ['line' => null, 'change' => null, 'conflict' => true];
        }

        /** @var TestResult|null $line */
        $line = $unmarked->first();
        $change = $line ? $this->resultChange($line, $item, $expectedValue, $ignoreValues) : null;

        if ($line === null || $line->status === TestResult::STATUS_NVT || $change !== null) {
            // The part of an earlier answer can be back in the device.
            $earlier = $lines
                ->whereNotNull('replaced_at')
                ->where('status', '!=', TestResult::STATUS_NVT)
                ->sortBy('id')
                ->last(fn (TestResult $result): bool =>
                    $this->resultChange($result, $item, $expectedValue, $ignoreValues) === null);

            if ($earlier) {
                return ['line' => $earlier, 'change' => null, 'conflict' => false];
            }
        }

        return ['line' => $line, 'change' => $change, 'conflict' => false];
    }

    /**
     * What changed for an answered check, or null when it is about the device
     * as it is now. A check without an answer has nothing to compare.
     */
    public function resultChange(
        TestResult $result,
        TestType $item,
        ?string $expectedValue,
        bool $ignoreValues = false
    ): ?WorkflowCheckChange {
        if ($result->status === TestResult::STATUS_NVT) {
            return null;
        }

        $moved = $result->component_snapshot === null
            ? $this->movedSince($this->answeredAt($result))
            : $this->movedSinceSnapshot($result->component_snapshot);

        return $this->changeFor(
            $item,
            $moved,
            $result->stand_in_components,
            $result->expected_value,
            $expectedValue,
            $ignoreValues
        );
    }

    /**
     * What changed for accepted work from before Snipe-IT, or null.
     */
    public function attestationChange(
        WorkflowLegacyAttestation $attestation,
        TestType $item,
        ?string $expectedValue,
        bool $ignoreValues = false
    ): ?WorkflowCheckChange {
        if ((int) $attestation->model_number_id !== (int) $this->asset->getAttribute('model_number_id')) {
            return new WorkflowCheckChange(self::CHANGED_MODEL_NUMBER);
        }

        $moved = $attestation->component_snapshot === null
            ? $this->movedSince($attestation->accepted_at ?? $attestation->created_at)
            : $this->movedSinceSnapshot($attestation->component_snapshot);

        return $this->changeFor($item, $moved, null, $attestation->expected_value, $expectedValue, $ignoreValues);
    }

    /**
     * Every part that is in this device or came from it.
     *
     * @return Collection<int, ComponentInstance>
     */
    private function components(): Collection
    {
        // Company scoping and soft deletes must not influence what counts, or
        // the answer would depend on who is looking.
        return $this->components ??= $this->asset->exists
            ? ComponentInstance::withoutGlobalScopes()
                ->where(fn ($query) => $query
                    ->where('current_asset_id', $this->asset->id)
                    ->orWhere('source_asset_id', $this->asset->id))
                ->with(['instanceAttributes', 'expectedSubcomponentStates'])
                ->get()
                ->keyBy('id')
            : collect();
    }

    /**
     * Any part, also one that was only in this device for a while.
     */
    private function component(int $componentId): ?ComponentInstance
    {
        return $this->components()->get($componentId)
            ?? $this->otherComponents[$componentId] ??= ComponentInstance::withoutGlobalScopes()
                ->with(['instanceAttributes', 'expectedSubcomponentStates'])
                ->find($componentId);
    }

    /**
     * @return array<int, int>
     */
    private function insideIds(): array
    {
        return $this->insideIds ??= $this->components()
            ->filter(fn (ComponentInstance $component): bool => $this->isInside($component))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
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

        $components = $this->components();
        $ids = fn (Collection $parts): array => $parts->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        return $this->deviations = [
            'missing' => $ids($components->filter(fn (ComponentInstance $component): bool =>
                $this->isOriginalPart($component) && ! $this->isInside($component))),
            'added' => $ids($components->filter(fn (ComponentInstance $component): bool =>
                ! $this->isOriginalPart($component) && $this->isInside($component))),
        ];
    }

    /**
     * @param array<int, int> $moved
     * @param array<int, int>|null $standIns The ones that were recorded with the answer.
     */
    private function changeFor(
        TestType $item,
        array $moved,
        ?array $standIns,
        ?string $recordedValue,
        ?string $expectedValue,
        bool $ignoreValues
    ): ?WorkflowCheckChange {
        $standIns ??= $this->standInsBefore($item, $moved);
        // What the step was done for and left, and what came in for it.
        $own = array_values(array_unique([
            ...$this->belongingTo($item, $moved),
            ...array_intersect($standIns, $moved),
        ]));
        $replacements = $this->possibleReplacements($item, $own, $standIns, $moved);
        $componentIds = [...$own, ...$replacements];
        $standInsNow = array_values(array_unique([...array_diff($standIns, $moved), ...$replacements]));
        // Filling in a specification that was still empty contradicts nothing.
        $valueChanged = (string) $recordedValue !== '' && (string) $recordedValue !== (string) $expectedValue;

        return match (true) {
            $componentIds !== [] => new WorkflowCheckChange(
                self::CHANGED_COMPONENT,
                $componentIds,
                $valueChanged ? $recordedValue : null,
                $valueChanged ? $expectedValue : null,
                $standInsNow
            ),
            $valueChanged && ! $ignoreValues => new WorkflowCheckChange(
                self::CHANGED_VALUE,
                [],
                $recordedValue,
                $expectedValue,
                $standInsNow
            ),
            default => null,
        };
    }

    /**
     * Parts that can have taken the place of what a step was done for, although
     * nothing links them to it. Only when more parts of the step went out than
     * came in, or when there was nothing inside to do it for.
     *
     * @param array<int, int> $own The moved parts that the step is about.
     * @param array<int, int> $standIns The stand-ins of the answer.
     * @param array<int, int> $moved
     * @return array<int, int>
     */
    private function possibleReplacements(TestType $item, array $own, array $standIns, array $moved): array
    {
        if ($moved === []) {
            return [];
        }

        $out = array_diff($own, $this->insideIds());
        $missing = $this->belongingTo($item, $this->deviations()['missing']);
        $wasDoneWithout = $own === [] && $standIns === [] && $missing !== [] && ! $this->hasPartInside($item);

        if (count($out) <= count($own) - count($out) && ! $wasDoneWithout) {
            return [];
        }

        $gone = $out ?: $missing;
        $added = $this->deviations()['added'];
        $placed = $this->unlinkedFor($item, $gone, array_intersect($added, $moved));
        $likely = $this->withoutOtherParts($placed, $item, $gone);

        if ($likely !== [] || $own === [] || $this->hasPartInside($item)) {
            return $likely;
        }

        // Nothing that is known to belong to the step is inside, so the step
        // needs another way forward. One lid can be the display and the webcam,
        // and people also place the new part before they register the old one as
        // taken out. It was inside already then.
        $earlier = $this->unlinkedFor($item, $gone, array_diff($added, $moved));

        return $this->withoutOtherParts($placed, $item, $gone, true)
            ?: $this->withoutOtherParts($earlier, $item, $gone)
            ?: $this->withoutOtherParts($earlier, $item, $gone, true);
    }

    /**
     * What stood in for the part of a step at the moment of an answer: the part
     * was out then, and nothing that belongs to the step had taken its place.
     *
     * @param array<int, int> $moved What moved since that answer.
     * @return array<int, int>
     */
    private function standInsBefore(TestType $item, array $moved): array
    {
        ['missing' => $out, 'added' => $in] = $this->deviations();
        // Undo the moves to see what was out and in at that moment.
        $movedBack = array_diff($moved, $out, $in);
        $originalsBack = array_filter($movedBack, function (int $componentId): bool {
            $component = $this->component($componentId);

            return $component !== null && $this->isOriginalPart($component);
        });
        $gone = $this->belongingTo($item, [...array_diff($out, $moved), ...$originalsBack]);
        $inside = [...array_diff($in, $moved), ...array_diff($movedBack, $originalsBack)];

        return count($gone) > count($this->belongingTo($item, $inside))
            ? $this->withoutOtherParts($this->unlinkedFor($item, $gone, $inside), $item, $gone)
            : [];
    }

    /**
     * The parts that nothing links to a step, but that can belong to it: they
     * are of the same kind as what is out, or of a kind that nobody knows.
     *
     * @param array<int, int> $gone The parts of the step that are out.
     * @param array<int, int> $componentIds
     * @return array<int, int>
     */
    private function unlinkedFor(TestType $item, array $gone, array $componentIds): array
    {
        $unlinked = array_diff($componentIds, $this->belongingTo($item, $componentIds));

        if ($unlinked === []) {
            return [];
        }

        $kinds = $item->componentDefinitions
            ->pluck('category_id')
            ->concat(array_map(fn (int $componentId): ?int => $this->linksOf($componentId)['kind'], $gone))
            ->filter()
            ->map(fn ($kind): int => (int) $kind)
            ->all();

        return array_values(array_filter($unlinked, function (int $componentId) use ($item, $gone, $kinds): bool {
            $kind = $this->linksOf($componentId)['kind'];

            return $kind === null
                || (in_array($kind, $kinds, true) && ! $this->hasStepOfItsOwn($componentId, $item, $gone));
        }));
    }

    /**
     * Whether a step names this part and nothing of what is out: a touchpad does
     * not take the place of a keyboard, although both are input devices.
     *
     * @param array<int, int> $gone The parts of the step that are out.
     */
    private function hasStepOfItsOwn(int $componentId, TestType $item, array $gone): bool
    {
        $definitionOf = fn (int $id): int => (int) $this->component($id)?->component_definition_id;
        $replaced = array_map($definitionOf, [
            ...$gone,
            ...$this->belongingTo($item, $this->deviations()['missing']),
        ]);
        $this->definitionsOfSteps ??= TestType::query()
            ->whereHas('componentDefinitions')
            ->with('componentDefinitions')
            ->get()
            ->map(fn (TestType $step): array => $step->componentDefinitions->modelKeys());

        return $this->definitionsOfSteps->contains(
            fn (array $definitions): bool => in_array($definitionOf($componentId), $definitions, true)
                && array_intersect($definitions, $replaced) === []
        );
    }

    /**
     * Without the parts that passed as something else: what was checked as the
     * battery did not take the place of the display. It can be both only when
     * the display was out already at that moment, as with one lid for the
     * display and the webcam.
     *
     * @param array<int, int> $componentIds Parts that nothing links to the step.
     * @param array<int, int> $gone The parts of the step that are out.
     * @return array<int, int>
     */
    private function withoutOtherParts(array $componentIds, TestType $item, array $gone, bool $orBoth = false): array
    {
        return array_values(array_filter($componentIds, function (int $componentId) use ($item, $gone, $orBoth): bool {
            $checkedAt = $this->checkedAsAnotherAt($componentId, $item, $gone);

            return $checkedAt === null
                || ($orBoth && ! collect($gone)->every(
                    fn (int $goneId): bool => $this->removedAt([$goneId]) > $checkedAt
                ));
        }));
    }

    /**
     * When a part first passed as the only stand-in in a step about something
     * else. It can count for two steps that are about the same part.
     *
     * @param array<int, int> $gone The parts of the step that are out.
     */
    private function checkedAsAnotherAt(int $componentId, TestType $item, array $gone): ?CarbonInterface
    {
        return $this->answersWithStandIns()
            ->filter(fn (TestResult $answer): bool => $answer->status === TestResult::STATUS_PASS
                && $answer->stand_in_components === [$componentId]
                && (int) $answer->workflow_item_id !== (int) $item->id
                && $answer->type !== null
                && $this->belongingTo($answer->type, $gone) === [])
            ->map(fn (TestResult $answer): CarbonInterface => $this->answeredAt($answer))
            ->min();
    }

    /**
     * Every answer on this device that was given for a part without a link.
     *
     * @return Collection<int, TestResult>
     */
    private function answersWithStandIns(): Collection
    {
        return $this->answersWithStandIns ??= TestResult::query()
            ->whereIn('workflow_run_id', TestRun::query()->where('asset_id', $this->asset->id)->select('id'))
            ->whereJsonLength('stand_in_components', '>', 0)
            ->with(['type.componentCategories', 'type.componentDefinitions'])
            ->get();
    }

    /**
     * Whether something that the catalogue links to this step is inside.
     */
    private function hasPartInside(TestType $item): bool
    {
        return $this->stepsWithPart[(int) $item->id] ??= $this->rosterRows->contains(
            fn (AssetComponentRosterRow $row): bool => ! $row->isRemoved()
                && $this->belongsTo($this->linksOfRow($row), $item)
        );
    }

    /**
     * @param Collection<int, WorkflowCheckChange> $changes
     * @return array<int, int>
     */
    private function movedIn(Collection $changes): array
    {
        return $changes->flatMap(fn (WorkflowCheckChange $change): array => $change->componentIds)->all();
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
        return $this->moves()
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

    /**
     * Every time a part went into this device or came out of it.
     *
     * @return Collection<int, ComponentEvent>
     */
    private function moves(): Collection
    {
        return $this->moves ??= ComponentEvent::query()
            ->whereIn('event_type', self::MOVE_EVENTS)
            ->where(fn ($query) => $query
                ->where('from_asset_id', $this->asset->id)
                ->orWhere('to_asset_id', $this->asset->id))
            ->with(['componentInstance' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param array<int, int> $componentIds
     */
    private function lastMove(array $componentIds, string $assetColumn): ?ComponentEvent
    {
        return $this->moves()->last(
            fn (ComponentEvent $event): bool => in_array((int) $event->component_instance_id, $componentIds, true)
                && $this->isMove($event, $assetColumn)
        );
    }

    /**
     * Whether a part went into this device ("to_asset_id") or came out of it
     * ("from_asset_id").
     */
    private function isMove(ComponentEvent $event, string $assetColumn): bool
    {
        return (int) $event->getAttribute($assetColumn) === (int) $this->asset->id
            && (int) $event->from_asset_id !== (int) $event->to_asset_id;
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
     * @param array{definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>} $links
     */
    private function belongsTo(array $links, TestType $item): bool
    {
        $ids = fn (Collection $models): array => $models->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return array_intersect($links['definitions'], $ids($item->componentDefinitions)) !== []
            || array_intersect($links['categories'], $ids($item->componentCategories)) !== []
            || ($item->attribute_definition_id !== null
                && in_array((int) $item->attribute_definition_id, $links['attributes'], true));
    }

    /**
     * What a part is and which specifications of the device it determines,
     * including what is built into it: a replaced display also replaced the
     * webcam in its lid.
     *
     * @return array{kind: int|null, definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>}
     */
    private function linksOf(int $componentId): array
    {
        if (! isset($this->componentLinks[$componentId])) {
            $component = $this->component($componentId);
            $definition = $this->definition((int) $component?->component_definition_id);
            $leftAt = $this->removedAt([$componentId]);

            $this->componentLinks[$componentId] = [
                'kind' => $definition?->category_id === null ? null : (int) $definition->category_id,
                ...$this->links(
                    $definition?->withBuiltInParts($component->expectedSubcomponentStates->reject(
                        // What was done to it in another device says nothing here.
                        fn (ComponentExpectedSubcomponentState $state): bool => $leftAt !== null
                            && $state->updated_at > $leftAt
                    )) ?? collect(),
                    $component?->instanceAttributes
                ),
            ];
        }

        return $this->componentLinks[$componentId];
    }

    /**
     * What is inside now. Something that was taken out of a part does not come
     * with that part any more.
     *
     * @return array{definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>}
     */
    private function linksOfRow(AssetComponentRosterRow $row): array
    {
        $definitions = $row->definitions();

        if ($definitions->isEmpty()) {
            // It can have been deleted from the catalogue.
            $definitions->push($this->definition((int) (
                $row->component?->component_definition_id ?? $row->template?->component_definition_id
            )));
        }

        return $this->links($definitions, $row->component?->instanceAttributes);
    }

    private function definition(int $definitionId): ?ComponentDefinition
    {
        return $definitionId > 0
            ? $this->definitions[$definitionId] ??= ComponentDefinition::withTrashed()
                ->with(['attributeContributions', 'subcomponentTemplates.childComponentDefinition.attributeContributions'])
                ->find($definitionId)
            : null;
    }

    /**
     * @param Collection<int, ComponentDefinition|null> $definitions
     * @return array{definitions: array<int, int>, categories: array<int, int>, attributes: array<int, int>}
     */
    private function links(Collection $definitions, ?Collection $ownAttributes): array
    {
        $definitions = $definitions->filter();

        return [
            'definitions' => $definitions->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'categories' => $definitions->pluck('category_id')->filter()->map(fn ($id): int => (int) $id)->all(),
            'attributes' => $this->attributesOf(
                $definitions
                    ->flatMap(fn (ComponentDefinition $part) => $part->attributeContributions)
                    ->concat($ownAttributes ?? [])
            ),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function attributesOf(Collection $attributes): array
    {
        return $attributes
            ->filter(fn ($attribute): bool => (bool) $attribute->resolves_to_spec)
            ->map(fn ($attribute): int => (int) $attribute->attribute_definition_id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * A part that was in this device before anyone registered it separately. A
     * loose part can be registered as extracted too, and then gets the first
     * device it leaves as its source. That one was placed here first.
     */
    private function isOriginalPart(ComponentInstance $component): bool
    {
        return (int) $component->source_asset_id === (int) $this->asset->id
            && match ($component->source_type) {
                ComponentInstance::SOURCE_EXPECTED_BASELINE => true,
                ComponentInstance::SOURCE_EXTRACTED => (int) $this->moves()
                    ->firstWhere('component_instance_id', $component->id)
                    ?->from_asset_id === (int) $this->asset->id,
                default => false,
            };
    }

    private function isInside(ComponentInstance $component): bool
    {
        return $component->deleted_at === null
            && (int) $component->current_asset_id === (int) $this->asset->id
            && $component->effectiveLifecycleStatus() === ComponentInstance::LIFECYCLE_ATTACHED;
    }
}
