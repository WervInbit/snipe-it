<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\TestRun;
use App\Models\WorkflowProfile;
use Illuminate\Support\Collection;

class WorkflowReadinessService
{
    public function __construct(
        private readonly WorkflowItemEvidenceService $evidence,
        private readonly PostSwapCheckResolver $postSwapChecks
    ) {
    }

    /**
     * @param Collection<int, WorkflowProfile> $profiles
     * @param array<string, mixed>|null $device The described device when the caller already has it.
     * @return array<string, mixed>
     */
    public function summary(Asset $asset, Collection $profiles, ?array $device = null): array
    {
        $runs = collect();
        $failed = collect();
        $incomplete = collect();
        $missingProfiles = collect();
        $itemStates = collect();
        $profileEvidence = collect();

        foreach ($profiles as $profile) {
            $run = TestRun::query()
                ->where('asset_id', $asset->id)
                ->where('workflow_profile_id', $profile->id)
                ->with(['results.type', 'results.attributeDefinition'])
                ->currentFirst()
                ->first();
            if ($run) {
                $runs->push($run);
            }

            $resolved = $this->evidence->forProfile($asset, $profile, $run, device: $device);
            $profileEvidence->put((int) $profile->id, $resolved);
            $itemStates = $itemStates->concat($resolved['entries']);

            foreach ($resolved['gating_entries'] as $entry) {
                if ($entry['state'] === WorkflowItemEvidenceService::STATE_FAILED) {
                    $failed->push($entry['label']);
                } elseif (WorkflowItemEvidenceService::isOpen($entry['state'])) {
                    $incomplete->push(self::label($entry));
                }
            }

            if (!$resolved['ready']) {
                $missingProfiles->push($profile->name);
            }
        }

        // A finished workflow stays finished. What was replaced since then has
        // a check of its own, and that one is named instead of the workflow.
        $checks = $this->postSwapChecks->resolve($asset, $profileEvidence->values());

        foreach ($checks['open']['open_entries'] ?? [] as $entry) {
            $entry['state'] === WorkflowItemEvidenceService::STATE_FAILED
                ? $failed->push($entry['label'])
                : $incomplete->push(self::label($entry));
        }

        $runs = $runs->concat($checks['done']->pluck('run'))->push($checks['open']['run'] ?? null)->filter()->values();
        $legacyAccepted = $itemStates->where('state', WorkflowItemEvidenceService::STATE_LEGACY_ACCEPTED)->values();
        $legacyStale = $itemStates->where('state', WorkflowItemEvidenceService::STATE_LEGACY_STALE)->values();
        $hasActual = $itemStates->concat($checks['steps'])->contains(fn (array $entry): bool => in_array(
            $entry['state'],
            [WorkflowItemEvidenceService::STATE_PASSED, WorkflowItemEvidenceService::STATE_FAILED],
            true
        ));
        $basis = match (true) {
            $missingProfiles->isNotEmpty() || $failed->isNotEmpty() || $incomplete->isNotEmpty() => 'pending',
            $hasActual && $legacyAccepted->isNotEmpty() => 'mixed',
            $legacyAccepted->isNotEmpty() => 'legacy',
            default => 'actual',
        };

        return [
            'run' => $runs->sortByDesc(fn ($run) => sprintf(
                '%s-%020d',
                optional($run->started_at)->format('Y-m-d H:i:s.u') ?? '',
                $run->id
            ))->first(),
            'runs' => $runs,
            'failed' => $failed->unique()->values(),
            'incomplete' => $incomplete->unique()->values(),
            // Compatibility: this now means unsatisfied requirements, not
            // literally that a workflow_runs row is absent.
            'missing_run' => $missingProfiles->isNotEmpty(),
            'missing_profiles' => $missingProfiles->unique()->values(),
            'missing_requirements' => $incomplete->unique()->values(),
            'item_states' => $itemStates->values(),
            'legacy_accepted' => $legacyAccepted,
            'legacy_stale' => $legacyStale,
            'evidence_basis' => $basis,
            'profile_evidence' => $profileEvidence,
            'component_check' => $checks['open'],
        ];
    }

    /**
     * @param array<string, mixed> $entry
     */
    private static function label(array $entry): string
    {
        return $entry['component_missing']
            ? trans('tests.component_missing_label', ['check' => $entry['label']])
            : $entry['label'];
    }

    public function isReady(Asset $asset, Collection $profiles): bool
    {
        $summary = $this->summary($asset, $profiles);

        return !$summary['missing_run']
            && $summary['failed']->isEmpty()
            && $summary['incomplete']->isEmpty();
    }
}
