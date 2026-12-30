<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\StoreAssetRequest;
use App\Http\Requests\UpdateAssetRequest;
use App\Http\Traits\MigratesLegacyAssetLocations;
use App\Models\AccessoryCheckout;
use App\Models\CheckoutAcceptance;
use App\Models\LicenseSeat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Transformers\AssetsTransformer;
use App\Http\Transformers\LicensesTransformer;
use App\Http\Transformers\SelectlistTransformer;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\License;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use App\View\Label;
use App\Services\Assets\LegacyAssetAssignmentCleanupService;
use App\Services\Assets\AssetStatusTransitionGuardService;
use App\Services\Components\AttachedComponentIssueService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;


/**
 * This class controls all actions related to assets for
 * the Snipe-IT Asset Management application.
 *
 * @version    v1.0
 * @author [A. Gianotto] [<snipe@snipe.net>]
 */
class AssetsController extends Controller
{
    use MigratesLegacyAssetLocations;

    private const LEGACY_ASSIGNMENT_FIELDS = [
        'assigned_user',
        'assigned_asset',
        'assigned_location',
        'assigned_to',
        'assigned_type',
        'checkout_to_type',
    ];

    /**
     * Returns JSON listing of all assets
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @param int $assetId
     * @since [v4.0]
     */
    public function index(Request $request, $action = null, $upcoming_status = null) : JsonResponse | array
    {


        // This handles the legacy audit endpoints :(
        if ($action == 'audit') {
            $action = 'audits';
        }
        $filter_non_deprecable_assets = false;

        /**
         * This looks MAD janky (and it is), but the AssetsController@index does a LOT of heavy lifting throughout the 
         * app. This bit here just makes sure that someone without permission to view assets doesn't 
         * end up with priv escalations because they asked for a different endpoint. 
         * 
         * Since we never gave the specification for which transformer to use before, it should default 
         * gracefully to just use the AssetTransformer by default, which shouldn't break anything. 
         * 
         * It was either this mess, or repeating ALL of the searching and sorting and filtering code, 
         * which would have been far worse of a mess. *sad face*  - snipe (Sept 1, 2021)
         */
        if (Route::currentRouteName()=='api.depreciation-report.index') {
            $filter_non_deprecable_assets = true;
            $transformer = 'App\Http\Transformers\DepreciationReportTransformer';
            $this->authorize('reports.view');
        } else {
            $transformer = 'App\Http\Transformers\AssetsTransformer';
            $this->authorize('index', Asset::class);
        }


        $settings = Setting::getSettings();

        $allowed_columns = [
            'id',
            'name',
            'asset_tag',
            'serial',
            'model_number',
            'last_checkout',
            'last_checkin',
            'notes',
            'expected_checkin',
            'order_number',
            'image',
            'assigned_to',
            'created_at',
            'updated_at',
            'purchase_date',
            'purchase_cost',
            'last_audit_date',
            'next_audit_date',
            'warranty_months',
            'checkout_counter',
            'checkin_counter',
            'requests_counter',
            'byod',
            'asset_eol_date',
            'is_sellable',
            'requestable',
            'jobtitle',
        ];

        $all_custom_fields = CustomField::all(); //used as a 'cache' of custom fields throughout this page load

        foreach ($all_custom_fields as $field) {
            $allowed_columns[] = $field->db_column_name();
        }

        $filter = [];

        if ($request->filled('filter')) {
            $filter = json_decode($request->input('filter'), true);

            $filter = array_filter($filter, function ($key) use ($allowed_columns) {
                return in_array($key, $allowed_columns);
            }, ARRAY_FILTER_USE_KEY);
        }

        $assets = Asset::select('assets.*')
            ->with(
                'model',
                'location',
                'assetstatus',
                'company',
                'defaultLoc',
                'assignedTo',
                'adminuser',
                'model.depreciation',
                'model.category',
                'model.manufacturer',
                'model.fieldset',
                'supplier'
            )
            ->withCount([
                'tests as test_runs_count',
                'legacyWorkflowAttestations as legacy_evidence_active_count' => fn ($query) => $query->active(),
                'legacyWorkflowAttestations as legacy_evidence_superseded_count' => fn ($query) => $query->whereNotNull('superseded_at'),
                'legacyWorkflowAttestations as legacy_evidence_revoked_count' => fn ($query) => $query->whereNotNull('revoked_at'),
            ]); // it might be tempting to add 'assetlog' here, but don't. It blows up update-heavy users.

        $latestRunIdSub = TestRun::query()
            ->ofWorkflows()
            ->select('id')
            ->whereColumn('asset_id', 'assets.id')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(1);

        $assets->addSelect([
            'latest_test_run_id' => $latestRunIdSub,
            'latest_tests_total' => TestResult::query()
                ->selectRaw('count(*)')
                ->whereNull('replaced_at')
                ->where('workflow_run_id', clone $latestRunIdSub),
            'latest_tests_completed' => TestResult::query()
                ->selectRaw('count(*)')
                ->whereNull('replaced_at')
                ->where('workflow_run_id', clone $latestRunIdSub)
                ->where('status', '!=', TestResult::STATUS_NVT),
            'latest_tests_failed' => TestResult::query()
                ->selectRaw('count(*)')
                ->whereNull('replaced_at')
                ->where('workflow_run_id', clone $latestRunIdSub)
                ->where('status', TestResult::STATUS_FAIL),
        ]);


        if ($filter_non_deprecable_assets) {
            $non_deprecable_models = AssetModel::select('id')->whereNotNull('depreciation_id')->get();
            $assets->InModelList($non_deprecable_models->toArray());
        }



        // These are used by the API to query against specific ID numbers.
        // They are also used by the individual searches on detail pages like
        // locations, etc.

        // Search custom fields by column name
        foreach ($all_custom_fields as $field) {
            if ($request->filled($field->db_column_name()) && $field->db_column_name()) {
                $assets->where($field->db_column_name(), '=', $request->input($field->db_column_name()));
            }
        }

        if ((! is_null($filter)) && (count($filter)) > 0) {
            $assets->ByFilter($filter);
        } elseif ($request->filled('search')) {
            $assets->TextSearch($request->input('search'));
        }

        // Status IDs in URLs can become stale after DB reseeds. Resolve only valid IDs
        // so invalid filters do not hide all rows.
        $requestedStatusId = null;
        if ($request->filled('status_id')) {
            $requestedStatusId = Statuslabel::query()
                ->whereKey((int) $request->input('status_id'))
                ->value('id');
        }


        /**
         * Handle due and overdue audits and checkin dates
         */
        switch ($action) {
                // Audit (singular) is left over from earlier legacy APIs
            case 'audits':
                switch ($upcoming_status) {
                    case 'due':
                        $assets->DueForAudit($settings);
                        break;
                    case 'overdue':
                        $assets->OverdueForAudit();
                        break;
                    case 'due-or-overdue':
                        $assets->DueOrOverdueForAudit($settings);
                        break;
                }
                break;

            case 'checkins':
                switch ($upcoming_status) {
                    case 'due':
                        $assets->DueForCheckin($settings);
                        break;
                    case 'overdue':
                        $assets->OverdueForCheckin();
                        break;
                    case 'due-or-overdue':
                        $assets->DueOrOverdueForCheckin($settings);
                        break;
                }
                break;
        }

        /**
         * End handling due and overdue audits and checkin dates
         */


        // This is used by the sidenav, mostly

        // We switched from using query scopes here because of a Laravel bug
        // related to fulltext searches on complex queries.
        // I am sad. :(
        switch ($request->input('status')) {
            case 'Deleted':
                $assets->onlyTrashed();
                break;
            case 'Pending':
                $assets->join('status_labels AS status_alias', function ($join) {
                    $join->on('status_alias.id', '=', 'assets.status_id')
                        ->where('status_alias.deployable', '=', 0)
                        ->where('status_alias.pending', '=', 1)
                        ->where('status_alias.archived', '=', 0);
                });
                break;
            case 'RTD':
                $assets->whereNull('assets.assigned_to')
                    ->join('status_labels AS status_alias', function ($join) {
                        $join->on('status_alias.id', '=', 'assets.status_id')
                            ->where('status_alias.deployable', '=', 1)
                            ->where('status_alias.pending', '=', 0)
                            ->where('status_alias.archived', '=', 0);
                    });
                break;
            case 'Undeployable':
                $assets->Undeployable();
                break;
            case 'Archived':
                $assets->join('status_labels AS status_alias', function ($join) {
                    $join->on('status_alias.id', '=', 'assets.status_id')
                        ->where('status_alias.deployable', '=', 0)
                        ->where('status_alias.pending', '=', 0)
                        ->where('status_alias.archived', '=', 1);
                });
                break;
            case 'Requestable':
                $assets->where('assets.requestable', '=', 1)
                    ->join('status_labels AS status_alias', function ($join) {
                        $join->on('status_alias.id', '=', 'assets.status_id')
                            ->where('status_alias.deployable', '=', 1)
                            ->where('status_alias.pending', '=', 0)
                            ->where('status_alias.archived', '=', 0);
                    });

                break;
            case 'Deployed':
                // more sad, horrible workarounds for laravel bugs when doing full text searches
                $assets->whereNotNull('assets.assigned_to');
                break;
            case 'byod':
                // This is kind of redundant, since we already check for byod=1 above, but this keeps the
                // sidebar nav links a little less chaotic
                $assets->where('assets.byod', '=', '1');
                break;
            default:

                if ((! $requestedStatusId) && ($settings->show_archived_in_list != '1')) {
                    // terrible workaround for complex-query Laravel bug in fulltext
                    $assets->join('status_labels AS status_alias', function ($join) {
                        $join->on('status_alias.id', '=', 'assets.status_id')
                            ->where('status_alias.archived', '=', 0);
                    });

                    // If there is a status ID, don't take show_archived_in_list into consideration
                } else {
                    $assets->join('status_labels AS status_alias', function ($join) {
                        $join->on('status_alias.id', '=', 'assets.status_id');
                    });
                }
        }


        // Leave these under the TextSearch scope, else the fuzziness will override the specific ID (status ID, etc) requested
        if ($requestedStatusId) {
            $assets->where('assets.status_id', '=', $requestedStatusId);
        }

        if ($request->filled('asset_tag')) {
            $assets->where('assets.asset_tag', '=', $request->input('asset_tag'));
        }

        if ($request->filled('serial')) {
            $assets->where('assets.serial', '=', $request->input('serial'));
        }

        if ($request->input('requestable') == 'true') {
            $assets->where('assets.requestable', '=', '1');
        }
        
        if ($request->filled('model_id')) {
            // If model_id is already an array, just use it as-is
            if (is_array($request->input('model_id'))) {
                $assets->InModelList($request->input('model_id'));
            } else {
                // Otherwise, turn it into an array
                $assets->InModelList([$request->input('model_id')]);
            }
        }

        if ($request->filled('category_id')) {
            $assets->InCategory($request->input('category_id'));
        }

        if ($request->filled('location_id')) {
            $ids = Location::getLocationHierarchy($request->input('location_id'));
            $assets->whereIn('assets.location_id', $ids);
        }

        if ($request->filled('rtd_location_id')) {
            $assets->where('assets.rtd_location_id', '=', $request->input('rtd_location_id'));
        }

        if ($request->filled('supplier_id')) {
            $assets->where('assets.supplier_id', '=', $request->input('supplier_id'));
        }

        if ($request->filled('asset_eol_date')) {
            $assets->where('assets.asset_eol_date', '=', $request->input('asset_eol_date'));
        }

        if (($request->filled('assigned_to')) && ($request->filled('assigned_type'))) {
            $assets->where('assets.assigned_to', '=', $request->input('assigned_to'))
                ->where('assets.assigned_type', '=', $request->input('assigned_type'));
        }

        if ($request->filled('company_id')) {
            $assets->where('assets.company_id', '=', $request->input('company_id'));
        }

        if ($request->filled('manufacturer_id')) {
            $assets->ByManufacturer($request->input('manufacturer_id'));
        }

        if ($request->filled('depreciation_id')) {
            $assets->ByDepreciationId($request->input('depreciation_id'));
        }

        if ($request->filled('byod')) {
            $assets->where('assets.byod', '=', $request->input('byod'));
        }

        if ($request->filled('order_number')) {
            $assets->where('assets.order_number', '=', strval($request->get('order_number')));
        }

        if ($request->filled('legacy_evidence')) {
            match ($request->input('legacy_evidence')) {
                'active' => $assets->whereHas('legacyWorkflowAttestations', fn ($query) => $query->active()),
                'none' => $assets->whereDoesntHave('legacyWorkflowAttestations', fn ($query) => $query->active()),
                'superseded' => $assets->whereHas('legacyWorkflowAttestations', fn ($query) => $query->whereNotNull('superseded_at')),
                'revoked' => $assets->whereHas('legacyWorkflowAttestations', fn ($query) => $query->whereNotNull('revoked_at')),
                default => null,
            };
        }

        // This is kinda gross, but we need to do this because the Bootstrap Tables
        // API passes custom field ordering as custom_fields.fieldname, and we have to strip
        // that out to let the default sorter below order them correctly on the assets table.
        $sort_override = str_replace('custom_fields.', '', $request->input('sort'));

        // This handles all of the pivot sorting (versus the assets.* fields
        // in the allowed_columns array)
        $column_sort = in_array($sort_override, $allowed_columns) ? $sort_override : 'assets.created_at';

        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';

        switch ($sort_override) {
            case 'model':
                $assets->OrderModels($order);
                break;
            case 'model_number':
                $assets->OrderModelNumber($order);
                break;
            case 'category':
                $assets->OrderCategory($order);
                break;
            case 'manufacturer':
                $assets->OrderManufacturer($order);
                break;
            case 'company':
                $assets->OrderCompany($order);
                break;
            case 'location':
                $assets->OrderLocation($order);
            case 'rtd_location':
                $assets->OrderRtdLocation($order);
                break;
            case 'status_label':
                $assets->OrderStatus($order);
                break;
            case 'supplier':
                $assets->OrderSupplier($order);
                break;
            case 'assigned_to':
                $assets->OrderAssigned($order);
                break;
            case 'jobtitle':
                $assets->OrderByJobTitle($order);
                break;
            case 'created_by':
                $assets->OrderByCreatedByName($order);
                break;
            default:
                $numeric_sort = false;

                // Search through the custom fields array to see if we're sorting on a custom field
                if (array_search($column_sort, $all_custom_fields->pluck('db_column')->toArray()) !== false) {

                    // Check to see if this is a numeric field type
                    foreach ($all_custom_fields as $field) {
                        if (($field->db_column == $sort_override) && ($field->format == 'NUMERIC')) {
                            $numeric_sort = true;
                            break;
                        }
                    }

                    // This may not work for all databases, but it works for MySQL
                    if ($numeric_sort) {
                        $assets->orderByRaw(DB::getTablePrefix() . 'assets.' . $sort_override . ' * 1 ' . $order);
                    } else {
                        $assets->orderBy($sort_override, $order);
                    }
                } else {
                    // Prefix with assets table to avoid ambiguous column errors when joins are present
                    if (strpos($column_sort, '.') !== false) {
                        $assets->orderBy($column_sort, $order);
                    } else {
                        $assets->orderBy('assets.' . $column_sort, $order);
                    }
                }
                break;
        }


        $limit = app('api_limit_value');

        $total = $assets->count();
        $offset = $this->resolveOffset($request, $total, $limit);
        $assets = $assets->skip($offset)->take($limit)->get();


        /**
         * Include additional associated relationships
         */
        if ($request->input('components')) {
            $assets->loadMissing(['components' => function ($query) {
                $query->orderBy('created_at', 'desc');
            }]);
        }

        return (new $transformer)->transformAssets($assets, $total, $request);
    }

