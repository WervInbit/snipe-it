<?php

namespace App\Services\Components;

use App\Models\Asset;
use App\Models\ComponentEvent;
use App\Models\ComponentInstance;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Component history the way people read it: newest first, and one line per stay in a tray instead of
 * every repeat of the tray reminder. The query leaves the repeats out, because two parts with
 * thousands of them made a page too large to open.
 */
class ComponentHistoryService
{
    private const RELATIONS = [
        'performedBy',
        'heldBy',
        'fromAsset.model',
        'toAsset.model',
        'fromStorageLocation',
        'toStorageLocation',
    ];

    /** @return Collection<int, ComponentEvent> */
    public function forComponent(ComponentInstance $component): Collection
    {
        return $this->read(
            fn (Builder $lines) => $lines->where('component_instance_id', $component->id),
            [...self::RELATIONS, 'relatedWorkOrder', 'relatedWorkOrderTask.workOrder']
        );
    }

    /**
     * Everything that happened to the components that were ever in this device, also after they left it.
     *
     * @return Collection<int, ComponentEvent>
     */
    public function forAsset(Asset $asset): Collection
    {
        $everInAsset = ComponentEvent::query()
            ->where('from_asset_id', $asset->id)
            ->orWhere('to_asset_id', $asset->id)
            ->distinct()
            ->pluck('component_instance_id');

        return $this->read(
            fn (Builder $lines) => $lines->whereIn('component_instance_id', $everInAsset),
            [
                ...self::RELATIONS,
                'componentInstance' => fn ($query) => $query
                    ->withTrashed()
                    ->with([
                        'componentDefinition.category',
                        'componentDefinition.manufacturer',
                        'storageLocation.siteLocation',
                    ]),
            ]
        );
    }

    /** @param  Closure(Builder): mixed  $components */
    private function read(Closure $components, array $relations): Collection
    {
        $events = ComponentEvent::query()
            ->with($relations)
            ->tap($components)
            ->withoutTrayReminderRepeats($components)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($events->contains(fn (ComponentEvent $event): bool => $event->isAutoAgedVerificationEscalation())) {
            $stays = ComponentEvent::query()
                ->fromTrayReminder()
                ->tap($components)
                ->selectRaw('min(id) as first_id, count(*) as lines_written, max(created_at) as last_at')
                ->groupBy('component_instance_id', 'payload_json->transfer_started_at')
                ->toBase()
                ->get()
                ->keyBy('first_id');

            foreach ($events as $event) {
                $stay = $stays->get($event->id);
                if ($stay && $stay->lines_written > 1) {
                    $event->repeats = [
                        'times' => (int) $stay->lines_written - 1,
                        'last' => Carbon::parse($stay->last_at),
                    ];
                }
            }
        }

        return $events;
    }
}
