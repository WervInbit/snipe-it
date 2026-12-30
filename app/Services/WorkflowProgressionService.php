<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\TestRun;
use App\Models\WorkflowProfile;
use Illuminate\Support\Collection;

class WorkflowProgressionService
{
    public const STATE_NOT_STARTED = 'not_started';
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_COMPLETED_WITH_ISSUES = 'completed_with_issues';
    public const STATE_COMPLETED_SUCCESSFULLY = 'completed_successfully';
    public const STATE_COMPLETED_WITH_LEGACY_EVIDENCE = 'completed_with_legacy_evidence';
    public const STATE_STALE = 'stale';

    /** States of a workflow that was filled in completely. */
    public const COMPLETED_STATES = [
        self::STATE_COMPLETED_WITH_ISSUES,
        self::STATE_COMPLETED_SUCCESSFULLY,
        self::STATE_COMPLETED_WITH_LEGACY_EVIDENCE,
    ];

    /** States of a workflow that other workflows were waiting for. */
    private const SATISFYING_STATES = [
        self::STATE_COMPLETED_SUCCESSFULLY,
        self::STATE_COMPLETED_WITH_LEGACY_EVIDENCE,
    ];

    public function __construct(
        private readonly WorkflowItemEvidenceService $evidence,
        private readonly WorkflowRunDefinitionService $definitions,
        private readonly PostSwapCheckResolver $postSwapChecks
    ) {
    }

    /**
     * The workflows of a device in their order.
     *
     * @param array<string, mixed>|null $device The described device when the caller already has it.
     */
    public function forAsset(Asset $asset, ?array $device = null): Collection
    {
        return $this->overview($asset, $device)['workflows'];
    }

