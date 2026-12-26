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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkflowItemEvidenceService
{
    public const STATE_PASSED = 'passed';
    public const STATE_FAILED = 'failed';
    public const STATE_PENDING = 'pending';
    public const STATE_LEGACY_ACCEPTED = 'legacy_accepted';
    public const STATE_LEGACY_STALE = 'legacy_stale';

    /** Sources of an answered check that has to be done again. */
    public const REOPENED_SOURCES = [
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
        $validity = new WorkflowCheckValidity($asset);
        // Runs without a stored fingerprint predate reliable run contexts.
        $runIsCurrent = $run !== null
            && (int) $run->model_number_id === (int) $asset->getAttribute('model_number_id')
            && is_string($run->readiness_context_hash)
            && strlen($run->readiness_context_hash) === 64;
        // A device that left with its work finished is not asked for steps or
        // specifications that were changed afterwards.
        $finishedBeforeLeaving = $runIsCurrent
            && $run->finished_at !== null
            && $this->hasLeft($asset);

        $resultsByProfileItem = ($run?->results ?? collect())
            ->filter(fn (TestResult $result): bool => $result->workflow_profile_item_id !== null)
            ->groupBy('workflow_profile_item_id');
        $attestations = WorkflowLegacyAttestation::query()
            ->forAsset($asset)
            ->active()
            ->where('workflow_profile_id', $profile->id)
            ->get()
            ->keyBy('workflow_profile_item_id');

        // A step stops applying when its part is taken out. When it was done
        // already it stays on the list, or the device would look finished.
        $applicableIds = $definition['profile_items']->pluck('id');
        $profileItems = $profile->items->filter(fn (WorkflowProfileItem $profileItem): bool =>
            $applicableIds->contains($profileItem->id)
            || ($profileItem->item !== null
                && ($attestations->has($profileItem->id)
                    || ($runIsCurrent && $resultsByProfileItem->get($profileItem->id, collect())->contains(
                        fn (TestResult $result): bool => $result->status !== TestResult::STATUS_NVT
                    )))
                && $validity->missesPartOf($profileItem->item))
        );

        $entries = $profileItems->map(function (
            WorkflowProfileItem $profileItem
        ) use (
            $resultsByProfileItem,
            $attestations,
            $definition,
            $validity,
            $runIsCurrent,
            $finishedBeforeLeaving,
            $profile
        ): array {
            $item = $profileItem->item;
            $matchingResults = $resultsByProfileItem->get($profileItem->id, collect())
                ->filter(fn (TestResult $result): bool =>
                    (int) $result->workflow_item_id === (int) $profileItem->workflow_item_id
                )
                ->values();
            /** @var TestResult|null $result */
            $result = $matchingResults->count() === 1 ? $matchingResults->first() : null;
            /** @var WorkflowLegacyAttestation|null $attestation */
            $attestation = $attestations->get($profileItem->id);
            $expectedValue = $this->definitions->attributeFor($item, $definition)?->value;
            $state = self::STATE_PENDING;
            $source = 'none';

            if ($result && $runIsCurrent) {
                $change = $result->status === TestResult::STATUS_NVT
                    ? null
                    : $validity->resultChange($result, $item, $expectedValue);

                if ($finishedBeforeLeaving && $change === WorkflowCheckValidity::CHANGED_VALUE) {
                    $change = null;
                }

                $state = match (true) {
                    $change !== null => self::STATE_PENDING,
                    $result->status === TestResult::STATUS_PASS => self::STATE_PASSED,
                    $result->status === TestResult::STATUS_FAIL => self::STATE_FAILED,
                    default => self::STATE_PENDING,
                };
                $source = $change ?? 'result';
            } elseif ($matchingResults->contains(
                fn (TestResult $candidate): bool => $candidate->status === TestResult::STATUS_FAIL
            )) {
                // A real failure remains visible even when the run belongs to
                // another model number. Legacy evidence must never hide it.
                $state = self::STATE_FAILED;
                $source = 'stale_result';
            } elseif ($runIsCurrent && $matchingResults->isNotEmpty()) {
                // A malformed current run (for example duplicate results for
                // one profile item) must fail closed. Historical evidence may
                // not conceal inconsistent real execution records.
                $state = self::STATE_PENDING;
                $source = 'invalid_result';
            } elseif ($attestation && $validity->attestationChange($attestation, $item, $expectedValue) === null) {
                $state = self::STATE_LEGACY_ACCEPTED;
                $source = 'legacy';
            } elseif ($attestation) {
                $state = self::STATE_LEGACY_STALE;
                $source = 'legacy_stale';
            }

            return [
                'profile' => $profile,
                'profile_item' => $profileItem,
                'item' => $item,
                'label' => $profile->name . ': ' . $item->name,
                'required' => (bool) $profileItem->is_required
                    && (! $finishedBeforeLeaving || ! $result || $result->is_required),
                'state' => $state,
                'source' => $source,
                'result' => $result,
                'attestation' => $attestation,
                'expected_value' => $expectedValue,
            ];
        })->values();

        if ($finishedBeforeLeaving) {
            $entries = $entries->reject(fn (array $entry): bool => $entry['source'] === 'none')->values();
        }

        $requiredEntries = $entries->where('required', true)->values();
        $gatingEntries = $requiredEntries->isNotEmpty() ? $requiredEntries : $entries;
        $hasActual = $entries->contains(fn (array $entry): bool => $entry['result'] !== null);
        $hasLegacy = $entries->contains(
            fn (array $entry): bool => $entry['state'] === self::STATE_LEGACY_ACCEPTED
        );
        $hasFailure = $gatingEntries->contains(
            fn (array $entry): bool => $entry['state'] === self::STATE_FAILED
        );
        $hasPending = $gatingEntries->contains(fn (array $entry): bool => in_array(
            $entry['state'],
            [self::STATE_PENDING, self::STATE_LEGACY_STALE],
            true
        ));
        $answered = !$hasPending && $gatingEntries->isNotEmpty();
        $ready = $answered && !$hasFailure && (!$hasActual || $runIsCurrent);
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
            'run_is_current' => $runIsCurrent,
            'entries' => $entries,
            'gating_entries' => $gatingEntries,
            'reopened' => $entries
                ->whereIn('source', self::REOPENED_SOURCES)
                ->keyBy(fn (array $entry): int => (int) $entry['result']->id),
            'answered' => $answered,
            'ready' => $ready,
            'has_failure' => $hasFailure,
            'has_pending' => $hasPending,
            'has_actual' => $hasActual,
            'has_legacy' => $hasLegacy,
            'basis' => $basis,
            'usable_attestations' => $entries
                ->where('state', self::STATE_LEGACY_ACCEPTED)
                ->pluck('attestation')
                ->filter()
                ->values(),
        ];
    }

    /**
     * @param array<string, mixed>|null $definition
     */
    public function syncRunFinishedAt(TestRun $run, ?array $definition = null): void
    {
        $run->loadMissing('asset', 'profile', 'results');
        if (!$run->asset) {
            return;
        }

        if ($run->profile && $run->isLatest()) {
            $evidence = $this->forProfile($run->asset, $run->profile, $run, $definition);
            $isComplete = $evidence['run_is_current'] && $evidence['answered'];
        } else {
            $required = $run->results->where('is_required', true);
            $gating = $required->isNotEmpty() ? $required : $run->results;
            $isComplete = $gating->isNotEmpty()
                && $gating->every(fn (TestResult $result): bool => $result->status !== TestResult::STATUS_NVT);
        }

        if ($isComplete && $run->finished_at === null) {
            $run->finished_at = now();
        } elseif (!$isComplete && $run->finished_at !== null) {
            $run->finished_at = null;
        }

        if ($run->isDirty('finished_at')) {
            $run->save();
        }
    }

    /**
     * Store what an answer was given for, so later part swaps and changed
     * specifications can be told apart from edits that do not matter.
     *
     * @param array<string, mixed> $definition
     */
    public function rememberContext(TestResult $result, Asset $asset, array $definition): void
    {
        $attribute = $this->definitions->attributeFor($result->type, $definition);

        $result->component_snapshot = (new WorkflowCheckValidity($asset))->snapshot();
        $result->attribute_definition_id = $result->type?->attribute_definition_id;
        $result->expected_value = $attribute?->value;
        $result->expected_raw_value = $attribute?->rawValue;
    }

    /**
     * Give the current run an open check for every step that was added to its
     * workflow, or started to apply to the device, after the run was started.
     *
     * @param array<string, mixed> $evidence
     */
    public function addMissingResults(Asset $asset, TestRun $run, array $evidence): bool
    {
        if ($this->entriesWithoutResult($evidence)->isEmpty() || $this->hasLeft($asset)) {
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

            $evidence = $this->forProfile($lockedAsset, $latestRun->profile, $latestRun);
            $missing = $this->entriesWithoutResult($evidence);

            foreach ($missing as $entry) {
                $latestRun->results()->create(
                    $this->definitions->openResultAttributes($entry['profile_item'], $evidence['definition'])
                );
            }

            return $missing->isNotEmpty();
        });
    }

    /**
     * Right before a device leaves, only work that is complete at that moment
     * may stay marked as finished. From then on that mark decides.
     */
    public function syncFinishedRuns(Asset $asset): void
    {
        TestRun::query()
            ->where('asset_id', $asset->id)
            ->currentFirst()
            ->get()
            ->unique('workflow_profile_id')
            ->filter(fn (TestRun $run): bool => $run->finished_at !== null)
            ->each(fn (TestRun $run) => $this->syncRunFinishedAt($run));
    }

    /**
     * @param array<string, mixed> $evidence
     * @return Collection<int, array<string, mixed>>
     */
    private function entriesWithoutResult(array $evidence): Collection
    {
        return $evidence['run_is_current']
            ? $evidence['entries']
                ->filter(fn (array $entry): bool => in_array($entry['source'], ['none', 'legacy_stale'], true))
                ->values()
            : collect();
    }

    /**
     * Sold, taken apart or destroyed. While its status changes, a device that
     * leaves is judged one last time and one that comes back is judged again.
     */
    private function hasLeft(Asset $asset): bool
    {
        return collect([$asset->getOriginal('status_id'), $asset->getAttribute('status_id')])
            ->unique()
            ->every(fn ($statusId): bool => $statusId !== null
                && $this->statusGuard->isLockedStatus(Statuslabel::query()->find($statusId)));
    }
}
