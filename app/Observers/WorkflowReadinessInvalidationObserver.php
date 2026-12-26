<?php

namespace App\Observers;

use App\Services\WorkflowReadinessCacheInvalidator;
use Illuminate\Database\Eloquent\Model;

class WorkflowReadinessInvalidationObserver
{
    /**
     * New standalone catalogue definitions do not affect an asset until a
     * profile item, model-number mapping, override, or component instance
     * points at them. Those assignment models are observed separately.
     */
    public function created(Model $model): void
    {
        if (
            $model instanceof \App\Models\WorkflowProfile
            || $model instanceof \App\Models\TestType
            || $model instanceof \App\Models\AttributeDefinition
            || $model instanceof \App\Models\AttributeOption
            || $model instanceof \App\Models\Category
            || $model instanceof \App\Models\ComponentDefinition
            || $model instanceof \App\Models\AssetModel
            || $model instanceof \App\Models\ModelNumber
        ) {
            return;
        }

        $this->invalidate($model);
    }

    public function updated(Model $model): void
    {
        if (app(WorkflowReadinessCacheInvalidator::class)->lastEditMatters($model)) {
            $this->invalidate($model);
        }
    }

    public function deleting(Model $model): void
    {
        $this->invalidate($model);
    }

    public function restored(Model $model): void
    {
        $this->invalidate($model);
    }

    private function invalidate(Model $model): void
    {
        app(WorkflowReadinessCacheInvalidator::class)->invalidateForModel($model);
    }
}
