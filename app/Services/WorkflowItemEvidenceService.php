<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\WorkflowLegacyAttestation;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\Assets\AssetStatusTransitionGuardService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Judges the list of one workflow on one device.
 *
 * A list is finished when every required step passed. From then on what was done
 * stays done: a part that is replaced, a specification that changes or a step
 * that is added later never opens it again. What changed since is reported
 * apart, as `follow_up`, and becomes a Post-Swap Component Check.
 *
 * As long as a list was never finished it follows the device and its workflow. A
 * replaced part gets a new line in the same list and the old line stays, marked
 * as replaced.
 */
class WorkflowItemEvidenceService
{
    public const STATE_PASSED = 'passed';
    public const STATE_FAILED = 'failed';
    public const STATE_PENDING = 'pending';
    public const STATE_LEGACY_ACCEPTED = 'legacy_accepted';
    public const STATE_LEGACY_STALE = 'legacy_stale';

    /** Sources of an open step that has no open line to fill in yet. */
    private const SOURCES_WITHOUT_LINE = [
        'none',
        'legacy_stale',
        WorkflowCheckValidity::CHANGED_COMPONENT,
        WorkflowCheckValidity::CHANGED_VALUE,
    ];

    public function __construct(
        private readonly WorkflowRunDefinitionService $definitions,
        private readonly AssetStatusTransitionGuardService $statusGuard
    ) {
    }

    /**
     * Judge every step of a workflow on its own evidence.
     *
     * @param array<string, mixed>|null $definition The live definition when the caller already has it.
     * @param array<string, mixed>|null $device The described device when the caller already has it.
     * @return array<string, mixed>
     */
    public function forProfile(
        Asset $asset,
        WorkflowProfile $profile,
        ?TestRun $run = null,
        ?array $definition = null,
        ?array $device = null
    ): array {
        $run ??= TestRun::query()
            ->where('asset_id', $asset->id)
            ->where('workflow_profile_id', $profile->id)
            ->with('results')
            ->currentFirst()
            ->first();

        $run?->loadMissing('results');
        $definition ??= $this->definitions->forProfile($asset, $profile, $device);
        $list = $this->readList($asset, $profile, $run, $definition);
        $entries = $profile->items
            ->filter(fn (WorkflowProfileItem $profileItem): bool => $profileItem->item !== null
                && $this->isOnList($list, $profileItem))
            ->map(fn (WorkflowProfileItem $profileItem): array => $this->doneEntry($list, $profileItem)
                ?? $this->currentEntry($list, $profileItem))
            ->values();
        $gatingEntries = $this->gating($entries);
        $hasActual = $entries->contains(fn (array $entry): bool => $entry['result'] !== null);
        $hasLegacy = $entries->contains(
            fn (array $entry): bool => $entry['state'] === self::STATE_LEGACY_ACCEPTED
        );
        $hasFailure = $gatingEntries->contains(
            fn (array $entry): bool => $entry['state'] === self::STATE_FAILED
        );
        $hasPending = $gatingEntries->contains(fn (array $entry): bool => self::isOpen($entry['state']));
        $answered = !$hasPending && $gatingEntries->isNotEmpty();
        $ready = $answered && !$hasFailure && (!$hasActual || $list['run_is_current']);
        $basis = match (true) {
            !$ready => 'pending',
            $hasActual && $hasLegacy => 'mixed',
            $hasLegacy => 'legacy',
            default => 'actual',
        };

        return [
            'profile' => $profile,
            'definition' => $definition,
            'run' => $run,
            'run_is_current' => $list['run_is_current'],
            'finished' => $answered && !$hasFailure,
            'entries' => $entries,
            'gating_entries' => $gatingEntries,
            // What happened to the device after an answer, by result id.
            'changes' => $this->changesSinceAnswers($list, $entries),
            // Steps that have to be checked again apart from this list.
            'follow_up' => $list['was_finished'] ? $this->changedSinceFinishing($list, $entries) : collect(),
            'answered' => $answered,
            'ready' => $ready,
            'has_failure' => $hasFailure,
            'has_pending' => $hasPending,
            'has_actual' => $hasActual,
            'has_legacy' => $hasLegacy,
            'basis' => $basis,
            'usable_attestations' => $entries
                ->where('state', self::STATE_LEGACY_ACCEPTED)
                ->whereNull('change')
                ->pluck('attestation')
                ->filter()
                ->values(),
        ];
    }

