<?php

namespace App\Services\Identifiers;

use App\Models\Asset;
use App\Models\Company;
use App\Models\ComponentInstance;
use App\Services\IdentifierDuplicateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class IdentifierResolver
{
    private const TYPES = [
        'asset' => [Asset::class, 'asset_tag'],
        'component' => [ComponentInstance::class, 'component_tag'],
    ];

    public function exact(string $value, string $field = 'any', ?string $type = null): Collection
    {
        $needle = IdentifierDuplicateService::normalize($value);
        $matches = collect();
        if ($needle === '') {
            return $matches;
        }

        foreach ($this->queries($needle, $field, $type, false) as $kind => $query) {
            foreach ($query->get() as $record) {
                if (!Gate::allows('view', $record)) {
                    continue;
                }
                $matched = [];
                foreach (['tag' => self::TYPES[$kind][1], 'serial' => 'serial'] as $key => $column) {
                    if (
                        ($field === 'any' || $field === $key)
                        && IdentifierDuplicateService::normalize($record->getAttribute($column)) === $needle
                    ) {
                        $matched[] = $key;
                    }
                }
                if ($matched) {
                    $matches->push(['type' => $kind, 'record' => $record, 'matched' => $matched]);
                }
            }
        }

        return $matches;
    }

    public function lookup(string $value, bool $manual = false): RedirectResponse
    {
        $matches = $this->exact($value);
        if ($matches->isEmpty()) {
            // Part of a number: show the devices and components that contain it.
            if ($this->suggestions($value, 1, 1)->total() > 0) {
                return redirect()->route('identifiers.results', ['q' => $value]);
            }

            return redirect()->route('hardware.index', ['search' => $value])
                ->with('warning', trans('identifiers.not_found', ['value' => $value]));
        }
        if ($matches->count() > 1) {
            return redirect()->route('identifiers.choose', ['field' => 'any', 'value' => $value]);
        }

        $entry = $matches->first();
        if ($manual && $entry['type'] === 'asset' && $entry['matched'] === ['tag']) {
            return redirect()->route('findbytag/hardware', ['any' => $value]);
        }

        return redirect()->to($this->url($entry['type'], $entry['record']))->with('topsearch', !$manual);
    }

    /** @return array<string, string> Normalized serial to a visibility-checked destination. */
    public function existingSerialLinks(array $serials): array
    {
        $values = array_unique(array_map([IdentifierDuplicateService::class, 'normalize'], $serials));
        if (!$values) {
            return [];
        }
        $links = [];
        foreach (self::TYPES as $kind => [$class]) {
            if (!Gate::allows('view', $class)) {
                continue;
            }
            $query = Company::scopeCompanyables($class::query());
            $records = $query->whereIn($query->getConnection()->raw('UPPER(TRIM(serial))'), $values)
                ->get(['id', 'serial', 'company_id']);
            foreach ($records as $record) {
                $key = IdentifierDuplicateService::normalize($record->serial);
                if (!in_array($key, $values, true) || !Gate::allows('view', $record)) {
                    continue;
                }
                $links[$key] = isset($links[$key])
                    ? route('identifiers.choose', ['field' => 'serial', 'value' => $key])
                    : $this->url($kind, $record);
            }
        }

        return $links;
    }

    public function suggestions(string $value, int $page = 1, int $size = 10): LengthAwarePaginator
    {
        $needle = IdentifierDuplicateService::normalize($value);
        $items = [];
        $total = 0;
        $offset = ($page - 1) * $size;
        foreach ($this->queries($needle, 'any', null, true) as $kind => $query) {
            $count = (clone $query)->count();
            $total += $count;
            if ($offset >= $count || count($items) >= $size) {
                $offset = max(0, $offset - $count);
                continue;
            }
            $tag = self::TYPES[$kind][1];
            if ($kind === 'asset') {
                $query->with(['model:id,name', 'assetstatus:id,name']);
            }
            $columns = $kind === 'asset' ? ['model_id', 'status_id'] : ['display_name', 'status'];
            $records = $query->orderBy($tag)->orderBy('id')->skip($offset)->take($size - count($items))
                ->get(['id', $tag, 'serial', 'company_id', ...$columns]);
            $offset = 0;
            foreach ($records as $record) {
                if (!Gate::allows('view', $record)) {
                    continue;
                }
                $items[] = [
                    'type' => $kind,
                    'tag' => $record->getAttribute($tag),
                    'serial' => $record->getAttribute('serial'),
                    'model' => $record instanceof Asset
                        ? $record->model?->name
                        : $record->getAttribute('display_name'),
                    'status' => $record instanceof Asset
                        ? $record->assetstatus?->name
                        : ComponentInstance::statusLabel($record->getAttribute('status')),
                    'url' => $this->url($kind, $record),
                ];
            }
        }

        return new LengthAwarePaginator($items, $total, $size, $page, [
            'path' => route('identifiers.results'), 'query' => ['q' => $value],
        ]);
    }

    private function url(string $kind, Asset|ComponentInstance $record): string
    {
        return route($kind === 'asset' ? 'hardware.show' : 'components.show', $record);
    }

    /** @return \Generator<string, Builder> */
    private function queries(string $needle, string $field, ?string $type, bool $partial): \Generator
    {
        foreach (self::TYPES as $kind => [$class, $tag]) {
            if (($type && $kind !== $type) || !Gate::allows('view', $class)) {
                continue;
            }
            // Both view policies grant by type. Apply company and deletion scopes before counting.
            $query = Company::scopeCompanyables($class::query());
            $columns = match ($field) {
                'tag' => [$tag],
                'serial' => ['serial'],
                default => [$tag, 'serial'],
            };
            $driver = $query->getConnection()->getDriverName();
            yield $kind => $query->where(function (Builder $where) use ($columns, $partial, $needle, $driver) {
                foreach ($columns as $column) {
                    $expression = "UPPER(TRIM($column))";
                    if (in_array($driver, ['mysql', 'mariadb'], true)) {
                        $expression = "CAST($expression AS BINARY)";
                    }
                    if ($partial) {
                        // Substring functions keep punctuation, SQL wildcards and backslashes literal.
                        $function = $driver === 'pgsql' ? 'STRPOS' : 'INSTR';
                        $where->orWhereRaw("$function($expression, ?) > 0", [$needle]);
                    } else {
                        $where->orWhereRaw("$expression = ?", [$needle]);
                    }
                }
            });
        }
    }
}
