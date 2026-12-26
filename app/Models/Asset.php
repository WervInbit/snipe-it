<?php

namespace App\Models;

use App\Exceptions\CheckoutNotAllowed;
use App\Helpers\Helper;
use App\Http\Traits\UniqueUndeletedTrait;
use App\Models\AssetAttributeOverride;
use App\Models\AssetStatusEvent;
use App\Models\AssetTest;
use App\Models\Category;
use App\Models\ModelNumber;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\Traits\Acceptable;
use App\Models\Traits\HasUploads;
use App\Models\Traits\Searchable;
use App\Presenters\AssetPresenter;
use App\Presenters\Presentable;
use App\Services\Assets\AssetStatusTransitionGuardService;
use App\Services\WorkflowItemEvidenceService;
use App\Services\WorkflowReadinessService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Watson\Validating\ValidatingTrait;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model for Assets.
 *
 * @version v1.0
 */
class Asset extends Depreciable
{

    protected $presenter = AssetPresenter::class;
    protected $with = ['model', 'adminuser'];

    use CompanyableTrait;
    use \App\Models\Traits\ChecksIdentifierDuplicates;
    use HasUploads;
    use HasFactory, Loggable, Requestable, Presentable, SoftDeletes, ValidatingTrait, UniqueUndeletedTrait;

    public const LOCATION = 'location';
    public const ASSET = 'asset';
    public const USER = 'user';
    public const CONDITION_GRADE_ATTRIBUTE_KEY = 'condition_grade';
    public const QUALITY_GRADE_A = 'grade_a';
    public const QUALITY_GRADE_B = 'grade_b';
    public const QUALITY_GRADE_C = 'grade_c';
    public const QUALITY_GRADE_D = 'grade_d';
    public const LEGACY_READ_ONLY_FIELDS = [
        'requestable',
        'last_checkin',
        'last_checkout',
        'expected_checkin',
        'last_audit_date',
        'next_audit_date',
    ];

    use Acceptable;

    /**
     * Run after the checkout acceptance was declined by the user
     *
     * @param User   $acceptedBy
     * @param string $signature
     */
    public function declinedCheckout(User $declinedBy, $signature)
    {
        $this->assigned_to = null;
        $this->assigned_type = null;
        $this->accepted = null;
        $this->save();
    }

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'assets';

    /**
     * Leaving this commented out, since we need to test further, but this would eager load the model relationship every single
     * time the asset model is loaded.
     */
     // protected $with = ['model'];

    /**
     * Whether the model should inject it's identifier to the unique
     * validation rules before attempting validation. If this property
     * is not set in the model it will default to true.
     *
     * @var bool
     */
    protected $injectUniqueIdentifier = true;

    protected $casts = [
        'purchase_date' => 'date',
        'eol_explicit' => 'boolean',
        'last_checkout' => 'datetime',
        'last_checkin' => 'datetime',
        'expected_checkin' => 'datetime:m-d-Y',
        'last_audit_date' => 'datetime',
        'next_audit_date' => 'datetime:m-d-Y',
        'model_id'       => 'integer',
        'model_number_id' => 'integer',
        'quality_grade'  => 'string',
        'status_id'      => 'integer',
        'category_id'    => 'integer',
        'company_id'     => 'integer',
        'location_id'    => 'integer',
        'rtd_company_id' => 'integer',
        'supplier_id'    => 'integer',
        'created_at'     => 'datetime',
        'updated_at'   => 'datetime',
        'deleted_at'  => 'datetime',
        'is_sellable'  => 'boolean',
        'tests_completed_ok' => 'boolean',
        'workflow_readiness_checked_at' => 'datetime',
        'image_override_enabled' => 'boolean',
    ];

    protected $rules = [
        'model_id'          => ['nullable', 'integer', 'exists:models,id,deleted_at,NULL', 'not_array'],
        'model_number_id'   => ['nullable', 'integer', 'exists:model_numbers,id'],
        'status_id'         => ['nullable', 'integer', 'exists:status_labels,id'],
        'quality_grade'     => ['nullable', 'in:grade_a,grade_b,grade_c,grade_d'],
        'category_id'       => ['nullable', 'integer', 'exists:categories,id'],
        'asset_tag'         => ['nullable', 'min:1', 'max:255', 'unique_undeleted:assets,asset_tag', 'not_array'],
        'name'              => ['nullable', 'max:255'],
        'company_id'        => ['nullable', 'integer', 'exists:companies,id'],
        'warranty_months'   => ['nullable', 'numeric', 'digits_between:0,240'],
        'location_id'       => ['nullable', 'exists:locations,id', 'fmcs_location'],
        'rtd_location_id'   => ['nullable', 'exists:locations,id', 'fmcs_location'],
        'location_note'     => ['nullable', 'string', 'max:65535'],
        'purchase_date'     => ['nullable', 'date', 'date_format:Y-m-d'],
        'serial'            => ['nullable', 'string', 'unique_undeleted:assets,serial'],
        'purchase_cost'     => ['nullable', 'numeric', 'gte:0', 'max:9999999999999'],
        'supplier_id'       => ['nullable', 'exists:suppliers,id'],
        'asset_eol_date'    => ['nullable', 'date'],
        'eol_explicit'      => ['nullable', 'boolean'],
        'byod'              => ['nullable', 'boolean'],
        'order_number'      => ['nullable', 'string', 'max:191'],
        'notes'             => ['nullable', 'string', 'max:65535'],
        'assigned_user'     => ['integer', 'nullable', 'exists:users,id,deleted_at,NULL'],
        'assigned_location' => ['integer', 'nullable', 'exists:locations,id,deleted_at,NULL', 'fmcs_location'],
        'assigned_asset'    => ['integer', 'nullable', 'exists:assets,id,deleted_at,NULL'],
        'is_sellable'       => ['nullable', 'boolean'],
        'tests_completed_ok' => ['nullable', 'boolean'],
        'image_override_enabled' => ['nullable', 'boolean'],
    ];

