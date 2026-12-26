<?php

namespace App\Services\ModelAttributes;

use App\Models\Asset;
use App\Models\AssetAttributeOverride;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\ModelNumber;
use App\Models\ModelNumberAttribute;
use App\Models\TestType;
use App\Services\Components\AssetComponentRosterService;
use Illuminate\Support\Collection;

class EffectiveAttributeResolver
{
    /** @var Collection<int, int>|null Attributes that have a check, only known during a calculation. */
    private ?Collection $testedAttributeIds = null;

    public function __construct(
        private readonly ComponentAttributeAggregator $componentAggregator,
        private readonly AssetComponentRosterService $rosterService
    ) {
    }

    public function resolveForModel(AssetModel $model): Collection
    {
        $model->loadMissing('primaryModelNumber');

        $modelNumber = $model->primaryModelNumber;

        if (!$modelNumber) {
            return collect();
        }

        return $this->resolveForModelNumber($modelNumber);
    }

    public function resolveForModelNumber(ModelNumber $modelNumber): Collection
    {
        return $this->calculate(fn (): Collection => $this->modelNumberAttributes($modelNumber));
    }

    private function modelNumberAttributes(ModelNumber $modelNumber): Collection
    {
        $modelNumber->loadMissing([
            'model.category',
            'attributes.definition.options',
            'attributes.option',
            'componentTemplates.componentDefinition.attributeContributions.definition.options',
            'componentTemplates.componentDefinition.attributeContributions.option',
            'componentTemplates.componentDefinition.subcomponentTemplates.childComponentDefinition.attributeContributions.definition.options',
            'componentTemplates.componentDefinition.subcomponentTemplates.childComponentDefinition.attributeContributions.option',
        ]);

        $manualAssignments = $modelNumber->attributes->keyBy('attribute_definition_id');
        $derivedByDefinition = $this->componentAggregator->aggregateExpectedTemplates($modelNumber->componentTemplates, true);

        $orderedIds = $this->orderedDefinitionIds(
            $modelNumber->attributes->pluck('attribute_definition_id')->map(fn ($id) => (int) $id)->all(),
            $derivedByDefinition->map(fn (ComponentAttributeAggregate $aggregate) => $aggregate->definition)
        );

        return collect($orderedIds)->map(function (int $definitionId) use ($manualAssignments, $derivedByDefinition) {
            /** @var ModelNumberAttribute|null $manualAssignment */
            $manualAssignment = $manualAssignments->get($definitionId);
            /** @var ComponentAttributeAggregate|null $derived */
            $derived = $derivedByDefinition->get($definitionId);

            $definition = $manualAssignment?->definition ?? $derived?->definition;
            if (!$definition) {
                return null;
            }

            return $this->createModelResolved(
                $definition,
                $manualAssignment,
                $derived
            );
        })->filter()->values();
    }

    public function resolveForAsset(Asset $asset, ?ModelNumber $overrideModelNumber = null): Collection
    {
        return $this->calculate(fn (): Collection => $this->assetAttributes($asset, $overrideModelNumber));
    }

