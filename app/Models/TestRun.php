<?php

namespace App\Models;

use App\Models\SnipeModel;
use App\Models\Traits\TestAuditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Models\ModelNumber;
use Illuminate\Support\Collection;

/**
 * Represents a workflow execution on an asset.
 *
 * A workflow run belongs to an asset and the user who performed it and
 * contains many individual workflow results and audit records.
 */
class TestRun extends SnipeModel
{
    use HasFactory;
    use TestAuditable;

    /** A check of what was replaced after its workflow was finished. It has no workflow of its own. */
    public const PURPOSE_COMPONENT_CHECK = 'component_check';

    protected $table = 'workflow_runs';

    protected $fillable = [
        'asset_id',
        'model_number_id',
        'workflow_profile_id',
        'profile_name_snapshot',
        'profile_slug_snapshot',
        'profile_display_order_snapshot',
        'readiness_context_hash',
        'prerequisite_snapshot',
        'legacy_attestation_snapshot',
        'user_id',
        'guard_override_by',
        'guard_override_reason',
        'guard_override_at',
        'guard_override_details',
        'started_at',
        'finished_at',
        'finished_steps',
        'passed_at',
        'purpose',
    ];

    protected array $auditFields = [
        'asset_id',
        'model_number_id',
        'workflow_profile_id',
        'profile_name_snapshot',
        'profile_slug_snapshot',
        'profile_display_order_snapshot',
        'readiness_context_hash',
        'prerequisite_snapshot',
        'legacy_attestation_snapshot',
        'user_id',
        'guard_override_by',
        'guard_override_reason',
        'guard_override_at',
        'guard_override_details',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'profile_display_order_snapshot' => 'int',
        'prerequisite_snapshot' => 'array',
        'legacy_attestation_snapshot' => 'array',
        'guard_override_at' => 'datetime',
        'guard_override_details' => 'array',
        // The steps the list was filled in for, and whether each one was required.
        'finished_steps' => 'array',
        // When every required step had passed for the first time. From then on
        // the work of this workflow is done, whatever is replaced afterwards.
        'passed_at' => 'datetime',
    ];

    /**
     * Asset the tests were run against.
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * User who performed the test run.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guardOverrideUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guard_override_by');
    }

    /**
     * A workflow is operationally complete when every required result has an
     * answer. Profiles without required results fall back to all results so a
     * misconfigured profile cannot complete immediately after it is started.
     */
    public function syncFinishedAtFromResults(): void
    {
        app(\App\Services\WorkflowItemEvidenceService::class)->syncRunFinishedAt($this);
    }

    public function scopeCurrentFirst(Builder $query): Builder
    {
        return $query->orderByDesc('started_at')->orderByDesc('id');
    }

    public function scopeComponentChecks(Builder $query): Builder
    {
        return $query->where('purpose', self::PURPOSE_COMPONENT_CHECK);
    }

    /**
     * Runs of a workflow, without the checks of what was replaced afterwards.
     */
    public function scopeOfWorkflows(Builder $query): Builder
    {
        return $query->whereNull('purpose');
    }

    public function isComponentCheck(): bool
    {
        return $this->purpose === self::PURPOSE_COMPONENT_CHECK;
    }

    /**
     * Whether this run counts for its workflow, or a newer one replaced it.
     */
    public function isLatest(): bool
    {
        return (int) static::query()
            ->where('asset_id', $this->asset_id)
            ->where('workflow_profile_id', $this->workflow_profile_id)
            ->where('purpose', $this->purpose)
            ->currentFirst()
            ->value('id') === (int) $this->id;
    }

    /**
     * Model number associated with the asset at the time of the run.
     */
    public function modelNumber(): BelongsTo
    {
        return $this->belongsTo(ModelNumber::class, 'model_number_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(WorkflowProfile::class, 'workflow_profile_id');
    }

    /**
     * The workflows this work belongs to. A check of a replaced part belongs to
     * every workflow its steps come from.
     *
     * @param bool $withReplaced Also for lines about a part that was replaced since.
     * @return Collection<int, WorkflowProfile>
     */
    public function workflows(bool $withReplaced = true): Collection
    {
        if (!$this->isComponentCheck()) {
            return collect([$this->profile])->filter()->values();
        }

        return $this->results
            ->filter(fn (TestResult $result): bool => $withReplaced || $result->replaced_at === null)
            ->loadMissing('profileItem.profile')
            ->map(fn (TestResult $result): ?WorkflowProfile => $result->profileItem?->profile)
            ->filter()
            ->unique('id')
            ->values();
    }

    public function getDisplayNameAttribute(): string
    {
        $snapshot = trim((string) $this->profile_name_snapshot);
        if ($snapshot !== '') {
            return $snapshot;
        }

        $profileName = trim((string) optional($this->profile)->name);
        if ($profileName !== '') {
            return $profileName;
        }

        return trans('tests.workflow_run');
    }

    /**
     * Individual results captured during the run.
     */
    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class, 'workflow_run_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Audit log entries for the test run.
     */
    public function audits(): MorphMany
    {
        return $this->morphMany(TestAudit::class, 'auditable');
    }
}
