<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AttributeDefinition;
use App\Models\TestAudit;
use App\Models\TestResult;
use App\Models\TestResultPhoto;
use App\Models\TestRun;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowCheckValidity;
use App\Services\WorkflowEvidencePhotoService;
use App\Services\WorkflowProgressionService;
use App\Services\LegacyWorkflowAttestationService;
use App\Services\WorkflowItemEvidenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TestResultController extends Controller
{
    public function __construct(
        private readonly WorkflowEvidencePhotoService $workflowEvidencePhotos,
        private readonly LegacyWorkflowAttestationService $legacyAttestations,
        private readonly WorkflowItemEvidenceService $itemEvidence
    ) {
    }

    public function active(Asset $asset, WorkflowProgressionService $progressionService)
    {
        $this->authorize('view', $asset);

        $requestedRunId = request()->query('run');
        $withResults = [
            'results' => function ($query) {
                $query
                    ->with(['type', 'attributeDefinition', 'photos'])
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
        ];
        $runsQuery = $asset->tests()
            ->with([...$withResults, 'profile', 'user', 'guardOverrideUser']);
        if ($requestedRunId) {
            $run = $runsQuery->whereKey($requestedRunId)->first();
            abort_unless($run, 404);
        } else {
            $run = $runsQuery->first();
        }

        $canUpdateResults = $run ? Gate::allows('update', $run) : false;

        $canStartRun = Gate::allows('tests.execute') && Gate::allows('view', $asset);
        $canOverrideWorkflowGuards = Gate::allows('tests.override_dependencies');
        $canStartNewRun = Gate::allows('tests.start_new_run');
        $workflowProgression = $progressionService->forAsset($asset);

        if (!$run) {
            return view('tests.active', [
                'asset' => $asset,
                'run' => null,
                'results' => collect(),
                'legacyEntries' => collect(),
                'progress' => [
                    'total' => 0,
                    'completed' => 0,
                    'remaining' => 0,
                    'failures' => 0,
                    'blocking_failures' => 0,
                ],
                'failingLabels' => collect(),
                'canUpdate' => $canUpdateResults,
                'canStartRun' => $canStartRun,
                'canViewAudit' => Gate::allows('audits.view'),
                'workflowProgression' => $workflowProgression,
                'canOverrideWorkflowGuards' => $canOverrideWorkflowGuards,
                'canStartNewRun' => $canStartNewRun,
            ]);
        }

        $resolvedEvidence = $run->profile
            ? $this->itemEvidence->forProfile($asset, $run->profile, $run)
            : null;
        $isLatestRun = $run->isLatest();
        if (
            $canUpdateResults
            && $isLatestRun
            && $resolvedEvidence
            && $this->itemEvidence->addMissingResults($asset, $run, $resolvedEvidence)
        ) {
            $run->load($withResults);
            $resolvedEvidence = $this->itemEvidence->forProfile(
                $asset,
                $run->profile,
                $run,
                $resolvedEvidence['definition']
            );
        }

        // A replaced run is shown as it was recorded.
        $entries = $this->entriesByResult($isLatestRun ? $resolvedEvidence : null);
        $dropped = $this->resultsOutsideWorkflow($run, $isLatestRun ? $resolvedEvidence : null);
        $position = $entries->keys()->flip();
        $shownResults = $run->results
            ->reject(fn (TestResult $result): bool => $dropped->has($result->id) && !$this->hasRecordedWork($result))
            ->sortBy(fn (TestResult $result): int => $position->get($result->id, PHP_INT_MAX));

        $results = $shownResults->map(function (TestResult $result) use ($asset, $run, $entries, $dropped) {
            $definition = $result->attributeDefinition;
            $type = $result->type;
            $entry = $entries->get($result->id);
            $isRequired = $entry ? $entry['required'] : ($result->is_required && !$dropped->has($result->id));
            $labelMode = ($entry ? $entry['profile_item']->result_label_mode : $result->result_label_mode)
                ?: WorkflowProfileItem::LABEL_MODE_PASS_FAIL;
            $reopened = $entry && in_array($entry['source'], WorkflowItemEvidenceService::REOPENED_SOURCES, true);

            $label = $definition?->label ?? $type?->name ?? trans('general.unknown');
            $slug = $type?->slug ?? Str::slug($label ?? 'result');
            $instructions = trim((string)($type?->instructions ?: $definition?->instructions ?: $definition?->help_text ?: ''));
            // An open check is about the device as it is now.
            $expected = $entry && ($reopened || $result->status === TestResult::STATUS_NVT)
                ? $entry['expected_value']
                : $result->expected_value;

            if ($definition && $definition->datatype === AttributeDefinition::DATATYPE_BOOL && $expected !== null) {
                $expected = $expected === '1' ? trans('general.yes') : trans('general.no');
            }

            $notice = match (true) {
                $reopened => $this->reopenedNotice($entry),
                $dropped->has($result->id) => trans('tests.check_no_longer_applies'),
                default => null,
            };

            $photos = $result->photos->map(function (TestResultPhoto $photo) use ($asset, $run, $result) {
                return [
                    'id' => $photo->id,
                    'url' => route('test-results.photos.show', [$asset, $run, $result, $photo]),
                ];
            });

            return [
                'id' => $result->id,
                'status' => $reopened ? TestResult::STATUS_NVT : $result->status,
                'notice' => $notice,
                'label' => $label,
                'slug' => $slug,
                'note' => $result->note,
                'instructions' => $instructions,
                'expected' => $expected,
                'attribute' => $definition?->label,
                'note_saved_at' => $result->updated_at?->timezone(config('app.timezone'))?->format('Y-m-d H:i'),
                'photos' => $photos,
                'is_required' => $isRequired,
                'result_label_mode' => $labelMode,
                'pass_label' => $labelMode === WorkflowProfileItem::LABEL_MODE_DONE_NOT_DONE
                    ? trans('tests.status_done')
                    : trans('tests.status_pass'),
                'fail_label' => $labelMode === WorkflowProfileItem::LABEL_MODE_DONE_NOT_DONE
                    ? trans('tests.status_not_done')
                    : trans('tests.status_fail'),
            ];
        })->values();

        $legacyEntries = collect($resolvedEvidence['entries'] ?? [])
            ->where('state', WorkflowItemEvidenceService::STATE_LEGACY_ACCEPTED)
            ->values();

        $requiredResults = $results->where('is_required', true);
        $optionalResults = $results->where('is_required', false);

        $legacyRequiredCount = $legacyEntries->where('required', true)->count();
        $total = $requiredResults->count() + $legacyRequiredCount;
        if ($total === 0) {
            $total = $results->count() + $legacyEntries->count();
        }
        $requiredFailCount = $requiredResults->where('status', TestResult::STATUS_FAIL)->count();
        $optionalFailCount = $optionalResults->where('status', TestResult::STATUS_FAIL)->count();
        // Without required checks every check has to be done.
        $everyCheckCounts = $requiredResults->isEmpty() && $legacyRequiredCount === 0;
        $results = $results->map(fn (array $result): array => [
            ...$result,
            'counts' => $everyCheckCounts || $result['is_required'],
        ]);
        $openCount = $results->where('counts', true)->where('status', TestResult::STATUS_NVT)->count();

        $progress = [
            'total' => $total,
            'completed' => $total - $openCount,
            'remaining' => $openCount,
            'failures' => $requiredFailCount + $optionalFailCount,
            'blocking_failures' => $requiredFailCount,
            'legacy_accepted' => $legacyEntries->count(),
        ];

        $failingLabels = $results
            ->where('status', TestResult::STATUS_FAIL)
            ->pluck('label');

        return view('tests.active', [
            'asset' => $asset,
            'run' => $run,
            'results' => $results,
            'legacyEntries' => $legacyEntries,
            'progress' => $progress,
            'failingLabels' => $failingLabels,
            'canUpdate' => $canUpdateResults,
            'canStartRun' => $canStartRun,
            'canViewAudit' => Gate::allows('audits.view'),
            'workflowProgression' => $workflowProgression,
            'canOverrideWorkflowGuards' => $canOverrideWorkflowGuards,
            'canStartNewRun' => $canStartNewRun,
        ]);
    }

    public function edit(Asset $asset, TestRun $testRun)
    {
        $this->authorize('update', $testRun);
        abort_unless($testRun->asset_id === $asset->id, 404);
        $testRun->load('results.type', 'results.attributeDefinition');
        return redirect()->route('test-results.active', ['asset' => $asset->id, 'run' => $testRun->id]);
    }

    public function update(Request $request, Asset $asset, TestRun $testRun)
    {
        $this->authorize('update', $testRun);
        abort_unless($testRun->asset_id === $asset->id, 404);
        $testRun->loadMissing('results.photos');

        $preparedPhotos = [];
        foreach ($testRun->results as $result) {
            if ($request->hasFile('photo.'.$result->id)) {
                $preparedPhotos[$result->id] = $this->workflowEvidencePhotos->prepare(
                    $request->file('photo.'.$result->id),
                    'photo.'.$result->id
                );
            }
        }

        $storedPaths = [];
        try {
            foreach ($preparedPhotos as $resultId => $preparedPhoto) {
                $storedPaths[$resultId] = $this->workflowEvidencePhotos->storePrepared(
                    $preparedPhoto,
                    $resultId
                );
            }
        } catch (Throwable $exception) {
            $this->deleteEvidencePaths($storedPaths);
            throw $exception;
        }

        $obsoletePaths = [];
        try {
            DB::transaction(function () use (
                $request,
                $asset,
                $testRun,
                $storedPaths,
                &$obsoletePaths
            ): void {
                [$lockedAsset, $lockedRun, $evidence] = $this->lockRun($asset, $testRun);

                foreach ($lockedRun->results()->with('photos')->get() as $result) {
                    $status = $request->input('status.'.$result->id);
                    if (in_array($status, TestResult::STATUSES, true)) {
                        $this->answer($result, $status, $lockedAsset, $evidence);
                    }
                    $result->note = $request->input('note.'.$result->id);

                    if (isset($storedPaths[$result->id])) {
                        $obsoletePaths = array_merge(
                            $obsoletePaths,
                            $result->photos->pluck('path')->all()
                        );

                        if ($result->photo_path) {
                            $obsoletePaths[] = $result->photo_path;
                        }

                        $result->photos()->delete();
                        $result->photos()->create(['path' => $storedPaths[$result->id]]);
                        $result->photo_path = $storedPaths[$result->id];
                    }

                    $result->save();
                    if ($result->status !== TestResult::STATUS_NVT) {
                        $this->legacyAttestations->supersedeForResult($lockedAsset, $result);
                    }
                }

                $this->finishSaving($lockedAsset, $lockedRun, $evidence);
            });
        } catch (Throwable $exception) {
            $this->deleteEvidencePaths($storedPaths);
            throw $exception;
        }

        $this->deleteEvidencePaths($obsoletePaths);

        return redirect()->route('test-runs.index', $asset->id)
            ->with('success', trans('tests.run_saved'));
    }

    public function showPhoto(
        Asset $asset,
        TestRun $testRun,
        TestResult $result,
        TestResultPhoto $photo
    ) {
        abort_unless(
            $testRun->asset_id === $asset->id &&
            $result->workflow_run_id === $testRun->id &&
            $photo->workflow_result_id === $result->id,
            404
        );
        abort_unless(
            Gate::allows('view', $asset) || Gate::allows('update', $testRun),
            403
        );

        $safePhoto = $this->workflowEvidencePhotos->readSafe($photo);

        return response($safePhoto['contents'], 200, [
            'Content-Type' => $safePhoto['mime'],
            'Content-Disposition' => 'inline; filename="workflow-evidence.'.$safePhoto['extension'].'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function promotePhoto(
        Request $request,
        Asset $asset,
        TestRun $testRun,
        TestResult $result,
        TestResultPhoto $photo
    ): JsonResponse {
        $this->authorize('update', $testRun);
        $this->authorize('update', $asset);
        $this->authorize('uploadImages', $asset);
        abort_unless(
            $testRun->asset_id === $asset->id &&
            $result->workflow_run_id === $testRun->id &&
            $photo->workflow_result_id === $result->id,
            404
        );

        $request->validate([
            'caption' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $safePhoto = $this->workflowEvidencePhotos->readSafe($photo);
        $filename = $asset->id.'_'.Str::uuid().'.'.$safePhoto['extension'];
        $targetPath = 'assets/'.$asset->id.'/'.$filename;

        if (!Storage::disk('public')->put($targetPath, $safePhoto['contents'])) {
            throw new \RuntimeException('Unable to store the promoted workflow evidence photo.');
        }

        $caption = $request->input('caption');
        if ($caption === null || trim($caption) === '') {
            $label = $result->attributeDefinition?->label ?: $result->type?->name ?: trans('tests.photo_thumbnail_alt');
            $caption = trim($label.' '.now()->format('Y-m-d H:i'));
        }

        $assetImage = null;

        try {
            DB::transaction(function () use ($request, $asset, $photo, $targetPath, $caption, &$assetImage) {
                $sortOrder = $request->filled('sort_order')
                    ? (int) $request->input('sort_order')
                    : ((int) $asset->images()->max('sort_order') + 1);

                $assetImage = $asset->images()->create([
                    'file_path' => $targetPath,
                    'caption' => $caption,
                    'sort_order' => $sortOrder,
                    'source' => 'test_photo',
                    'source_photo_id' => $photo->id,
                ]);

            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($targetPath);
            throw $exception;
        }

        return response()->json([
            'message' => trans('general.saved'),
            'image' => [
                'id' => $assetImage->id,
                'url' => Storage::disk('public')->url($assetImage->file_path),
                'sort_order' => (int) $assetImage->sort_order,
                'source' => $assetImage->source,
            ],
            'image_override_enabled' => false,
        ]);
    }

    /**
     * Save one check from the checklist. Only an answer with `saved: true`
     * means that everything that was sent is stored.
     */
    public function partialUpdate(Request $request, Asset $asset, TestRun $testRun, TestResult $result)
    {
        if ($request->filled('entered_by') && (string) $request->input('entered_by') !== (string) $request->user()->id) {
            // Someone else signed in while this was waiting to be sent.
            return response()->json(['message' => trans('tests.entered_by_someone_else')], 409);
        }

        $this->authorize('update', $testRun);
        abort_unless(
            $testRun->asset_id === $asset->id && $result->workflow_run_id === $testRun->id,
            404
        );
        $result->loadMissing('photos');

        // When only our answer got lost, the same photo is sent again.
        $photoKey = $this->photoKey($request, $result);
        $arrivedBefore = fn (TestResult $result): ?TestResultPhoto => $photoKey
            ? $result->photos->firstWhere('id', Cache::get($photoKey))
            : null;

        try {
            $preparedPhotos = [];
            if ($request->hasFile('photo') && !$arrivedBefore($result)) {
                $files = Arr::wrap($request->file('photo'));

                if ($request->filled('remove_photo_id')) {
                    $removedPhotoCount = $result->photos->contains(
                        'id',
                        (int) $request->input('remove_photo_id')
                    ) ? 1 : 0;
                } else {
                    $removedPhotoCount = $request->boolean('remove_photo')
                        ? $result->photos->count()
                        : 0;
                }

                if (
                    $result->photos->count() - $removedPhotoCount + count($files)
                    > WorkflowEvidencePhotoService::MAX_PHOTOS_PER_RESULT
                ) {
                    $message = trans('tests.photo_limit', [
                        'count' => WorkflowEvidencePhotoService::MAX_PHOTOS_PER_RESULT,
                    ]);

                    return response()->json(['message' => $message, 'errors' => ['photo' => [$message]]], 422);
                }

                foreach ($files as $index => $file) {
                    $preparedPhotos[] = $this->workflowEvidencePhotos->prepare(
                        $file,
                        is_array($request->file('photo')) ? 'photo.'.$index : 'photo'
                    );
                }
            }
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => trans('tests.photo_refused'),
                'errors' => $exception->errors(),
            ], 422);
        }

        $storedPaths = [];
        try {
            foreach ($preparedPhotos as $preparedPhoto) {
                $storedPaths[] = $this->workflowEvidencePhotos->storePrepared(
                    $preparedPhoto,
                    $result->id
                );
            }
        } catch (Throwable $exception) {
            $this->deleteEvidencePaths($storedPaths);
            throw $exception;
        }

        $updated = false;
        $response = [];
        $obsoletePaths = [];
        $newPhotoIds = [];

        try {
            DB::transaction(function () use (
                $request,
                $asset,
                &$result,
                $testRun,
                $storedPaths,
                $photoKey,
                $arrivedBefore,
                &$updated,
                &$response,
                &$obsoletePaths,
                &$newPhotoIds
            ): void {
                [$lockedAsset, $lockedRun, $evidence] = $this->lockRun($asset, $testRun);
                $result = $lockedRun->results()->with('photos')->findOrFail($result->id);

                if ($photo = $arrivedBefore($result)) {
                    $newPhotoIds[] = $photo->id;
                    $obsoletePaths = $storedPaths;
                    $storedPaths = [];
                    $updated = true;
                }

                if ($request->has('status')) {
                    $status = $request->input('status') ?: TestResult::STATUS_NVT;
                    if (in_array($status, TestResult::STATUSES, true)) {
                        $this->answer($result, $status, $lockedAsset, $evidence);
                        $response['status'] = $status;
                        $updated = true;
                    }
                }

                if ($request->exists('note')) {
                    $note = $request->input('note');
                    $result->note = $note;
                    $response['note'] = $note;
                    $updated = true;
                }

                $photosMutated = false;
                if ($request->filled('remove_photo_id')) {
                    $photoId = (int) $request->input('remove_photo_id');
                    $photo = $result->photos->firstWhere('id', $photoId);
                    if ($photo) {
                        $obsoletePaths[] = $photo->path;
                        $photo->delete();
                        $photosMutated = true;
                    }
                    // Already gone is fine too.
                    $response['removed_photo_id'] = $photoId;
                    $updated = true;
                } elseif ($request->boolean('remove_photo')) {
                    $obsoletePaths = array_merge(
                        $obsoletePaths,
                        $result->photos->pluck('path')->all()
                    );
                    if ($result->photo_path) {
                        $obsoletePaths[] = $result->photo_path;
                    }
                    $result->photos()->delete();
                    $result->photo_path = null;
                    $updated = true;
                    $photosMutated = true;
                }

                foreach ($storedPaths as $relativePath) {
                    $photoModel = $result->photos()->create(['path' => $relativePath]);
                    if ($photoKey) {
                        Cache::put($photoKey, $photoModel->id, now()->addDay());
                    }
                    $newPhotoIds[] = $photoModel->id;
                    $result->photo_path = $relativePath;
                    $updated = true;
                    $photosMutated = true;
                }

                if ($photosMutated) {
                    $latestPhoto = $result->photos()->orderByDesc('id')->first();
                    $result->photo_path = $latestPhoto?->path;
                }

                if ($updated) {
                    $result->save();
                    if ($result->status !== TestResult::STATUS_NVT) {
                        $this->legacyAttestations->supersedeForResult($lockedAsset, $result);
                    }
                    $this->finishSaving($lockedAsset, $lockedRun, $evidence);
                }
            });
        } catch (Throwable $exception) {
            $this->deleteEvidencePaths($storedPaths);
            throw $exception;
        }

        $this->deleteEvidencePaths($obsoletePaths);

        $result->unsetRelation('photos');
        $result->load('photos');

        $response['photos'] = $result->photos->map(function (TestResultPhoto $photo) use ($asset, $testRun, $result) {
            return [
                'id' => $photo->id,
                'url' => route('test-results.photos.show', [$asset, $testRun, $result, $photo]),
            ];
        });

        $primaryPhoto = $newPhotoIds !== []
            ? $result->photos->firstWhere('id', $newPhotoIds[0])
            : $result->photos->last();
        $response['photo'] = $primaryPhoto
            ? [
                'id' => $primaryPhoto->id,
                'url' => route('test-results.photos.show', [$asset, $testRun, $result, $primaryPhoto]),
            ]
            : false;
        $response['photo_url'] = is_array($response['photo'])
            ? $response['photo']['url']
            : null;
        $response['message'] = trans('general.saved');
        $response['saved'] = $updated;

        return response()->json($response);
    }

    /**
     * Where to remember which photo a page sent under its own key.
     */
    private function photoKey(Request $request, TestResult $result): ?string
    {
        $key = $request->input('photo_key');

        return is_string($key) && $key !== ''
            ? 'workflow-photo:'.$result->id.':'.sha1($key)
            : null;
    }

    /**
     * Take the one lock every change to the checks of a device uses, so two
     * quick taps are handled one after the other and both see all answers.
     *
     * @return array{0: Asset, 1: TestRun, 2: array<string, mixed>|null}
     */
    private function lockRun(Asset $asset, TestRun $testRun): array
    {
        $lockedAsset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
        $lockedRun = TestRun::query()->with(['profile', 'results'])->findOrFail($testRun->id);
        $lockedRun->setRelation('asset', $lockedAsset);

        return [
            $lockedAsset,
            $lockedRun,
            $lockedRun->profile && $lockedRun->isLatest()
                ? $this->itemEvidence->forProfile($lockedAsset, $lockedRun->profile, $lockedRun)
                : null,
        ];
    }

    /**
     * Set an answer and remember what it was given for.
     *
     * @param array<string, mixed>|null $evidence
     */
    private function answer(TestResult $result, string $status, Asset $asset, ?array $evidence): void
    {
        if ($evidence && $evidence['run_is_current'] && $status !== TestResult::STATUS_NVT) {
            if ($evidence['reopened']->has((int) $result->id)) {
                // Show in the audit trail that the old answer was replaced,
                // also when the new one happens to be the same.
                $result->status = TestResult::STATUS_NVT;
                $result->save();
            }

            $this->itemEvidence->rememberContext($result, $asset, $evidence['definition']);
        }

        $result->status = $status;
    }

    /**
     * @param array<string, mixed>|null $evidence How the run was judged before saving.
     */
    private function finishSaving(Asset $asset, TestRun $run, ?array $evidence): void
    {
        if ($evidence && $evidence['reopened']->isNotEmpty()) {
            // A run with checks that had to be done again finishes anew.
            $run->finished_at = null;
        }

        $run->unsetRelation('results');
        $this->itemEvidence->syncRunFinishedAt($run, $evidence['definition'] ?? null);
        $asset->refreshTestCompletionFlag();
    }

    /**
     * How the checks of a run are judged, by result id. Empty for a run that
     * belongs to another model number: that one is shown as it was recorded.
     *
     * @param array<string, mixed>|null $evidence
     * @return Collection<int, array<string, mixed>>
     */
    private function entriesByResult(?array $evidence): Collection
    {
        return $evidence && $evidence['run_is_current']
            ? $evidence['entries']
                ->filter(fn (array $entry): bool => $entry['result'] !== null)
                ->keyBy(fn (array $entry): int => (int) $entry['result']->id)
            : collect();
    }

    /**
     * Checks whose step was taken out of the workflow or no longer applies to
     * the device. One-off extra checks never belonged to the workflow.
     *
     * @param array<string, mixed>|null $evidence
     * @return Collection<int, bool>
     */
    private function resultsOutsideWorkflow(TestRun $run, ?array $evidence): Collection
    {
        if (!$evidence || !$evidence['run_is_current']) {
            return collect();
        }

        $applicable = $evidence['entries']->pluck('profile_item.id')->map(fn ($id): int => (int) $id);
        $unlinked = $run->results->whereNull('workflow_profile_item_id')->pluck('id');
        $removedSteps = $unlinked->isEmpty()
            ? collect()
            : TestAudit::query()
                ->where('auditable_type', TestResult::class)
                ->whereIn('auditable_id', $unlinked)
                ->where('field', 'workflow_profile_item_id')
                ->whereNotNull('after')
                ->pluck('auditable_id')
                ->map(fn ($id): int => (int) $id);

        return $run->results
            ->filter(fn (TestResult $result): bool => $result->workflow_profile_item_id === null
                ? $removedSteps->contains((int) $result->id)
                : !$applicable->contains((int) $result->workflow_profile_item_id))
            ->mapWithKeys(fn (TestResult $result): array => [(int) $result->id => true]);
    }

    private function hasRecordedWork(TestResult $result): bool
    {
        return $result->status !== TestResult::STATUS_NVT
            || trim((string) $result->note) !== ''
            || $result->photos->isNotEmpty();
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function reopenedNotice(array $entry): string
    {
        if ($entry['source'] === WorkflowCheckValidity::CHANGED_COMPONENT) {
            return trans('tests.check_again_component');
        }

        return trans('tests.check_again_specification');
    }

    /**
     * @param iterable<int|string, string> $paths
     */
    private function deleteEvidencePaths(iterable $paths): void
    {
        foreach (array_unique([...$paths]) as $path) {
            $this->workflowEvidencePhotos->delete($path);
        }
    }
}