    private function assetAttributes(Asset $asset, ?ModelNumber $overrideModelNumber): Collection
    {
        $asset->loadMissing([
            'model.primaryModelNumber',
            'modelNumber.componentTemplates.componentDefinition.attributeContributions.definition.options',
            'modelNumber.componentTemplates.componentDefinition.attributeContributions.option',
            'modelNumber.componentTemplates.componentDefinition.subcomponentTemplates.childComponentDefinition.attributeContributions.definition.options',
            'modelNumber.componentTemplates.componentDefinition.subcomponentTemplates.childComponentDefinition.attributeContributions.option',
            'attributeOverrides.definition.options',
            'attributeOverrides.option',
            'trackedComponents.componentDefinition.attributeContributions.definition.options',
            'trackedComponents.componentDefinition.attributeContributions.option',
            'trackedComponents.componentDefinition.subcomponentTemplates.childComponentDefinition.attributeContributions.definition.options',
            'trackedComponents.componentDefinition.subcomponentTemplates.childComponentDefinition.attributeContributions.option',
            'trackedComponents.instanceAttributes.definition.options',
            'trackedComponents.instanceAttributes.option',
            'expectedComponentStates',
        ]);

        $model = $asset->model;

        $modelNumber = $overrideModelNumber
            ?? $asset->modelNumber
            ?? $model?->primaryModelNumber;

        $overrides = $asset->attributeOverrides->keyBy('attribute_definition_id');
        $roster = $this->rosterService->buildForAsset($asset, $modelNumber);
        $calculatedByDefinition = $this->componentAggregator->aggregateRosterRows($roster->rows);
        $baselineByDefinition = $modelNumber
            ? $this->componentAggregator->aggregateExpectedTemplates($modelNumber->componentTemplates, true)
            : collect();
        $modelResolved = $modelNumber ? $this->resolveForModelNumber($modelNumber) : collect();
        $modelResolvedByDefinition = $modelResolved->keyBy(fn (ResolvedAttribute $resolved) => $resolved->definition->id);

        if (!$modelNumber && $overrides->isEmpty() && $calculatedByDefinition->isEmpty()) {
            return collect();
        }

        $orderedIds = $this->orderedDefinitionIds(
            $modelResolved->map(fn (ResolvedAttribute $resolved) => $resolved->definition->id)->all(),
            $baselineByDefinition->map(fn (ComponentAttributeAggregate $aggregate) => $aggregate->definition),
            $calculatedByDefinition->map(fn (ComponentAttributeAggregate $aggregate) => $aggregate->definition),
            $overrides->map(fn (AssetAttributeOverride $override) => $override->definition)
        );

        return collect($orderedIds)->map(function (int $definitionId) use ($overrides, $calculatedByDefinition, $baselineByDefinition, $modelResolvedByDefinition) {
            /** @var ResolvedAttribute|null $modelResolved */
            $modelResolved = $modelResolvedByDefinition->get($definitionId);
            /** @var AssetAttributeOverride|null $override */
            $override = $overrides->get($definitionId);
            /** @var ComponentAttributeAggregate|null $calculated */
            $calculated = $calculatedByDefinition->get($definitionId);
            /** @var ComponentAttributeAggregate|null $baseline */
            $baseline = $baselineByDefinition->get($definitionId);

            $definition = $modelResolved?->definition
                ?? $baseline?->definition
                ?? $calculated?->definition
                ?? $override?->definition;

            if (!$definition) {
                return null;
            }

            if (
                !$calculated
                && $baseline
                && $definition->isNumericDatatype()
                && $definition->sumsComponentValues()
                && ($baseline->meta['resolves_to_spec'] ?? false)
            ) {
                $calculated = $this->componentAggregator->zeroAggregate($definition, 'calculated_components', [
                    'resolves_to_spec' => true,
                    'expected_component_baseline_value' => $baseline->value,
                    'current_component_value' => '0',
                    'reduced_expected_baseline' => true,
                ]);
            }

            return $this->createAssetResolved(
                $definition,
                $modelResolved,
                $override,
                $calculated,
                $baseline
            );
        })->filter()->values();
    }

    protected function requiresTest(AttributeDefinition $definition): bool
    {
        if ($definition->relationLoaded('tests')) {
            return $definition->tests->isNotEmpty();
        }

        return $this->testedAttributeIds?->has((int) $definition->id) ?? $definition->tests()->exists();
    }

    /**
     * Look up once which attributes have a check instead of once per attribute,
     * and forget it afterwards: long-running workers must see later changes.
     *
     * @param callable(): Collection $calculation
     */
    private function calculate(callable $calculation): Collection
    {
        $known = $this->testedAttributeIds;
        $this->testedAttributeIds ??= TestType::query()
            ->whereNotNull('attribute_definition_id')
            ->distinct()
            ->pluck('attribute_definition_id')
            ->flip();

        try {
            return $calculation();
        } finally {
            $this->testedAttributeIds = $known;
        }
    }