    public static function isOpen(string $state): bool
    {
        return in_array($state, [self::STATE_PENDING, self::STATE_LEGACY_STALE], true);
    }

    /**
     * Mark a run as filled in or as open, and as finished with the steps it was
     * finished for. Every step has one line that counts then, so a part that is
     * back gets its own line back first.
     *
     * @param array<string, mixed>|null $definition The live definition when the caller already has it.
     */
    public function syncRunFinishedAt(TestRun $run, ?array $definition = null): void
    {
        $run->loadMissing('asset', 'profile', 'results');
        if (!$run->asset) {
            return;
        }

        $evidence = null;

        if ($run->profile && $run->isLatest()) {
            $evidence = $this->forProfile($run->asset, $run->profile, $run, $definition);

            if ($evidence['run_is_current'] && $this->useLinesThatAreBack($run, $evidence['entries']->pluck('result'))) {
                $evidence = $this->forProfile($run->asset, $run->profile, $run, $evidence['definition']);
            }

            $isComplete = $evidence['run_is_current'] && $evidence['answered'];
        } else {
            if ($run->isComponentCheck()) {
                $this->useLinesThatAreBack($run, $this->linesThatCount($run, $definition));
            }

            $results = $run->results->whereNull('replaced_at');
            $required = $results->where('is_required', true);
            $gating = $required->isNotEmpty() ? $required : $results;
            $isComplete = $gating->isEmpty()
                // Everything it was about was replaced since: it stays what it was.
                ? $run->isComponentCheck() && $run->finished_at !== null
                : $gating->every(fn (TestResult $result): bool => $result->status !== TestResult::STATUS_NVT);
        }

        $run->finished_at = $isComplete ? ($run->finished_at ?? now()) : null;

        if ($isComplete && ($evidence['finished'] ?? false)) {
            $run->passed_at ??= $run->finished_at;
            $run->finished_steps = $evidence['entries']
                ->mapWithKeys(fn (array $entry): array => [
                    (int) $entry['profile_item']->id => (bool) $entry['required'],
                ])
                ->sortKeys()
                ->all();
        }

        if ($run->isDirty(['finished_at', 'finished_steps', 'passed_at'])) {
            $run->save();
        }
    }

    /**
     * Store what an answer was given for, so later part swaps and changed
     * specifications can be told apart from edits that do not matter.
     *
     * @param array<string, mixed> $definition
     * @param Collection<int, WorkflowCheckChange> $earlierChanges What happened since each earlier answer of the step.
     */
    public function rememberContext(TestResult $result, array $definition, Collection $earlierChanges): void
    {
        $attribute = $this->definitions->attributeFor($result->type, $definition);
        // Changing an answer does not change what it was given for.
        $isCorrection = $result->status !== TestResult::STATUS_NVT && $result->stand_in_components !== null;

        $result->component_snapshot = $definition['validity']->snapshot();
        $result->stand_in_components = match (true) {
            !$result->type => [],
            $isCorrection => $result->stand_in_components,
            default => $definition['validity']->standInsNow($result->type, $earlierChanges),
        };
        $result->attribute_definition_id = $result->type?->attribute_definition_id;
        $result->expected_value = $attribute?->value;
        $result->expected_raw_value = $attribute?->rawValue;
    }

    /**
     * Give the current run an open line for every step that needs one: a step
     * that was added to its workflow, that started to apply to the device, or
     * whose part or specification was replaced. A finished list never does.
     *
     * @param array<string, mixed> $evidence
     */
    public function addMissingResults(Asset $asset, TestRun $run, array $evidence): bool
    {
        if ($this->entriesWithoutLine($evidence)->isEmpty() || $this->hasLeft($asset)) {
            return false;
        }

        return DB::transaction(function () use ($asset, $run): bool {
            $lockedAsset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $latestRun = TestRun::query()
                ->where('asset_id', $lockedAsset->id)
                ->where('workflow_profile_id', $run->workflow_profile_id)
                ->with(['profile', 'results'])
                ->currentFirst()
                ->first();

            if (!$latestRun?->profile || (int) $latestRun->id !== (int) $run->id) {
                return false;
            }

            $latestRun->setRelation('asset', $lockedAsset);
            $evidence = $this->forProfile($lockedAsset, $latestRun->profile, $latestRun);
            $missing = $this->entriesWithoutLine($evidence);

            foreach ($missing as $entry) {
                $this->addLine($latestRun, $entry, $evidence['definition']);
            }

            if ($missing->isNotEmpty()) {
                $latestRun->unsetRelation('results');
                $this->syncRunFinishedAt($latestRun, $evidence['definition']);
            }

            return $missing->isNotEmpty();
        });
    }

