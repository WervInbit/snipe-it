<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\Identifiers\IdentifierResolver;
use App\Models\ComponentInstance;
use App\Support\SameOriginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ScanController extends Controller
{
    /**
     * Display the asset scanning page.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index()
    {
        Gate::authorize('scanning');
        return view('scan.index');
    }

    public function lookup(Request $request): RedirectResponse
    {
        Gate::authorize('scanning');

        $code = trim((string) $request->query('code', ''));
        if ($code === '' || Str::length($code) > 255) {
            return redirect()
                ->route('scan')
                ->with('error', trans('general.scan_manual_required'));
        }

        $request->query->set('mode', 'manual');

        return $this->resolve($request, $code);
    }

    public function resolve(Request $request, string $code): RedirectResponse
    {
        Gate::authorize('scanning');
        $code = trim($code);
        $normalizedCode = \App\Services\IdentifierDuplicateService::normalize($code);

        if (Str::startsWith($code, 'CMP:')) {
            $component = ComponentInstance::query()
                ->where('qr_uid', Str::after($code, 'CMP:'))
                ->first();

            if ($component) {
                return redirect()->route('components.show', $component);
            }

            return redirect()
                ->route('scan')
                ->with('error', __('The scanned component label could not be matched to a tracked component.'));
        }

        if ($request->query('mode') === 'asset_destination') {
            if (Asset::query()->whereRaw('UPPER(TRIM(asset_tag)) = ?', [$normalizedCode])->count() > 1) {
                return redirect()->route('identifiers.choose', [
                    'field' => 'tag', 'value' => $code, 'type' => 'asset',
                    'return_to' => SameOriginRedirect::sanitize($request->query('return_to')),
                ]);
            }
            $asset = Asset::query()->whereRaw('UPPER(TRIM(asset_tag)) = ?', [$normalizedCode])->first();
            $returnTo = SameOriginRedirect::sanitize($request->query('return_to'));

            if (!$asset) {
                $fallback = $returnTo ? redirect()->to($returnTo) : redirect()->route('scan');

                return $fallback->with('error', __('The scanned asset label could not be matched to an asset.'));
            }

            if ($returnTo) {
                return redirect()->to($this->appendQuery($returnTo, [
                    'destination_asset_id' => $asset->id,
                ]));
            }

            return redirect()->route('hardware.show', $asset);
        }

        if ($request->query('mode') === 'manual') {
            return app(IdentifierResolver::class)->lookup($code, true);
        }

        $tagMatches = app(\App\Services\IdentifierDuplicateService::class)->matches('tag', $code)
            ->where('deleted', false);
        if ($tagMatches->count() > 1) {
            return redirect()->route('identifiers.choose', ['field' => 'tag', 'value' => $code]);
        }

        $component = ComponentInstance::query()
            ->whereRaw('UPPER(TRIM(component_tag)) = ?', [$normalizedCode])
            ->first();

        if ($component) {
            return redirect()->route('components.show', $component);
        }

        return redirect()->route('findbytag/hardware', ['any' => $code]);
    }

    private function appendQuery(string $url, array $parameters): string
    {
        $parsed = parse_url($url);
        $query = [];

        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }

        foreach ($parameters as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $query[$key] = $value;
        }

        $prefix = '';
        if (!empty($parsed['scheme']) && !empty($parsed['host'])) {
            $prefix = $parsed['scheme'] . '://' . $parsed['host'];

            if (!empty($parsed['port'])) {
                $prefix .= ':' . $parsed['port'];
            }
        }

        $path = $prefix . ($parsed['path'] ?? '');
        $queryString = http_build_query($query);
        $fragment = isset($parsed['fragment']) && $parsed['fragment'] !== ''
            ? '#' . $parsed['fragment']
            : '';

        return ($queryString !== '' ? $path . '?' . $queryString : $path) . $fragment;
    }
}
