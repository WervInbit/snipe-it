<?php

namespace App\Http\Requests;

use App\Http\Requests\Traits\MayContainCustomFields;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\Setting;
use Illuminate\Support\Facades\Gate;
use App\Rules\AssetCannotBeCheckedOutToNondeployableStatus;
use Illuminate\Validation\Rule;
use App\Models\Statuslabel;
use App\Rules\UserCanSelectStatusLabel;

class StoreAssetRequest extends ImageUploadRequest
{
    use MayContainCustomFields;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return Gate::allows('create', Asset::class);
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseCompositeModelSelection();
        // Guard against users passing in an array for company_id instead of an integer.
        // If the company_id is not an integer then we simply use what was
        // provided to be caught by model level validation later.
        // The use of is_numeric accounts for 1 and '1'.
        $idForCurrentUser = is_numeric($this->company_id)
            ? Company::getIdForCurrentUser($this->company_id)
            : $this->company_id;

        $this->merge([
            'asset_tag' => $this->asset_tag,
            'company_id' => $idForCurrentUser,
        ]);
        parent::prepareForValidation();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        $modelRules = (new Asset())->getRules();

        $modelId = $this->input('model_id');
        $model = $modelId
            ? AssetModel::with(['modelNumbers' => function ($query) {
                $query->active()->orderBy('code');
            }])->find((int) $modelId)
            : null;
        $availableModelNumbers = $model?->modelNumbers ?? collect();

        if (Setting::getSettings()->digit_separator === '1.234,56' && is_string($this->input('purchase_cost'))) {
            // If purchase_cost was submitted as a string with a comma separator
            // then we need to ignore the normal numeric rules.
            // Since the original rules still live on the model they will be run
            // right before saving (and after purchase_cost has been
            // converted to a float via setPurchaseCostAttribute).
            $modelRules = $this->removeNumericRulesFromPurchaseCost($modelRules);
        }

        if ($this->shouldAllowDuplicateSerial()) {
            $modelRules['serial'] = $this->stripSerialUniqueness($modelRules['serial'] ?? []);
        }

        $modelRules['quality_grade'] = [
            Rule::prohibitedIf(!Gate::allows('updateQualityGrade', Asset::class)),
            'nullable',
            Rule::in(array_keys(Asset::qualityGradeOptions())),
        ];

        $requireModelNumber = $availableModelNumbers->isNotEmpty();

        $modelNumberRules = $modelId
            ? array_filter([
                $requireModelNumber ? 'required' : 'nullable',
                'integer',
                Rule::exists('model_numbers', 'id')->where(function ($query) use ($modelId) {
                    $query->where('model_id', (int) $modelId)
                        ->whereNull('deprecated_at');
                }),
            ])
            : ['nullable'];

        return array_merge(
            $modelRules,
            [
                'model_number_id' => $modelNumberRules,
                'status_id' => [new AssetCannotBeCheckedOutToNondeployableStatus(), new UserCanSelectStatusLabel()],
                'attribute_overrides' => ['nullable', 'array'],
                'attribute_overrides.*' => ['nullable'],
                'status_change_note' => [
                    Rule::requiredIf((bool) Statuslabel::find($this->input('status_id'))?->requires_note),
                    'nullable',
                    'string',
                    'max:65535',
                ],
                'legacy_profile_ids' => [
                    Rule::prohibitedIf(!Gate::allows('tests.manage_legacy_evidence')),
                    'nullable',
                    'array',
                    'max:100',
                ],
                'legacy_profile_ids.*' => [
                    'integer',
                    'distinct:strict',
                    'exists:workflow_profiles,id',
                ],
                'legacy_profile_item_ids' => ['missing'],
                'legacy_source_note' => [
                    Rule::prohibitedIf(!Gate::allows('tests.manage_legacy_evidence')),
                    Rule::prohibitedIf(!$this->filled('legacy_profile_ids')),
                    'nullable',
                    'string',
                    'max:2000',
                ],
                'legacy_source_tested_at' => [
                    Rule::prohibitedIf(!Gate::allows('tests.manage_legacy_evidence')),
                    Rule::prohibitedIf(!$this->filled('legacy_profile_ids')),
                    'nullable',
                    'date',
                    'before_or_equal:today',
                ],
                ...array_fill_keys(Asset::LEGACY_READ_ONLY_FIELDS, ['missing']),
            ],
            parent::rules(),
        );
    }

    private function shouldAllowDuplicateSerial(): bool
    {
        if (!(bool) (Setting::getSettings()?->unique_serial ?? false)) {
            return true;
        }

        if ($this->boolean('allow_duplicate_serial')) {
            return true;
        }

        $flags = (array) $this->input('allow_duplicate_serials', []);
        foreach ($flags as $flag) {
            if (filter_var($flag, FILTER_VALIDATE_BOOLEAN)) {
                return true;
            }
        }

        return false;
    }

    private function stripSerialUniqueness(array|string $rules): array
    {
        $rulesArray = is_array($rules) ? $rules : explode('|', $rules);

        return array_values(array_filter($rulesArray, function ($rule) {
            return !str_starts_with((string) $rule, 'unique_undeleted:assets,serial');
        }));
    }

    private function removeNumericRulesFromPurchaseCost(array $rules): array
    {
        $purchaseCost = $rules['purchase_cost'];

        // If rule is in "|" format then turn it into an array
        if (is_string($purchaseCost)) {
            $purchaseCost = explode('|', $purchaseCost);
        }

        $rules['purchase_cost'] = array_filter($purchaseCost, function ($rule) {
            return $rule !== 'numeric' && $rule !== 'gte:0';
        });

        return $rules;
    }

    private function normaliseCompositeModelSelection(): void
    {
        $composite = $this->input('model_id_selector');

        if (!$composite) {
            return;
        }

        $modelId = null;
        $modelNumberId = null;

        if (is_numeric($composite)) {
            $modelId = (int) $composite;
        } elseif (is_string($composite) && str_contains($composite, ':')) {
            [$rawModel, $rawNumber] = array_pad(explode(':', $composite, 2), 2, null);
            if ($rawModel !== null && $rawModel !== '') {
                $modelId = (int) $rawModel;
            }
            if ($rawNumber !== null && $rawNumber !== '') {
                $modelNumberId = (int) $rawNumber;
            }
        }

        $payload = [];

        if ($modelId !== null) {
            $payload['model_id'] = $modelId;
        }

        if ($modelNumberId !== null) {
            $payload['model_number_id'] = $modelNumberId;
        }

        if (!empty($payload)) {
            $this->merge($payload);
        }
    }
}