    /**
     * Add an open line for a step. The answer about the part or specification
     * that was replaced stays in the list, marked as replaced.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $definition
     */
    public function addLine(TestRun $run, array $entry, array $definition): TestResult
    {
        if ($entry['result']) {
            $this->markReplaced($entry['result'], true);
        }

        return $run->results()->create([
            ...$this->definitions->openResultAttributes($entry['profile_item'], $definition),
            'is_required' => $entry['required'],
        ]);
    }

    /**
     * Lines that say something about a part or specification that was replaced,
     * or about a part that is out of the device. They can't be filled in. A line
     * that is `replaced` does not count any more: another one takes its place.
     *
     * @param array<string, mixed>|null $evidence
     * @return Collection<int, array{change: WorkflowCheckChange|null, component_missing: bool, replaced: bool}>
     */
    public function lockedLines(TestRun $run, ?array $evidence): Collection
    {
        $entries = ($evidence['entries'] ?? collect())
            ->filter(fn (array $entry): bool => $entry['result'] !== null)
            ->keyBy(fn (array $entry): int => (int) $entry['result']->id);
        $changes = $evidence['changes'] ?? collect();

        return $run->results
            ->mapWithKeys(function (TestResult $line) use ($entries, $changes): array {
                $entry = $entries->get((int) $line->id);

                return [(int) $line->id => [
                    'change' => $changes->get((int) $line->id),
                    'component_missing' => $line->status === TestResult::STATUS_NVT
                        && ($entry['component_missing'] ?? false),
                    'replaced' => $entry === null
                        ? $line->replaced_at !== null
                        : $changes->has((int) $line->id) && self::isOpen($entry['state']),
                ]];
            })
            ->filter(fn (array $line): bool => $line['change'] !== null
                || $line['component_missing']
                || $line['replaced']);
    }

    /**
     * Marking a line is not an edit of the answer, so its time stays as it is.
     */
    public function markReplaced(TestResult $result, bool $isReplaced): void
    {
        $replacedAt = $isReplaced ? ($result->replaced_at ?? now()) : null;

        TestResult::query()->whereKey($result->id)->toBase()->update(['replaced_at' => $replacedAt]);
        $result->replaced_at = $replacedAt;
        $result->syncOriginalAttribute('replaced_at');
    }

    /**
     * Bring the unfinished lists of a device in line with what is in it now:
     * the same part can be back, or the last open step can be gone. Nothing
     * that anyone filled in is removed. The caller holds the lock on the asset.
     */
    public function settleUnfinishedRuns(Asset $asset): void
    {
        TestRun::query()
            ->ofWorkflows()
            ->where('asset_id', $asset->id)
            ->whereNotNull('workflow_profile_id')
            ->with(['profile', 'results'])
            ->currentFirst()
            ->get()
            ->unique('workflow_profile_id')
            ->filter(fn (TestRun $run): bool => $run->finished_at === null && $run->profile !== null)
            ->each(function (TestRun $run) use ($asset): void {
                $run->setRelation('asset', $asset);
                $this->syncRunFinishedAt($run);
            });
    }

    /**
     * Sold, taken apart or destroyed. While its status changes, a device that
     * leaves is judged one last time and one that comes back is judged again.
     */
    public function hasLeft(Asset $asset): bool
    {
        return collect([$asset->getOriginal('status_id'), $asset->getAttribute('status_id')])
            ->unique()
            ->every(fn ($statusId): bool => $statusId !== null
                && $this->statusGuard->isLockedStatus(Statuslabel::query()->find($statusId)));
    }

    /**
     * The line of every step in a check that is about what is in the device now.
     *
     * @param array<string, mixed>|null $definition
     * @return Collection<int, TestResult|null>
     */
    private function linesThatCount(TestRun $run, ?array $definition): Collection
    {
        if ((int) $run->model_number_id !== (int) $run->asset->getAttribute('model_number_id')
            || $run->results->whereNotNull('replaced_at')->isEmpty()) {
            return collect();
        }

        $definition ??= $this->definitions->forDevice($this->definitions->describeDevice($run->asset));
        $run->results->loadMissing('type');

        return $run->results
            ->whereNotNull('type')
            ->groupBy('workflow_item_id')
            ->map(fn (Collection $lines): ?TestResult => $definition['validity']->lineThatCounts(
                $lines->values(),
                $lines->first()->type,
                $this->definitions->attributeFor($lines->first()->type, $definition)?->value,
                $this->hasLeft($run->asset)
            )['line']);
    }

