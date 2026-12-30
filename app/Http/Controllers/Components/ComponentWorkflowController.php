<?php

namespace App\Http\Controllers\Components;

use App\Exceptions\ComponentConditionWarningException;
use App\Exceptions\ComponentLifecycleWarningException;
use App\Http\Controllers\Concerns\BuildsComponentWorkflowOptions;
use App\Http\Controllers\Concerns\HandlesComponentSerialChanges;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\ComponentInstance;
use App\Models\ComponentStorageLocation;
use App\Services\ComponentLifecycleService;
use App\Services\PostSwapCheckService;
use App\Support\SameOriginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class ComponentWorkflowController extends Controller
{
    use BuildsComponentWorkflowOptions;
    use HandlesComponentSerialChanges;

    public function __construct(
        protected ComponentLifecycleService $lifecycle,
        protected PostSwapCheckService $postSwapChecks,
    ) {
    }

    public function tray(Request $request): View
    {
        $this->authorize('view', ComponentInstance::class);

        $trayComponents = ComponentInstance::query()
            ->with([
                'componentDefinition.category',
                'componentDefinition.manufacturer',
                'sourceAsset.model',
                'storageLocation.siteLocation',
            ])
            ->inTray()
            ->heldBy($request->user())
            ->orderByDesc('transfer_started_at')
            ->get()
            ->each(function (ComponentInstance $component): void {
                $component->tray_warning = $this->trayWarningState($component->transfer_started_at);
                $component->transfer_age_human = $component->transfer_started_at?->diffForHumans();
            });

        return view('components.tray', [
            'trayComponents' => $trayComponents,
        ]);
    }

    public function createRemoveToTray(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('move', $component_id);

        abort_unless($component_id->effectiveLifecycleStatus() === ComponentInstance::LIFECYCLE_ATTACHED, 404);

        return view('components.workflows.remove-to-tray', [
            'component' => $component_id->loadMissing(['currentAsset.model']),
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function removeToTray(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('move', $component_id);

        $data = $request->validate(array_merge([
            'note' => ['nullable', 'string'],
        ], $this->componentSerialChangeRules()));

        try {
            $this->lifecycle->removeToTray($component_id, $request->user(), array_merge([
                'note' => $data['note'] ?? null,
            ], $this->componentSerialContextFromRequest($request, $component_id)));
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('components.show', $component_id)
            ->with('success', trans('general.component_moved_to_tray'));
    }

    public function createInstall(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('install', $component_id);

        abort_if(in_array($component_id->effectiveLifecycleStatus(), [
            ComponentInstance::LIFECYCLE_ATTACHED,
            ComponentInstance::LIFECYCLE_DESTROYED,
            ComponentInstance::LIFECYCLE_DESTRUCTION_PENDING,
        ], true), 404);

        return view('components.workflows.install', [
            'component' => $component_id->loadMissing(['sourceAsset.model', 'storageLocation.siteLocation', 'heldBy']),
            'installableAssets' => $this->installableAssets(),
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function install(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('install', $component_id);

        $data = $request->validate([
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'condition_warning_confirmed' => ['nullable', 'boolean'],
            'lifecycle_warning_confirmed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $asset = Asset::findOrFail($data['asset_id']);
            $this->lifecycle->installIntoAsset($component_id, $asset, [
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

        return redirect()->to($this->returnTo($request, $component_id))
            ->with('success', trans('general.component_installed'))
            ->with('component_check', $this->postSwapChecks->nextStepFor($asset, $component_id, $request->user()));
    }

    public function createMoveToStock(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('move', $component_id);

        abort_if(in_array($component_id->effectiveLifecycleStatus(), [
            ComponentInstance::LIFECYCLE_ATTACHED,
            ComponentInstance::LIFECYCLE_DESTROYED,
            ComponentInstance::LIFECYCLE_SOLD_RETURNED,
            ComponentInstance::LIFECYCLE_DESTRUCTION_PENDING,
        ], true), 404);

        return view('components.workflows.storage', [
            'component' => $component_id->loadMissing(['storageLocation.siteLocation', 'currentAsset.model', 'heldBy']),
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function moveToStock(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('move', $component_id);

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

            $this->lifecycle->moveToStock($component_id, $stockLocation, [
                'performed_by' => $request->user(),
                'needs_verification' => $request->boolean('needs_verification'),
                'storage_location' => $verificationLocation,
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->returnTo($request, $component_id))->with('success', trans('general.component_moved_to_stock'));
    }

    public function createFlagNeedsVerification(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('verify', $component_id);

        abort_if(in_array($component_id->effectiveLifecycleStatus(), [
            ComponentInstance::LIFECYCLE_DESTROYED,
            ComponentInstance::LIFECYCLE_SOLD_RETURNED,
        ], true), 404);

        $locations = $this->storageLocationsByType();

        return view('components.workflows.verification', [
            'component' => $component_id->loadMissing(['storageLocation.siteLocation', 'currentAsset.model', 'heldBy']),
            'mode' => 'flag',
            'verificationLocations' => $locations['verification'],
            'stockLocations' => $locations['stock'],
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function flagNeedsVerification(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('verify', $component_id);

        $data = $request->validate([
            'storage_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $location = !empty($data['storage_location_id'])
                ? ComponentStorageLocation::findOrFail($data['storage_location_id'])
                : $component_id->storageLocation;

            $this->lifecycle->flagNeedsVerification($component_id, [
                'performed_by' => $request->user(),
                'storage_location' => $location,
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->returnTo($request, $component_id))->with('success', trans('general.verification_required'));
    }

    public function createConfirmVerification(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('verify', $component_id);

        abort_unless($component_id->effectiveConditionStatus() === ComponentInstance::CONDITION_STATUS_NEEDS_ATTENTION, 404);

        $locations = $this->storageLocationsByType();

        return view('components.workflows.verification', [
            'component' => $component_id->loadMissing(['storageLocation.siteLocation', 'currentAsset.model', 'heldBy']),
            'mode' => 'confirm',
            'verificationLocations' => $locations['verification'],
            'stockLocations' => $locations['stock'],
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function confirmVerification(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('verify', $component_id);

        $data = $request->validate([
            'storage_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $location = !empty($data['storage_location_id'])
                ? ComponentStorageLocation::findOrFail($data['storage_location_id'])
                : null;

            $this->lifecycle->confirmVerification($component_id, $location, [
                'performed_by' => $request->user(),
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->returnTo($request, $component_id))->with('success', trans('general.verification_confirmed'));
    }

    public function createMarkDestructionPending(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('destroy', $component_id);

        abort_if(in_array($component_id->effectiveLifecycleStatus(), [
            ComponentInstance::LIFECYCLE_ATTACHED,
            ComponentInstance::LIFECYCLE_DESTROYED,
            ComponentInstance::LIFECYCLE_SOLD_RETURNED,
            ComponentInstance::LIFECYCLE_DESTRUCTION_PENDING,
        ], true), 404);

        $locations = $this->storageLocationsByType();

        return view('components.workflows.destruction', [
            'component' => $component_id->loadMissing(['storageLocation.siteLocation', 'currentAsset.model', 'heldBy']),
            'mode' => 'pending',
            'destructionLocations' => $locations['destruction'],
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function markDestructionPending(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('destroy', $component_id);

        $data = $request->validate([
            'storage_location_id' => ['nullable', 'integer', 'exists:component_storage_locations,id'],
            'note' => ['nullable', 'string'],
        ]);

        try {
            $location = !empty($data['storage_location_id'])
                ? ComponentStorageLocation::findOrFail($data['storage_location_id'])
                : null;

            $this->lifecycle->markDestructionPending($component_id, $location, [
                'performed_by' => $request->user(),
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->returnTo($request, $component_id))->with('success', trans('general.component_marked_for_destruction'));
    }

    public function createMarkDestroyed(Request $request, ComponentInstance $component_id): View
    {
        $this->authorize('destroy', $component_id);

        abort_unless($component_id->effectiveLifecycleStatus() === ComponentInstance::LIFECYCLE_DESTRUCTION_PENDING, 404);

        return view('components.workflows.destruction', [
            'component' => $component_id->loadMissing(['storageLocation.siteLocation', 'currentAsset.model', 'heldBy']),
            'mode' => 'destroyed',
            'destructionLocations' => collect(),
            'returnTo' => $this->returnTo($request, $component_id),
        ]);
    }

    public function markDestroyed(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('destroy', $component_id);

        $data = $request->validate([
            'note' => ['nullable', 'string'],
        ]);

        try {
            $this->lifecycle->markDestroyed($component_id, [
                'performed_by' => $request->user(),
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->returnTo($request, $component_id))->with('success', trans('general.component_destroyed'));
    }

    public function markDefective(Request $request, ComponentInstance $component_id): RedirectResponse
    {
        $this->authorize('move', $component_id);

        $data = $request->validate([
            'note' => ['nullable', 'string'],
        ]);

        try {
            $this->lifecycle->markDefective($component_id, [
                'performed_by' => $request->user(),
                'note' => $data['note'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->returnTo($request, $component_id))->with('success', trans('general.component_marked_damaged'));
    }

    private function installableAssets()
    {
        return Asset::query()
            ->with(['model', 'assetstatus'])
            ->NotArchived()
            ->orderBy('asset_tag')
            ->get();
    }

    private function returnTo(Request $request, ComponentInstance $component): string
    {
        $returnTo = trim((string) $request->input('return_to', $request->query('return_to', '')));

        return SameOriginRedirect::sanitize($returnTo)
            ?? route('components.show', $component);
    }
}
