<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\ComponentEvent;
use App\Models\ComponentInstance;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkflowProfile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts and maintains Post-Swap Component Checks. Which one a device needs is
 * worked out by PostSwapCheckResolver.
 */
class PostSwapCheckService
{
    /** Recorded with a condition that was set because every check passed. */
    private const CONDITION_SOURCE = 'post_swap_component_check';

    public function __construct(
        private readonly WorkflowProgressionService $progression,
        private readonly WorkflowItemEvidenceService $evidence,
        private readonly ComponentLifecycleService $components
    ) {
    }

    /**
     * Start the check this device needs, or go on with the one under way.
     */
    public function start(Asset $asset, User $user): TestRun
    {
        return DB::transaction(function () use ($asset, $user): TestRun {
            $lockedAsset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $check = $this->progression->overview($lockedAsset)['open_check'];

            if (!$check) {
                throw ValidationException::withMessages([
                    'component_check' => trans('tests.component_check_not_needed'),
                ]);
            }

            if (!$check['strictest_profile']->canBeExecutedBy($user)) {
                throw new AuthorizationException();
            }

            if (!$check['can_be_done']) {
                throw ValidationException::withMessages([
                    'component_check' => trans('tests.component_check_place_first'),
                ]);
            }

            $run = $check['run'] ?? TestRun::query()->create([
                'asset_id' => $lockedAsset->id,
                'user_id' => $user->id,
                'model_number_id' => $lockedAsset->getAttribute('model_number_id'),
                'profile_name_snapshot' => $check['title'],
                'purpose' => TestRun::PURPOSE_COMPONENT_CHECK,
                'started_at' => now(),
            ]);

            $this->addMissingLines($run, $check);
            $lockedAsset->refreshTestCompletionFlag();

            return $run;
        });
    }

    /**
     * Where to check a part that was just placed: the check it needs, or the
     * list under way that has to be filled in again for it.
     *
     * @return array{asset_id: int, run_id: int|null}|null
     */
    public function nextStepFor(Asset $asset, ComponentInstance $component, User $user): ?array
    {
        $asset = Asset::query()->findOrFail($asset->id);
        $overview = $this->progression->overview($asset);
        $componentIds = $this->withPartsInside($component);
        $isAboutPart = fn (?WorkflowCheckChange $change): bool => $change !== null
            && array_intersect($change->componentIds, $componentIds) !== [];
        $check = $overview['open_check'];

        if ($check
            && $check['open_entries']->contains(fn (array $entry): bool => !$entry['component_missing']
                && $isAboutPart($entry['change']))
            && $check['strictest_profile']->canBeExecutedBy($user)) {
            return ['asset_id' => (int) $asset->id, 'run_id' => null];
        }

        $row = $overview['workflows']->first(fn (array $row): bool => $row['can_continue']
            && $row['evidence']['entries']->contains(fn (array $entry): bool => WorkflowItemEvidenceService::isOpen($entry['state'])
                && $entry['earlier_changes']->contains($isAboutPart))
            && $user->can('update', $row['run']));

        return $row ? ['asset_id' => (int) $asset->id, 'run_id' => (int) $row['run']->id] : null;
    }

    /**
     * @return array<int, int>
     */
    private function withPartsInside(ComponentInstance $component): array
    {
        $ids = [(int) $component->id];

        for ($parents = $ids; $parents !== []; $ids = [...$ids, ...$parents]) {
            $parents = ComponentInstance::withoutGlobalScopes()
                ->whereIn('parent_component_instance_id', $parents)
                ->whereNotIn('id', $ids)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
        }

        return $ids;
    }

    /**
     * Whoever fills in a check must be allowed to do every step it needs now,
     * also one that has no line yet.
     *
     * @param array<string, mixed>|null $evidence
     */
    public function canBeFilledInBy(User $user, ?array $evidence): bool
    {
        /** @var WorkflowProfile|null $strictest */
        $strictest = $evidence['check']['strictest_profile'] ?? null;

        return $strictest === null || $strictest->canBeExecutedBy($user);
    }

    /**
     * How the lines of a check have to be judged for the device as it is now.
     *
     * @param array<string, mixed> $overview
     * @return array<string, mixed>
     */
    public function evidenceFor(Asset $asset, TestRun $run, array $overview): array
    {
        $check = $overview['open_check'] && $overview['open_check']['run']?->is($run)
            ? $overview['open_check']
            : null;
        $validity = $overview['definition']['validity'];
        $isCurrent = (int) $run->model_number_id === (int) $asset->getAttribute('model_number_id');
        $hasLeft = $this->evidence->hasLeft($asset);
        $run->results->loadMissing('type');

        return [
            'run_is_current' => $isCurrent,
            'definition' => $overview['definition'],
            'check' => $check,
            // Every step that was asked again, also when it passed already.
            'steps' => $overview['checked_steps'],
            'entries' => $check['entries'] ?? collect(),
            'gating_entries' => $check['open_entries'] ?? collect(),
            'changes' => $isCurrent
                ? $run->results
                    ->filter(fn (TestResult $line): bool => $line->type !== null)
                    ->mapWithKeys(fn (TestResult $line): array => [
                        (int) $line->id => $validity->resultChange(
                            $line,
                            $line->type,
                            $overview['definition']['resolved_by_definition']
                                ->get((int) $line->type->attribute_definition_id)?->value,
                            $hasLeft
                        ),
                    ])
                    ->filter()
                : collect(),
        ];
    }