    /**
     * When the part of a replaced line is back, the line that came after it is
     * not needed any more.
     *
     * @param Collection<int, TestResult|null> $counting The line of every step that counts now.
     */
    private function useLinesThatAreBack(TestRun $run, Collection $counting): bool
    {
        $back = $counting->filter(fn (?TestResult $line): bool => $line?->replaced_at !== null);

        if ($back->isEmpty() || $this->hasLeft($run->asset)) {
            return false;
        }

        foreach ($back as $line) {
            $run->results
                ->where('workflow_item_id', $line->workflow_item_id)
                ->whereNull('replaced_at')
                ->each(fn (TestResult $newer) => $newer->hasRecordedWork()
                    ? $this->markReplaced($newer, true)
                    : $newer->delete());

            $this->markReplaced($line, false);
        }

        $run->load('results');

        return true;
    }

    /**
     * What is stored about the list of one workflow.
     *
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function readList(Asset $asset, WorkflowProfile $profile, ?TestRun $run, array $definition): array
    {
        // Runs without a stored fingerprint predate reliable run contexts.
        $runIsCurrent = $run !== null
            && (int) $run->model_number_id === (int) $asset->getAttribute('model_number_id')
            && is_string($run->readiness_context_hash)
            && strlen($run->readiness_context_hash) === 64;
        $hasLeft = $this->hasLeft($asset);
        $attestations = WorkflowLegacyAttestation::query()
            ->forAsset($asset)
            ->where('workflow_profile_id', $profile->id)
            ->whereNotNull('workflow_profile_item_id')
            ->get();

        // Accepted earlier work counts as finished from the moment it was accepted.
        [$passedAt, $steps] = match (true) {
            $run === null => $this->acceptedSteps($asset, $attestations),
            $runIsCurrent && $run->passed_at !== null => [$run->passed_at, $run->finished_steps],
            default => [null, null],
        };

        return [
            'profile' => $profile,
            'definition' => $definition,
            'validity' => $definition['validity'],
            'has_left' => $hasLeft,
            'run_is_current' => $runIsCurrent,
            'lines' => ($run?->results ?? collect())
                ->filter(fn (TestResult $result): bool => $result->workflow_profile_item_id !== null)
                ->groupBy('workflow_profile_item_id'),
            'attestations' => $attestations
                ->filter(fn (WorkflowLegacyAttestation $attestation): bool => $attestation->isActive())
                ->keyBy('workflow_profile_item_id'),
            // Every required step passed at some moment, and was not only answered.
            'was_finished' => $passedAt !== null,
            'passed_at' => $passedAt,
            // Which steps it was finished for and whether each one was required.
            'steps' => $steps,
            // Filled in with a failure on a device that has left since.
            'is_closed' => $run?->finished_at !== null && $hasLeft,
        ];
    }

    /**
     * Earlier work is accepted for a whole workflow at once. A step that is not
     * part of that was added later.
     *
     * @param Collection<int, WorkflowLegacyAttestation> $attestations
     * @return array{0: CarbonInterface|null, 1: array<int, bool|null>|null}
     */
    private function acceptedSteps(Asset $asset, Collection $attestations): array
    {
        $whole = $attestations->filter(fn (WorkflowLegacyAttestation $attestation): bool => $attestation->whole_workflow
            && (int) $attestation->model_number_id === (int) $asset->getAttribute('model_number_id'));
        $active = $whole->filter(fn (WorkflowLegacyAttestation $attestation): bool => $attestation->isActive());

        return $active->isEmpty()
            ? [null, null]
            : [
                $active->max('accepted_at'),
                $whole->mapWithKeys(fn (WorkflowLegacyAttestation $attestation): array => [
                    (int) $attestation->workflow_profile_item_id => null,
                ])->all(),
            ];
    }

