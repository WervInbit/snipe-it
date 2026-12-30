<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\TestResult;
use App\Models\TestRun;
use Illuminate\Support\Collection;

/**
 * Notes under answers that are about a part or specification that was replaced
 * since. Such an answer stays as it was given and can't be changed any more.
 */
class WorkflowLineNotes
{
    public function __construct(
        private readonly WorkflowItemEvidenceService $evidence,
        private readonly WorkflowRunDefinitionService $definitions,
        private readonly PostSwapCheckService $postSwapChecks
    ) {
    }

    /**
     * @param array<string, mixed>|null $evidence How the run is judged now, or null for a run that a newer one replaced.
     * @return Collection<int, string> By result id.
     */
    public function forRun(TestRun $run, ?array $evidence): Collection
    {
        $locked = $this->evidence->lockedLines($run, $evidence);

        if ($locked->isEmpty()) {
            return collect();
        }

        $results = $run->results->loadMissing('type')->keyBy('id');
        $changes = $evidence ? new WorkflowChangeText($this->definitions, $evidence['definition']) : null;

        return $locked->map(function (array $line, int $resultId) use ($results, $changes): string {
            /** @var TestResult $result */
            $result = $results->get($resultId);

            return match (true) {
                $line['component_missing'] => trans('tests.line_component_missing'),
                $changes && $line['change'] && $result->type => $changes->forLine($line['change'], $result->type),
                default => trans('tests.line_replaced'),
            };
        });
    }

    /**
     * Notes at accepted work from before Snipe-IT.
     *
     * @param array<string, mixed> $overview
     * @return Collection<int, string> By attestation id.
     */
    public function forAcceptedWork(array $overview): Collection
    {
        return $overview['workflows']
            ->flatMap(fn (array $row): Collection => $row['evidence']['entries']
                ->filter(fn (array $entry): bool => $entry['attestation'] !== null
                    && $entry['result'] === null
                    && $entry['change'] !== null)
                ->map(fn (array $entry): array => [
                    'id' => (int) $entry['attestation']->id,
                    'text' => (new WorkflowChangeText($this->definitions, $row['evidence']['definition']))
                        ->forLine($entry['change'], $entry['item']),
                ]))
            ->mapWithKeys(fn (array $note): array => [$note['id'] => $note['text']]);
    }

    /**
     * The notes for a page that shows several runs of a device.
     *
     * @param Collection<int, TestRun> $runs
     * @param array<string, mixed> $overview
     * @return Collection<int, string> By result id.
     */
    public function forRuns(Asset $asset, Collection $runs, array $overview): Collection
    {
        $evidence = $overview['workflows']
            ->filter(fn (array $row): bool => $row['run'] !== null)
            ->mapWithKeys(fn (array $row): array => [(int) $row['run']->id => $row['evidence']]);

        return $runs->reduce(
            fn (Collection $notes, TestRun $run): Collection => $notes->union($this->forRun(
                $run,
                $run->isComponentCheck()
                    ? $this->postSwapChecks->evidenceFor($asset, $run, $overview)
                    : $evidence->get((int) $run->id)
            )),
            collect()
        );
    }
}