    /**
     * Lines of a check whose step does not have to be done any more, because the
     * same part is back: the open ones, and answers about a part that left again.
     *
     * @param array<string, mixed> $evidence
     * @return Collection<int, TestResult>
     */
    public function linesNoLongerNeeded(TestRun $run, array $evidence): Collection
    {
        if (!$this->isUnsettled($run)) {
            return collect();
        }

        $neededIds = $evidence['entries']->map(fn (array $entry): int => (int) $entry['item']->id);

        return $run->results
            ->whereNull('replaced_at')
            ->reject(fn (TestResult $line): bool => $neededIds->contains((int) $line->workflow_item_id))
            // An optional line of a finished check can still be filled in.
            ->filter(fn (TestResult $line): bool => $line->status === TestResult::STATUS_NVT
                ? $run->finished_at === null
                : $evidence['changes']->has((int) $line->id))
            ->values();
    }

    /**
     * Whether something in a check can still change without anyone filling it in.
     */
    private function isUnsettled(TestRun $run): bool
    {
        return $run->finished_at === null
            || $run->results->whereNull('replaced_at')->contains('status', TestResult::STATUS_FAIL);
    }

    /**
     * Bring every list that is not finished in line with what is in the device
     * now. The caller holds the lock on the asset.
     */
    public function settle(Asset $asset): void
    {
        $checks = TestRun::query()
            ->componentChecks()
            ->where('asset_id', $asset->id)
            ->where('model_number_id', $asset->getAttribute('model_number_id'))
            ->with('results.photos')
            ->get()
            ->filter(fn (TestRun $run): bool => $this->isUnsettled($run));
        $hasUnfinishedLists = TestRun::query()
            ->ofWorkflows()
            ->where('asset_id', $asset->id)
            ->whereNull('finished_at')
            ->exists();

        if (($checks->isEmpty() && !$hasUnfinishedLists) || $this->evidence->hasLeft($asset)) {
            return;
        }

        $this->evidence->settleUnfinishedRuns($asset);

        if ($checks->isEmpty()) {
            return;
        }

        $overview = $this->progression->overview($asset);

        foreach ($checks as $run) {
            $evidence = $this->evidenceFor($asset, $run, $overview);
            $unneeded = $this->linesNoLongerNeeded($run, $evidence);

            foreach ($unneeded as $line) {
                $line->hasRecordedWork()
                    ? $this->evidence->markReplaced($line, true)
                    : $line->delete();
            }

            $run->load('results');

            if ($run->results->isEmpty()) {
                // The same part went back in before anyone filled anything in.
                $run->delete();

                continue;
            }

            if ($unneeded->isNotEmpty()) {
                $this->nameAfterSteps($run, $evidence['check']);
            }

            $this->evidence->syncRunFinishedAt($run, $overview['definition']);
        }
    }

    /**
     * The name of a check mentions the steps that are left in it.
     *
     * @param array<string, mixed>|null $check
     */
    private function nameAfterSteps(TestRun $run, ?array $check): void
    {
        $lines = $run->results->whereNull('replaced_at');
        $required = $lines->where('is_required', true);
        $names = ($required->isNotEmpty() ? $required : $lines)
            ->loadMissing('type')
            ->pluck('type.name')
            ->filter();

        if ($check !== null || $names->isNotEmpty()) {
            $run->profile_name_snapshot = $check['title'] ?? PostSwapCheckResolver::title($names);
            $run->save();
        }
    }

    /**
     * Give a check that is under way a line for every step that needs one now.
     *
     * @param array<string, mixed> $evidence How the check was judged before this.
     */
    public function addLinesTo(Asset $asset, TestRun $run, array $evidence): bool
    {
        return $evidence['entries']->contains('needs_line', true)
            && DB::transaction(function () use ($asset, $run): bool {
                $lockedAsset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
                $check = $this->progression->overview($lockedAsset)['open_check'];

                return $check !== null
                    && (bool) $check['run']?->is($run)
                    && $this->addMissingLines($check['run'], $check);
            });
    }