    public function createResolved(AttributeDefinition $definition, ?ModelNumberAttribute $modelValue = null, ?AssetAttributeOverride $override = null, bool $isOverride = false): ResolvedAttribute
    {
        $modelValueString = $modelValue?->value;
        $modelRaw = $modelValue?->raw_value;
        $requiresTest = $this->requiresTest($definition);

        if ($override && $isOverride) {
            $override->loadMissing('option');

            return new ResolvedAttribute(
                $definition,
                $override->value,
                $override->raw_value,
                $override->option,
                'override',
                $requiresTest,
                true,
                $modelValueString,
                $modelRaw,
                $modelValueString,
                $modelRaw,
                $this->buildProvenance(
                    $modelValue ? [[
                        'source' => 'model',
                        'contributors' => [[
                            'label' => __('Manual model value'),
                            'value' => $modelValueString,
                        ]],
                    ]] : [],
                    [[
                        'source' => 'override',
                        'contributors' => [[
                            'label' => __('Asset override'),
                            'value' => $override->value,
                        ]],
                    ]]
                )
            );
        }

        if ($modelValue) {
            $modelValue->loadMissing('option');

            return new ResolvedAttribute(
                $definition,
                $modelValue->value,
                $modelValue->raw_value,
                $modelValue->option,
                'model',
                $requiresTest,
                false,
                $modelValueString,
                $modelRaw,
                $modelValueString,
                $modelRaw,
                $this->buildProvenance([[
                    'source' => 'model',
                    'contributors' => [[
                        'label' => __('Manual model value'),
                        'value' => $modelValueString,
                    ]],
                ]])
            );
        }

        return new ResolvedAttribute(
            $definition,
            null,
            null,
            null,
            'missing',
            $requiresTest,
            false,
            $modelValueString,
            $modelRaw,
            null,
            null,
            []
        );
    }

    private function createModelResolved(
        AttributeDefinition $definition,
        ?ModelNumberAttribute $manualAssignment,
        ?ComponentAttributeAggregate $derived
    ): ResolvedAttribute {
        $manualAssignment?->loadMissing('option');
        $requiresTest = $this->requiresTest($definition);

        $manualValue = $manualAssignment?->value;
        $manualRaw = $manualAssignment?->raw_value;
        $manualOption = $manualAssignment?->option;
        $isComponentResolvedSpec = $derived && ($derived->meta['resolves_to_spec'] ?? false);

        $effectiveValue = $isComponentResolvedSpec ? $derived->value : ($manualValue ?? $derived?->value);
        $effectiveRaw = $isComponentResolvedSpec ? $derived->rawValue : ($manualRaw ?? $derived?->rawValue);
        $effectiveOption = $isComponentResolvedSpec ? $derived->option : ($manualOption ?? $derived?->option);
        $source = $isComponentResolvedSpec
            ? 'calculated_components'
            : ($manualValue !== null
                ? 'model'
                : ($derived ? 'expected_components' : 'missing'));

        $meta = array_merge($derived?->meta ?? [], [
            'expected_component_baseline_value' => $derived?->value,
            'expected_component_baseline_display_value' => $derived?->meta['display_value'] ?? null,
            'current_component_value' => $derived?->value,
            'current_component_display_value' => $derived?->meta['display_value'] ?? null,
            'component_resolved_model_value' => $isComponentResolvedSpec ? $derived?->value : null,
            'component_resolved_model_display_value' => $isComponentResolvedSpec ? ($derived?->meta['display_value'] ?? null) : null,
            'manual_model_display_value' => $manualOption?->label,
            'reduced_expected_baseline' => false,
        ]);

        return new ResolvedAttribute(
            $definition,
            $effectiveValue,
            $effectiveRaw,
            $effectiveOption,
            $source,
            $requiresTest,
            false,
            $effectiveValue,
            $effectiveRaw,
            $manualValue,
            $manualRaw,
            $this->buildProvenance(
                $manualValue !== null ? [[
                    'source' => 'model',
                    'contributors' => [[
                        'label' => __('Manual model value'),
                        'value' => $manualValue,
                    ]],
                ]] : [],
                $derived ? [[
                    'source' => $isComponentResolvedSpec ? 'calculated_components' : 'expected_components',
                    'contributors' => $derived->contributors,
                ]] : []
            ),
            $meta
        );
    }

