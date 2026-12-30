<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\WorkflowProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Works out which Post-Swap Component Check a device needs.
 *
 * A finished workflow stays finished. When a part or specification is replaced
 * afterwards, only the steps that belong to it are asked again, once, whatever
 * the number of workflows they are in. Nothing is stored for that until someone
 * starts the check. A started check is a run without a workflow of its own, with
 * one line per step.
 */
class PostSwapCheckResolver
{
    public function __construct(
        private readonly WorkflowItemEvidenceService $evidence,
        private readonly WorkflowRunDefinitionService $definitions
    ) {
    }

    /**
     * @param Collection<int, array<string, mixed>> $evidences How the workflows of the device are judged, in their order.
     * @return array{
     *     open: array<string, mixed>|null,
     *     done: Collection<int, array<string, mixed>>,
     *     steps: Collection<int, array<string, mixed>>
     * }
     */
    public function resolve(Asset $asset, Collection $evidences): array
    {
        $needs = $this->needs($evidences);
        $runs = TestRun::query()
            ->componentChecks()
            ->where('asset_id', $asset->id)
            ->where('model_number_id', $asset->getAttribute('model_number_id'))
            ->with(['results.type', 'results.profileItem.profile'])
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();

        // A check that was started for these steps and did not pass goes on.
        $run = $runs->last(fn (TestRun $run): bool => !$this->hasPassed($run, $needs)
            && $run->results->contains(fn (TestResult $line): bool => $needs->has((int) $line->workflow_item_id)));
        $steps = $needs
            ->map(fn (array $need): array => $this->judge($asset, $need, $run, $runs))
            ->values();

        return [
            'open' => $this->openCheck($steps, $run),
            'done' => $this->doneChecks($evidences, $needs, $runs),
            // Every step that was asked again, also when it passed already.
            'steps' => $steps,
        ];
    }

    /**
     * The steps to do again, by the id of the step. One step can be part of
     * several finished workflows.
     *
     * @param Collection<int, array<string, mixed>> $evidences
     * @return Collection<int, array<string, mixed>>
     */
    private function needs(Collection $evidences): Collection
    {
        return $evidences
            ->flatMap(fn (array $evidence): Collection => $evidence['follow_up']->map(fn (array $entry): array => [
                ...$entry,
                'definition' => $evidence['definition'],
            ]))
            ->groupBy(fn (array $entry): int => (int) $entry['item']->id)
            ->map(function (Collection $entries): array {
                $required = $entries->where('required', true);
                // Whoever does the step must be allowed to do every workflow
                // that requires it.
                $strictest = ($required->isEmpty() ? $entries : $required)
                    ->sortByDesc(fn (array $entry): int => $entry['profile']->executionRank())
                    ->first();

                return [
                    'item' => $entries->first()['item'],
                    'profile_item' => $strictest['profile_item'],
                    'strictest_profile' => $strictest['profile'],
                    'definition' => $entries->first()['definition'],
                    'expected_value' => $entries->first()['expected_value'],
                    'required' => $required->isNotEmpty(),
                    'component_missing' => $entries->contains('component_missing', true),
                    'change' => $entries->pluck('change')->reduce(
                        fn (?WorkflowCheckChange $merged, WorkflowCheckChange $change): WorkflowCheckChange =>
                            $merged ? $merged->mergedWith($change) : $change
                    ),
                    'profiles' => $entries->pluck('profile')->values(),
                ];
            });
    }

    /**
     * @param Collection<int, array<string, mixed>> $steps
     * @return array<string, mixed>|null
     */
    private function openCheck(Collection $steps, ?TestRun $run): ?array
    {
        $entries = $steps
            ->filter(fn (array $entry): bool => $entry['state'] !== WorkflowItemEvidenceService::STATE_PASSED
                || ($run && $entry['result'] && (int) $entry['result']->workflow_run_id === (int) $run->id))
            ->values();
        $strictest = $entries->where('required', true)->pluck('strictest_profile')
            ->sortByDesc(fn (WorkflowProfile $profile): int => $profile->executionRank())
            ->first();
        // An optional step holds nothing up, so it never asks for more rights
        // than the required ones.
        $entries = $entries
            ->reject(fn (array $entry): bool => !$entry['required']
                && $entry['strictest_profile']->executionRank() > (int) $strictest?->executionRank())
            ->values();
        $open = $entries
            ->where('required', true)
            ->where('state', '!=', WorkflowItemEvidenceService::STATE_PASSED)
            ->values();

        // A replaced part with only optional steps holds nothing up.
        if ($open->isEmpty()) {
            return null;
        }

        $required = $entries->where('required', true);
        $hasPending = $open->contains(
            fn (array $entry): bool => WorkflowItemEvidenceService::isOpen($entry['state'])
        );

        return [
            'run' => $run,
            'title' => self::title($required->pluck('item.name')),
            'state' => match (true) {
                !$hasPending => WorkflowProgressionService::STATE_COMPLETED_WITH_ISSUES,
                $run === null => WorkflowProgressionService::STATE_NOT_STARTED,
                default => WorkflowProgressionService::STATE_IN_PROGRESS,
            },
            'details' => $this->details($open, $open->count() === $required->count()),
            'entries' => $entries,
            'open_entries' => $open,
            'profiles' => $open->flatMap(fn (array $entry): Collection => $entry['profiles'])->unique('id')->values(),
            // Who may do this workflow may do the whole check.
            'strictest_profile' => $strictest,
            // Without a part in the device there is nothing to fill in.
            'can_be_done' => $open->contains('component_missing', false),
            'finished_at' => null,
        ];
    }

