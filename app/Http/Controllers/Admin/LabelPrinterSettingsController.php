<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\CupsPrinterDiscovery;
use App\Services\LabelPrinterConfiguration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LabelPrinterSettingsController extends Controller
{
    public function index(LabelPrinterConfiguration $configuration, CupsPrinterDiscovery $cups): View
    {
        $discovery = $cups->discover();
        $selected = $configuration->queues();
        $default = $configuration->defaultQueue();
        $queues = collect(array_merge($selected, $discovery['queues']))
            ->unique(fn (string $name) => strtolower($name))
            ->values()->all();

        return view('settings.printers', [
            'queues' => $queues,
            'selectedQueues' => $selected,
            'defaultQueue' => $default,
            'cupsAvailable' => $discovery['available'],
            'cupsServer' => config('qr_templates.cups_server'),
            'queueStatuses' => $discovery['statuses'] ?? [],
            'queueLabels' => config('qr_templates.queue_labels', []),
            'managed' => $configuration->isManaged(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if ($request->input('restore_environment') === '1') {
            return $this->saveSelection(null);
        }

        $validated = $request->validate([
            'queues' => ['nullable', 'array', 'max:100'],
            'queues.*' => ['required', 'string'],
            'additional_queues' => ['nullable', 'string', 'max:10100'],
            'default_queue' => ['nullable', 'string', 'regex:' . LabelPrinterConfiguration::QUEUE_PATTERN],
        ]);
        $queues = array_values($validated['queues'] ?? []);
        $additional = preg_split('/\R/', $validated['additional_queues'] ?? '');
        $additional = array_values(array_filter(array_map('trim', $additional), fn ($name) => $name !== ''));
        $queues = array_merge($queues, $additional);

        validator(['queues' => $queues, 'default_queue' => $validated['default_queue'] ?? null], [
            'queues' => ['array', 'max:100'],
            'queues.*' => [
                'required', 'string', 'regex:' . LabelPrinterConfiguration::QUEUE_PATTERN, 'distinct:ignore_case',
            ],
            'default_queue' => ['nullable', Rule::in($queues)],
        ])->validate();

        return $this->saveSelection([
            'queues' => array_values($queues),
            'default' => $validated['default_queue'] ?? ($queues[0] ?? null),
        ]);
    }

    private function saveSelection(?array $selection): RedirectResponse
    {
        $setting = Setting::getSettings();
        abort_unless($setting !== null, 404);
        $setting->label_printers = $selection;
        if (! $setting->save()) {
            return back()->withInput()->withErrors($setting->getErrors());
        }
        Setting::$_cache = null;

        return redirect()->route('settings.printers.index')
            ->with('success', trans('admin/settings/printers.saved'));
    }
}