    /**
     * The line of a new part that failed stays, marked as replaced.
     *
     * @param array<string, mixed> $check
     */
    private function addMissingLines(TestRun $run, array $check): bool
    {
        $missing = $check['entries']->where('needs_line', true);

        foreach ($missing as $entry) {
            $this->evidence->addLine($run, $entry, $entry['definition']);
        }

        if ($missing->isEmpty()) {
            return false;
        }

        $run->profile_name_snapshot = $check['title'];
        $run->unsetRelation('results');
        $this->evidence->syncRunFinishedAt($run, $missing->first()['definition']);
        $run->save();

        return true;
    }

    /**
     * A new part that was registered without a known condition is in good
     * condition once every check it needed passed, as long as it is clear that
     * the checks were about this part. When such an answer is changed again,
     * the condition is unknown again.
     */
    public function updateConditions(Asset $asset, User $user): void
    {
        $steps = $this->stepsByComponent($this->progression->overview($asset));

        if ($steps->isEmpty()) {
            return;
        }

        $components = ComponentInstance::withoutGlobalScopes()
            ->whereKey($steps->keys())
            ->where('current_asset_id', $asset->id)
            ->whereNull('deleted_at')
            ->get()
            ->filter(fn (ComponentInstance $component): bool =>
                $component->effectiveLifecycleStatus() === ComponentInstance::LIFECYCLE_ATTACHED);

        foreach ($components as $component) {
            $ownSteps = $steps->get($component->id);
            $hasPassed = fn (array $step): bool => $step['state'] === WorkflowItemEvidenceService::STATE_PASSED
                || (!$step['required'] && $step['state'] !== WorkflowItemEvidenceService::STATE_FAILED);
            // Other steps can be about this part, or about another one.
            $certainSteps = $ownSteps->filter(
                fn (array $step): bool => in_array((int) $component->id, $step['checked_ids'], true)
            );

            if ($component->condition_code === ComponentInstance::CONDITION_UNKNOWN
                && $ownSteps->every($hasPassed)
                && $certainSteps->contains('state', WorkflowItemEvidenceService::STATE_PASSED)) {
                $this->setCondition($component, ComponentInstance::CONDITION_GOOD, $user);
            } elseif ($component->condition_code === ComponentInstance::CONDITION_GOOD
                && (!$certainSteps->every($hasPassed)
                    || $ownSteps->contains('state', WorkflowItemEvidenceService::STATE_FAILED))
                && $this->conditionCameFromCheck($component)) {
                $this->setCondition($component, ComponentInstance::CONDITION_UNKNOWN, $user);
            }
        }
    }

    /**
     * The steps that were done again for a part, by the id of that part. They
     * are in a check, or in the list that was under way when it was placed.
     *
     * @param array<string, mixed> $overview
     * @return Collection<int, Collection<int, array{state: string, required: bool, checked_ids: array<int, int>}>>
     */
    private function stepsByComponent(array $overview): Collection
    {
        $validity = $overview['definition']['validity'];
        $step = fn (array $entry, array $componentIds): array => [
            'component_ids' => $componentIds,
            // The ones that the answer was about for certain.
            'checked_ids' => $validity->checkedParts($entry['item'], $componentIds, $entry['result']),
            'state' => $entry['state'],
            'required' => $entry['required'],
        ];
        $inChecks = $overview['checked_steps']->map(
            fn (array $entry): array => $step($entry, $entry['change']->componentIds)
        );
        $inLists = $overview['workflows']->flatMap(fn (array $row): Collection => $row['evidence']['entries']
            ->map(fn (array $entry): array => $step(
                $entry,
                ($row['run']?->results ?? collect())
                    ->where('workflow_profile_item_id', $entry['profile_item']->id)
                    ->whereNotNull('replaced_at')
                    ->flatMap(fn (TestResult $line): array =>
                        $row['evidence']['changes']->get((int) $line->id)?->componentIds ?? [])
                    ->unique()
                    ->values()
                    ->all()
            )));

        return $inChecks
            ->concat($inLists)
            ->flatMap(fn (array $step): array => array_map(
                fn (int $componentId): array => ['component_id' => $componentId, ...$step],
                $step['component_ids']
            ))
            ->groupBy('component_id');
    }

    private function setCondition(ComponentInstance $component, string $conditionCode, User $user): void
    {
        $this->components->updateCondition($component, $conditionCode, [
            'performed_by' => $user,
            'note' => trans('tests.component_check'),
            'source' => self::CONDITION_SOURCE,
        ]);
    }

    /**
     * A condition that someone chose is never changed back.
     */
    private function conditionCameFromCheck(ComponentInstance $component): bool
    {
        $lastChange = ComponentEvent::query()
            ->where('component_instance_id', $component->id)
            ->where('event_type', 'condition_updated')
            ->latest('id')
            ->first();

        return ($lastChange?->payload_json['source'] ?? null) === self::CONDITION_SOURCE;
    }
}
