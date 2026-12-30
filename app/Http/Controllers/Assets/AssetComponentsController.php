<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\ComponentConditionWarningException;
use App\Exceptions\ComponentLifecycleWarningException;
use App\Http\Controllers\Concerns\BuildsComponentWorkflowOptions;
use App\Http\Controllers\Concerns\HandlesComponentSerialChanges;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\ComponentDefinition;
use App\Models\ComponentInstance;
use App\Models\ComponentStorageLocation;
use App\Models\ModelNumberComponentTemplate;
use App\Services\Components\AssetExpectedComponentService;
use App\Services\ComponentLifecycleService;
use App\Services\PostSwapCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class AssetComponentsController extends Controller
{
    use BuildsComponentWorkflowOptions;
    use HandlesComponentSerialChanges;

    public function __construct(
        protected ComponentLifecycleService $lifecycle,
        protected AssetExpectedComponentService $expectedComponents,
        protected PostSwapCheckService $postSwapChecks,
    ) {
    }

    public function add(Request $request, Asset $asset): View
    {
        $this->authorize('view', $asset);

        return view('components.asset-add', [
            'asset' => $asset,
            'trayComponents' => $this->trayComponents($request),
            'stockComponents' => $this->stockInstallableComponents(),
            'componentDefinitions' => $this->activeComponentDefinitions(),
            'conditionOptions' => $this->conditionOptions(),
        ]);
    }

    public function install(Request $request, Asset $asset): RedirectResponse
    {
        $this->authorize('view', $asset);

        $data = $request->validate([
            'component_id' => ['required', 'integer', 'exists:component_instances,id'],
            'condition_warning_confirmed' => ['nullable', 'boolean'],
            'lifecycle_warning_confirmed' => ['nullable', 'boolean'],
        ]);

        $component = ComponentInstance::findOrFail($data['component_id']);
        $this->authorize('install', $component);

        $lifecycleStatus = $component->effectiveLifecycleStatus();

        if (
                $lifecycleStatus === ComponentInstance::LIFECYCLE_IN_TRAY
            || $lifecycleStatus === ComponentInstance::LIFECYCLE_SOLD_RETURNED
            || (
                $lifecycleStatus === ComponentInstance::LIFECYCLE_IN_STOCK
                && !$component->current_asset_id
            )
        ) {
            try {
                $this->lifecycle->installIntoAsset($component, $asset, [
                    'performed_by' => $request->user(),
                    'condition_warning_confirmed' => $request->boolean('condition_warning_confirmed'),
                    'lifecycle_warning_confirmed' => $request->boolean('lifecycle_warning_confirmed'),
                ]);
            } catch (ComponentLifecycleWarningException $exception) {
                return redirect()->back()->withInput()->with('warning', $exception->getMessage());
            } catch (ComponentConditionWarningException $exception) {
                return redirect()->back()->withInput()->with('warning', $exception->getMessage());
            } catch (InvalidArgumentException $exception) {
                return redirect()->back()->withInput()->with('error', $exception->getMessage());
            }

            return redirect()->route('hardware.show', $asset)
                ->with('success', trans('general.component_installed'))
                ->with('component_check', $this->postSwapChecks->nextStepFor($asset, $component, $request->user()));
        }

        return redirect()->back()->withInput()->with('error', trans('general.only_tray_or_storage_components_installable'));
    }

    public function installFromTray(Request $request, Asset $asset): RedirectResponse
    {
        return $this->install($request, $asset);
    }

    public function installExisting(Request $request, Asset $asset): RedirectResponse
    {
        return $this->install($request, $asset);
    }

    public function register(Request $request, Asset $asset): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('create', ComponentInstance::class);
        $this->authorize('install', new ComponentInstance());

        $data = $request->validate([
            'creation_mode' => ['required', Rule::in(['definition', 'custom'])],
            'component_definition_id' => [
                'nullable',
                'integer',
                Rule::exists('component_definitions', 'id')->where(
                    fn ($query) => $query
                        ->where('is_active', true)
                        ->whereIn('placement_mode', ComponentDefinition::assetPlacementModes())
                ),
                Rule::requiredIf(fn () => $request->input('creation_mode') === 'definition'),
            ],
            'display_name' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => $request->input('creation_mode') === 'custom'),
            ],
            'serial' => ['nullable', 'string', 'max:255'],
            'condition_code' => ['required', Rule::in(array_keys($this->conditionOptions()))],
            'condition_warning_confirmed' => ['nullable', 'boolean'],
            'lifecycle_warning_confirmed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string'],
        ]);

        if ($data['creation_mode'] === 'custom') {
            $data['component_definition_id'] = null;
        }

        try {
            $component = DB::transaction(function () use ($asset, $data, $request): ComponentInstance {
                $component = $this->lifecycle->createInstance([
                    'component_definition_id' => $data['component_definition_id'] ?? null,
                    'display_name' => $data['display_name'] ?? null,
                    'serial' => $data['serial'] ?? null,
                    'status' => ComponentInstance::STATUS_IN_STOCK,
                    'condition_code' => $data['condition_code'],
                    'source_type' => ComponentInstance::SOURCE_MANUAL,
                    'company_id' => $asset->company_id,
                    'notes' => $data['note'] ?? null,
                ], $request->user());

                return $this->lifecycle->installIntoAsset($component, $asset, [
                    'performed_by' => $request->user(),
                    'condition_warning_confirmed' => $request->boolean('condition_warning_confirmed'),
                    'lifecycle_warning_confirmed' => $request->boolean('lifecycle_warning_confirmed'),
                    'note' => $data['note'] ?? null,
                ]);
            });
        } catch (ComponentLifecycleWarningException $exception) {
            return redirect()->back()->withInput()->with('warning', $exception->getMessage());
        } catch (ComponentConditionWarningException $exception) {
            return redirect()->back()->withInput()->with('warning', $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $asset)
            ->with('success', trans('general.component_created_and_installed'))
            ->with('component_check', $this->postSwapChecks->nextStepFor($asset, $component, $request->user()));
    }

    public function updateCondition(Request $request, Asset $asset, ComponentInstance $component): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('update', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        $data = $request->validate([
            'condition_code' => ['required', Rule::in(array_keys($this->conditionOptions()))],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $this->lifecycle->updateCondition($component, $data['condition_code'], [
                'performed_by' => $request->user(),
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $asset)->with('success', trans('general.component_condition_updated'));
    }

    public function createReparent(Asset $asset, ComponentInstance $component): View
    {
        $this->authorize('view', $asset);
        $this->authorize('move', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        return view('components.asset-reparent', [
            'asset' => $asset,
            'component' => $component->loadMissing('parentComponent', 'componentDefinition'),
            'parentCandidates' => $this->reparentCandidates($asset, $component),
        ]);
    }

    public function storeReparent(Request $request, Asset $asset, ComponentInstance $component): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('move', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        $data = $request->validate([
            'parent_component_instance_id' => ['nullable', 'integer', 'exists:component_instances,id'],
            'note' => ['nullable', 'string'],
        ]);

        $parent = null;
        if (!empty($data['parent_component_instance_id'])) {
            $parent = ComponentInstance::query()->findOrFail($data['parent_component_instance_id']);
            $parent = $this->ensureTrackedComponentOnAsset($asset, $parent);

            if ($parent->parent_component_instance_id) {
                return redirect()->back()->withInput()->with('error', trans('general.choose_top_level_component_parent'));
            }
        }

        try {
            $this->lifecycle->reparentWithinAsset($component, $parent, [
                'performed_by' => $request->user(),
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $asset)->with('success', trans('general.component_hierarchy_updated'));
    }

    public function expectedToTray(Request $request, Asset $asset, ModelNumberComponentTemplate $template): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('move', new ComponentInstance());
        $this->ensureTemplateBelongsToAsset($asset, $template);

        $data = $request->validate(array_merge([
            'installed_as' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],
        ], $this->componentSerialChangeRules()));

        try {
            $component = $this->expectedComponents->materializeToTray($asset, $template, $request->user(), [
                'installed_as' => $data['installed_as'] ?? null,
                'note' => $data['note'] ?? null,
            ] + $this->componentSerialContextFromRequest($request));
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('components.show', $component)
            ->with('success', trans('general.expected_component_moved_to_tray'));
    }

    public function createTrackedStorage(Asset $asset, ComponentInstance $component): View
    {
        $this->authorize('view', $asset);
        $this->authorize('move', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        return view('components.asset-storage', [
            'asset' => $asset,
            'component' => $component,
            'template' => null,
        ]);
    }

    public function storeTrackedStorage(Request $request, Asset $asset, ComponentInstance $component): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('move', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        $data = $request->validate([
            'storage_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'needs_verification' => ['nullable', 'boolean'],
            'verification_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $stockLocation = !empty($data['storage_location_id'])
                ? ComponentStorageLocation::findOrFail($data['storage_location_id'])
                : null;
            $verificationLocation = !empty($data['verification_location_id'])
                ? ComponentStorageLocation::findOrFail($data['verification_location_id'])
                : $stockLocation;

            $this->lifecycle->moveToStock($component, $stockLocation, [
                'performed_by' => $request->user(),
                'needs_verification' => $request->boolean('needs_verification'),
                'storage_location' => $verificationLocation,
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $asset)->with('success', trans('general.component_moved_to_stock'));
    }

    public function createExpectedStorage(Asset $asset, ModelNumberComponentTemplate $template): View
    {
        $this->authorize('view', $asset);
        $this->authorize('move', new ComponentInstance());
        $this->ensureTemplateBelongsToAsset($asset, $template);

        return view('components.asset-storage', [
            'asset' => $asset,
            'component' => null,
            'template' => $template,
        ]);
    }

    public function storeExpectedStorage(Request $request, Asset $asset, ModelNumberComponentTemplate $template): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('move', new ComponentInstance());
        $this->ensureTemplateBelongsToAsset($asset, $template);

        $data = $request->validate([
            'storage_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'needs_verification' => ['nullable', 'boolean'],
            'verification_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $stockLocation = !empty($data['storage_location_id'])
                ? ComponentStorageLocation::findOrFail($data['storage_location_id'])
                : null;
            $verificationLocation = !empty($data['verification_location_id'])
                ? ComponentStorageLocation::findOrFail($data['verification_location_id'])
                : $stockLocation;

            $this->expectedComponents->materializeToStock($asset, $template, $stockLocation, $request->user(), [
                'needs_verification' => $request->boolean('needs_verification'),
                'verification_location' => $verificationLocation,
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $asset)->with('success', trans('general.expected_component_moved_to_stock'));
    }

    public function createTrackedTransfer(Request $request, Asset $asset, ComponentInstance $component): View
    {
        $this->authorize('view', $asset);
        $this->authorize('install', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        return view('components.asset-transfer', [
            'asset' => $asset,
            'component' => $component,
            'template' => null,
            'destinationAsset' => $this->selectedDestinationAsset($request, $asset),
            'scanQuery' => $this->transferScanQuery($asset, $component, null),
        ]);
    }

    public function storeTrackedTransfer(Request $request, Asset $asset, ComponentInstance $component): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('install', $component);
        $component = $this->ensureTrackedComponentOnAsset($asset, $component);

        $data = $request->validate([
            'destination_asset_id' => ['required', 'integer', 'exists:assets,id'],
            'condition_warning_confirmed' => ['nullable', 'boolean'],
            'lifecycle_warning_confirmed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string'],
        ]);

        $destinationAsset = Asset::findOrFail($data['destination_asset_id']);
        $this->authorize('view', $destinationAsset);

        if ($destinationAsset->is($asset)) {
            return redirect()->back()->withInput()->with('error', trans('general.choose_different_destination_asset'));
        }

        try {
            $this->lifecycle->installIntoAsset($component, $destinationAsset, [
                'performed_by' => $request->user(),
                'condition_warning_confirmed' => $request->boolean('condition_warning_confirmed'),
                'lifecycle_warning_confirmed' => $request->boolean('lifecycle_warning_confirmed'),
                'note' => $data['note'] ?? null,
            ]);
        } catch (ComponentLifecycleWarningException $exception) {
            return redirect()->back()->withInput()->with('warning', $exception->getMessage());
        } catch (ComponentConditionWarningException $exception) {
            return redirect()->back()->withInput()->with('warning', $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $destinationAsset)
            ->with('success', trans('general.component_moved_to_destination_asset'))
            ->with('component_check', $this->postSwapChecks->nextStepFor(
                $destinationAsset,
                $component,
                $request->user()
            ));
    }

    public function createExpectedTransfer(Request $request, Asset $asset, ModelNumberComponentTemplate $template): View
    {
        $this->authorize('view', $asset);
        $this->authorize('install', new ComponentInstance());
        $this->ensureTemplateBelongsToAsset($asset, $template);

        return view('components.asset-transfer', [
            'asset' => $asset,
            'component' => null,
            'template' => $template,
            'destinationAsset' => $this->selectedDestinationAsset($request, $asset),
            'scanQuery' => $this->transferScanQuery($asset, null, $template),
        ]);
    }

    public function storeExpectedTransfer(Request $request, Asset $asset, ModelNumberComponentTemplate $template): RedirectResponse
    {
        $this->authorize('view', $asset);
        $this->authorize('install', new ComponentInstance());
        $this->ensureTemplateBelongsToAsset($asset, $template);

        $data = $request->validate([
            'destination_asset_id' => ['required', 'integer', 'exists:assets,id'],
            'condition_warning_confirmed' => ['nullable', 'boolean'],
            'lifecycle_warning_confirmed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string'],
        ]);

        $destinationAsset = Asset::findOrFail($data['destination_asset_id']);
        $this->authorize('view', $destinationAsset);

        if ($destinationAsset->is($asset)) {
            return redirect()->back()->withInput()->with('error', trans('general.choose_different_destination_asset'));
        }

        try {
            $component = $this->expectedComponents->materializeToAsset($asset, $template, $destinationAsset, $request->user(), [
                'condition_warning_confirmed' => $request->boolean('condition_warning_confirmed'),
                'lifecycle_warning_confirmed' => $request->boolean('lifecycle_warning_confirmed'),
                'note' => $data['note'] ?? null,
            ]);
        } catch (ComponentLifecycleWarningException $exception) {
            return redirect()->back()->withInput()->with('warning', $exception->getMessage());
        } catch (ComponentConditionWarningException $exception) {
            return redirect()->back()->withInput()->with('warning', $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('hardware.show', $destinationAsset)
            ->with('success', trans('general.expected_component_moved_to_destination_asset'))
            ->with('component_check', $this->postSwapChecks->nextStepFor(
                $destinationAsset,
                $component,
                $request->user()
            ));
    }

    private function trayComponents(Request $request)
    {
        return ComponentInstance::query()
            ->with(['componentDefinition.category', 'componentDefinition.manufacturer', 'sourceAsset.model'])
            ->inTray()
            ->heldBy($request->user())
            ->orderBy('component_tag')
            ->get();
    }

    private function stockInstallableComponents()
    {
        return ComponentInstance::query()
            ->with(['componentDefinition.category', 'componentDefinition.manufacturer', 'storageLocation.siteLocation'])
            ->whereIn('lifecycle_status', [
                ComponentInstance::LIFECYCLE_IN_STOCK,
                ComponentInstance::LIFECYCLE_SOLD_RETURNED,
            ])
            ->whereNull('current_asset_id')
            ->orderBy('lifecycle_status')
            ->orderBy('condition_status')
            ->orderBy('component_tag')
            ->get();
    }

    private function ensureTrackedComponentOnAsset(Asset $asset, ComponentInstance $component): ComponentInstance
    {
        if ((int) $component->current_asset_id !== (int) $asset->id) {
            abort(404);
        }

        return $component;
    }

    private function reparentCandidates(Asset $asset, ComponentInstance $component)
    {
        return ComponentInstance::query()
            ->with(['componentDefinition.category'])
            ->where('current_asset_id', $asset->id)
            ->where('lifecycle_status', ComponentInstance::LIFECYCLE_ATTACHED)
            ->whereNull('parent_component_instance_id')
            ->whereKeyNot($component->id)
            ->orderBy('display_name')
            ->orderBy('component_tag')
            ->get();
    }

    private function ensureTemplateBelongsToAsset(Asset $asset, ModelNumberComponentTemplate $template): void
    {
        $modelNumberId = $asset->model_number_id ?: $asset->model?->primaryModelNumber?->id;

        if ((int) $template->model_number_id !== (int) $modelNumberId) {
            abort(404);
        }
    }

    private function selectedDestinationAsset(Request $request, Asset $asset): ?Asset
    {
        $destinationAssetId = (int) $request->query('destination_asset_id', 0);
        if (!$destinationAssetId) {
            return null;
        }

        $destinationAsset = Asset::find($destinationAssetId);

        if (!$destinationAsset || $destinationAsset->is($asset) || auth()->user()->cannot('view', $destinationAsset)) {
            return null;
        }

        return $destinationAsset;
    }

    private function transferScanQuery(Asset $asset, ?ComponentInstance $component, ?ModelNumberComponentTemplate $template): array
    {
        return array_filter([
            'mode' => 'asset_destination',
            'return_to' => $component
                ? route('hardware.components.transfer.create', [$asset, $component])
                : route('hardware.components.expected.transfer.create', [$asset, $template]),
        ]);
    }
}