    private function createAssetResolved(
        AttributeDefinition $definition,
        ?ResolvedAttribute $modelResolved,
        ?AssetAttributeOverride $override,
        ?ComponentAttributeAggregate $calculated = null,
        ?ComponentAttributeAggregate $baseline = null
    ): ResolvedAttribute {
        $override?->loadMissing('option');
        $requiresTest = $this->requiresTest($definition);
        $modelValue = $modelResolved?->modelValue;
        $modelRaw = $modelResolved?->modelRawValue;

        $source = 'missing';
        $value = null;
        $rawValue = null;
        $option = null;
        $isOverride = false;
        $meta = [];

        if ($calculated && ($calculated->meta['resolves_to_spec'] ?? false)) {
            $source = 'calculated_components';
            $value = $calculated->value;
            $rawValue = $calculated->rawValue;
            $option = $calculated->option;
            $baselineValue = $baseline?->value ?? $modelResolved?->value;
            $reducedExpectedBaseline = false;

            if ($definition->isNumericDatatype() && $definition->sumsComponentValues()) {
                $reducedExpectedBaseline = $baselineValue !== null
                    && $this->numericStringToFloat($calculated->value) < $this->numericStringToFloat($baselineValue);
            }

            $meta = array_merge($calculated->meta, [
                'expected_component_baseline_value' => $baselineValue,
                'expected_component_baseline_display_value' => $baseline?->meta['display_value'] ?? $modelResolved?->meta['display_value'] ?? null,
                'current_component_value' => $calculated->value,
                'current_component_display_value' => $calculated->meta['display_value'] ?? null,
                'reduced_expected_baseline' => $reducedExpectedBaseline,
            ]);
        } elseif ($override && $definition->allow_asset_override) {
            $source = 'override';
            $value = $override->value;
            $rawValue = $override->raw_value;
            $option = $override->option;
            $isOverride = true;
        } elseif ($modelResolved && $modelResolved->source !== 'missing') {
            $source = $modelResolved->source;
            $value = $modelResolved->value;
            $rawValue = $modelResolved->rawValue;
            $option = $modelResolved->option;
            $meta = $modelResolved->meta;
        }

        if (($modelResolved?->meta['display_value'] ?? null) !== null) {
            $meta['model_display_value'] = $modelResolved->meta['display_value'];
        }

        foreach ([
            'component_resolved_model_value',
            'component_resolved_model_display_value',
            'manual_model_display_value',
        ] as $modelMetaKey) {
            if (!array_key_exists($modelMetaKey, $meta) && array_key_exists($modelMetaKey, $modelResolved?->meta ?? [])) {
                $meta[$modelMetaKey] = $modelResolved->meta[$modelMetaKey];
            }
        }

        return new ResolvedAttribute(
            $definition,
            $value,
            $rawValue,
            $option,
            $source,
            $requiresTest,
            $isOverride,
            $modelValue,
            $modelRaw,
            $modelResolved?->manualModelValue,
            $modelResolved?->manualModelRawValue,
            $this->buildProvenance(
                $modelResolved?->provenance ?? [],
                $calculated ? [[
                    'source' => 'calculated_components',
                    'contributors' => $calculated->contributors,
                ]] : [],
                (!$calculated && $override) ? [[
                    'source' => 'override',
                    'contributors' => [[
                        'label' => __('Asset override'),
                        'value' => $override->value,
                    ]],
                ]] : []
            ),
            $meta
        );
    }

    /**
     * @param array<int, int> $preferredIds
     */
    private function orderedDefinitionIds(array $preferredIds, Collection ...$definitionCollections): array
    {
        $ordered = collect($preferredIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        $extraDefinitions = collect();

        foreach ($definitionCollections as $definitions) {
            $extraDefinitions = $extraDefinitions->merge($definitions->filter());
        }

        $extraIds = $extraDefinitions
            ->filter(fn ($definition) => $definition instanceof AttributeDefinition)
            ->sortBy(fn (AttributeDefinition $definition) => mb_strtolower($definition->label ?: $definition->key))
            ->map(fn (AttributeDefinition $definition) => (int) $definition->id)
            ->filter(fn (int $id) => !$ordered->contains($id))
            ->values();

        return $ordered->merge($extraIds)->unique()->values()->all();
    }

    /**
     * @param array<int, array<string, mixed>> ...$groups
     * @return array<int, array<string, mixed>>
     */
    private function buildProvenance(array ...$groups): array
    {
        return collect($groups)
            ->flatten(1)
            ->filter(fn ($item) => is_array($item) && !empty($item['source']))
            ->values()
            ->all();
    }

    private function numericStringToFloat(?string $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) $value;
    }
}
