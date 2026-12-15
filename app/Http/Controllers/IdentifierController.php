<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\ComponentInstance;
use App\Services\IdentifierDuplicateService;
use App\Services\Identifiers\IdentifierResolver;
use App\Support\SameOriginRedirect;
use Illuminate\Http\Request;

class IdentifierController extends Controller
{
    public function check(Request $request, IdentifierDuplicateService $duplicates)
    {
        $data = $request->validate([
            'type' => ['required', 'in:asset,component'],
            'field' => ['required', 'in:tag,serial'],
            'value' => ['nullable', 'string', 'max:255'],
            'record_id' => ['nullable', 'integer'],
        ]);
        $class = $data['type'] === 'asset' ? Asset::class : ComponentInstance::class;
        $record = !empty($data['record_id']) ? $class::find($data['record_id']) : null;
        abort_if(!empty($data['record_id']) && !$record, 404);
        if ($record) {
            $this->authorize('view', $record);
        } else {
            $this->authorize('create', $class);
        }
        $column = $data['field'] === 'serial' ? 'serial' : ($data['type'] === 'asset' ? 'asset_tag' : 'component_tag');
        return response()->json($duplicates->summary($data['field'], $data['value'] ?? '', $record) + [
            'unchanged' => $record && IdentifierDuplicateService::normalize($data['value'] ?? '')
                === IdentifierDuplicateService::normalize($record->{$column}),
        ]);
    }

    public function lookup(Request $request, IdentifierResolver $resolver)
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:255']]);

        return $resolver->lookup(trim($data['q']));
    }

    public function suggestions(Request $request, IdentifierResolver $resolver)
    {
        $query = $request->query('q');
        if (!is_string($query) || mb_strlen(trim($query)) < 4 || mb_strlen($query) > 255) {
            return response()->json(['items' => [], 'total' => 0], 422);
        }
        $results = $resolver->suggestions(trim($query));

        return response()->json([
            'items' => $results->items(),
            'total' => $results->total(),
            'all' => $results->url(1),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function results(Request $request, IdentifierResolver $resolver)
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:4', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $value = trim($data['q']);
        $results = $resolver->suggestions($value, (int) ($data['page'] ?? 1), 25);

        return view('identifiers.results', compact('value', 'results'));
    }

    public function choose(Request $request, IdentifierResolver $resolver)
    {
        $data = $request->validate([
            'field' => ['required', 'in:tag,serial,any'],
            'value' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'in:asset,component'],
            'selected_type' => ['nullable', 'in:asset,component'],
            'selected_id' => ['nullable', 'integer'],
            'return_to' => ['nullable', 'string', 'max:2048'],
        ]);
        $records = $resolver->exact($data['value'], $data['field'], $data['type'] ?? null);
        abort_if($records->isEmpty(), 404);
        if (!empty($data['selected_id'])) {
            $selected = $records->first(fn ($entry) => $entry['type'] === ($data['selected_type'] ?? '')
                && $entry['record']->id === (int) $data['selected_id']);
            abort_unless($selected, 404);
            return $this->destination($selected, $data['return_to'] ?? null);
        }
        if ($records->count() === 1) {
            return $this->destination($records->first(), $data['return_to'] ?? null);
        }
        return view('identifiers.choose', compact('records', 'data'));
    }

    private function destination(array $entry, ?string $returnTo)
    {
        $returnTo = SameOriginRedirect::sanitize($returnTo);
        if ($entry['type'] === 'asset' && $returnTo) {
            $parts = explode('#', $returnTo, 2);
            $pathAndQuery = explode('?', $parts[0], 2);
            parse_str($pathAndQuery[1] ?? '', $query);
            $query['destination_asset_id'] = $entry['record']->id;
            $url = $pathAndQuery[0] . '?' . http_build_query($query);
            return redirect()->to($url . (isset($parts[1]) ? '#' . $parts[1] : ''));
        }
        return redirect()->route($entry['type'] === 'asset' ? 'hardware.show' : 'components.show', $entry['record']);
    }
}