    /**
     * @param array<string, mixed> $need
     * @param Collection<int, TestRun> $runs
     * @return array<string, mixed>
     */
    private function judge(
        Asset $asset,
        array $need,
        ?TestRun $run,
        Collection $runs
    ): array {
        $item = $need['item'];
        /** @var WorkflowCheckValidity $validity */
        $validity = $need['definition']['validity'];
        $ignoreValues = $this->evidence->hasLeft($asset);
        $linesOf = fn (TestRun $run): Collection => $run->results
            ->filter(fn (TestResult $line): bool => (int) $line->workflow_item_id === (int) $item->id)
            ->values();
        $counts = $run
            ? $validity->lineThatCounts($linesOf($run), $item, $need['expected_value'], $ignoreValues)
            : ['line' => null, 'change' => null, 'conflict' => false];
        $line = $counts['line'];
        $state = $line && $counts['change'] === null
            ? WorkflowItemEvidenceService::stateOf($line)
            : WorkflowItemEvidenceService::STATE_PENDING;

        if (WorkflowItemEvidenceService::isOpen($state)) {
            // A part that passed an earlier check can be back.
            $earlier = $runs
                ->reject(fn (TestRun $other): bool => $run !== null && $other->is($run))
                ->flatMap($linesOf)
                ->filter(fn (TestResult $answer): bool => $answer->status !== TestResult::STATUS_NVT
                    && $validity->resultChange($answer, $item, $need['expected_value'], $ignoreValues) === null)
                ->sortBy('id')
                ->last();

            if ($earlier?->status === TestResult::STATUS_PASS) {
                $line = $earlier;
                $state = WorkflowItemEvidenceService::STATE_PASSED;
            }
        }

        $isOpen = WorkflowItemEvidenceService::isOpen($state);

        return [
            ...$need,
            'label' => self::title([$item->name]),
            'state' => $state,
            'result' => $line,
            // What happened since the workflows were finished.
            'earlier_changes' => collect([$need['change']]),
            'component_missing' => $need['component_missing'] && $isOpen,
            'needs_line' => $isOpen && !$counts['conflict'] && ($line === null || $counts['change'] !== null),
        ];
    }

    /**
     * Checks that passed stay visible, until every workflow they came from was
     * started again.
     *
     * @param Collection<int, array<string, mixed>> $evidences
     * @param Collection<int, array<string, mixed>> $needs
     * @param Collection<int, TestRun> $runs
     * @return Collection<int, array<string, mixed>>
     */
    private function doneChecks(Collection $evidences, Collection $needs, Collection $runs): Collection
    {
        $workflowRuns = $evidences->mapWithKeys(fn (array $evidence): array => [
            (int) $evidence['profile']->id => $evidence['run'],
        ]);

        return $runs
            ->filter(fn (TestRun $run): bool => $run->finished_at !== null
                && $this->hasPassed($run, $needs)
                && $run->workflows()->contains(fn (WorkflowProfile $profile): bool =>
                    $workflowRuns->has((int) $profile->id)
                    && !$workflowRuns->get((int) $profile->id)?->started_at?->greaterThan($run->finished_at)))
            ->map(fn (TestRun $run): array => [
                'run' => $run,
                'title' => $run->display_name,
                'state' => WorkflowProgressionService::STATE_COMPLETED_SUCCESSFULLY,
                'details' => collect(),
                'entries' => collect(),
                'open_entries' => collect(),
                'profiles' => $run->workflows(),
                'strictest_profile' => null,
                'can_be_done' => true,
                'finished_at' => $run->finished_at,
            ])
            ->values();
    }

    /**
     * A line that did not pass does not count when its step no longer has to be
     * done, because the same part is back.
     *
     * @param Collection<int, array<string, mixed>> $needs
     */
    private function hasPassed(TestRun $run, Collection $needs): bool
    {
        $lines = $run->results
            ->whereNull('replaced_at')
            ->reject(fn (TestResult $line): bool => $line->status !== TestResult::STATUS_PASS
                && !$needs->has((int) $line->workflow_item_id));
        $required = $lines->where('is_required', true);
        $gating = $required->isNotEmpty() ? $required : $lines;

        return $gating->isNotEmpty()
            && $gating->every(fn (TestResult $line): bool => $line->status === TestResult::STATUS_PASS);
    }

    /**
     * What happened to the device, in a line per open step or in one line when it
     * is the same for all the steps in the title.
     *
     * @param Collection<int, array<string, mixed>> $entries
     * @return Collection<int, string>
     */
    private function details(Collection $entries, bool $allAreOpen): Collection
    {
        $lines = $entries->map(fn (array $entry): array => [
            'step' => $entry['item']->name,
            'text' => (new WorkflowChangeText($this->definitions, $entry['definition']))->forCheck(
                $entry['change'],
                $entry['item'],
                $entry['component_missing']
            ),
        ]);

        return $allAreOpen && $lines->pluck('text')->unique()->count() === 1
            ? collect([$lines->first()['text']])
            : $lines->map(fn (array $line): string => $line['step'] . ': ' . $line['text'])->values();
    }

    /**
     * @param iterable<int, string> $steps
     */
    public static function title(iterable $steps): string
    {
        return Str::limit(
            trans('tests.component_check_title', ['steps' => collect($steps)->unique()->implode(', ')]),
            250
        );
    }
}
