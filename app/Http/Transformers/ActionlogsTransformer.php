<?php
namespace App\Http\Transformers;

use App\Helpers\Helper;
use App\Helpers\StorageHelper;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\CustomField;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\Company;
use App\Models\Supplier;
use App\Models\Location;
use App\Models\AssetModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ActionlogsTransformer
{
    private const CHANGED_INFO_LOOKUPS = [
        'rtd_location_id' => ['cache' => 'location', 'model' => Location::class, 'with_trashed' => true],
        'location_id' => ['cache' => 'location', 'model' => Location::class, 'with_trashed' => true],
        'supplier_id' => ['cache' => 'supplier', 'model' => Supplier::class, 'with_trashed' => true],
        'model_id' => ['cache' => 'model', 'model' => AssetModel::class, 'with_trashed' => true],
        'status_id' => ['cache' => 'status', 'model' => Statuslabel::class, 'with_trashed' => true],
        'company_id' => ['cache' => 'company', 'model' => Company::class, 'with_trashed' => false],
    ];

    private array $changedInfoNameCache = [];

    public function transformActionlogs (Collection $actionlogs, $total)
    {
        $array = array();
        $settings = Setting::getSettings();
        $this->changedInfoNameCache = [];
        $this->preloadChangedInfoLookups($actionlogs);
        foreach ($actionlogs as $actionlog) {
            $array[] = $this->transformActionlog($actionlog, $settings);
        }
        return (new DatatablesTransformer)->transformDatatables($array, $total);
    }

    private function clean_field($value)
    {
        // This object stuff is weird, and is used to make up for the fact that
        // older data can get strangely formatted if an asset existed,
        // then a new custom field is added, and the asset is saved again.
        // It can result in funnily-formatted strings like:
        //
        // {"_snipeit_right_sized_fault_tolerant_localareanetwo_1":
        // {"old":null,"new":{"value":"1579490695972","_snipeit_new_field_2":2,"_snipeit_new_field_3":"Monday, 20 January 2020 2:24:55 PM"}}
        // so we have to walk down that next level
        if(is_object($value) && isset($value->value)) {
            return $this->clean_field($value->value);
        }
        return is_scalar($value) || is_null($value) ? e($value) : e(json_encode($value));
    }

    public function transformActionlog (Actionlog $actionlog, $settings = null)
    {
        $icon = $actionlog->present()->icon();

        static $custom_fields = false;

        if ($actionlog->filename!='') {
            $icon =  Helper::filetype_icon($actionlog->filename);
        }

        // This is necessary since we can't escape special characters within a JSON object
        if (($actionlog->log_meta) && ($actionlog->log_meta!='')) {
            $meta_array = json_decode($actionlog->log_meta);

            $clean_meta = [];

            if ($meta_array) {

                foreach ($meta_array as $fieldname => $fieldata) {

                    $clean_meta[$fieldname]['old'] = $this->clean_field($fieldata->old);
                    $clean_meta[$fieldname]['new'] = $this->clean_field($fieldata->new);

                    // this is a custom field
                    if (str_starts_with($fieldname, '_snipeit_')) {
                        if ($custom_fields === false) {
                            $custom_fields = CustomField::all();
                        }

                        foreach ($custom_fields as $custom_field) {

                            if ($custom_field->db_column == $fieldname) {

                                if ($custom_field->field_encrypted == '1')  {

                                    // Unset these fields. We need to decrypt them, since even if the decrypted value
                                    // didn't change, their value in the DB will, so we have to compare the unencrypted version
                                    // to see if the values actually did change
                                    unset($clean_meta[$fieldname]);
                                    unset($clean_meta[$fieldname]);

                                    $enc_old = '';
                                    $enc_new = '';

                                    if ($this->clean_field($fieldata->old!='')) {
                                        try {
                                            $enc_old = Crypt::decryptString($this->clean_field($fieldata->old));
                                        } catch (\Exception $e) {
                                            Log::debug('Could not decrypt old field value - maybe the key changed?');
                                        }
                                    }

                                    if ($this->clean_field($fieldata->new!='')) {
                                        try {
                                            $enc_new = Crypt::decryptString($this->clean_field($fieldata->new));
                                        } catch (\Exception $e) {
                                            Log::debug('Could not decrypt new field value - maybe the key changed?');
                                        }
                                    }

                                    if ($enc_old != $enc_new) {
                                        $clean_meta[$fieldname]['old'] = "************";
                                        $clean_meta[$fieldname]['new'] = "************";

                                        // Display the changes if the user is an admin or superadmin
                                        if (Gate::allows('admin')) {
                                            $clean_meta[$fieldname]['old'] = ($enc_old) ? unserialize($enc_old, ['allowed_classes' => false]) : '';
                                            $clean_meta[$fieldname]['new'] = ($enc_new) ? unserialize($enc_new, ['allowed_classes' => false]) : '';
                                        }

                                    }


                                }

                            }

                        }
                    }

                }

            }
            $clean_meta= $this->changedInfo($clean_meta);
        }


        $array = [
            'id'          => (int) $actionlog->id,
            'icon'          => $icon,
            'file' => ($actionlog->filename!='')
                ?
                [
                    'url' => $actionlog->uploads_file_url(),
                    'filename' => $actionlog->filename,
                    'inlineable' => StorageHelper::allowSafeInline($actionlog->uploads_file_url()),
                    'exists_on_disk' => Storage::exists($actionlog->uploads_file_path()) ? true : false,
                ] : null,

            'item' => ($actionlog->item) ? [
                'id' => (int) $actionlog->item->id,
                'name' => ($actionlog->itemType()=='user') ? e($actionlog->item->getFullNameAttribute()) : e($actionlog->item->getDisplayNameAttribute()),
                'type' => e($actionlog->itemType()),
                'serial' =>e($actionlog->item->serial) ? e($actionlog->item->serial) : null
            ] : null,
            'location' => ($actionlog->location) ? [
                'id' => (int) $actionlog->location->id,
                'name' => e($actionlog->location->name),
            ] : null,
            'created_at'    => Helper::getFormattedDateObject($actionlog->created_at, 'datetime'),
            'updated_at'    => Helper::getFormattedDateObject($actionlog->updated_at, 'datetime'),
            'next_audit_date' => ($actionlog->itemType()=='asset') ? Helper::getFormattedDateObject($actionlog->calcNextAuditDate(null, $actionlog->item), 'date'): null,
            'days_to_next_audit' => $actionlog->daysUntilNextAudit($settings->audit_interval, $actionlog->item),
            'action_type'   => $actionlog->present()->actionType(),
            'admin' => ($actionlog->adminuser) ? [
                'id' => (int) $actionlog->adminuser->id,
                'name' => e($actionlog->adminuser->getFullNameAttribute()),
                'first_name'=> e($actionlog->adminuser->first_name),
                'last_name'=> e($actionlog->adminuser->last_name)
            ] : null,
            'created_by' => ($actionlog->adminuser) ? [
                'id' => (int) $actionlog->adminuser->id,
                'name' => e($actionlog->adminuser->getFullNameAttribute()),
                'first_name'=> e($actionlog->adminuser->first_name),
                'last_name'=> e($actionlog->adminuser->last_name)
            ] : null,
            'target' => ($actionlog->target) ? [
                'id' => (int) $actionlog->target->id,
                'name' => ($actionlog->targetType()=='user') ? e($actionlog->target->getFullNameAttribute()) : e($actionlog->target->getDisplayNameAttribute()),
                'type' => e($actionlog->targetType()),
            ] : null,

            'note'          => ($actionlog->note) ? Helper::parseEscapedMarkedownInline($actionlog->note): null,
            'signature_file'   => ($actionlog->accept_signature) ? route('log.signature.view', ['filename' => $actionlog->accept_signature ]) : null,
            'log_meta'          => ((isset($clean_meta)) && (is_array($clean_meta))) ? $clean_meta: null,
            'remote_ip' => e($actionlog->remote_ip) ?? null,
            'user_agent' => e($actionlog->user_agent) ?? null,
            'action_source'          => ($actionlog->action_source) ??  null,
            'action_date'   => ($actionlog->action_date) ? Helper::getFormattedDateObject($actionlog->action_date, 'datetime'): Helper::getFormattedDateObject($actionlog->created_at, 'datetime'),
        ];

//        Log::info("Clean Meta is: ".print_r($clean_meta,true));
        //dd($array);

        return $array;
    }



    public function transformCheckedoutActionlog (Collection $accessories_checkout, $total)
    {

        $array = array();
        foreach ($accessories_checkout as $user) {
            $array[] = (new UsersTransformer)->transformUser($user);
        }
        return (new DatatablesTransformer)->transformDatatables($array, $total);
    }
    /**
     * This takes the ids of the changed attributes and returns the names instead for the history view of an Asset
     *
     * @param  array $clean_meta
     * @return array
     */

    public function changedInfo(array $clean_meta)
    {
        if(array_key_exists('rtd_location_id',$clean_meta)) {

            $oldRtd = $this->resolveChangedInfoName('rtd_location_id', $clean_meta['rtd_location_id']['old']);
            $oldRtdName = $oldRtd !== null ? e($oldRtd) : trans('general.deleted');

            $newRtd = $this->resolveChangedInfoName('rtd_location_id', $clean_meta['rtd_location_id']['new']);
            $newRtdName = $newRtd !== null ? e($newRtd) : trans('general.deleted');

            $clean_meta['rtd_location_id']['old'] = $clean_meta['rtd_location_id']['old'] ? "[id: ".$clean_meta['rtd_location_id']['old']."] ". $oldRtdName : '';
            $clean_meta['rtd_location_id']['new'] = $clean_meta['rtd_location_id']['new'] ? "[id: ".$clean_meta['rtd_location_id']['new']."] ". $newRtdName : '';
            $clean_meta[trans('admin/hardware/form.default_location')] = $clean_meta['rtd_location_id'];
            unset($clean_meta['rtd_location_id']);
        }


        if (array_key_exists('location_id', $clean_meta)) {

            $oldLocation = $this->resolveChangedInfoName('location_id', $clean_meta['location_id']['old']);
            $oldLocationName = $oldLocation !== null ? e($oldLocation) : trans('general.deleted');

            $newLocation = $this->resolveChangedInfoName('location_id', $clean_meta['location_id']['new']);
            $newLocationName = $newLocation !== null ? e($newLocation) : trans('general.deleted');


            $clean_meta['location_id']['old'] = $clean_meta['location_id']['old'] ? "[id: ".$clean_meta['location_id']['old']."] ". $oldLocationName : '';
            $clean_meta['location_id']['new'] = $clean_meta['location_id']['new'] ? "[id: ".$clean_meta['location_id']['new']."] ". $newLocationName : '';
            $clean_meta[trans('admin/locations/message.current_location')] = $clean_meta['location_id'];
            unset($clean_meta['location_id']);
        }

        if(array_key_exists('model_id', $clean_meta)) {

            $oldModel = $this->resolveChangedInfoName('model_id', $clean_meta['model_id']['old']);
            $oldModelName = $oldModel !== null ? e($oldModel) : trans('admin/models/message.deleted');

            $newModel = $this->resolveChangedInfoName('model_id', $clean_meta['model_id']['new']);
            $newModelName = $newModel !== null ? e($newModel) : trans('admin/models/message.deleted');

            $clean_meta['model_id']['old'] = "[id: ".$clean_meta['model_id']['old']."] ".$oldModelName;
            $clean_meta['model_id']['new'] = "[id: ".$clean_meta['model_id']['new']."] ".$newModelName; /** model is required at asset creation */

            $clean_meta[trans('admin/hardware/form.model')] = $clean_meta['model_id'];
            unset($clean_meta['model_id']);
        }
        if(array_key_exists('company_id', $clean_meta)) {

            $oldCompany = $this->resolveChangedInfoName('company_id', $clean_meta['company_id']['old']);
            $oldCompanyName = $oldCompany !== null ? e($oldCompany) : trans('admin/companies/message.deleted');

            $newCompany = $this->resolveChangedInfoName('company_id', $clean_meta['company_id']['new']);
            $newCompanyName = $newCompany !== null ? e($newCompany) : trans('admin/companies/message.deleted');

            $clean_meta['company_id']['old'] = $clean_meta['company_id']['old'] ? "[id: ".$clean_meta['company_id']['old']."] ". $oldCompanyName : trans('general.unassigned');
            $clean_meta['company_id']['new'] = $clean_meta['company_id']['new'] ? "[id: ".$clean_meta['company_id']['new']."] ". $newCompanyName : trans('general.unassigned');
            $clean_meta[trans('general.company')] = $clean_meta['company_id'];
            unset($clean_meta['company_id']);
        }
        if(array_key_exists('supplier_id', $clean_meta)) {

            $oldSupplier = $this->resolveChangedInfoName('supplier_id', $clean_meta['supplier_id']['old']);
            $oldSupplierName = $oldSupplier !== null ? e($oldSupplier) : trans('admin/suppliers/message.deleted');

            $newSupplier = $this->resolveChangedInfoName('supplier_id', $clean_meta['supplier_id']['new']);
            $newSupplierName = $newSupplier !== null ? e($newSupplier) : trans('admin/suppliers/message.deleted');

            $clean_meta['supplier_id']['old'] = $clean_meta['supplier_id']['old'] ? "[id: ".$clean_meta['supplier_id']['old']."] ". $oldSupplierName : trans('general.unassigned');
            $clean_meta['supplier_id']['new'] = $clean_meta['supplier_id']['new'] ? "[id: ".$clean_meta['supplier_id']['new']."] ". $newSupplierName : trans('general.unassigned');
            $clean_meta[trans('general.supplier')] = $clean_meta['supplier_id'];
            unset($clean_meta['supplier_id']);
        }
        if(array_key_exists('status_id', $clean_meta)) {

            $oldStatus = $this->resolveChangedInfoName('status_id', $clean_meta['status_id']['old']);
            $oldStatusName = $oldStatus !== null ? e($oldStatus) : trans('admin/statuslabels/message.deleted_label');

            $newStatus = $this->resolveChangedInfoName('status_id', $clean_meta['status_id']['new']);
            $newStatusName = $newStatus !== null ? e($newStatus) : trans('admin/statuslabels/message.deleted_label');

            $clean_meta['status_id']['old'] = $clean_meta['status_id']['old'] ? "[id: ".$clean_meta['status_id']['old']."] ". $oldStatusName : trans('general.unassigned');
            $clean_meta['status_id']['new'] = $clean_meta['status_id']['new'] ? "[id: ".$clean_meta['status_id']['new']."] ". $newStatusName : trans('general.unassigned');
            $clean_meta[trans('general.status_label')] = $clean_meta['status_id'];
            unset($clean_meta['status_id']);
        }
        if(array_key_exists('asset_eol_date', $clean_meta)) {
            $clean_meta[trans('admin/hardware/form.eol_date')] = $clean_meta['asset_eol_date'];
            unset($clean_meta['asset_eol_date']);
        }

        return $clean_meta;

    }

    private function preloadChangedInfoLookups(Collection $actionlogs): void
    {
        $idsByCache = [];
        $configByCache = [];

        foreach ($actionlogs as $actionlog) {
            $meta = json_decode($actionlog->log_meta ?? '', true);
            if (!is_array($meta)) {
                continue;
            }

            foreach (self::CHANGED_INFO_LOOKUPS as $field => $config) {
                if (!isset($meta[$field]) || !is_array($meta[$field])) {
                    continue;
                }

                $cacheKey = $config['cache'];
                $configByCache[$cacheKey] = $config;
                foreach (['old', 'new'] as $side) {
                    $id = $meta[$field][$side] ?? null;
                    if (is_scalar($id) && (string) $id !== '') {
                        $idsByCache[$cacheKey][(string) $id] = $id;
                    }
                }
            }
        }

        foreach ($idsByCache as $cacheKey => $ids) {
            $config = $configByCache[$cacheKey];
            $this->loadChangedInfoNames($config, array_values($ids));
        }
    }

    private function resolveChangedInfoName(string $field, mixed $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        $config = self::CHANGED_INFO_LOOKUPS[$field];
        $cacheKey = $config['cache'];
        $idKey = (string) $id;

        if (!array_key_exists($idKey, $this->changedInfoNameCache[$cacheKey] ?? [])) {
            $this->loadChangedInfoNames($config, [$id]);
        }

        return $this->changedInfoNameCache[$cacheKey][$idKey] ?? null;
    }

    private function loadChangedInfoNames(array $config, array $ids): void
    {
        $cacheKey = $config['cache'];
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => $id !== null && $id !== '')));
        if ($ids === []) {
            return;
        }

        foreach ($ids as $id) {
            $this->changedInfoNameCache[$cacheKey][(string) $id] = null;
        }

        $query = $config['model']::query()->select('id', 'name');
        if ($config['with_trashed']) {
            $query->withTrashed();
        }

        foreach ($query->whereIn('id', $ids)->get() as $record) {
            $this->changedInfoNameCache[$cacheKey][(string) $record->id] = $record->name;
        }
    }



}