    /**
     * The workflows of a device in their order, and the Post-Swap Component
     * Checks with the workflow that each one comes after.
     *
     * @param array<string, mixed>|null $device The described device when the caller already has it.
     * @return array{
     *     workflows: Collection<int, array<string, mixed>>,
     *     open_check: array<string, mixed>|null,
     *     component_checks: Collection<int, array<string, mixed>>,
     *     checked_steps: Collection<int, array<string, mixed>>,
     *     definition: array<string, mixed>
     * }
     */
    public function overview(Asset $asset, ?array $device = null): array
    {
        $profiles = WorkflowProfile::query()
            ->active()
            ->forAsset($asset)
            ->whereHas('items')
            ->with(['prerequisites.items', 'items.item'])
            ->ordered()
            ->get();
        $profiles = $this->sortProfilesByDependencies($profiles);
        $device ??= $this->definitions->describeDevice($asset);
        $applicableItemIds = collect($device['applicable_item_ids'])->flip();

        $runsByProfile = TestRun::query()
            ->where('asset_id', $asset->id)
            ->whereIn('workflow_profile_id', $profiles->pluck('id'))
            ->with('results')
            ->currentFirst()
            ->get()
            ->groupBy('workflow_profile_id');

        $rows = $profiles->values()->map(function (
            WorkflowProfile $profile,
            int $index
        ) use (
            $asset,
            $device,
            $runsByProfile,
            $applicableItemIds
        ): array {
            /** @var TestRun|null $run */
            $run = $runsByProfile->get($profile->id, collect())->first();
            $resolved = $this->evidence->forProfile($asset, $profile, $run, device: $device);

            return [
                'position' => $index + 1,
                'profile' => $profile,
                'run' => $run,
                'evidence' => $resolved,
                'state' => $this->runState($resolved, $run),
                'has_applicable_items' => $profile->items->contains(
                    fn ($profileItem): bool => $profileItem->item !== null
                        && $applicableItemIds->has((int) $profileItem->workflow_item_id)
                ),
            ];
        });

        $checks = $this->postSwapChecks->resolve($asset, $rows->pluck('evidence'));
        $openCheck = $checks['open'];
        $resolvedRows = collect();
        $resolvedRowsByProfile = collect();
        $rowProfileIds = $rows
            ->pluck('profile.id')
            ->map(fn ($id): int => (int) $id);

        foreach ($rows as $row) {
            /** @var WorkflowProfile $profile */
            $profile = $row['profile'];
            // A finished list still counts when its last part was taken out.
            $row['configuration_blocked'] = !$row['has_applicable_items'] && !$row['evidence']['finished'];
            $prerequisites = $profile->prerequisites->map(function (
                WorkflowProfile $prerequisite
            ) use ($resolvedRowsByProfile, $rowProfileIds): array {
                $prerequisiteRow = $resolvedRowsByProfile->get($prerequisite->id);

                if (!$prerequisiteRow) {
                    $unresolvedApplicableProfile = $rowProfileIds->contains((int) $prerequisite->id);
                    $configurationBlocked = !$prerequisite->is_active
                        || $prerequisite->items->isEmpty()
                        || $unresolvedApplicableProfile;

                    return [
                        'profile_id' => (int) $prerequisite->id,
                        'profile_name' => $prerequisite->name,
                        'actual_state' => !$prerequisite->is_active
                            ? 'inactive'
                            : ($prerequisite->items->isEmpty()
                                ? 'empty'
                                : ($unresolvedApplicableProfile ? 'invalid_dependency_graph' : 'not_applicable')),
                        'satisfying_run_id' => null,
                        'prerequisites_satisfied' => !$configurationBlocked,
                        'satisfied' => !$configurationBlocked,
                    ];
                }

                $actualState = $prerequisiteRow['configuration_blocked']
                    ? 'empty'
                    : $prerequisiteRow['state'];
                $prerequisiteChainSatisfied = $prerequisiteRow['dependencies_satisfied'];
                $satisfied = !$prerequisiteRow['configuration_blocked']
                    && in_array($actualState, self::SATISFYING_STATES, true)
                    && $prerequisiteChainSatisfied;

                return [
                    'profile_id' => (int) $prerequisite->id,
                    'profile_name' => $prerequisite->name,
                    'actual_state' => $actualState,
                    'satisfying_run_id' => $satisfied ? $prerequisiteRow['run']?->id : null,
                    'prerequisites_satisfied' => $prerequisiteChainSatisfied,
                    'satisfied' => $satisfied,
                ];
            })->values();

            // Whatever builds on a workflow that needs a Post-Swap Component
            // Check waits for it. Work that is under way can go on.
            $buildsOnCheck = $openCheck !== null && $profile->prerequisites->contains(
                function (WorkflowProfile $prerequisite) use ($resolvedRowsByProfile): bool {
                    $prerequisiteRow = $resolvedRowsByProfile->get($prerequisite->id);

                    return $prerequisiteRow !== null
                        && in_array($prerequisiteRow['state'], self::SATISFYING_STATES, true)
                        && $prerequisiteRow['leads_to_check'];
                }
            );
            $row['leads_to_check'] = $openCheck !== null
                && ($buildsOnCheck || $openCheck['profiles']->contains('id', $profile->id));

            if ($buildsOnCheck && $row['state'] === self::STATE_NOT_STARTED) {
                $prerequisites->push([
                    'profile_id' => null,
                    'profile_name' => $openCheck['title'],
                    'actual_state' => $openCheck['state'],
                    'satisfying_run_id' => null,
                    'prerequisites_satisfied' => true,
                    'satisfied' => false,
                ]);
            }

            $blockers = $prerequisites->where('satisfied', false)->values();
            $hasExistingRun = $row['run'] !== null;

            $row['prerequisites'] = $prerequisites;
            $row['blockers'] = $blockers;
            $row['dependencies_satisfied'] = $blockers->isEmpty();
            $row['can_continue'] = $row['state'] === self::STATE_IN_PROGRESS;
            $row['dependency_override_required'] = $blockers->isNotEmpty() && !$row['can_continue'];
            $row['repeat_override_required'] = $hasExistingRun
                && !$row['can_continue']
                && $profile->repeat_policy !== WorkflowProfile::REPEAT_NEVER;
            $row['repeat_forbidden'] = $hasExistingRun
                && !$row['can_continue']
                && $profile->repeat_policy === WorkflowProfile::REPEAT_NEVER;
            $row['can_start'] = !$row['can_continue']
                && $row['has_applicable_items']
                && !$row['dependency_override_required']
                && !$row['repeat_override_required']
                && !$row['repeat_forbidden'];
            $row['execution_level'] = $profile->execution_level;

            $resolvedRows->push($row);
            $resolvedRowsByProfile->put((int) $profile->id, $row);
        }

        return [
            'workflows' => $resolvedRows->values(),
            'open_check' => $openCheck,
            'component_checks' => $this->placeChecks($checks, $resolvedRows),
            'checked_steps' => $checks['steps'],
            'definition' => $this->definitions->forDevice($device),
        ];
    }