    /**
     * A step that was done when its list was finished stays done, whatever
     * happened to the device since.
     *
     * @param array<string, mixed> $list
     * @return array<string, mixed>|null
     */
    private function doneEntry(array $list, WorkflowProfileItem $profileItem): ?array
    {
        if (!$list['was_finished']) {
            return null;
        }

        $lines = $this->linesOf($list, $profileItem);
        $unmarked = $lines->whereNull('replaced_at')->values();
        /** @var TestResult|null $line */
        $line = $unmarked->count() === 1 ? $unmarked->first() : null;
        /** @var WorkflowLegacyAttestation|null $attestation */
        $attestation = $list['attestations']->get($profileItem->id);

        return match (true) {
            $line?->status === TestResult::STATUS_PASS => $this->entry($list, $profileItem, [
                'state' => self::STATE_PASSED,
                'source' => 'result',
                'result' => $line,
                'attestation' => $attestation,
                'change' => $this->changeOfRecordedLine($list, $profileItem, $line, $lines),
            ]),
            $unmarked->isEmpty() && $attestation !== null => $this->entry($list, $profileItem, [
                'state' => self::STATE_LEGACY_ACCEPTED,
                'source' => 'legacy',
                'result' => null,
                'attestation' => $attestation,
                'change' => $this->changeOfAttestation($list, $profileItem, $attestation),
            ]),
            default => null,
        };
    }

    /**
     * A step as it has to be done for the device as it is now.
     *
     * @param array<string, mixed> $list
     * @return array<string, mixed>
     */
    private function currentEntry(array $list, WorkflowProfileItem $profileItem): array
    {
        $lines = $this->linesOf($list, $profileItem);
        /** @var WorkflowLegacyAttestation|null $attestation */
        $attestation = $list['attestations']->get($profileItem->id);
        $counts = $list['run_is_current']
            ? $list['validity']->lineThatCounts(
                $lines,
                $profileItem->item,
                $this->expectedValue($list, $profileItem),
                $list['has_left']
            )
            : ['line' => $lines->count() === 1 ? $lines->first() : null, 'change' => null, 'conflict' => false];
        $line = $counts['line'];
        $change = $counts['change'];
        $state = self::STATE_PENDING;
        $source = 'none';

        if ($line && $list['run_is_current']) {
            $state = $change ? self::STATE_PENDING : self::stateOf($line);
            $source = $change?->reason ?? 'result';
        } elseif ($lines->whereNull('replaced_at')->contains(
            fn (TestResult $candidate): bool => $candidate->status === TestResult::STATUS_FAIL
        )) {
            // A real failure remains visible even when the run belongs to
            // another model number. Legacy evidence must never hide it.
            $state = self::STATE_FAILED;
            $source = 'stale_result';
        } elseif ($counts['conflict']) {
            // A malformed current run (for example duplicate results for
            // one profile item) must fail closed. Historical evidence may
            // not conceal inconsistent real execution records.
            $source = 'invalid_result';
        } elseif ($attestation) {
            $change = $this->changeOfAttestation($list, $profileItem, $attestation);
            $state = $change ? self::STATE_LEGACY_STALE : self::STATE_LEGACY_ACCEPTED;
            $source = $change ? 'legacy_stale' : 'legacy';
        }

        return $this->entry($list, $profileItem, [
            'state' => $state,
            'source' => $source,
            'result' => $line,
            'attestation' => $attestation,
            'change' => $change,
        ]);
    }

    /**
     * Steps of a finished list that say nothing about the device as it is now:
     * their part or specification was replaced, or they belong to a part that
     * was placed afterwards. Steps that were only added later are not among them.
     *
     * @param array<string, mixed> $list
     * @param Collection<int, array<string, mixed>> $entries
     * @return Collection<int, array<string, mixed>>
     */
    private function changedSinceFinishing(array $list, Collection $entries): Collection
    {
        $gatingIds = $this->gating($entries)->map(fn (array $entry): int => (int) $entry['profile_item']->id);
        $knownIds = $entries->map(fn (array $entry): int => (int) $entry['profile_item']->id);
        $replaced = $entries
            // A part that did not pass is replaced in the list itself.
            ->filter(fn (array $entry): bool => $entry['change'] !== null
                && !self::isOpen($entry['state'])
                && ($this->applies($list, $entry['profile_item']) || $this->componentIsOut($list, $entry['profile_item'])))
            ->map(fn (array $entry): array => [
                ...$entry,
                'required' => $gatingIds->contains((int) $entry['profile_item']->id),
            ]);
        $placed = $list['profile']->items
            ->filter(fn (WorkflowProfileItem $profileItem): bool => $profileItem->item !== null
                && !$knownIds->contains((int) $profileItem->id)
                && $this->applies($list, $profileItem))
            ->map(fn (WorkflowProfileItem $profileItem): array => [
                'profile_item' => $profileItem,
                'component_ids' => $this->placedAfterwards($list, $profileItem),
            ])
            ->filter(fn (array $step): bool => $step['component_ids'] !== [])
            ->map(fn (array $step): array => $this->entry($list, $step['profile_item'], [
                'state' => self::STATE_PENDING,
                'source' => WorkflowCheckValidity::CHANGED_COMPONENT,
                'result' => null,
                'attestation' => null,
                'change' => new WorkflowCheckChange(
                    WorkflowCheckValidity::CHANGED_COMPONENT,
                    $step['component_ids']
                ),
            ]));

        return $replaced->concat($placed)->values();
    }

