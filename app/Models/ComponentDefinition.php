<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ComponentDefinition extends SnipeModel
{
    use HasFactory;
    use SoftDeletes;

    public const PLACEMENT_ASSET_ONLY = 'asset_only';
    public const PLACEMENT_SUBCOMPONENT_ONLY = 'subcomponent_only';
    public const PLACEMENT_EITHER = 'either';

    protected $table = 'component_definitions';

    protected $fillable = [
        'uuid',
        'name',
        'category_id',
        'manufacturer_id',
        'model_number',
        'part_code',
        'spec_summary',
        'spec_display_label',
        'metadata_json',
        'serial_tracking_mode',
        'placement_mode',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'metadata_json' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $definition): void {
            if (empty($definition->uuid)) {
                $definition->uuid = (string) Str::uuid();
            }
        });

        static::saving(function (self $definition): void {
            $placementMode = $definition->placement_mode ?? self::PLACEMENT_EITHER;

            if (!in_array($placementMode, self::placementModes(), true)) {
                throw new InvalidArgumentException('Component definition placement mode is invalid.');
            }
        });
    }

    /**
     * @return array<int, string>
     */
    public static function placementModes(): array
    {
        return [
            self::PLACEMENT_ASSET_ONLY,
            self::PLACEMENT_SUBCOMPONENT_ONLY,
            self::PLACEMENT_EITHER,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function assetPlacementModes(): array
    {
        return [
            self::PLACEMENT_ASSET_ONLY,
            self::PLACEMENT_EITHER,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function subcomponentPlacementModes(): array
    {
        return [
            self::PLACEMENT_SUBCOMPONENT_ONLY,
            self::PLACEMENT_EITHER,
        ];
    }

    public function canBeInstalledOnAsset(): bool
    {
        return in_array($this->placement_mode ?? self::PLACEMENT_EITHER, self::assetPlacementModes(), true);
    }

    public function canBeUsedAsSubcomponent(): bool
    {
        return in_array($this->placement_mode ?? self::PLACEMENT_EITHER, self::subcomponentPlacementModes(), true);
    }

    public static function placementModeOptions(): array
    {
        return [
            self::PLACEMENT_ASSET_ONLY => __('Asset Only'),
            self::PLACEMENT_SUBCOMPONENT_ONLY => __('Subcomponent Only'),
            self::PLACEMENT_EITHER => __('Either'),
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

    public function instances(): HasMany
    {
        return $this->hasMany(ComponentInstance::class, 'component_definition_id');
    }

    public function expectedTemplates(): HasMany
    {
        return $this->hasMany(ModelNumberComponentTemplate::class, 'component_definition_id');
    }

    public function subcomponentTemplates(): HasMany
    {
        return $this->hasMany(ComponentDefinitionSubcomponentTemplate::class, 'parent_component_definition_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function usedAsSubcomponentTemplates(): HasMany
    {
        return $this->hasMany(ComponentDefinitionSubcomponentTemplate::class, 'child_component_definition_id');
    }

    /**
     * What a component of this definition consists of: itself and what is still
     * built into it. Something that was taken out of it, or that has a record
     * of its own, is not.
     *
     * @param Collection<int, ComponentExpectedSubcomponentState> $states What happened to the parts of that component.
     * @return Collection<int, ComponentDefinition>
     */
    public function withBuiltInParts(Collection $states): Collection
    {
        $states = $states->keyBy('component_definition_subcomponent_template_id');

        return collect([$this])
            ->concat($this->subcomponentTemplates
                ->filter(function (ComponentDefinitionSubcomponentTemplate $template) use ($states): bool {
                    $state = $states->get($template->id);

                    return max(1, (int) $template->expected_qty)
                        > max(0, (int) $state?->materialized_qty) + max(0, (int) $state?->removed_qty);
                })
                ->map(fn (ComponentDefinitionSubcomponentTemplate $template): ?ComponentDefinition =>
                    $template->childComponentDefinition))
            ->filter()
            ->values();
    }

    public function attributeContributions(): HasMany
    {
        return $this->hasMany(ComponentDefinitionAttribute::class, 'component_definition_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
