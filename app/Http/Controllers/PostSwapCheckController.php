<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\PostSwapCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PostSwapCheckController extends Controller
{
    /**
     * Start the check of what was replaced after its workflow was finished, or
     * go on with the one that is under way.
     */
    public function store(Request $request, Asset $asset, PostSwapCheckService $checks): RedirectResponse
    {
        Gate::authorize('tests.execute');
        $this->authorize('view', $asset);

        try {
            $run = $checks->start($asset, $request->user());
        } catch (ValidationException $exception) {
            // The component was moved while this page was open.
            return redirect()->to(route('hardware.show', $asset).'#tests')
                ->with('warning', $exception->getMessage());
        }

        return redirect()->route('test-results.active', ['asset' => $asset->id, 'run' => $run->id]);
    }
}
