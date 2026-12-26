<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetAttributeOverride;
use App\Models\AssetExpectedComponentState;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\AttributeOption;
use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentDefinitionSubcomponentTemplate;
use App\Models\ComponentExpectedSubcomponentState;
use App\Models\ComponentInstance;
use App\Models\ComponentInstanceAttribute;
use App\Models\ModelNumber;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\TestType;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class WorkflowReadinessCacheInvalidator
{
    /**
     * Configuration whose effect can span multiple categories and models.
     * These edits are rare, so a conservative all-assets invalidation is safer
     * than attempting to reproduce workflow applicability here.
     *
     * @var array<int, class-string<Model>>
     */
    private const GLOBAL_MODELS = [
        WorkflowProfile::class,
        WorkflowProfileItem::class,
        TestType::class,
        AttributeDefinition::class,
        AttributeOption::class,
        Category::class,
        ComponentDefinition::class,
        ComponentDefinitionSubcomponentTemplate::class,
    ];

    /**
     * Columns that never change which checks count. Editing only these leaves
     * the stored state of every asset as it is.
     *
     * @var array<class-string<Model>, array<int, string>>
     */
    private const COLUMNS_WITHOUT_EFFECT = [
        TestType::class => [
            'name', 'slug', 'tooltip', 'instructions', 'display_order', 'is_required', 'result_label_mode',
        ],
        WorkflowProfile::class => [
            'name', 'slug', 'description', 'display_order', 'is_default', 'repeat_policy', 'execution_level',
        ],
        WorkflowProfileItem::class => ['sort_order', 'result_label_mode'],
        ComponentInstance::class => [
            'serial', 'display_name', 'notes', 'condition_code', 'condition_status', 'needs_verification_at', 'updated_by',
        ],
    ];

    /**
     * Whether the edit that was just saved can change which checks count.
     */
    public function lastEditMatters(Model $model): bool
    {
        $withoutEffect = self::COLUMNS_WITHOUT_EFFECT[$model::class] ?? null;

        return $withoutEffect === null
            || array_diff(array_keys($model->getChanges()), $withoutEffect, ['updated_at']) !== [];
    }

    public function invalidateForModel(Model $model): void
    {
        foreach (self::GLOBAL_MODELS as $modelClass) {
            if ($model instanceof $modelClass) {
                $this->invalidateAll();

                return;
            }
        }

        if ($model instanceof AssetModel) {
            $this->invalidateAssetModelIds($this->idsFrom($model, ['id']));

            return;
        }

        if ($model instanceof ModelNumber) {
            $this->invalidateModelNumberIds($this->idsFrom($model, ['id']));

            return;
        }

        if ($model instanceof ModelNumberAttribute || $model instanceof ModelNumberComponentTemplate) {
            $this->invalidateModelNumberIds($this->idsFrom($model, ['model_number_id']));

            return;
        }

        if ($model instanceof AssetAttributeOverride || $model instanceof AssetExpectedComponentState) {
            $this->invalidateAssetIds($this->idsFrom($model, ['asset_id']));

            return;
        }

        if ($model instanceof ComponentInstance) {
            $this->invalidateAssetIds($this->idsFrom($model, ['current_asset_id', 'root_asset_id']));

            return;
        }

        if ($model instanceof ComponentInstanceAttribute || $model instanceof ComponentExpectedSubcomponentState) {
            $componentIds = $this->idsFrom($model, ['component_instance_id']);
            $assetIds = ComponentInstance::withTrashed()
                ->whereKey($componentIds)
                ->get(['current_asset_id', 'root_asset_id'])
                ->flatMap(fn (ComponentInstance $component): array => [
                    $component->current_asset_id,
                    $component->root_asset_id,
                ]);

            $this->invalidateAssetIds($assetIds);
        }
    }

    /**
     * Linked rows change without model events, so pass on what sync() returned.
     *
     * @param array{attached: array<int, mixed>, detached: array<int, mixed>, updated: array<int, mixed>} ...$changes
     */
    public function invalidateAfterSync(array ...$changes): void
    {
        if (array_filter(array_merge(...array_map('array_values', $changes))) !== []) {
            $this->invalidateAll();
        }
    }

    public function invalidateAll(): void
    {
        if (! $this->cacheColumnsExist()) {
            return;
        }

        Asset::query()->toBase()->update($this->staleValues());
    }

    public function invalidateAssetIds(iterable $assetIds): void
    {
        if (! $this->cacheColumnsExist()) {
            return;
        }

        $ids = $this->normalizeIds($assetIds);
        if ($ids === []) {
            return;
        }

        Asset::query()->whereKey($ids)->toBase()->update($this->staleValues());
    }

    public function invalidateModelNumberIds(iterable $modelNumberIds): void
    {
        if (! $this->cacheColumnsExist()) {
            return;
        }

        $ids = $this->normalizeIds($modelNumberIds);
        if ($ids === []) {
            return;
        }

        Asset::query()->whereIn('model_number_id', $ids)->toBase()->update($this->staleValues());
    }

    public function invalidateAssetModelIds(iterable $modelIds): void
    {
        if (! $this->cacheColumnsExist()) {
            return;
        }

        $ids = $this->normalizeIds($modelIds);
        if ($ids === []) {
            return;
        }

        Asset::query()->whereIn('model_id', $ids)->toBase()->update($this->staleValues());
    }

    /**
     * @param array<int, string> $columns
     * @return array<int, int>
     */
    private function idsFrom(Model $model, array $columns): array
    {
        $ids = [];

        foreach ($columns as $column) {
            $ids[] = $model->getAttribute($column);
            $ids[] = $model->getOriginal($column);
        }

        return $this->normalizeIds($ids);
    }

    /**
     * @return array<int, int>
     */
    private function normalizeIds(iterable $ids): array
    {
        return collect($ids)
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function staleValues(): array
    {
        return [
            'tests_completed_ok' => false,
            'workflow_readiness_checked_at' => null,
            'workflow_readiness_basis' => null,
        ];
    }

    private function cacheColumnsExist(): bool
    {
        static $ready = false;

        if ($ready) {
            return true;
        }

        return $ready = Schema::hasColumns('assets', [
            'tests_completed_ok',
            'workflow_readiness_checked_at',
            'workflow_readiness_basis',
        ]);
    }
}