    /**
     * An open check comes after the last workflow that was filled in, because
     * that is where the device is now. A check that passed stays where it was.
     *
     * @param array{open: array<string, mixed>|null, done: Collection<int, array<string, mixed>>} $checks
     * @param Collection<int, array<string, mixed>> $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function placeChecks(array $checks, Collection $rows): Collection
    {
        $completed = $rows->filter(fn (array $row): bool => in_array($row['state'], self::COMPLETED_STATES, true));
        $lastBefore = fn (array $check): ?array => $completed->last(
            fn (array $row): bool => $check['finished_at'] === null
                || $row['run'] === null
                || $check['profiles']->contains('id', $row['profile']->id)
                || ($row['run']->finished_at !== null
                    && $row['run']->finished_at->lessThanOrEqualTo($check['finished_at']))
        );

        return $checks['done']
            ->concat([$checks['open']])
            ->filter()
            ->map(fn (array $check): array => [
                ...$check,
                'after_profile_id' => $lastBefore($check)['profile']->id ?? null,
            ])
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forProfile(Asset $asset, WorkflowProfile $profile): ?array
    {
        return $this->forAsset($asset)
            ->first(fn (array $row): bool => (int) $row['profile']->id === (int) $profile->id);
    }

    /**
     * @param array<string, mixed> $resolved
     */
    private function runState(array $resolved, ?TestRun $run): string
    {
        if ($run && !$resolved['run_is_current']) {
            return self::STATE_STALE;
        }

        if (!$resolved['answered']) {
            return $run ? self::STATE_IN_PROGRESS : self::STATE_NOT_STARTED;
        }

        if ($resolved['has_failure']) {
            return self::STATE_COMPLETED_WITH_ISSUES;
        }

        return $resolved['has_legacy']
            ? self::STATE_COMPLETED_WITH_LEGACY_EVIDENCE
            : self::STATE_COMPLETED_SUCCESSFULLY;
    }

    /**
     * Keep the administrator's display order as the stable preference while
     * guaranteeing that applicable prerequisites are numbered first.
     *
     * @param Collection<int, WorkflowProfile> $profiles
     * @return Collection<int, WorkflowProfile>
     */
    private function sortProfilesByDependencies(Collection $profiles): Collection
    {
        $remaining = $profiles->keyBy(fn (WorkflowProfile $profile): int => (int) $profile->id);
        $applicableIds = $remaining->keys()->map(fn ($id): int => (int) $id)->all();
        $sorted = collect();

        while ($remaining->isNotEmpty()) {
            $next = $remaining->first(function (WorkflowProfile $profile) use ($remaining, $applicableIds): bool {
                return $profile->prerequisites
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->intersect($applicableIds)
                    ->every(fn (int $id): bool => !$remaining->has($id));
            });

            if (!$next) {
                // Persisted cycles are prevented by the admin validator. This
                // fallback keeps the list usable if legacy/manual data is bad.
                return $sorted->concat($remaining->values())->values();
            }

            $sorted->push($next);
            $remaining->forget((int) $next->id);
        }

        return $sorted->values();
    }
}