    protected bool $allowDuplicateSerial = false;
    protected bool $preserveAssetTagCase = false;
    protected bool $preserveSerialCase = false;


    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'asset_tag',
        'company_id',
        'image',
        'location_id',
        'model_id',
        'model_number_id',
        'quality_grade',
        'category_id',
        'name',
        'notes',
        'order_number',
        'purchase_cost',
        'purchase_date',
        'rtd_location_id',
        'location_note',
        'serial',
        'status_id',
        'supplier_id',
        'image_override_enabled',
        'warranty_months',
        'is_sellable',
        'byod',
        'asset_eol_date',
        'eol_explicit',
        'asset_eol_date',
    ];

    public function allowDuplicateSerial(bool $allow = true): self
    {
        $this->allowDuplicateSerial = $allow;

        return $this;
    }

    public function getRules(): array
    {
        $rules = $this->rules;
        foreach (['asset_tag', 'serial'] as $field) {
            $rules[$field] = array_values(array_filter($rules[$field], function ($rule) {
                return !is_string($rule) || !str_starts_with($rule, 'unique_undeleted:assets,');
            }));
        }
        return $rules;
    }

    /**
     * Allowed quality grades and their display labels.
     *
     * @return array<string,string>
     */
    public static function qualityGradeOptions(): array
    {
        return [
            self::QUALITY_GRADE_A => trans('general.quality_grade_a'),
            self::QUALITY_GRADE_B => trans('general.quality_grade_b'),
            self::QUALITY_GRADE_C => trans('general.quality_grade_c'),
            self::QUALITY_GRADE_D => trans('general.quality_grade_d'),
        ];
    }

    public function qualityGradeLabel(): ?string
    {
        return static::qualityGradeOptions()[$this->quality_grade] ?? null;
    }

    private function stripSerialUniqueness(array|string $rules): array
    {
        $rulesArray = is_array($rules) ? $rules : explode('|', $rules);

        return array_values(array_filter($rulesArray, function ($rule) {
            return !str_starts_with((string) $rule, 'unique_undeleted:assets,serial');
        }));
    }

    public function preserveAssetTagCase(bool $preserve = true): self
    {
        $this->preserveAssetTagCase = $preserve;

        return $this;
    }

    public function preserveSerialCase(bool $preserve = true): self
    {
        $this->preserveSerialCase = $preserve;

        return $this;
    }

    protected function normalizeIdentifier(?string $value, bool $preserveCase): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return $value;
        }

        return $preserveCase ? $value : strtoupper($value);
    }

    public function setAssetTagAttribute($value): void
    {
        $this->attributes['asset_tag'] = $this->normalizeIdentifier($value, $this->preserveAssetTagCase);
    }

    public function setSerialAttribute($value): void
    {
        $this->attributes['serial'] = $this->normalizeIdentifier($value, $this->preserveSerialCase);
    }

    use Searchable;

    /**
     * The attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableAttributes = [
      'name',
      'asset_tag',
      'serial',
      'order_number',
      'purchase_cost',
      'notes',
      'location_note',
      'created_at',
      'updated_at',
      'purchase_date',
      'expected_checkin',
      'next_audit_date',
      'last_audit_date',
      'last_checkin',
      'last_checkout',
      'asset_eol_date',
    ];

    protected ?string $pendingStatusNote = null;
    protected ?int $pendingStatusFrom = null;
    protected ?int $pendingStatusTo = null;
    protected ?array $pendingStatusGuardAudit = null;
    protected bool $pendingLegacyReadinessBootstrap = false;

    public function withStatusChangeNote(?string $note): self
    {
        $this->pendingStatusNote = $note;

        return $this;
    }

    public function pullStatusChangeNote(): ?string
    {
        return tap($this->pendingStatusNote, function (): void {
            $this->pendingStatusNote = null;
        });
    }

    public function markPendingStatusTransition(?int $from, ?int $to): self
    {
        $this->pendingStatusFrom = $from;
        $this->pendingStatusTo = $to;

        return $this;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    public function pullPendingStatusTransition(): array
    {
        $from = $this->pendingStatusFrom;
        $to = $this->pendingStatusTo;

        $this->pendingStatusFrom = null;
        $this->pendingStatusTo = null;

        return [$from, $to];
    }

    public function withStatusGuardAudit(?array $details): self
    {
        $this->pendingStatusGuardAudit = $details;

        return $this;
    }

    public function pullStatusGuardAudit(): ?array
    {
        return tap($this->pendingStatusGuardAudit, function (): void {
            $this->pendingStatusGuardAudit = null;
        });
    }

    /**
     * Allow the initial save to precede legacy attestations in the same
     * transaction. Callers must first prove that every blocking workflow was
     * selected; a failed attestation write rolls the entire transaction back.
     */
    public function withPendingLegacyReadinessBootstrap(bool $allowed = true): self
    {
        $this->pendingLegacyReadinessBootstrap = $allowed;

        return $this;
    }

    /**
     * The relations and their attributes that should be included when searching the model.
     *
     * @var array
     */
    protected $searchableRelations = [
        'assetstatus'        => ['name'],
        'supplier'           => ['name'],
        'company'            => ['name'],
        'defaultLoc'         => ['name'],
        'location'           => ['name'],
        'model'              => ['name', 'model_number', 'eol'],
        'model.category'     => ['name'],
        'model.manufacturer' => ['name'],
        'modelNumber'        => ['code', 'label'],
    ];
    protected static function booted(): void
    {
        static::forceDeleted(function (Asset $asset) {
            $asset->requests()->forceDelete();
        });

        static::softDeleted(function (Asset $asset) {
            $asset->requests()->delete();
        });

        // Default status on create and BYOD sellability guard
        static::creating(function (Asset $asset) {
            if (empty($asset->status_id)) {
                if ($default = Statuslabel::where('default_label', 1)->first()) {
                    $asset->status_id = $default->id;
                }
            }
            if (!empty($asset->byod)) {
                $asset->is_sellable = 0;
            }
        });

        // Enforce key workflow rules on status transitions and sellability
        static::saving(function (Asset $asset) {
            if ($asset->exists && ($asset->isDirty('model_id') || $asset->isDirty('model_number_id'))) {
                $asset->tests_completed_ok = false;
                $asset->workflow_readiness_checked_at = null;
                $asset->workflow_readiness_basis = null;
                $asset->unsetRelation('model');
                $asset->unsetRelation('modelNumber');
            }

            // BYOD/Internal Use assets are not sellable
            if (!empty($asset->byod)) {
                $asset->is_sellable = 0;
            }

            if ($asset->isDirty('status_id')) {
                $newStatus = $asset->status_id ? Statuslabel::find($asset->status_id) : null;
                if (!$newStatus) {
                    return;
                }

                // Sale lifecycle transitions require tests OK and explicit sale-transition permission.
                if (self::isPreSaleStatus($newStatus) || self::isSoldStatus($newStatus)) {
                    $user = auth()->user();
                    if ($user) {
                        if (!Gate::allows('assets.sale_transition')) {
                            throw new \DomainException('requires_sale_transition_permission');
                        }

                        $blockingProfiles = $asset->blockingSaleReadinessProfiles();
                        $testsReady = $blockingProfiles->isEmpty()
                            ? (bool) $asset->tests_completed_ok
                            : app(WorkflowReadinessService::class)->isReady($asset, $blockingProfiles);

                        if (!$testsReady && !$asset->pendingLegacyReadinessBootstrap) {
                            if (!request()->boolean('ack_failed_tests')) {
                                throw new \DomainException('requires_ack_failed_tests');
                            }
                        }
                    }
                }

                if ($asset->exists) {
                    $statusGuard = app(AssetStatusTransitionGuardService::class);
                    $leaves = $statusGuard->isLockedStatus($newStatus);
                    $hadLeft = $statusGuard->isLockedStatus(
                        Statuslabel::find($asset->getOriginal('status_id'))
                    );

                    if ($leaves && !$hadLeft) {
                        // Checks that are still open must stay visible as open.
                        app(WorkflowItemEvidenceService::class)->syncFinishedRuns($asset);
                    } elseif ($hadLeft && !$leaves) {
                        // Back in the workshop: steps added since then count again.
                        $asset->tests_completed_ok = false;
                        $asset->workflow_readiness_checked_at = null;
                        $asset->workflow_readiness_basis = null;
                    }
                }

                // Sold → archive asset record for active lists
                if (self::statusForcesUnsellable($newStatus)) {
                    $asset->is_sellable = 0;
                }

                if (self::isSoldStatus($newStatus) || (int) $newStatus->archived === 1) {
                    $asset->archived = 1;
                    Log::info('Asset moved into archived lifecycle status', ['asset_id' => $asset->id]);
                }

                // Returned → restore from archived so it re-enters workflow
                if ($newStatus->hasLifecycleStage(Statuslabel::LIFECYCLE_RETURNED)) {
                    $asset->archived = 0;
                    Log::info('Asset marked returned; unarchiving', ['asset_id' => $asset->id]);
                }

                // Broken/For Parts → unsellable and not requestable, add delist note
                if ($newStatus->hasLifecycleStage(Statuslabel::LIFECYCLE_BROKEN_PARTS)) {
                    $asset->is_sellable = 0;
                    Log::info('Asset set to Broken/For Parts; disabling sellable', ['asset_id' => $asset->id]);
                    try {
                        \App\Models\Actionlog::create([
                            'item_type' => self::class,
                            'item_id' => $asset->id,
                            'action_type' => 'maintenance',
                            'note' => 'Marked Broken/For Parts: item will be delisted from sales.',
                            'created_by' => auth()->id(),
                        ]);
                    } catch (\Throwable $e) {}
                }

                // No maintenance record creation on diagnostics/QA statuses per requirements
            }
        });
    }

    public static function isPreSaleStatus(?Statuslabel $status): bool
    {
        return $status?->hasLifecycleStage(Statuslabel::LIFECYCLE_READY_FOR_SALE) ?? false;
    }

    /**
     * Asset requests belonged to the retired checkout workflow. Keep the
     * historical relationship for cleanup/reporting, but fail closed if old
     * code attempts to create or cancel a request.
     */
    public function request($qty = 1): void
    {
        throw new \LogicException('Asset requests are disabled in the refurbishment workflow.');
    }

    public function deleteRequest(): void
    {
        throw new \LogicException('Asset requests are disabled in the refurbishment workflow.');
    }

    public function cancelRequest($user_id = null): void
    {
        throw new \LogicException('Asset requests are disabled in the refurbishment workflow.');
    }

    public function logCheckout($note, $target, $action_date = null, $originalValues = []): never
    {
        throw new \LogicException('Asset checkout history is read-only in the refurbishment workflow.');
    }

    public function logCheckin($target, $note, $action_date = null, $originalValues = []): never
    {
        throw new \LogicException('Asset check-in history is read-only in the refurbishment workflow.');
    }

    public function logAudit($note, $location_id, $filename = null, $originalValues = []): never
    {
        throw new \LogicException('Asset audit history is read-only in the refurbishment workflow.');
    }

    public static function isSoldStatus(?Statuslabel $status): bool
    {
        return $status?->hasLifecycleStage(Statuslabel::LIFECYCLE_SOLD) ?? false;
    }

    public static function statusRequiresTestAck(?Statuslabel $status): bool
    {
        return self::isPreSaleStatus($status) || self::isSoldStatus($status);
    }

    public static function statusForcesUnsellable(?Statuslabel $status): bool
    {
        if (!$status) {
            return false;
        }

        return (int) $status->archived === 1
            || $status->hasLifecycleStage(
                Statuslabel::LIFECYCLE_SOLD,
                Statuslabel::LIFECYCLE_BROKEN_PARTS,
                Statuslabel::LIFECYCLE_DESTRUCTION_PENDING,
                Statuslabel::LIFECYCLE_DESTROYED
            );
    }

    // To properly set the expected checkin as Y-m-d
    public function setExpectedCheckinAttribute($value)
    {
        if ($value == '') {
            $value = null;
        }
        $this->attributes['expected_checkin'] = $value;
    }



    public function customFieldValidationRules()
    {

        $customFieldValidationRules = [];

        if (($this->model) && ($this->model->fieldset)) {

            foreach ($this->model->fieldset->fields as $field) {

                // this just casts booleans that may come through as strings to an actual boolean type
                // adding !$field->field_encrypted because when the encrypted value comes through it
                // screws things up for the encrypted validation rules (and the encrypted string
                // is not a valid boolean type)
                if ($field->format == 'BOOLEAN' && !$field->field_encrypted) {
                    $this->{$field->db_column} = filter_var($this->{$field->db_column}, FILTER_VALIDATE_BOOLEAN);
                }
            }

            $customFieldValidationRules += $this->model->fieldset->validation_rules();
        }

        return $customFieldValidationRules;

    }



    /**
     * This handles the custom field validation for assets
     *
     * @var array
     */
    public function save(array $params = [])
    {
        $this->rules += $this->customFieldValidationRules();
        return $this->saveWithIdentifierValidation($params);
    }


    public function getDisplayNameAttribute()
    {
        return $this->present()->name();
    }

    /**
     * Returns the warranty expiration date as Carbon object
     *
     * @return \Carbon\Carbon|null
     */
    public function getWarrantyExpiresAttribute()
    {
        if (isset($this->attributes['warranty_months']) && isset($this->attributes['purchase_date'])) {
            if (is_string($this->attributes['purchase_date']) || is_string($this->attributes['purchase_date'])) {
                $purchase_date = \Carbon\Carbon::parse($this->attributes['purchase_date']);
            } else {
                $purchase_date = \Carbon\Carbon::instance($this->attributes['purchase_date']);
            }
            $purchase_date->setTime(0, 0, 0);

            return $purchase_date->addMonths((int) $this->attributes['warranty_months']);
        }

        return null;
    }


    /**
     * Establishes the asset -> company relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function company()
    {
        return $this->belongsTo(\App\Models\Company::class, 'company_id');
    }

    public function trackedComponents(): HasMany
    {
        return $this->hasMany(ComponentInstance::class, 'current_asset_id')->orderByDesc('updated_at');
    }

    public function expectedComponentStates(): HasMany
    {
        return $this->hasMany(AssetExpectedComponentState::class, 'asset_id')->orderBy('model_number_component_template_id');
    }

    public function sourcedComponents(): HasMany
    {
        return $this->hasMany(ComponentInstance::class, 'source_asset_id')->orderByDesc('updated_at');
    }

    /**
     * Determines if an asset is available for checkout.
     * This checks to see if it's checked out to an invalid (deleted) user
     * OR if the assigned_to and deleted_at fields on the asset are empty AND
     * that the status is deployable
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return bool
     */
    public function availableForCheckout()
    {

        // This asset is not currently assigned to anyone and is not deleted...
        if ((! $this->assigned_to) && (! $this->deleted_at)) {

            // The asset status is not archived and is deployable
            if (($this->assetstatus) && ($this->assetstatus->archived == '0')
                && ($this->assetstatus->deployable == '1')
            ) {
                return true;

            }
        }
        return false;
    }


    /**
     * Checkout functionality has been removed in this fork.
     */
    public function checkOut($target, $admin = null, $checkout_at = null, $expected_checkin = null, $note = null, $name = null, $location = null)
    {
        throw new \RuntimeException('checkout_disabled');
    }

    /**
     * Historic checkout records for this asset.
     */
    public function checkouts(): HasMany
    {
        return $this->assetlog()->where('action_type', '=', 'checkout')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Sets the detailedNameAttribute
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return string
     */
    public function getDetailedNameAttribute()
    {
        if ($this->assignedto) {
            $user_name = $this->assignedto->present()->name();
        } else {
            $user_name = 'Unassigned';
        }

        return $this->asset_tag.' - '.$this->name.' ('.$user_name.') '.($this->model) ? $this->model->name : '';
    }

    /**
     * Pulls in the validation rules
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return array
     */
    public function validationRules()
    {
        return $this->rules;
    }

    public function customFieldsForCheckinCheckout($checkin_checkout)
    {
        // Check to see if any of the custom fields were included on the form and if they have any values
        if (($this->model) && ($this->model->fieldset) && ($this->model->fieldset->fields)) {

            foreach ($this->model->fieldset->fields as $field) {

                if (($field->{$checkin_checkout} == 1) && (request()->has($field->db_column))) {

                    if ($field->field_encrypted == '1') {

                        if (Gate::allows('assets.view.encrypted_custom_fields')) {
                            if (is_array(request()->input($field->db_column))) {
                                $this->{$field->db_column} = Crypt::encrypt(implode(', ', request()->input($field->db_column)));
                            } else {
                                $this->{$field->db_column} = Crypt::encrypt(request()->get($field->db_column));
                            }
                        }

                    } else {

                        if (is_array(request()->input($field->db_column))) {
                            $this->{$field->db_column} = implode(', ', request()->input($field->db_column));
                        } else {
                            $this->{$field->db_column} = request()->input($field->db_column);
                        }

                    }
                }
            }
        }

    }


    /**
     * Establishes the asset -> depreciation relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v3.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function depreciation()
    {
        return $this->hasOneThrough(\App\Models\Depreciation::class, \App\Models\AssetModel::class, 'id', 'id', 'model_id', 'depreciation_id');
    }


    /**
     * Get components assigned to this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function components()
    {
        return $this->belongsToMany('\App\Models\Component', 'components_assets', 'asset_id', 'component_id')->withPivot('id', 'assigned_qty', 'created_at');
    }


    /**
     * Get depreciation attribute from associated asset model
     *
     * @todo Is this still needed?
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function get_depreciation()
    {
        if (($this->model) && ($this->model->depreciation)) {
            return $this->model->depreciation;
        }
    }


    /**
     * Determines whether the asset is checked out to a user
     *
     * Even though we allow for checkout to things beyond users
     * this method is an easy way of seeing if we are checked out to a user.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     */
    public function checkedOutToUser(): bool
    {
        return $this->assignedType() === self::USER;
    }

    public function checkedOutToLocation(): bool
    {
        return $this->assignedType() === self::LOCATION;
    }

    public function checkedOutToAsset(): bool
    {
        return $this->assignedType() === self::ASSET;
    }

    /**
     * Get the target this asset is checked out to
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assignedTo()
    {
        return $this->morphTo('assigned', 'assigned_type', 'assigned_to')->withTrashed();
    }

    /**
     * Gets assets assigned to this asset
     *
     * Sigh.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assignedAssets()
    {
        return $this->morphMany(self::class, 'assigned', 'assigned_type', 'assigned_to')->withTrashed();
    }

    /**
     * Establishes the accessory -> asset assignment relationship
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  [v3.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assignedAccessories()
    {
        return $this->morphMany(\App\Models\AccessoryCheckout::class, 'assigned', 'assigned_type', 'assigned_to');
    }


    /**
     * Get the asset's location based on the assigned user
     *
     * @todo Refactor this if possible. It's awful.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \ArrayObject
     */
    public function assetLoc($iterations = 1, $first_asset = null)
    {
        if (! empty($this->assignedType())) {
            if ($this->assignedType() == self::ASSET) {
                if (! $first_asset) {
                    $first_asset = $this;
                }
                if ($iterations > 10) {
                    throw new \Exception('Asset assignment Loop for Asset ID: '.$first_asset->id);
                }
                $assigned_to = self::find($this->assigned_to); //have to do this this way because otherwise it errors
                if ($assigned_to) {
                    return $assigned_to->assetLoc($iterations + 1, $first_asset);
                } // Recurse until we have a final location
            }
            if ($this->assignedType() == self::LOCATION) {
                if ($this->assignedTo) {
                    return $this->assignedTo;
                }

            }
            if ($this->assignedType() == self::USER) {
                if (($this->assignedTo) && $this->assignedTo->userLoc) {
                    return $this->assignedTo->userLoc;
                }
                //this makes no sense
                return $this->defaultLoc;

            }

        }
        return $this->defaultLoc;
    }

    /**
     * Gets the lowercased name of the type of target the asset is assigned to
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string
     */
    public function assignedType()
    {
        return $this->assigned_type ? strtolower(class_basename($this->assigned_type)) : null;
    }



    /**
     * This is annoying, but because we don't say "assets" in our route names, we have to make an exception here
     *
     * @todo - normalize the route names - API endpoint URLS can stay the same
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v6.1.0]
     * @return string
     */
    public function targetShowRoute()
    {
        $route = str_plural($this->assignedType());
        if ($route=='assets') {
            return 'hardware';
        }

        return $route;

    }


    /**
     * Get the asset's location based on default RTD location
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function defaultLoc()
    {
        return $this->belongsTo(\App\Models\Location::class, 'rtd_location_id');
    }

    /**
     * Get the image URL of the asset.
     *
     * Resolve catalogue/product presentation from model-number defaults, then
     * the model and category. Asset uploads are evidence-gallery records and
     * deliberately do not replace product presentation.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return string | false
     */
    public function getImageUrl()
    {
        $defaultModelNumberImage = $this->firstModelNumberImagePath();

        if ($defaultModelNumberImage) {
            return Storage::disk('public')->url($defaultModelNumberImage);
        }

        if ($this->model && ! empty($this->model->image)) {
            return Storage::disk('public')->url(app('models_upload_path').e($this->model->image));
        }

        if ($this->model?->category && ! empty($this->model->category->image)) {
            return Storage::disk('public')->url(app('categories_upload_path').e($this->model->category->image));
        }

        return false;
    }

    /**
     * Ordered image payload resolved for API/webshop consumers.
     */
    public function resolvedImagePayload(): array
    {
        $source = 'none';
        $images = collect();

        $modelDefaults = $this->modelNumberDefaultImages();

        if ($modelDefaults->isNotEmpty()) {
            $source = 'model_number_default';
            $images = $modelDefaults->map(function (ModelNumberImage $image) {
                return [
                    'id' => (int) $image->id,
                    'source' => 'model_number_default',
                    'sort_order' => (int) $image->sort_order,
                    'caption' => $image->caption,
                    'url' => Storage::disk('public')->url($image->file_path),
                ];
            });
        } else {
            $legacy = $this->legacyFallbackImageUrl();
            if ($legacy) {
                $source = $this->model && ! empty($this->model->image)
                    ? 'model'
                    : 'category';
                $images = collect([
                    [
                        'id' => null,
                        'source' => $source,
                        'sort_order' => 0,
                        'caption' => null,
                        'url' => $legacy,
                    ],
                ]);
            }
        }

        return [
            'source' => $source,
            'images' => $images->values()->all(),
        ];
    }

    /**
     * Ordered evidence-gallery payload. These images document this physical
     * asset and deliberately do not replace catalogue/product imagery.
     */
    public function evidenceImagePayload(): array
    {
        return $this->images->map(function (AssetImage $image) {
            return [
                'id' => (int) $image->id,
                'source' => $image->source,
                'source_photo_id' => $image->source_photo_id !== null
                    ? (int) $image->source_photo_id
                    : null,
                'sort_order' => (int) $image->sort_order,
                'caption' => $image->caption,
                'url' => Storage::disk('public')->url($image->file_path),
            ];
        })->values()->all();
    }

    public function syncImageOverridePointers(): void
    {
        $this->image = null;
        $this->image_override_enabled = false;
        if (! $this->save()) {
            throw new \RuntimeException('Unable to persist asset image override pointers.');
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int,\App\Models\ModelNumberImage>
     */
    private function modelNumberDefaultImages(): Collection
    {
        $modelNumberId = $this->effectiveModelNumberId();

        if (!$modelNumberId) {
            return collect();
        }

        return ModelNumberImage::query()
            ->where('model_number_id', $modelNumberId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function firstModelNumberImagePath(): ?string
    {
        $modelNumberId = $this->effectiveModelNumberId();
        if (!$modelNumberId) {
            return null;
        }

        $path = ModelNumberImage::query()
            ->where('model_number_id', $modelNumberId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->value('file_path');

        return $path ?: null;
    }

    private function effectiveModelNumberId(): ?int
    {
        if ($this->model_number_id) {
            return (int) $this->model_number_id;
        }

        if ($this->model && $this->model->primary_model_number_id) {
            return (int) $this->model->primary_model_number_id;
        }

        return null;
    }

    private function legacyFallbackImageUrl(): string|false
    {
        if ($this->model && !empty($this->model->image)) {
            return Storage::disk('public')->url(app('models_upload_path').e($this->model->image));
        }

        if ($this->model?->category && !empty($this->model->category->image)) {
            return Storage::disk('public')->url(app('categories_upload_path').e($this->model->category->image));
        }

        return false;
    }


    /**
     * Get the asset's logs
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assetlog()
    {
        return $this->hasMany(\App\Models\Actionlog::class, 'item_id')
            ->where('item_type', '=', self::class)
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the list of checkouts for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    /**
     * Get the list of audits for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function audits()
    {
        return $this->assetlog()->where('action_type', '=', 'audit')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the list of checkins for this asset
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function checkins()
    {
        return $this->assetlog()
            ->where('action_type', '=', 'checkin from')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }

    /**
     * Get the asset's user requests
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function userRequests()
    {
        return $this->assetlog()
            ->where('action_type', '=', 'requested')
            ->orderBy('created_at', 'desc')
            ->withTrashed();
    }


    /**
     * Get maintenances for this asset
     *
     * @author Vincent Sposato <vincent.sposato@gmail.com>
     * @since  1.0
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function maintenances()
    {
        return $this->hasMany(\App\Models\Maintenance::class, 'asset_id')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Test runs executed against this asset.
     *
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function tests()
    {
        return $this->hasMany(\App\Models\TestRun::class, 'asset_id')
            ->currentFirst();
    }

    public function legacyWorkflowAttestations()
    {
        return $this->hasMany(\App\Models\WorkflowLegacyAttestation::class, 'asset_id')
            ->orderBy('accepted_at')
            ->orderBy('id');
    }

    /**
     * Legacy asset-specific tests.
     */
    public function assetTests()
    {
        return $this->hasMany(AssetTest::class)
            ->orderBy('performed_at', 'desc');
    }

    /**
     * Additional images associated with this asset.
     */
    public function images()
    {
        return $this->hasMany(AssetImage::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Get user who created the item
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v1.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function adminuser()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }



    /**
     * Establishes the asset -> status relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v1.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function assetstatus()
    {
        return $this->belongsTo(\App\Models\Statuslabel::class, 'status_id');
    }

    /**
     * Status change history for this asset.
     */
    public function statusHistory(): HasMany
    {
        return $this->statusEvents();
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(AssetStatusEvent::class)->orderByDesc('created_at');
    }

    /**
     * Establishes the asset -> model relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v1.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function attributeOverrides(): HasMany
    {
        return $this->hasMany(AssetAttributeOverride::class);
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(\App\Models\AssetModel::class, 'model_id')->withTrashed();
    }

    public function modelNumber(): BelongsTo
    {
        return $this->belongsTo(ModelNumber::class, 'model_number_id');
    }

    public function displayModelNumber(): ?string
    {
        $number = $this->modelNumber;

        if ($number) {
            return $number->code ?: $number->label;
        }

        return $this->model?->model_number;
    }

    /**
     * Category relationship for assets without models.
     */
    public function category()
    {
        return $this->belongsTo(\App\Models\Category::class, 'category_id');
    }

    /**
     * Return the assets with a warranty expiring within x days
     *
     * @param  $days
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return mixed
     */
    public static function getExpiringWarrantee($days = 30)
    {
        $days = is_null($days) ? 30 : (int) $days;
        $now = now();
        $cutoff = $now->copy()->addDays($days);

        $query = self::where('archived', '=', '0') // this can stay for right now, as `archived` defaults to 0 at the db level, but should probably be replaced with assetstatus->archived?
            ->whereNotNull('warranty_months')
            ->whereNotNull('purchase_date')
            ->whereNull('deleted_at')
            ->NotArchived();

        $expirationExpression = match ($query->getConnection()->getDriverName()) {
            'sqlite' => "date(purchase_date, '+' || CAST(warranty_months AS INTEGER) || ' months')",
            'pgsql' => "purchase_date + (CAST(warranty_months AS INTEGER) * INTERVAL '1 month')",
            default => 'DATE_ADD(purchase_date, INTERVAL warranty_months MONTH)',
        };

        return $query
            ->whereRaw(
                "{$expirationExpression} <= ? AND {$expirationExpression} > ?",
                [$cutoff, $now]
            )
            ->orderByRaw($expirationExpression)
            ->get();
    }


    /**
     * Establishes the asset -> assigned licenses relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function licenses()
    {
        return $this->belongsToMany(\App\Models\License::class, 'license_seats', 'asset_id', 'license_id');
    }

    /**
     * Establishes the asset -> license seats relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function licenseseats()
    {
        return $this->hasMany(\App\Models\LicenseSeat::class, 'asset_id');
    }

    /**
     * Establishes the asset -> aupplier relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function supplier()
    {
        return $this->belongsTo(\App\Models\Supplier::class, 'supplier_id');
    }

    /**
     * Get the test results for this asset
     *
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function testResults()
    {
        return $this->hasManyThrough(
            \App\Models\TestResult::class,
            \App\Models\TestRun::class,
            'asset_id',
            'workflow_run_id'
        );
    }

    /**
     * Names of tests that failed in the most recent run.
     *
     * @return Collection
     */
    public function latestFailedTestNames(): Collection
    {
        $latestRun = $this->tests()
            ->with(['results' => function ($query) {
                $query->where('status', TestResult::STATUS_FAIL)->with(['type', 'attributeDefinition']);
            }])
            ->first();

        if (!$latestRun) {
            return collect();
        }

        return $latestRun->results->map(function ($result) {
            return $result->attributeDefinition?->label ?? optional($result->type)->name;
        });
    }

    /**
     * Summary of failed or incomplete required workflow items.
     *
     * @return array{run: mixed, runs: Collection, failed: Collection, incomplete: Collection, missing_run: bool, missing_profiles: Collection}
     */
    public function latestTestIssueSummary(): array
    {
        $blockingProfiles = $this->blockingSaleReadinessProfiles();

        if ($blockingProfiles->isEmpty()) {
            return $this->latestSingleRunIssueSummary();
        }

        $device = app(\App\Services\WorkflowRunDefinitionService::class)->describeDevice($this);
        $summary = app(WorkflowReadinessService::class)->summary($this, $blockingProfiles, $device);
        $requiredProfileIds = $blockingProfiles->pluck('id')->map(fn ($id): int => (int) $id);
        $configurationBlockers = app(\App\Services\WorkflowProgressionService::class)
            ->forAsset($this, $device)
            ->filter(fn (array $row): bool => $requiredProfileIds->contains((int) $row['profile']->id))
            ->flatMap(fn (array $row) => $row['blockers'])
            ->filter(fn (array $blocker): bool => in_array(
                $blocker['actual_state'],
                ['inactive', 'empty', 'invalid_dependency_graph'],
                true
            ))
            ->pluck('profile_name')
            ->unique()
            ->values();

        if ($configurationBlockers->isNotEmpty()) {
            $summary['missing_run'] = true;
            $summary['missing_profiles'] = $summary['missing_profiles']
                ->concat($configurationBlockers)
                ->unique()
                ->values();
        }

        return $summary;
    }

    /**
     * Recalculate the "all tests passed" flag based on sale-blocking workflows.
     */
    public function refreshTestCompletionFlag(bool $quiet = false): void
    {
        $summary = $this->latestTestIssueSummary();

        $this->tests_completed_ok = !$summary['missing_run']
            && $summary['failed']->isEmpty()
            && $summary['incomplete']->isEmpty();
        $this->workflow_readiness_checked_at = now();
        $this->workflow_readiness_basis = in_array(
            $summary['evidence_basis'] ?? null,
            ['legacy', 'mixed', 'actual'],
            true
        ) ? $summary['evidence_basis'] : null;

        if ($quiet) {
            // A background refresh is not an edit of the asset: updated_at, the
            // history and an open status confirmation stay as they are.
            $columns = ['tests_completed_ok', 'workflow_readiness_checked_at', 'workflow_readiness_basis'];
            static::withoutGlobalScopes()
                ->whereKey($this->getKey())
                ->toBase()
                ->update(array_intersect_key($this->getAttributes(), array_flip($columns)));
            $this->syncOriginalAttributes($columns);

            return;
        }

        $this->save();
    }

    public function liveTestsCompletedOk(): bool
    {
        $summary = $this->latestTestIssueSummary();

        return !$summary['missing_run']
            && $summary['failed']->isEmpty()
            && $summary['incomplete']->isEmpty();
    }

    public function blockingSaleReadinessProfiles(): Collection
    {
        $profiles = WorkflowProfile::query()
            ->active()
            ->forAsset($this)
            ->whereHas('items')
            ->with('prerequisites')
            ->ordered()
            ->get();

        $profilesById = $profiles->keyBy(fn (WorkflowProfile $profile): int => (int) $profile->id);
        $requiredIds = $profiles
            ->where('blocks_sale_readiness', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->flip();
        $pending = $requiredIds->keys()->values();

        while ($pending->isNotEmpty()) {
            $profileId = (int) $pending->shift();
            $profile = $profilesById->get($profileId);

            if (!$profile) {
                continue;
            }

            foreach ($profile->prerequisites as $prerequisite) {
                $prerequisiteId = (int) $prerequisite->id;
                if ($profilesById->has($prerequisiteId) && !$requiredIds->has($prerequisiteId)) {
                    $requiredIds->put($prerequisiteId, true);
                    $pending->push($prerequisiteId);
                }
            }
        }

        return $profiles
            ->filter(fn (WorkflowProfile $profile): bool => $requiredIds->has((int) $profile->id))
            ->values();
    }

    private function latestSingleRunIssueSummary(): array
    {
        $latestRun = $this->tests()
            ->with(['profile', 'results.type', 'results.attributeDefinition'])
            ->first();

        if (!$latestRun) {
            return [
                'run' => null,
                'runs' => collect(),
                'failed' => collect(),
                'incomplete' => collect(),
                'missing_run' => true,
                'missing_profiles' => collect(),
            ];
        }

        if (!$latestRun->profile || !$latestRun->readiness_context_hash) {
            return [
                'run' => $latestRun,
                'runs' => collect([$latestRun]),
                'failed' => collect(),
                'incomplete' => collect(),
                'missing_run' => true,
                'missing_profiles' => collect(),
            ];
        }

        return app(WorkflowReadinessService::class)->summary(
            $this,
            collect([$latestRun->profile])
        );
    }

    /**
     * Establishes the asset -> location relationship
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v2.0]
     * @return \Illuminate\Database\Eloquent\Relations\Relation
     */
    public function location()
    {
        return $this->belongsTo(\App\Models\Location::class, 'location_id');
    }


    /**
     * Get the next autoincremented asset tag
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string | false
     */
    public static function autoincrement_asset(int $additional_increment = 0)
    {
        $settings = \App\Models\Setting::getSettings();


        if ($settings->auto_increment_assets == '1') {
            if ($settings->zerofill_count > 0) {
                return $settings->auto_increment_prefix.self::zerofill($settings->next_auto_tag_base + $additional_increment, $settings->zerofill_count);
            }

            return $settings->auto_increment_prefix.($settings->next_auto_tag_base + $additional_increment);
        } else {
            return false;
        }
    }

    /**
     * Generate a unique asset tag when one is not supplied.
     *
     * Reserves a sequential INBIT-AA0001 style tag; numbers advance before letters.
     *
     * @since [v5.1]
     */
    public static function generateTag(): string
    {
        return app(\App\Services\SequentialTagGenerator::class)->generate('INBIT-');
    }


    /**
     * Get the next base number for the auto-incrementer.
     *
     * We'll add the zerofill and prefixes on the fly as we generate the number.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return int
     */
    public static function nextAutoIncrement($assets)
    {

        $max = 1;

        foreach ($assets as $asset) {
            $results = preg_match("/\d+$/", $asset['asset_tag'], $matches);

            if ($results) {
                $number = $matches[0];

                if ($number > $max) {
                    $max = $number;
                }
            }
        }


    }



    /**
     * Add zerofilling based on Settings
     *
     * We'll add the zerofill and prefixes on the fly as we generate the number.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string
     */
    public static function zerofill($num, $zerofill = 3)
    {
        return str_pad($num, $zerofill, '0', STR_PAD_LEFT);
    }

    /**
     * Determine whether to send a checkin/checkout email based on
     * asset model category
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return bool
     */
    public function checkin_email()
    {
        if (($this->model) && ($this->model->category)) {
            return $this->model->category->checkin_email;
        }
    }

    /**
     * Determine whether this asset requires acceptance by the assigned user
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return bool
     */
    public function requireAcceptance()
    {
        if (($this->model) && ($this->model->category)) {
            return $this->model->category->require_acceptance;
        }

        return false;
    }


    /**
     * Determine whether this asset's next audit date is before the last audit date
     *
     * @return bool
     * @since  [v6.4.1]
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * */
    public function checkInvalidNextAuditDate()
    {

        // Deliberately parse the dates as Y-m-d (without H:i:s) to compare them
        if ($this->last_audit_date) {
            $last = Carbon::parse($this->last_audit_date)->format('Y-m-d');
        }

        if ($this->next_audit_date) {
            $next = Carbon::parse($this->next_audit_date)->format('Y-m-d');
        }

        if ((isset($last) && (isset($next))) && ($last > $next)) {
            return true;
        }

        return false;
    }


    /**
     * Checks for a category-specific EULA, and if that doesn't exist,
     * checks for a settings level EULA
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v4.0]
     * @return string | false
     */
    public function getEula()
    {

        if (($this->model) && ($this->model->category)) {
            if (($this->model->category->eula_text) && ($this->model->category->use_default_eula === 0)) {
                return Helper::parseEscapedMarkedown($this->model->category->eula_text);
            } elseif ($this->model->category->use_default_eula === 1) {
                return Helper::parseEscapedMarkedown(Setting::getSettings()->default_eula_text);
            } else {

                return false;
            }
        }

        return false;
    }
    public function getComponentCost()
    {
        $cost = 0;
        foreach($this->components as $component) {
            $cost += $component->pivot->assigned_qty*$component->purchase_cost;
        }
        return $cost;
    }

    /**
     * -----------------------------------------------
     * BEGIN MUTATORS
     * -----------------------------------------------
     **/

    /**
     * Make sure the next_audit_date is formatted as Y-m-d.
     *
     * This is kind of dumb and confusing, since we already cast it that way AND it's a date field
     * in the database, but here we are.
     *
     * @param  $value
     * @return void
     */

    protected function nextAuditDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function lastAuditDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    protected function lastCheckout(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    protected function lastCheckin(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null,
        );
    }

    protected function assetEolDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * This sets the requestable to a boolean 0 or 1. This accounts for forms or API calls that
     * explicitly pass the requestable field but it has a null or empty value.
     *
     * This will also correctly parse a 1/0 if "true"/"false" is passed.
     *
     * @param  $value
     * @return void
     */

    protected function requestable(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN),
            set: fn ($value) => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN),
        );
    }


    /**
     * -----------------------------------------------
     * BEGIN QUERY SCOPES
     * -----------------------------------------------
     **/

    /**
     * Run additional, advanced searches.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  array                                 $terms The search terms
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function advancedTextSearch(Builder $query, array $terms)
    {

        /**
         * Assigned user
         */
        $query = $query->leftJoin(
            'users as assets_users', function ($leftJoin) {
                $leftJoin->on('assets_users.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', User::class);
            }
        );

        foreach ($terms as $term) {

            $query = $query
                ->orWhere('assets_users.first_name', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.last_name', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.jobtitle', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.username', 'LIKE', '%'.$term.'%')
                ->orWhere('assets_users.employee_num', 'LIKE', '%'.$term.'%')
                ->orWhereMultipleColumns(
                    [
                    'assets_users.first_name',
                    'assets_users.last_name',
                    ], $term
                );
        }

        /**
         * Assigned location
         */
        $query = $query->leftJoin(
            'locations as assets_locations', function ($leftJoin) {
                $leftJoin->on('assets_locations.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', Location::class);
            }
        );

        foreach ($terms as $term) {

            $query = $query->orWhere('assets_locations.name', 'LIKE', '%'.$term.'%');
        }

        /**
         * Assigned assets
         */
        $query = $query->leftJoin(
            'assets as assigned_assets', function ($leftJoin) {
                $leftJoin->on('assigned_assets.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', self::class);
            }
        );

        foreach ($terms as $term) {
            $query = $query->orWhere('assigned_assets.name', 'LIKE', '%'.$term.'%');

        }

        return $query;
    }


    /**
     * Query builder scope for hardware
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeHardware($query)
    {
        return $query->where('physical', '=', '1');
    }

    /**
     * Query builder scope for pending assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopePending($query)
    {
        return $query->whereHas(
            'assetstatus', function ($query) {
                $query->where('deployable', '=', 0)
                    ->where('pending', '=', 1)
                    ->where('archived', '=', 0);
            }
        );
    }


    /**
     * Query builder scope for searching location
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeAssetsByLocation($query, $location)
    {
        $ids = Location::getLocationHierarchy($location->id);

        return $query->where(function ($query) use ($ids) {
            $query->whereHas('assignedTo', function ($query) use ($ids) {
                $query->where(function ($q) use ($ids) {
                    $q->whereIn('users.location_id', $ids)
                        ->where('assets.assigned_type', '=', User::class);
                })->orWhere(function ($q) use ($ids) {
                    $q->whereIn('locations.id', $ids)
                        ->where('assets.assigned_type', '=', Location::class);
                })->orWhere(function ($q) use ($ids) {
                    $q->whereIn('assets.rtd_location_id', $ids)
                        ->where('assets.assigned_type', '=', self::class);
                });
            })->orWhere(function ($query) use ($ids) {
                $query->whereIn('assets.rtd_location_id', $ids);
                $query->whereNull('assets.assigned_to');
            });
        });
    }


    /**
     * Query builder scope for RTD assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeRTD($query)
    {
        return $query->whereNull('assets.assigned_to')
            ->whereHas(
                'assetstatus', function ($query) {
                        $query->where('deployable', '=', 1)
                            ->where('pending', '=', 0)
                            ->where('archived', '=', 0);
                }
            );
    }

    /**
     * Query builder scope for Undeployable assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeUndeployable($query)
    {
        return $query->whereHas(
            'assetstatus', function ($query) {
                $query->where('deployable', '=', 0)
                    ->where('pending', '=', 0)
                    ->where('archived', '=', 0);
            }
        );
    }

    /**
     * Query builder scope for non-Archived assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeNotArchived($query)
    {
        return $query->whereHas(
            'assetstatus', function ($query) {
                $query->where('archived', '=', 0);
            }
        );
    }

    /**
     * Query builder scope for Assets that are due for auditing, based on the assets.next_audit_date
     * and settings.audit_warning_days.
     *
     * This is/will be used in the artisan command snipeit:upcoming-audits and also
     * for an upcoming API call for retrieving a report on assets that will need to be audited.
     *
     * Due for audit soon:
     * next_audit_date greater than or equal to now (must be in the future)
     * and (next_audit_date - threshold days) <= now ()
     *
     * Example:
     * next_audit_date = May 4, 2025
     * threshold for alerts = 30 days
     * now = May 4, 2019
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v4.6.16
     * @param  Setting $settings
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDueForAudit($query, $settings)
    {
        $interval = (int) $settings->audit_warning_days ?? 0;
        $today = Carbon::now();
        $interval_date = $today->copy()->addDays($interval)->format('Y-m-d');

        return $query->whereNotNull('assets.next_audit_date')
            ->whereBetween('assets.next_audit_date', [$today->format('Y-m-d'), $interval_date])
            ->where('assets.archived', '=', 0)
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are OVERDUE for auditing, based on the assets.next_audit_date
     * and settings.audit_warning_days. It checks to see if assets.next audit_date is before now
     *
     * This is/will be used in the artisan command snipeit:upcoming-audits and also
     * for an upcoming API call for retrieving a report on overdue assets.
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v4.6.16
     * @param  Setting $settings
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeOverdueForAudit($query)
    {
        return $query->whereNotNull('assets.next_audit_date')
            ->where('assets.next_audit_date', '<', Carbon::now()->format('Y-m-d'))
            ->where('assets.archived', '=', 0)
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are due for auditing OR overdue, based on the assets.next_audit_date
     * and settings.audit_warning_days.
     *
     * This is/will be used in the artisan command snipeit:upcoming-audits and also
     * for an upcoming API call for retrieving a report on assets that will need to be audited.
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v4.6.16
     * @param  Setting $settings
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDueOrOverdueForAudit($query, $settings)
    {

        return $query->where(
            function ($query) {
                $query->OverdueForAudit();
            }
        )->orWhere(
            function ($query) use ($settings) {
                $query->DueForAudit($settings);
            }
        );
    }


    /**
     * Query builder scope for Assets that are DUE for checkin, based on the assets.expected_checkin
     * and settings.audit_warning_days. It checks to see if assets.expected_checkin is now
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v6.4.0
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDueForCheckin($query, $settings)
    {
        $interval = (int) $settings->due_checkin_days ?? 0;
        $today = Carbon::now();
        $interval_date = $today->copy()->addDays($interval)->format('Y-m-d');

        return $query->whereNotNull('assets.expected_checkin')
            ->whereBetween('assets.expected_checkin', [$today->format('Y-m-d'), $interval_date])
            ->where('assets.archived', '=', 0)
            ->whereNotNull('assets.assigned_to')
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are overdue for checkin OR overdue
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v6.4.0
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOverdueForCheckin($query)
    {
        return $query->whereNotNull('assets.expected_checkin')
            ->where('assets.expected_checkin', '<', Carbon::now()->format('Y-m-d'))
            ->where('assets.archived', '=', 0)
            ->whereNotNull('assets.assigned_to')
            ->NotArchived();
    }

    /**
     * Query builder scope for Assets that are due for checkin OR overdue
     *
     * @author A. Gianotto <snipe@snipe.net>
     * @since  v6.4.0
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeDueOrOverdueForCheckin($query, $settings)
    {
        return $query->where(
            function ($query) {
                $query->OverdueForCheckin();
            }
        )->orWhere(
            function ($query) use ($settings) {
                $query->DueForCheckin($settings);
            }
        );
    }


    /**
     * Query builder scope for Archived assets counting
     *
     * This is primarily used for the tab counters so that IF the admin
     * has chosen to not display archived assets in their regular lists
     * and views, it will return the correct number.
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeAssetsForShow($query)
    {
        $settings = Setting::getSettings();

        if (! $settings || $settings->show_archived_in_list != 1) {
            return $query->whereHas(
                'assetstatus', function ($query) {
                    $query->where('archived', '=', 0);
                }
            );
        }

        return $query;
    }

    /**
     * Query builder scope for Archived assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeArchived($query)
    {
        return $query->whereHas(
            'assetstatus', function ($query) {
                $query->where('deployable', '=', 0)
                    ->where('pending', '=', 0)
                    ->where('archived', '=', 1);
            }
        );
    }

    /**
     * Query builder scope for Deployed assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeDeployed($query)
    {
        return $query->where('assigned_to', '>', '0');
    }

    /**
     * Query builder scope for Requestable assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */

    public function scopeRequestableAssets($query): Builder
    {
        $table = $query->getModel()->getTable();

        return Company::scopeCompanyables($query->where($table.'.requestable', '=', 1))
        ->whereHas(
            'assetstatus', function ($query) {
                $query->where(
                    function ($query) {
                        $query->where('deployable', '=', 1)
                            ->where('archived', '=', 0); // you definitely can't request something that's archived
                    }
                )->orWhere('pending', '=', 1); // we've decided that even though an asset may be 'pending', you can still request it
            }
        );
    }


    /**
     * scopeInModelList
     * Get all assets in the provided listing of model ids
     *
     * @param $query
     * @param array $modelIdListing
     *
     * @return  mixed
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     * @version v1.0
     */
    public function scopeInModelList($query, array $modelIdListing)
    {
        return $query->whereIn('assets.model_id', $modelIdListing);
    }

    /**
     * Query builder scope to get not-yet-accepted assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeNotYetAccepted($query)
    {
        return $query->where('accepted', '=', 'pending');
    }

    /**
     * Query builder scope to get rejected assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeRejected($query)
    {
        return $query->where('accepted', '=', 'rejected');
    }


    /**
     * Query builder scope to get accepted assets
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeAccepted($query)
    {
        return $query->where('accepted', '=', 'accepted');
    }

    /**
     * Query builder scope to search on text for complex Bootstrap Tables API.
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $search Search term
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeAssignedSearch($query, $search)
    {
        $search = explode(' OR ', $search);

        return $query->leftJoin(
            'users as assets_users', function ($leftJoin) {
                $leftJoin->on('assets_users.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', User::class);
            }
        )->leftJoin(
            'locations as assets_locations', function ($leftJoin) {
                    $leftJoin->on('assets_locations.id', '=', 'assets.assigned_to')
                        ->where('assets.assigned_type', '=', Location::class);
            }
        )->leftJoin(
            'assets as assigned_assets', function ($leftJoin) {
                    $leftJoin->on('assigned_assets.id', '=', 'assets.assigned_to')
                        ->where('assets.assigned_type', '=', self::class);
            }
        )->where(
            function ($query) use ($search) {
                foreach ($search as $search) {
                    $query->whereHas(
                        'model', function ($query) use ($search) {
                            $query->whereHas(
                                'category', function ($query) use ($search) {
                                    $query->where(
                                        function ($query) use ($search) {
                                            $query->where('categories.name', 'LIKE', '%'.$search.'%')
                                                ->orWhere('models.name', 'LIKE', '%'.$search.'%')
                                                ->orWhere('models.model_number', 'LIKE', '%'.$search.'%');
                                        }
                                    );
                                }
                            );
                        }
                    )->orWhereHas(
                        'model', function ($query) use ($search) {
                            $query->whereHas(
                                'manufacturer', function ($query) use ($search) {
                                    $query->where(
                                        function ($query) use ($search) {
                                            $query->where('manufacturers.name', 'LIKE', '%'.$search.'%');
                                        }
                                    );
                                }
                            );
                        }
                    )->orWhere(
                        function ($query) use ($search) {
                            $query->where('assets_users.first_name', 'LIKE', '%'.$search.'%')
                                ->orWhere('assets_users.last_name', 'LIKE', '%'.$search.'%')
                                ->orWhere('assets_users.username', 'LIKE', '%'.$search.'%')
                                ->orWhere('assets_users.jobtitle', 'LIKE', '%'.$search.'%')
                                ->orWhereMultipleColumns(
                                    [
                                    'assets_users.first_name',
                                    'assets_users.last_name',
                                    'assets_users.jobtitle',
                                    ], $search
                                )
                                ->orWhere('assets_locations.name', 'LIKE', '%'.$search.'%')
                                ->orWhere('assigned_assets.name', 'LIKE', '%'.$search.'%');
                        }
                    )->orWhere('assets.name', 'LIKE', '%'.$search.'%')
                        ->orWhere('assets.asset_tag', 'LIKE', '%'.$search.'%')
                        ->orWhere('assets.serial', 'LIKE', '%'.$search.'%')
                        ->orWhere('assets.order_number', 'LIKE', '%'.$search.'%')
                        ->orWhere('assets.notes', 'LIKE', '%'.$search.'%');
                }

            }
        )->withTrashed()->whereNull('assets.deleted_at'); //workaround for laravel bug
    }

    /**
     * Query builder scope to search the department ID of users assigned to assets
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     * @since  [v5.0]
     * @return string | false
     *
     * @return \Illuminate\Database\Query\Builder Modified query builder
     */
    public function scopeCheckedOutToTargetInDepartment($query, $search)
    {
        return $query->leftJoin(
            'users as assets_dept_users', function ($leftJoin) {
                $leftJoin->on('assets_dept_users.id', '=', 'assets.assigned_to')
                    ->where('assets.assigned_type', '=', User::class);
            }
        )->where(
            function ($query) use ($search) {
                    $query->whereIn('assets_dept_users.department_id', $search);

            }
        )->withTrashed()->whereNull('assets.deleted_at'); //workaround for laravel bug
    }



    /**
     * Query builder scope to search on text filters for complex Bootstrap Tables API
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $filter JSON array of search keys and terms
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByFilter($query, $filter)
    {
        return $query->where(
            function ($query) use ($filter) {
                foreach ($filter as $key => $search_val) {

                    $fieldname = str_replace('custom_fields.', '', $key);

                    if ($fieldname == 'asset_tag') {
                        $query->where('assets.asset_tag', 'LIKE', '%'.$search_val.'%');
                    }

                    if ($fieldname == 'name') {
                        $query->where('assets.name', 'LIKE', '%'.$search_val.'%');
                    }


                    if ($fieldname =='serial') {
                        $query->where('assets.serial', 'LIKE', '%'.$search_val.'%');
                    }

                    if ($fieldname == 'purchase_date') {
                        $query->where('assets.purchase_date', 'LIKE', '%'.$search_val.'%');
                    }

                    if ($fieldname == 'purchase_cost') {
                        $query->where('assets.purchase_cost', 'LIKE', '%'.$search_val.'%');
                    }

                    if ($fieldname == 'notes') {
                        $query->where('assets.notes', 'LIKE', '%'.$search_val.'%');
                    }

                    if ($fieldname == 'order_number') {
                        $query->where('assets.order_number', 'LIKE', '%'.$search_val.'%');
                    }

                    if ($fieldname == 'status_label') {
                        $query->whereHas(
                            'assetstatus', function ($query) use ($search_val) {
                                $query->where('status_labels.name', 'LIKE', '%'.$search_val.'%');
                            }
                        );
                    }

                    if ($fieldname == 'location') {
                        $query->whereHas(
                            'location', function ($query) use ($search_val) {
                                $query->where('locations.name', 'LIKE', '%'.$search_val.'%');
                            }
                        );
                    }

                    if ($fieldname == 'rtd_location') {
                        $query->whereHas(
                            'defaultLoc', function ($query) use ($search_val) {
                                $query->where('locations.name', 'LIKE', '%'.$search_val.'%');
                            }
                        );
                    }

                    if ($fieldname =='assigned_to') {
                        $query->whereHasMorph(
                            'assignedTo', [User::class], function ($query) use ($search_val) {
                                $query->where(
                                    function ($query) use ($search_val) {
                                        $query->where('users.first_name', 'LIKE', '%'.$search_val.'%')
                                            ->orWhere('users.last_name', 'LIKE', '%'.$search_val.'%');
                                    }
                                );
                            }
                        );
                    }


                    if ($fieldname == 'manufacturer') {
                        $query->whereHas(
                            'model', function ($query) use ($search_val) {
                                $query->whereHas(
                                    'manufacturer', function ($query) use ($search_val) {
                                        $query->where(
                                            function ($query) use ($search_val) {
                                                $query->where('manufacturers.name', 'LIKE', '%'.$search_val.'%');
                                            }
                                        );
                                    }
                                );
                            }
                        );
                    }

                    if ($fieldname == 'category') {
                        $query->whereHas(
                            'model', function ($query) use ($search_val) {
                                $query->whereHas(
                                    'category', function ($query) use ($search_val) {
                                        $query->where(
                                            function ($query) use ($search_val) {
                                                $query->where('categories.name', 'LIKE', '%'.$search_val.'%')
                                                    ->orWhere('models.name', 'LIKE', '%'.$search_val.'%')
                                                    ->orWhere('models.model_number', 'LIKE', '%'.$search_val.'%');
                                            }
                                        );
                                    }
                                );
                            }
                        );
                    }

                    if ($fieldname == 'model') {
                        $query->where(
                            function ($query) use ($search_val) {
                                $query->whereHas(
                                    'model', function ($query) use ($search_val) {
                                        $query->where('models.name', 'LIKE', '%'.$search_val.'%');
                                    }
                                );
                            }
                        );
                    }

                    if ($fieldname == 'model_number') {
                        $query->where(
                            function ($query) use ($search_val) {
                                $query->whereHas(
                                    'model', function ($query) use ($search_val) {
                                        $query->where('models.model_number', 'LIKE', '%'.$search_val.'%');
                                    }
                                );
                            }
                        );
                    }


                    if ($fieldname == 'company') {
                        $query->where(
                            function ($query) use ($search_val) {
                                $query->whereHas(
                                    'company', function ($query) use ($search_val) {
                                        $query->where('companies.name', 'LIKE', '%'.$search_val.'%');
                                    }
                                );
                            }
                        );
                    }

                    if ($fieldname == 'supplier') {
                        $query->where(
                            function ($query) use ($search_val) {
                                $query->whereHas(
                                    'supplier', function ($query) use ($search_val) {
                                        $query->where('suppliers.name', 'LIKE', '%'.$search_val.'%');
                                    }
                                );
                            }
                        );
                    }


                    /**
                     * THIS CLUNKY BIT IS VERY IMPORTANT
                     *
                     * Although inelegant, this section matters a lot when querying against fields that do not
                     * exist on the asset table. There's probably a better way to do this moving forward, for
                     * example using the Schema:: methods to determine whether or not a column actually exists,
                     * or even just using the $searchableRelations variable earlier in this file.
                     *
                     * In short, this set of statements tells the query builder to ONLY query against an
                     * actual field that's being passed if it doesn't meet known relational fields. This
                     * allows us to query custom fields directly in the assets table
                     * (regardless of their name) and *skip* any fields that we already know can only be
                     * searched through relational searches that we do earlier in this method.
                     *
                     * For example, we do not store "location" as a field on the assets table, we store
                     * that relationship through location_id on the assets table, therefore querying
                     * assets.location would fail, as that field doesn't exist -- plus we're already searching
                     * against those relationships earlier in this method.
                     *
                     * - snipe
                     */

                    if (($fieldname!='category') && ($fieldname!='model_number') && ($fieldname!='rtd_location') && ($fieldname!='location') && ($fieldname!='supplier')
                        && ($fieldname!='status_label') && ($fieldname!='assigned_to') && ($fieldname!='model') && ($fieldname!='company') && ($fieldname!='manufacturer')
                    ) {
                        $query->where('assets.'.$fieldname, 'LIKE', '%' . $search_val . '%');
                    }


                }


            }
        );

    }


    /**
     * Query builder scope to order on model
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderModels($query, $order)
    {
        return $query->join('models as asset_models', 'assets.model_id', '=', 'asset_models.id')->orderBy('asset_models.name', $order);
    }

    /**
     * Query builder scope to order on model number
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderModelNumber($query, $order)
    {
        return $query->leftJoin('models as model_number_sort', 'assets.model_id', '=', 'model_number_sort.id')->orderBy('model_number_sort.model_number', $order);
    }


    /**
     * Query builder scope to order on created_by name
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderByCreatedByName($query, $order)
    {
        return $query->leftJoin('users as admin_sort', 'assets.created_by', '=', 'admin_sort.id')->select('assets.*')->orderBy('admin_sort.first_name', $order)->orderBy('admin_sort.last_name', $order);
    }


    /**
     * Query builder scope to order on assigned user
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderAssigned($query, $order)
    {
        return $query->leftJoin('users as users_sort', 'assets.assigned_to', '=', 'users_sort.id')->select('assets.*')->orderBy('users_sort.first_name', $order)->orderBy('users_sort.last_name', $order);
    }

    /**
     * Query builder scope to order on status
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderStatus($query, $order)
    {
        return $query->join('status_labels as status_sort', 'assets.status_id', '=', 'status_sort.id')->orderBy('status_sort.name', $order);
    }

    /**
     * Query builder scope to order on company
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderCompany($query, $order)
    {
        return $query->leftJoin('companies as company_sort', 'assets.company_id', '=', 'company_sort.id')->orderBy('company_sort.name', $order);
    }


    /**
     * Query builder scope to return results of a category
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeInCategory($query, $category_id)
    {
        return $query->join('models as category_models', 'assets.model_id', '=', 'category_models.id')
            ->join('categories', 'category_models.category_id', '=', 'categories.id')
            ->whereIn('category_models.category_id', (!is_array($category_id) ? explode(',', $category_id): $category_id));
            //->whereIn('category_models.category_id', $category_id);
    }

    /**
     * Query builder scope to return results of a manufacturer
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByManufacturer($query, $manufacturer_id)
    {
        return $query->join('models', 'assets.model_id', '=', 'models.id')
            ->join('manufacturers', 'models.manufacturer_id', '=', 'manufacturers.id')->whereIn('models.manufacturer_id', (!is_array($manufacturer_id) ? explode(',', $manufacturer_id): $manufacturer_id));
    }



    /**
     * Query builder scope to order on category
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderCategory($query, $order)
    {
        return $query->join('models as order_model_category', 'assets.model_id', '=', 'order_model_category.id')
            ->join('categories as category_order', 'order_model_category.category_id', '=', 'category_order.id')
            ->orderBy('category_order.name', $order);
    }


    /**
     * Query builder scope to order on manufacturer
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderManufacturer($query, $order)
    {
        return $query->join('models as order_asset_model', 'assets.model_id', '=', 'order_asset_model.id')
            ->leftjoin('manufacturers as manufacturer_order', 'order_asset_model.manufacturer_id', '=', 'manufacturer_order.id')
            ->orderBy('manufacturer_order.name', $order);
    }

    /**
     * Query builder scope to order on location
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderLocation($query, $order)
    {
        return $query->leftJoin('locations as asset_locations', 'asset_locations.id', '=', 'assets.location_id')->orderBy('asset_locations.name', $order);
    }

    /**
     * Query builder scope to order on default
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderRtdLocation($query, $order)
    {
        return $query->leftJoin('locations as rtd_asset_locations', 'rtd_asset_locations.id', '=', 'assets.rtd_location_id')->orderBy('rtd_asset_locations.name', $order);
    }


    /**
     * Query builder scope to order on supplier name
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderSupplier($query, $order)
    {
        return $query->leftJoin('suppliers as suppliers_assets', 'assets.supplier_id', '=', 'suppliers_assets.id')->orderBy('suppliers_assets.name', $order);
    }

    /**
     * Query builder scope to order on supplier name
     *
     * @param \Illuminate\Database\Query\Builder $query Query builder instance
     * @param text                               $order Order
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeOrderByJobTitle($query, $order)
    {
        return $query->leftJoin('users as users_sort', 'assets.assigned_to', '=', 'users_sort.id')->select('assets.*')->orderBy('users_sort.jobtitle', $order);
    }

    /**
     * Query builder scope to search on location ID
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $search Search term
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByLocationId($query, $search)
    {
        $ids = Location::getLocationHierarchy($search);

        return $query->where(function ($query) use ($ids) {
            $query->whereHas('location', function ($query) use ($ids) {
                $query->whereIn('locations.id', $ids);
            });
        });
    }


    /**
     * Query builder scope to search on depreciation name
     *
     * @param \Illuminate\Database\Query\Builder $query  Query builder instance
     * @param text                               $search Search term
     *
     * @return \Illuminate\Database\Query\Builder          Modified query builder
     */
    public function scopeByDepreciationId($query, $search)
    {
        return $query->join('models', 'assets.model_id', '=', 'models.id')
            ->join('depreciations', 'models.depreciation_id', '=', 'depreciations.id')->where('models.depreciation_id', '=', $search);

    }


    /**
     * Treat assets marked for internal use (BYOD flag) as not sellable
     * regardless of the stored is_sellable value.
     */
    protected function isSellable(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if (!empty($this->attributes['byod']) && (bool)$this->attributes['byod'] === true) {
                    return false;
                }
                return (bool) $value;
            }
        );
    }

}