    /**
     * @param array<string, mixed> $list
     * @param Collection<int, array<string, mixed>> $entries
     * @return Collection<int, WorkflowCheckChange>
     */
    private function changesSinceAnswers(array $list, Collection $entries): Collection
    {
        return $list['run_is_current']
            ? $entries
                ->flatMap(fn (array $entry): Collection => $this->linesOf($list, $entry['profile_item'])
                    ->map(fn (TestResult $line): array => [
                        'id' => (int) $line->id,
                        'change' => $list['validity']->resultChange(
                            $line,
                            $entry['item'],
                            $entry['expected_value'],
                            $list['has_left']
                        ),
                    ]))
                ->whereNotNull('change')
                ->mapWithKeys(fn (array $line): array => [$line['id'] => $line['change']])
            : collect();
    }

    /**
     * @param array<string, mixed> $list
     * @param array<string, mixed> $judgement
     * @return array<string, mixed>
     */
    private function entry(array $list, WorkflowProfileItem $profileItem, array $judgement): array
    {
        $item = $profileItem->item;
        $changes = $this->changesOf($list, $profileItem);

        return [
            'profile' => $list['profile'],
            'profile_item' => $profileItem,
            'item' => $item,
            'label' => $list['profile']->name . ': ' . $item->name,
            'required' => (bool) ($list['steps'][(int) $profileItem->id] ?? $profileItem->is_required),
            'expected_value' => $this->expectedValue($list, $profileItem),
            // What happened since each earlier answer of this step.
            'earlier_changes' => $changes,
            // Nothing took the place of the part that this step was done for.
            'component_missing' => ($judgement['change'] !== null || self::isOpen($judgement['state']))
                && $this->hasAnswer($list, $profileItem)
                && $list['validity']->componentIsMissing($item, $changes),
            ...$judgement,
        ];
    }

    /**
     * A finished list keeps its steps. Any other list follows the device and the
     * workflow, as long as the device is here. A step stops applying when its
     * part is taken out: when it was done already it stays on the list, or the
     * device would look finished.
     *
     * @param array<string, mixed> $list
     */
    private function isOnList(array $list, WorkflowProfileItem $profileItem): bool
    {
        return match (true) {
            $list['steps'] !== null => array_key_exists((int) $profileItem->id, $list['steps']),
            $list['is_closed'] && !$this->isRecorded($list, $profileItem) => false,
            default => $this->applies($list, $profileItem) || $this->componentIsOut($list, $profileItem),
        };
    }

    /**
     * @param array<string, mixed> $list
     */
    private function isRecorded(array $list, WorkflowProfileItem $profileItem): bool
    {
        return $list['attestations']->has($profileItem->id) || $this->linesOf($list, $profileItem)->isNotEmpty();
    }

    /**
     * Whether the part that a step was done for is out of the device.
     *
     * @param array<string, mixed> $list
     */
    private function componentIsOut(array $list, WorkflowProfileItem $profileItem): bool
    {
        return $this->hasAnswer($list, $profileItem)
            && $list['validity']->componentIsOut($profileItem->item, $this->changesOf($list, $profileItem));
    }