    public function latestTestSummary(Asset $asset): JsonResponse
    {
        $this->authorize('view', $asset);

        $summary = $asset->latestTestIssueSummary();
        $runs = collect($summary['runs'] ?? []);
        $missingProfiles = collect($summary['missing_profiles'] ?? []);
        $gatingEntries = collect($summary['profile_evidence'] ?? [])
            ->flatMap(fn (array $profileEvidence) => $profileEvidence['gating_entries'])
            ->concat($summary['component_check']['open_entries'] ?? [])
            ->values();
        $profileOnlyMissingIds = collect($summary['profile_evidence'] ?? [])
            ->filter(fn (array $profileEvidence): bool =>
                $profileEvidence['run'] === null
                    && $profileEvidence['entries']->doesntContain(
                        fn (array $entry): bool => $entry['attestation'] !== null
                    )
            )->keys()->map(fn ($id): int => (int) $id);
        $failedPayload = $gatingEntries
            ->where('state', \App\Services\WorkflowItemEvidenceService::STATE_FAILED)
            ->map(function (array $entry) {
                if ($entry['result'] && $entry['result']->testRun) {
                    return $this->workflowResultIssuePayload($entry['result']->testRun, $entry['result']);
                }

                return ['label' => $entry['label'], 'type' => 'workflow_item'];
            })->values();
        $missingPayload = $gatingEntries
            ->reject(fn (array $entry): bool => $profileOnlyMissingIds->contains((int) ($entry['profile']->id ?? 0)))
            ->filter(fn (array $entry): bool => \App\Services\WorkflowItemEvidenceService::isOpen($entry['state']))
            ->map(fn (array $entry): array => [
                'label' => $entry['label'],
                'type' => match (true) {
                    // A check of a replaced part belongs to no single workflow.
                    !isset($entry['profile']) => 'component_check',
                    $entry['state'] === \App\Services\WorkflowItemEvidenceService::STATE_LEGACY_STALE => 'legacy_stale',
                    default => 'workflow_item',
                },
            ])->values()
            ->concat(collect($summary['profile_evidence'] ?? [])
                ->filter(fn (array $profileEvidence, $profileId): bool =>
                    $profileOnlyMissingIds->contains((int) $profileId)
                )->map(fn (array $profileEvidence): array => [
                    'label' => $profileEvidence['profile']->name,
                    'type' => 'workflow_profile',
                ])->values())
            ->values();
        $legacyAccepted = collect($summary['legacy_accepted'] ?? [])->map(fn (array $entry): array => [
            'profile' => $entry['profile']->name,
            'item' => $entry['item']->name,
            'profile_item_id' => (int) $entry['profile_item']->id,
            'state' => 'legacy_accepted',
            'source_tested_at' => optional($entry['attestation']->source_tested_at)->toDateString(),
            'accepted_by' => $entry['attestation']->accepted_by_name_snapshot,
        ])->values();
        $legacyStale = collect($summary['legacy_stale'] ?? [])->map(fn (array $entry): array => [
            'profile' => $entry['profile']->name,
            'item' => $entry['item']->name,
            'profile_item_id' => (int) $entry['profile_item']->id,
            'state' => 'legacy_stale',
        ])->values();

        $run = $summary['run'] ?? null;
        $workflowStatus = match (true) {
            $failedPayload->isNotEmpty() => 'attention',
            $missingPayload->isNotEmpty() || (bool) ($summary['missing_run'] ?? false) => 'missing',
            ($summary['evidence_basis'] ?? null) === 'legacy' => 'legacy',
            ($summary['evidence_basis'] ?? null) === 'mixed' => 'mixed',
            default => 'ok',
        };

        return response()->json([
            'run_id' => $run ? (int) $run->id : null,
            'run_label' => $run ? $run->display_name : null,
            'runs' => $runs->map(function (TestRun $run) {
                return [
                    'id' => (int) $run->id,
                    'label' => $run->display_name,
                    'created_at' => optional($run->created_at)->toIso8601String(),
                    'finished_at' => optional($run->finished_at)->toIso8601String(),
                ];
            })->values(),
            'total' => $gatingEntries->count(),
            'completed' => $gatingEntries->filter(fn (array $entry): bool => in_array($entry['state'], [
                \App\Services\WorkflowItemEvidenceService::STATE_PASSED,
                \App\Services\WorkflowItemEvidenceService::STATE_FAILED,
                \App\Services\WorkflowItemEvidenceService::STATE_LEGACY_ACCEPTED,
            ], true))->count(),
            'failed_count' => $failedPayload->count(),
            'missing_count' => $missingPayload->count(),
            'missing_run' => (bool) ($summary['missing_run'] ?? false),
            'missing_profiles' => $missingProfiles->values(),
            'failed' => $failedPayload,
            'missing' => $missingPayload,
            'legacy_accepted_count' => $legacyAccepted->count(),
            'legacy_stale_count' => $legacyStale->count(),
            'legacy_accepted' => $legacyAccepted,
            'legacy_stale' => $legacyStale,
            'evidence_basis' => $summary['evidence_basis'] ?? 'pending',
            'workflow_status' => $workflowStatus,
        ]);
    }

