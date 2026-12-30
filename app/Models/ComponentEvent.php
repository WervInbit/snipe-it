<?php

namespace App\Models;

use App\Helpers\Helper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ComponentEvent extends SnipeModel
{
    use HasFactory;

    /** Lines that say what condition a part is in, whether a person or the tray reminder decided it. */
    public const CONDITION_EVENT_TYPES = [
        'flagged_needs_verification',
        'verification_confirmed',
        'condition_updated',
        'marked_defective',
    ];

    public $timestamps = false;

    /**
     * How often the tray reminder wrote this same line again, and when it last did.
     * ComponentHistoryService sets it on the one line that is shown.
     *
     * @var array{times: int, last: \Illuminate\Support\Carbon}|null
     */
    public ?array $repeats = null;

    protected $table = 'component_events';

    protected $fillable = [
        'component_instance_id',
        'event_type',
        'performed_by',
        'from_status',
        'to_status',
        'from_asset_id',
        'to_asset_id',
        'from_storage_location_id',
        'to_storage_location_id',
        'held_by_user_id',
        'related_work_order_id',
        'related_work_order_task_id',
        'note',
        'payload_json',
        'created_at',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'created_at' => 'datetime',
    ];

    public function componentInstance(): BelongsTo
    {
        return $this->belongsTo(ComponentInstance::class, 'component_instance_id')->withTrashed();
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by_user_id');
    }

    public function fromAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'from_asset_id');
    }

    public function toAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'to_asset_id');
    }

    public function fromStorageLocation(): BelongsTo
    {
        return $this->belongsTo(ComponentStorageLocation::class, 'from_storage_location_id');
    }

    public function toStorageLocation(): BelongsTo
    {
        return $this->belongsTo(ComponentStorageLocation::class, 'to_storage_location_id');
    }

    public function relatedWorkOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'related_work_order_id');
    }

    public function relatedWorkOrderTask(): BelongsTo
    {
        return $this->belongsTo(WorkOrderTask::class, 'related_work_order_task_id');
    }

    /** Lines the tray reminder wrote by itself. */
    public function scopeFromTrayReminder(Builder $query): Builder
    {
        return $query
            ->where('event_type', 'flagged_needs_verification')
            ->whereNotNull('payload_json->aged_from_transfer');
    }

    /**
     * Leaves out the repeats of the tray reminder, which used to write its line again every fifteen
     * minutes for as long as a part lay in a tray. They stay in the database; the first line of each
     * stay speaks for them.
     *
     * @param  \Closure(Builder): mixed|null  $components  limits which components are searched for repeats
     */
    public function scopeWithoutTrayReminderRepeats(Builder $query, ?\Closure $components = null): Builder
    {
        $first = self::query()
            ->fromTrayReminder()
            ->when($components, fn (Builder $lines) => $components($lines))
            ->selectRaw('min(id)')
            ->groupBy('component_instance_id', 'payload_json->transfer_started_at');

        return $query->where(fn (Builder $lines) => $lines
            ->where('event_type', '!=', 'flagged_needs_verification')
            ->orWhereNull('payload_json->aged_from_transfer')
            ->orWhereIn('id', $first));
    }

    /** @param  string|null  $dateFormat  the format of the page; the site's own format when left out */
    public function repeatNote(?string $dateFormat = null): ?string
    {
        return $this->repeats
            ? trans('general.tray_reminder_repeated', [
                'times' => $this->repeats['times'],
                'date' => $dateFormat
                    ? $this->repeats['last']->format($dateFormat)
                    : Helper::getFormattedDateObject($this->repeats['last'], 'datetime', false),
            ])
            : null;
    }

    public function isAutoAgedVerificationEscalation(): bool
    {
        return $this->event_type === 'flagged_needs_verification'
            && (bool) data_get($this->payload_json, 'aged_from_transfer', false);
    }

    public function actionLabel(): string
    {
        if ($this->isAutoAgedVerificationEscalation()) {
            return __('Auto-Flagged Needs Verification');
        }

        return __(Str::headline($this->event_type));
    }
}