    /**
     * What happened to the device since each time this step was done.
     *
     * @param array<string, mixed> $list
     * @return Collection<int, WorkflowCheckChange>
     */
    private function changesOf(array $list, WorkflowProfileItem $profileItem): Collection
    {
        /** @var WorkflowLegacyAttestation|null $attestation */
        $attestation = $list['attestations']->get($profileItem->id);

        return ($list['run_is_current'] ? $this->linesOf($list, $profileItem) : collect())
            ->map(fn (TestResult $line): ?WorkflowCheckChange => $list['validity']->resultChange(
                $line,
                $profileItem->item,
                $this->expectedValue($list, $profileItem),
                $list['has_left']
            ))
            ->push($attestation ? $this->changeOfAttestation($list, $profileItem, $attestation) : null)
            ->filter()
            ->values();
    }

    /**
     * Parts of a step that were placed when the list was finished and the step
     * was already part of the workflow.
     *
     * @param array<string, mixed> $list
     * @return array<int, int>
     */
    private function placedAfterwards(array $list, WorkflowProfileItem $profileItem): array
    {
        $since = collect([$list['passed_at'], $profileItem->created_at])->filter()->max();

        return $since ? $list['validity']->placedSince($profileItem->item, $since) : [];
    }

    /**
     * The part of an earlier line in the same list can be back.
     *
     * @param array<string, mixed> $list
     * @param Collection<int, TestResult> $lines
     */
    private function changeOfRecordedLine(
        array $list,
        WorkflowProfileItem $profileItem,
        TestResult $line,
        Collection $lines
    ): ?WorkflowCheckChange {
        $counts = $list['validity']->lineThatCounts(
            $lines,
            $profileItem->item,
            $this->expectedValue($list, $profileItem),
            $list['has_left']
        );

        return $counts['line']?->status === TestResult::STATUS_PASS && $counts['change'] === null
            ? null
            : $list['validity']->resultChange(
                $line,
                $profileItem->item,
                $this->expectedValue($list, $profileItem),
                $list['has_left']
            );
    }

    /**
     * @param array<string, mixed> $list
     */
    private function changeOfAttestation(
        array $list,
        WorkflowProfileItem $profileItem,
        WorkflowLegacyAttestation $attestation
    ): ?WorkflowCheckChange {
        return $list['validity']->attestationChange(
            $attestation,
            $profileItem->item,
            $this->expectedValue($list, $profileItem),
            $list['has_left']
        );
    }

    /**
     * @param array<string, mixed> $list
     * @return Collection<int, TestResult>
     */
    private function linesOf(array $list, WorkflowProfileItem $profileItem): Collection
    {
        return $list['lines']
            ->get($profileItem->id, collect())
            ->filter(fn (TestResult $result): bool =>
                (int) $result->workflow_item_id === (int) $profileItem->workflow_item_id
            )
            ->values();
    }

    /**
     * @param array<string, mixed> $list
     */
    private function applies(array $list, WorkflowProfileItem $profileItem): bool
    {
        return $list['definition']['profile_items']->contains('id', $profileItem->id);
    }

    /**
     * @param array<string, mixed> $list
     */
    private function hasAnswer(array $list, WorkflowProfileItem $profileItem): bool
    {
        return $list['attestations']->has($profileItem->id)
            || ($list['run_is_current'] && $this->linesOf($list, $profileItem)->contains(
                fn (TestResult $result): bool => $result->status !== TestResult::STATUS_NVT
            ));
    }

    /**
     * @param array<string, mixed> $list
     */
    private function expectedValue(array $list, WorkflowProfileItem $profileItem): ?string
    {
        return $this->definitions->attributeFor($profileItem->item, $list['definition'])?->value;
    }

    public static function stateOf(TestResult $result): string
    {
        return match ($result->status) {
            TestResult::STATUS_PASS => self::STATE_PASSED,
            TestResult::STATUS_FAIL => self::STATE_FAILED,
            default => self::STATE_PENDING,
        };
    }

    /**
     * The steps that decide whether a list is complete: the required ones, or
     * all of them when the workflow has no required steps.
     *
     * @param Collection<int, array<string, mixed>> $entries
     * @return Collection<int, array<string, mixed>>
     */
    private function gating(Collection $entries): Collection
    {
        $required = $entries->where('required', true)->values();

        return $required->isNotEmpty() ? $required : $entries;
    }

    /**
     * @param array<string, mixed> $evidence
     * @return Collection<int, array<string, mixed>>
     */
    private function entriesWithoutLine(array $evidence): Collection
    {
        return $evidence['run_is_current'] && !$evidence['finished']
            ? $evidence['entries']
                ->filter(fn (array $entry): bool => in_array($entry['source'], self::SOURCES_WITHOUT_LINE, true))
                ->values()
            : collect();
    }
}