    private function workflowResultIssuePayload(TestRun $run, TestResult $result): array
    {
        $photoCount = $result->relationLoaded('photos')
            ? $result->photos->count()
            : $result->photos()->count();

        if ($photoCount === 0 && $result->photo_path) {
            $photoCount = 1;
        }

        return [
            'label' => $this->workflowResultLabel($run, $result),
            'note_present' => $result->note !== null && $result->note !== '',
            'note_excerpt' => $this->testNoteExcerpt($result->note),
            'photo_count' => $photoCount,
        ];
    }

    private function workflowResultLabel(TestRun $run, TestResult $result): string
    {
        $label = $result->attributeDefinition?->label
            ?? $result->type?->name
            ?? trans('general.unknown');

        return $run->display_name . ': ' . $label;
    }

    private function testNoteExcerpt(?string $note): ?string
    {
        if (!$note) {
            return null;
        }

        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($note)));
        if ($clean === '') {
            return null;
        }

        return Str::limit($clean, 120, '...');
    }

    public function serialCheck(Request $request): JsonResponse
    {
        $this->authorize('index', Asset::class);

        $serial = trim((string) $request->query('serial', ''));
        if ($serial === '') {
            return response()->json([
                'serial' => '',
                'exists' => false,
                'count' => 0,
                'assets' => [],
            ]);
        }

        $ignoreId = $request->input('ignore_id');
        $baseQuery = Asset::query()->where('serial', $serial);
        if ($ignoreId) {
            $baseQuery->where('id', '!=', (int) $ignoreId);
        }

        $count = (clone $baseQuery)->count();
        $assets = $baseQuery
            ->select('id', 'asset_tag', 'name')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(function (Asset $asset) {
                return [
                    'id' => $asset->id,
                    'asset_tag' => $asset->asset_tag,
                    'name' => $asset->name,
                ];
            })
            ->values();

        return response()->json([
            'serial' => $serial,
            'exists' => $count > 0,
            'count' => $count,
            'assets' => $assets,
        ]);
    }


    /**
     * Returns JSON with information about an asset (by tag) for detail view.
     *
     * @param string $tag
     * @since [v4.2.1]
     * @author [A. Gianotto] [<snipe@snipe.net>]
     */
    public function showByTag(Request $request, $tag): JsonResponse | array
    {
        $this->authorize('index', Asset::class);
        $assets = Asset::where('asset_tag', $tag)->with('assetstatus')->with('assignedTo');

        // Check if they've passed ?deleted=true
        if ($request->input('deleted', 'false') == 'true') {
            $assets = $assets->withTrashed();
        }

        if (($assets = $assets->get()) && ($assets->count()) > 0) {

            // If there is exactly one result and the deleted parameter is not passed, we should pull the first (and only)
            // asset from the returned collection, since transformAsset() expects an Asset object, NOT a collection
            if (($assets->count() == 1) && ($request->input('deleted') != 'true')) {
                return (new AssetsTransformer)->transformAsset($assets->first());

                // If there is more than one result OR if the endpoint is requesting deleted items (even if there is only one
                // match, return the normal collection transformed.
            } else {
                return (new AssetsTransformer)->transformAssets($assets, $assets->count());
            }
        }

        // If there are 0 results, return the "no such asset" response
        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    /**
     * Returns JSON with information about an asset (by serial) for detail view.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @param string $serial
     * @since [v4.2.1]
     * @return \Illuminate\Http\JsonResponse
     */
    public function showBySerial(Request $request, $serial): JsonResponse | array
    {
        $this->authorize('index', Asset::class);
        $assets = Asset::where('serial', $serial)->with([
            'assetstatus',
            'assignedTo',
            'company',
            'defaultLoc',
            'location',
            'model.category',
            'model.depreciation',
            'model.fieldset',
            'model.manufacturer',
            'supplier',
        ]);

        // Check if they've passed ?deleted=true
        if ($request->input('deleted', 'false') == 'true') {
            $assets = $assets->withTrashed();
        }

        $limit = app('api_limit_value');

        $total = $assets->count();
        $offset = $this->resolveOffset($request, $total, $limit);
        $assets = $assets->skip($offset)->take($limit)->get();

        if (($assets) && ($assets->count()) > 0) {
            return (new AssetsTransformer)->transformAssets($assets, $total);
        }

        // If there are 0 results, return the "no such asset" response
        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    /**
     * Returns JSON with information about an asset for detail view.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @param int $assetId
     * @since [v4.0]
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request, $id): JsonResponse | array
    {
        if ($asset = Asset::with('assetstatus')
            ->with('assignedTo')->withTrashed()
            ->withCount('checkins as checkins_count', 'checkouts as checkouts_count', 'userRequests as user_requests_count')->find($id)
        ) {
            $this->authorize('view', $asset);

            return (new AssetsTransformer)->transformAsset($asset);
        }
        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    public function images(Asset $asset): JsonResponse
    {
        $this->authorize('view', $asset);

        $asset->loadMissing('images', 'model', 'modelNumber');

        $resolved = $asset->resolvedImagePayload();

        return response()->json(Helper::formatStandardApiResponse('success', [
            'asset_id' => (int) $asset->id,
            'product_images' => $resolved,
            'evidence_gallery' => $asset->evidenceImagePayload(),
        ], trans('general.saved')));
    }

    public function licenses(Request $request, $id): array
    {
        $this->authorize('view', Asset::class);
        $this->authorize('view', License::class);
        $asset = Asset::where('id', $id)->withTrashed()->firstorfail();
        $licenses = $asset->licenses()->get();

        return (new LicensesTransformer())->transformLicenses($licenses, $licenses->count());
    }


    /**
     * Gets a paginated collection for the select2 menus
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0.16]
     * @see \App\Http\Transformers\SelectlistTransformer
     */
    public function selectlist(Request $request): array
    {
        $this->authorize('view.selectlists');

        $assets = Asset::select([
            'assets.id',
            'assets.name',
            'assets.asset_tag',
            'assets.model_id',
            'assets.assigned_to',
            'assets.assigned_type',
            'assets.status_id',
        ])->with('model', 'assetstatus', 'assignedTo')
            ->NotArchived();

        if ((Setting::getSettings()->full_multiple_companies_support=='1') &&  ($request->filled('companyId'))) {
            $assets->where('assets.company_id', $request->input('companyId'));
        }

        if ($request->filled('assetStatusType') && $request->input('assetStatusType') === 'RTD') {
            $assets = $assets->RTD();
        }

        if ($request->filled('search')) {
            $assets = $assets->AssignedSearch($request->input('search'));
        }

        $assets = $assets->paginate(50);

        // Loop through and set some custom properties for the transformer to use.
        // This lets us have more flexibility in special cases like assets, where
        // they may not have a ->name value but we want to display something anyway
        foreach ($assets as $asset) {


            $asset->use_text = $asset->present()->fullName;

            if (($asset->checkedOutToUser()) && ($asset->assigned)) {
                $asset->use_text .= ' → ' . $asset->assigned->getFullNameAttribute();
            }


            if ($asset->assetstatus->getStatuslabelType() == 'pending') {
                $asset->use_text .= '(' . $asset->assetstatus->getStatuslabelType() . ')';
            }

            $asset->use_image = ($asset->getImageUrl()) ? $asset->getImageUrl() : null;
        }

        return (new SelectlistTransformer)->transformSelectlist($assets);
    }


    /**
     * Accepts a POST request to create a new asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @param \App\Http\Requests\ImageUploadRequest $request
     * @since [v4.0]
     */
    public function store(StoreAssetRequest $request): JsonResponse
    {
        if ($request->hasAny([
            'legacy_profile_ids',
            'legacy_profile_item_ids',
            'legacy_source_note',
            'legacy_source_tested_at',
        ])) {
            return response()->json(
                Helper::formatStandardApiResponse(
                    'error',
                    null,
                    trans('tests.legacy_web_only')
                ),
                422
            );
        }

        if ($request->hasAny(self::LEGACY_ASSIGNMENT_FIELDS)) {
            return response()->json(
                Helper::formatStandardApiResponse(
                    'error',
                    null,
                    trans('admin/hardware/message.legacy_assignment_disabled')
                ),
                422
            );
        }

        $asset = new Asset();
        $asset->model()->associate(AssetModel::find((int) $request->get('model_id')));

        if ($request->boolean('asset_tag_case_override') || $request->boolean('asset_tag_case_override.1')) {
            $asset->preserveAssetTagCase();
        }
        if ($request->boolean('serial_case_override') || $request->boolean('serial_case_override.1')) {
            $asset->preserveSerialCase();
        }

        $asset->fill($request->validated());
        $asset->allowDuplicateSerial(
            $request->boolean('allow_duplicate_serial') || $request->boolean('allow_duplicate_serials.1')
        );
        $asset->created_by    = auth()->id();

        if ($asset->location_note) {
            $custom = Location::customLocation();
            $asset->rtd_location_id = $custom->id;
            $asset->location_id = $custom->id;
        } else {
            $asset->location_id = $asset->rtd_location_id;
        }

        /**
         * this is here just legacy reasons. Api\AssetController
         * used image_source  once to allow encoded image uploads.
         */
        if ($request->has('image_source')) {
            $request->offsetSet('image', $request->offsetGet('image_source'));
        }

        $asset = $request->handleImages($asset);

        // Update custom fields in the database.
        $model = AssetModel::find($request->input('model_id'));
        $encryptedCustomFieldsIgnored = false;

        // Check that it's an object and not a collection
        // (Sometimes people send arrays here and they shouldn't
        if (($model) && ($model instanceof AssetModel) && ($model->fieldset)) {
            foreach ($model->fieldset->fields as $field) {

                // Set the field value based on what was sent in the request
                $field_val = $request->input($field->db_column, null);

                // If input value is null, use custom field's default value
                if ($field_val == null) {
                    Log::debug('Field value for ' . $field->db_column . ' is null');
                    $field_val = $field->defaultValue($request->get('model_id'));
                    Log::debug('Use the default fieldset value of ' . $field->defaultValue($request->get('model_id')));
                }

                if ($field->element == 'checkbox' && is_array($field_val)) {
                    $field_val = implode(',', $field_val);
                }

                // if the field is set to encrypted, make sure we encrypt the value
                if ($field->field_encrypted == '1') {
                    Log::debug('This model field is encrypted in this fieldset.');

                    if (Gate::allows('assets.view.encrypted_custom_fields')) {
                        $field_val = is_null($field_val) ? null : Crypt::encrypt($field_val);
                    } else {
                        $encryptedCustomFieldsIgnored = $encryptedCustomFieldsIgnored
                            || $request->exists($field->db_column);
                        $defaultValue = $field->defaultValue($request->get('model_id'));
                        $field_val = is_null($defaultValue) ? null : Crypt::encrypt($defaultValue);
                    }
                }

                $asset->{$field->db_column} = $field_val;
            }
        }

        if ($asset->save()) {
            if ($asset->image) {
                $asset->image = $asset->getImageUrl();
            }

            $message = $encryptedCustomFieldsIgnored
                ? trans('admin/hardware/message.create.encrypted_warning')
                : trans('admin/hardware/message.create.success');

            return response()->json(Helper::formatStandardApiResponse('success', $asset, $message));

            // below is what we want the _eventual_ return to look like - in a more standardized format.
            // return response()->json(Helper::formatStandardApiResponse('success', (new AssetsTransformer)->transformAsset($asset), trans('admin/hardware/message.create.success')));

        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $asset->getErrors()), 200);
    }


    /**
     * Accepts a POST request to update an asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since [v4.0]
     */
    public function update(
        UpdateAssetRequest $request,
        Asset $asset,
        LegacyAssetAssignmentCleanupService $legacyAssignmentCleanup,
        AttachedComponentIssueService $componentIssueService,
        AssetStatusTransitionGuardService $guardService
    ): JsonResponse {
        if ($request->hasAny(self::LEGACY_ASSIGNMENT_FIELDS)) {
            return response()->json(
                Helper::formatStandardApiResponse(
                    'error',
                    null,
                    trans('admin/hardware/message.legacy_assignment_disabled')
                ),
                422
            );
        }

        $status = $request->has('status_id')
            ? Statuslabel::find((int) $request->input('status_id'))
            : null;
        $lockedExit = $status
            ? $guardService->isLockedExit($asset->loadMissing('assetstatus'), $status)
            : false;
        if ($lockedExit) {
            abort_unless(auth()->user()->isAdmin() || auth()->user()->isSuperUser(), 403);

            if (!$guardService->identifierMatches($asset, $request->input('locked_status_identifier'))) {
                return response()->json(
                    Helper::formatStandardApiResponse(
                        'error',
                        ['locked_status_identifier' => [__('Scan the asset QR code or enter the exact asset tag.')]],
                        __('Locked status verification failed.')
                    ),
                    422
                );
            }

            $asset->withStatusGuardAudit([
                'locked_exit' => true,
                'locked_exit_reason' => $request->input('status_override_reason'),
                'identifier_verified' => true,
                'override_reason' => $request->input('status_override_reason'),
                'overridden' => false,
                'workflow_issues' => [],
                'component_issues' => [],
            ]);
        }

        if (
            $status
            && Asset::statusRequiresTestAck($status)
            && ! $request->boolean('ack_component_issues')
        ) {
            $componentIssues = $componentIssueService->warningLinesForAsset($asset);

            if ($componentIssues !== []) {
                return response()->json(
                    Helper::formatStandardApiResponse(
                        'error',
                        ['component_issue_details' => $componentIssues],
                        'Attached damaged or needs-attention components remain on this asset. '
                            .'Resubmit with ack_component_issues=true to confirm the selling-state change.'
                    ),
                    422
                );
            }
        }

        $clearLegacyAssignment = $legacyAssignmentCleanup->statusRetiresAssignment($status);

        $original_tag = $asset->asset_tag;
        $incoming_tag = $request->input('asset_tag', $original_tag);

        if ($request->boolean('asset_tag_case_override') || $request->boolean('asset_tag_case_override.1')) {
            $asset->preserveAssetTagCase();
        }
        if ($request->boolean('serial_case_override') || $request->boolean('serial_case_override.1')) {
            $asset->preserveSerialCase();
        }

        $asset->fill($request->validated());
        $asset->allowDuplicateSerial(
            $request->boolean('allow_duplicate_serial') || $request->boolean('allow_duplicate_serials.1')
        );

        if ($asset->location_note) {
            $custom = Location::customLocation();
            $asset->rtd_location_id = $custom->id;
            if (!$request->has('assigned_user') && !$request->has('assigned_asset') && !$request->has('assigned_location')) {
                $asset->location_id = $custom->id;
            }
        } elseif ($request->has('rtd_location_id') && !$request->has('location_id') && !$request->has('assigned_user') && !$request->has('assigned_asset') && !$request->has('assigned_location')) {
            $asset->location_id = $request->validated()['rtd_location_id'];
        }

        if (!auth()->user()->isAdmin() && strtoupper((string) $incoming_tag) !== strtoupper((string) $original_tag)) {
            return response()->json(
                Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.tag_immutable')),
                403
            );
        }

        if ($request->has('model_id')) {
            $asset->model()->associate(AssetModel::find($request->validated()['model_id']));
        }
        if ($asset->isDirty('model_id') || $asset->isDirty('model_number_id')) {
            $asset->tests_completed_ok = false;
            $asset->unsetRelation('modelNumber');
        }
        if ($request->has('company_id')) {
            $asset->company_id = Company::getIdForCurrentUser($request->validated()['company_id']);
        }
        /**
         * this is here just legacy reasons. Api\AssetController
         * used image_source  once to allow encoded image uploads.
         */
        if ($request->has('image_source')) {
            $request->offsetSet('image', $request->offsetGet('image_source'));
        }

        $asset = $request->handleImages($asset);
        $model = $asset->model;

        // Update custom fields
        $problems_updating_encrypted_custom_fields = false;
        if (($model) && (isset($model->fieldset))) {
            foreach ($model->fieldset->fields as $field) {
                $field_val = $request->input($field->db_column, null);

                if ($request->has($field->db_column)) {
                    if ($field->element == 'checkbox') {
                        if (is_array($field_val)) {
                            $field_val = implode(',', $field_val);
                        }
                    }
                    if ($field->field_encrypted == '1') {
                        if (Gate::allows('assets.view.encrypted_custom_fields')) {
                            $field_val = Crypt::encrypt($field_val);
                        } else {
                            $problems_updating_encrypted_custom_fields = true;
                            continue;
                        }
                    }
                    $asset->{$field->db_column} = $field_val;
                }
            }
        }
        $asset->withStatusChangeNote($request->input('status_change_note'));

        if ($asset->save()) {
            if ($clearLegacyAssignment) {
                $legacyAssignmentCleanup->clear($asset);
            }

            if ($asset->image) {
                $asset->image = $asset->getImageUrl();
            }

            if ($problems_updating_encrypted_custom_fields) {
                return response()->json(Helper::formatStandardApiResponse('success', $asset, trans('admin/hardware/message.update.encrypted_warning')));
                // Below is the *correct* return since it uses the transformer, but we have to use the old, flat return for now until we can update Jamf2Snipe and Kanji2Snipe
                // return response()->json(Helper::formatStandardApiResponse('success', (new AssetsTransformer)->transformAsset($asset), trans('admin/hardware/message.update.encrypted_warning')));
            } else {
                return response()->json(Helper::formatStandardApiResponse('success', $asset, trans('admin/hardware/message.update.success')));
                // Below is the *correct* return since it uses the transformer, but we have to use the old, flat return for now until we can update Jamf2Snipe and Kanji2Snipe
                /// return response()->json(Helper::formatStandardApiResponse('success', (new AssetsTransformer)->transformAsset($asset), trans('admin/hardware/message.update.success')));
            }
        }
        return response()->json(Helper::formatStandardApiResponse('error', null, $asset->getErrors()), 200);
    }


    /**
     * Delete a given asset (mark as deleted).
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @param int $assetId
     * @since [v4.0]
     */
    public function destroy($id, LegacyAssetAssignmentCleanupService $legacyAssignmentCleanup): JsonResponse
    {
        $this->authorize('delete', Asset::class);

        if ($asset = Asset::find($id)) {
            $this->authorize('delete', $asset);

            $legacyAssignmentCleanup->clear($asset);

            $asset->delete();

            return response()->json(Helper::formatStandardApiResponse('success', null, trans('admin/hardware/message.delete.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }



    /**
     * Restore a soft-deleted asset.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @param int $assetId
     * @since [v5.1.18]
     */
    public function restore(
        Request $request,
        LegacyAssetAssignmentCleanupService $legacyAssignmentCleanup,
        $assetId = null
    ): JsonResponse
    {

        if ($asset = Asset::withTrashed()->find($assetId)) {
            $this->authorize('delete', $asset);

            if ($asset->deleted_at == '') {
                return response()->json(Helper::formatStandardApiResponse('error', trans('general.not_deleted', ['item_type' => trans('general.asset')])), 200);
            }

            $restored = DB::transaction(function () use ($asset, $legacyAssignmentCleanup): bool {
                if (! $asset->restore()) {
                    return false;
                }

                $legacyAssignmentCleanup->clear($asset);

                return true;
            });

            if ($restored) {
                return response()->json(Helper::formatStandardApiResponse('success', trans('admin/hardware/message.restore.success')), 200);
            }

            // Check validation to make sure we're not restoring an asset with the same asset tag (or unique attribute) as an existing asset
            return response()->json(Helper::formatStandardApiResponse('error', trans('general.could_not_restore', ['item_type' => trans('general.asset'), 'error' => $asset->getErrors()->first()])), 200);
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }


    public function assignedAssets(Request $request, Asset $asset) : JsonResponse | array
    {

        return [];
        // to do
    }

    public function assignedAccessories(Request $request, Asset $asset) : JsonResponse | array
    {
        $this->authorize('view', Asset::class);
        $this->authorize('view', $asset);
        $accessory_checkouts = AccessoryCheckout::AssetsAssigned()
            ->where('assigned_to', $asset->id)
            ->with('adminuser')
            ->with('accessories');

        $limit = app('api_limit_value');

        $total = $accessory_checkouts->count();
        $offset = $this->resolveOffset($request, $total, $limit);
        $accessory_checkouts = $accessory_checkouts->skip($offset)->take($limit)->get();
        return (new AssetsTransformer)->transformCheckedoutAccessories($accessory_checkouts, $total);
    }


    /**
     * Generate asset labels by tag
     * 
     * @author [Nebelkreis] [https://github.com/NebelKreis]
     * 
     * @param Request $request Contains asset_tags array of asset tags to generate labels for
     * @return JsonResponse Returns base64 encoded PDF on success, error message on failure
     */
    public function getLabels(Request $request): JsonResponse
    {
        try {
            $this->authorize('view', Asset::class);

             // Validate that asset tags were provided in the request
            if (!$request->filled('asset_tags')) {
                return response()->json(Helper::formatStandardApiResponse('error', null, 
                    trans('admin/hardware/message.no_assets_selected')), 400);
            }

             // Convert asset tags from request into collection and fetch matching assets
            $asset_tags = collect($request->input('asset_tags'));
            $assets = Asset::whereIn('asset_tag', $asset_tags)->get();

             // Return error if no assets were found for the provided tags
            if ($assets->isEmpty()) {
                return response()->json(Helper::formatStandardApiResponse('error', null,
                    trans('admin/hardware/message.does_not_exist')), 404);
            }

            try {
                $settings = Setting::getSettings();

                // Check if logo file exists in storage and disable logo if not found
                // This prevents errors when trying to include a non-existent logo in the PDF
                $settings->label_logo = ($original_logo = $settings->label_logo) && !Storage::disk('public')->exists('/' . $original_logo) ? null : $settings->label_logo;


                $label = new Label();
                
                if (!$label) {
                    throw new \Exception('Label object could not be created');
                }

                // Configure label with assets and settings
                // bulkedit=false and count=0 are default values for label generation
                $label = $label->with('assets', $assets)
                              ->with('settings', $settings)
                              ->with('bulkedit', false)
                              ->with('count', 0);

                // Generate PDF using callback function
                // The callback captures the PDF content in $pdf_content variable
                $pdf_content = '';
                $label->render(function($pdf) use (&$pdf_content) {
                    $pdf_content = $pdf->Output('', 'S');
                    return $pdf;
                });

                // Verify PDF was generated successfully
                if (empty($pdf_content)) {
                    throw new \Exception('PDF content is empty');
                }

                $encoded_content = base64_encode($pdf_content);

                return response()->json(Helper::formatStandardApiResponse('success', [
                    'pdf' => $encoded_content
                ], trans('admin/hardware/message.labels_generated')));

            } catch (\Exception $e) {
                return response()->json(Helper::formatStandardApiResponse('error', [
                    'error_message' => $e->getMessage(),
                    'error_line' => $e->getLine(),
                    'error_file' => $e->getFile()
                ], trans('admin/hardware/message.error_generating_labels')), 500);
            }
        } catch (\Exception $e) {
            return response()->json(Helper::formatStandardApiResponse('error', [
                'error_message' => $e->getMessage(),
                'error_line' => $e->getLine(),
                'error_file' => $e->getFile()
            ], $e->getMessage()), 500);
        }
    }
}
