<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\CustomField;
use App\Models\DeliveryBoy;
use App\Models\Role;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class DeliveryBoysApiController extends Controller
{
    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    /**
     * driving_license/national_identity_card/ifsc_code/bank_name/bank_account_number/
     * account_name/address/other_payment_information were dropped as columns - EditDeliveryBoy.vue
     * still submits them under their old plain field names, so map those onto the matching
     * module=delivery_boy CustomField (seeded with the same name in version_4_0_0).
     */
    private function legacyDeliveryBoyFieldIds(): array
    {
        return CustomField::where('module', 'delivery_boy')
            ->whereIn('name', ['Driving License', 'National ID Card', 'Bank Name', 'Bank A/C No.', 'Bank IFSC Code', 'A/C Name', 'Address', 'Other Payment Info'])
            ->pluck('id', 'name')
            ->all();
    }

    private function mapLegacyDeliveryBoyFields(Request $request, array $values): array
    {
        $ids = $this->legacyDeliveryBoyFieldIds();

        $textFields = [
            'ifsc_code' => 'Bank IFSC Code',
            'bank_name' => 'Bank Name',
            'bank_account_number' => 'Bank A/C No.',
            'account_name' => 'A/C Name',
            'address' => 'Address',
            'other_payment_information' => 'Other Payment Info',
        ];
        foreach ($textFields as $requestKey => $fieldName) {
            if (!$request->filled($requestKey) || !isset($ids[$fieldName])) {
                continue;
            }
            $values[$ids[$fieldName]] = $request->input($requestKey);
        }

        $fileFields = [
            'driving_license' => ['Driving License', 'delivery_boy/driving_license'],
            'national_identity_card' => ['National ID Card', 'delivery_boy/national_identity_card'],
        ];
        foreach ($fileFields as $requestKey => [$fieldName, $folder]) {
            if (!$request->hasFile($requestKey) || !isset($ids[$fieldName])) {
                continue;
            }
            \App\Helpers\SafeUpload::checkDocument($request->file($requestKey));
            $values[$ids[$fieldName]] = \App\Helpers\MediaStorage::putPrivate($folder, $request->file($requestKey));
        }

        return $values;
    }

    /**
     * Decode custom_field_values (JSON string or array keyed by custom_field_id) coming from
     * the admin panel create/edit forms, map in the legacy plain-named fields above, store any
     * uploaded files for 'file' type custom fields, and return a plain array ready to be stored
     * as JSON.
     */
    private function normalizeCustomFieldValues(Request $request, $existing = [])
    {
        $values = is_array($existing) ? $existing : [];

        $submitted = $request->input('custom_field_values');
        if (is_string($submitted)) {
            $decoded = json_decode($submitted, true);
            $submitted = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [];
        }
        if (is_array($submitted)) {
            $values = array_replace($values, $submitted);
        }

        $beforeLegacy = $values;
        $values = $this->mapLegacyDeliveryBoyFields($request, $values);
        // Fields just filled by a legacy upload (driving_license / national_identity_card): a fresh upload, kept below
        // (the file-field step used to put the old value back, so those uploads were silently lost).
        $legacyUploaded = [];
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, $beforeLegacy) || $beforeLegacy[$key] !== $value) {
                $legacyUploaded[$key] = true;
            }
        }

        $fileFields = CustomField::where('module', 'delivery_boy')->where('type', 'file')->get();
        foreach ($fileFields as $field) {
            if (isset($legacyUploaded[$field->id]) && !$request->hasFile('custom_field_file_' . $field->id)) {
                continue;
            }
            // A file field holds only what is already stored or a new upload: a path string typed into the request is
            // dropped (it could name another stored file, which the replace step would then delete).
            if (is_array($existing) && array_key_exists($field->id, $existing)) {
                $values[$field->id] = $existing[$field->id];
            } else {
                unset($values[$field->id]);
            }
            if ($request->hasFile('custom_field_file_' . $field->id)) {
                \App\Helpers\SafeUpload::checkDocument($request->file('custom_field_file_' . $field->id)); // picture or PDF, 5 MB, by content (same as product fields)
                // Driving licence, ID card ...: private storage, random name.
                $values[$field->id] = \App\Helpers\MediaStorage::putPrivate('delivery_boy/custom_fields', $request->file('custom_field_file_' . $field->id));
            }
        }

        return $values;
    }

    public function getDeliveryBoyBonusSettings()
    {
        $bonus = CommonHelper::getDeliveryBoyBonusSettings();
        if (empty($bonus)) {
            return CommonHelper::responseError('default_bonus_not_found');
        }
        return CommonHelper::responseWithData($bonus);
    }

    public function getDeliveryBoy(Request $request)
    {
        // "Deleted delivery boys" tab lists soft-deleted ones; the normal list never shows them.
        $query = ($request->boolean('deleted') ? DeliveryBoy::onlyTrashed() : DeliveryBoy::query())->withAllTranslations()
            ->with(['admin', 'city', 'seller:id,name'])
            // Admin and seller fleets are separate: sellers' own drivers (seller_id set) are
            // managed from the seller panel only.
            ->whereNull('seller_id')
            ->orderBy('id', 'DESC');

        if ($request->filled('filterStatus')) {
            $query->where('status', $request->filterStatus);
        }

        if ($request->filled('city_id')) {
            $query->where('city_id', $request->city_id)
                ->where('status', 1);
        }

        if ($request->filled('exclude_status')) {
            $query->where('status', '!=', $request->exclude_status);
        }

        // Admin list filters (optional): riders on duty now, riders serving a city (main city or any extra one, any
        // status - unlike city_id above, which the order screens use for active riders only), riders holding cash.
        if ($request->filled('is_online')) {
            $query->where('is_online', $request->boolean('is_online'));
        }
        if ($request->filled('served_city_id')) {
            $query->servingCity((int) $request->served_city_id);
        }
        if ($request->filled('min_cash') && is_numeric($request->min_cash)) {
            $query->where('cash_received', '>=', (float) $request->min_cash);
        }

        // Server-side sort of the whole list (the table only sorted the loaded page). `sort=cash_received` is the
        // short form (most cash first); `sort_by` + `sort_dir` sort by one of the listed columns.
        $sortable = ['id', 'name', 'mobile', 'balance', 'cash_received', 'status', 'created_at'];
        $sortBy = $request->input('sort_by', $request->input('sort'));
        if (is_string($sortBy) && in_array($sortBy, $sortable, true)) {
            $dir = strtolower((string) $request->input('sort_dir', $request->filled('sort_by') ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->reorder()->orderBy('delivery_boys.' . $sortBy, $dir)->orderBy('delivery_boys.id', 'desc');
        }

        // The list is paginated on the server, so the search box has to filter here too
        // (filtering only the loaded page missed every driver on other pages). Also used for the tab counts.
        $search = $request->filled('search') ? $request->search : null;
        $applySearch = function ($query) use ($search) {
            if ($search === null) {
                return $query;
            }
            return $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhereHas('admin', fn ($a) => $a->where('email', 'like', "%{$search}%"));
                if (is_numeric($search)) {
                    $q->orWhere('id', $search);
                }
            });
        };
        $applySearch($query);

        // Tabs (Manage Delivery Boys: approved / inactive; Delivery Boy Requests: registered / rejected / blocked).
        // `tab_counts` gives every tab's count for the same search (admin fleet only, like the list).
        $tabStatuses = ['registered' => DeliveryBoy::$statusRegistered, 'approved' => DeliveryBoy::$statusActive,
            'rejected' => DeliveryBoy::$statusRejected, 'inactive' => DeliveryBoy::$statusDeactivated, 'blocked' => DeliveryBoy::$statusBlocked];
        $tab = strtolower((string) $request->input('tab', ''));
        $tabCounts = null;
        if ($tab !== '') {
            if (isset($tabStatuses[$tab]) && !$request->boolean('deleted')) {
                $query->where('status', $tabStatuses[$tab]);
            }
            $byStatus = $applySearch(DeliveryBoy::query()->whereNull('seller_id'))
                ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
            $tabCounts = [];
            foreach ($tabStatuses as $key => $status) {
                $tabCounts[$key] = (int) ($byStatus[$status] ?? 0);
            }
            $tabCounts['deleted'] = $applySearch(DeliveryBoy::onlyTrashed()->whereNull('seller_id'))->count();
        }

        // Server-side pagination: only when the caller sends `limit`
        $total = null;
        if ($request->has('limit')) {
            $total = (clone $query)->reorder()->count();
            $query->forPage(max(1, (int) $request->input('page', 1)), max(1, (int) $request->input('limit')));
        }

        $deliveryBoys = $query->get();
        foreach ($deliveryBoys as $db) {
            $db->email = $db->admin ? $db->admin->email : '';
        }

        // Registration review: how often each request was rejected (badge "Rejected 2x" in Delivery Boy Requests).
        $rejectionCounts = \App\Services\RegistrationReviewService::counts('delivery_boy', $deliveryBoys->pluck('id')->all());

        // Every city each rider serves (main city + delivery_boy_cities), for the "Cities served" column.
        $citiesServed = $this->citiesServedNames($deliveryBoys);

        $deliveryBoysForResponse = $deliveryBoys->map(function (DeliveryBoy $db) use ($rejectionCounts, $citiesServed) {
            $row = $db->toArray();
            $row['cities_served'] = $citiesServed[$db->id] ?? [];
            $row['rejection_count'] = $rejectionCounts[$db->id] ?? 0;
            // seller_id set = driver belongs to that seller's own fleet; empty = admin's (shared) fleet.
            $row['owner_type'] = $db->seller_id ? 'seller' : 'admin';
            $row['seller_name'] = $db->seller ? $db->seller->name : '';
            $rawCreated = $db->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            $rawDob = $db->getAttributes()['dob'] ?? null;
            if ($rawDob !== null && $rawDob !== '') {
                $row['dob'] = CommonHelper::formatDate($rawDob);
            }
            return $row;
        });

        $response = CommonHelper::responseWithData($deliveryBoysForResponse, $total);
        if ($tabCounts !== null) {
            $payload = $response->getData(true);
            $payload['tab_counts'] = $tabCounts;
            $response->setData($payload);
        }
        return $response;
    }

    /** delivery boy id => [city name, ...] (main city first, then the extra ones), one query for the whole page. */
    private function citiesServedNames($deliveryBoys): array
    {
        $ids = $deliveryBoys->pluck('id')->all();
        if (empty($ids)) {
            return [];
        }
        $pivot = DB::table('delivery_boy_cities')->whereIn('delivery_boy_id', $ids)->get(['delivery_boy_id', 'city_id'])->groupBy('delivery_boy_id');
        $cityIds = $deliveryBoys->pluck('city_id')->merge($pivot->flatten()->pluck('city_id'))->filter()->unique()->all();
        $names = empty($cityIds) ? collect() : \App\Models\City::whereIn('id', $cityIds)->pluck('name', 'id');
        $out = [];
        foreach ($deliveryBoys as $db) {
            $list = array_merge([(int) $db->city_id], ($pivot[$db->id] ?? collect())->pluck('city_id')->map(fn ($id) => (int) $id)->all());
            $out[$db->id] = collect(array_unique(array_filter($list)))->map(fn ($id) => $names[$id] ?? null)->filter()->values()->all();
        }
        return $out;
    }

    public function edit($id)
    {
        $deliveryBoy = DeliveryBoy::withAllTranslations()
            ->with(['admin.deliveryBoy', 'city:id,name', 'translations'])
            ->where('id', $id)->first();
        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        // Every city served (pivot), main city first; falls back to the legacy single city.
        $pivotIds = $deliveryBoy->cities()->pluck('cities.id')->map(fn ($id) => (int) $id)->all();
        $mainId = (int) $deliveryBoy->city_id;
        $cityIds = array_values(array_unique(array_filter(array_merge([$mainId], $pivotIds))));
        $deliveryBoy->city_ids = $cityIds;

        // One {id, name} per assigned city, in city_ids order.
        $cityById = \App\Models\City::whereIn('id', $cityIds)->get(['id', 'name'])->keyBy('id');
        $cities = collect($cityIds)
            ->filter(fn ($id) => $cityById->has($id))
            ->map(fn ($id) => ['id' => (int) $id, 'name' => $cityById[$id]->name])
            ->values()
            ->all();

        if ($deliveryBoy->admin && $deliveryBoy->admin->deliveryBoy) {
            $deliveryBoy->admin->deliveryBoy->cities = $cities;
        }

        DeliveryBoy::setOptimizedResponse(false);

        return CommonHelper::responseWithData($deliveryBoy);
    }
    public function save(Request $request)
    {
        $rules = [
            'language_id' => 'required|exists:languages,id',
            'name'        => 'required|string|max:255',
        ];

        $defaultLanguage = $this->languageService->getDefaultLanguage();

        if ($request->language_id == $defaultLanguage->id) {
            $rules = array_merge($rules, [
                'dob' => 'required',
                'mobile' => 'required|string|max:30',
                'email' => 'email|required|unique:admins,email',
                'password' => 'required|string|min:8|max:100', // same minimum as reset-password and the seller users
                'confirm_password' => 'required|same:password',
                'city_id' => Rule::requiredIf(empty(DeliveryBoy::cityIdsFromRequest($request))),
                'driving_license' => 'nullable|file',
                'national_identity_card' => 'nullable|file',
                'bonus_percentage' => $request->bonus_type == 1 ? 'required|numeric|min:0.1|max:100' : 'nullable'
            ]);
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($request->language_id != $defaultLanguage->id) {
            return CommonHelper::responseError('default_language_required_first');
        }

        DB::beginTransaction();
        try {
            /** Admin */
            $admin = Admin::create([
                'username' => $request->name,
                'email'    => $request->email,
                'password' => bcrypt($request->password),
                'role_id'  => Role::$roleDeliveryBoy,
                'created_by' => 0,
            ]);

            /** DeliveryBoy main table */
            $deliveryBoy = DeliveryBoy::create([
                'admin_id' => $admin->id,
                'name'     => $request->name,
                'mobile'   => $request->mobile,
                'dob'      => $request->dob,
                'city_id'  => DeliveryBoy::cityIdsFromRequest($request)[0] ?? $request->city_id,
                'bonus_type' => $request->bonus_type ?? 0,
                'bonus_percentage' => $request->bonus_percentage ?? 0,
                'bonus_min_amount' => $request->bonus_min_amount ?? 0,
                'bonus_max_amount' => $request->bonus_max_amount ?? 0,
                'status'   => DeliveryBoy::$statusActive,
            ]);

            $deliveryBoy->custom_field_values = $this->normalizeCustomFieldValues($request);
            $deliveryBoy->save();
            if ($cityIds = DeliveryBoy::cityIdsFromRequest($request)) {
                $deliveryBoy->cities()->sync($cityIds);
            }

            /* Save Translation */
            $deliveryBoy->saveTranslation($request->language_id, [
                'name'  => $request->name ?? '',
            ]);

            DB::commit();

            return CommonHelper::responseWithData([
                'id' => $deliveryBoy->id,
                'message' => __('delivery_boy_saved_successfully'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("DeliveryBoy Save Error", [$e->getMessage()]);
            return CommonHelper::responseError('something_went_wrong');
        }
    }


    public function update(Request $request)
    {
        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $isDefaultLang   = $defaultLanguage && (int) $request->language_id === (int) $defaultLanguage->id;

        $rules = [
            'id'          => 'required|exists:delivery_boys,id',
            'language_id' => 'required|exists:languages,id',
            'name'        => $isDefaultLang ? 'required' : 'nullable|string',
            // Typed columns: a non-number / non-date used to reach the database and fail with a 500.
            'dob'              => 'nullable|date',
            'bonus_percentage' => 'nullable|numeric|min:0|max:100',
            'bonus_min_amount' => 'nullable|numeric|min:0',
            'bonus_max_amount' => 'nullable|numeric|min:0',
        ];

        // If password is filled, confirm_password is required and must match
        if ($request->filled('password')) {
            $rules['password'] = 'required|min:6';
            $rules['confirm_password'] = 'required|same:password';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $deliveryBoy = DeliveryBoy::find($request->id);
        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        // For default language updates, validate email uniqueness in admins table (per admin record).
        if ($isDefaultLang && $request->filled('email')) {
            $emailValidator = Validator::make($request->all(), [
                'email' => [
                    'required',
                    'email',
                    Rule::unique('admins', 'email')->ignore($deliveryBoy->admin_id),
                ],
            ]);
            if ($emailValidator->fails()) {
                return CommonHelper::responseError($emailValidator->errors()->first());
            }
        }

        // A rider changing their own login email or password proves it with the current password (an admin or seller editing a rider does not).
        $ownAdmin = (int) $deliveryBoy->admin_id === (int) auth()->id() ? Admin::find($deliveryBoy->admin_id) : null;
        if ($ownAdmin) {
            $changesLogin = ($request->filled('email') && strcasecmp((string) $ownAdmin->email, (string) $request->email) !== 0) || $request->filled('password');
            if ($loginError = AdminAuthController::currentPasswordError($request, $ownAdmin, $changesLogin)) {
                return CommonHelper::responseError($loginError);
            }
        }

        /** Update main table only for default language */
        if ($request->language_id == $defaultLanguage->id) {
            $deliveryBoy->name = $request->name;
            $deliveryBoy->mobile = $request->mobile ?? $deliveryBoy->mobile;
            $deliveryBoy->dob    = $request->dob ?? $deliveryBoy->dob;
            $cityIds = DeliveryBoy::cityIdsFromRequest($request);
            $deliveryBoy->city_id = $cityIds[0] ?? $request->city_id ?? $deliveryBoy->city_id;
            $oldStatus = (int) $deliveryBoy->status;
            $deliveryBoy->status = $request->status ?? $deliveryBoy->status;
            // Reject with can_resubmit = 0 = Block (reject permanently).
            if ((int) $deliveryBoy->status === DeliveryBoy::$statusRejected && $request->has('can_resubmit')) {
                $deliveryBoy->status = \App\Services\RegistrationReviewService::rejectionStatus($request->boolean('can_resubmit'));
            }
            // Remark field - always update (can be empty string)
            $deliveryBoy->remark = $request->input('remark', '');

            // Bonus details
            $deliveryBoy->bonus_type = $request->bonus_type ?? $deliveryBoy->bonus_type ?? 0;
            $deliveryBoy->bonus_percentage = $request->bonus_percentage ?? $deliveryBoy->bonus_percentage ?? 0;
            $deliveryBoy->bonus_min_amount = $request->bonus_min_amount ?? $deliveryBoy->bonus_min_amount ?? 0;
            $deliveryBoy->bonus_max_amount = $request->bonus_max_amount ?? $deliveryBoy->bonus_max_amount ?? 0;

            $oldCustomValues = $deliveryBoy->custom_field_values ?? [];
            $deliveryBoy->custom_field_values = $this->normalizeCustomFieldValues($request, $deliveryBoy->custom_field_values ?? []);

            $deliveryBoy->save();
            \App\Services\RegistrationReviewService::afterStatusChange($deliveryBoy, $oldStatus, $deliveryBoy->remark, (int) auth()->id());
            // Replaced document uploads: old files go unless still used elsewhere.
            \App\Services\MediaUsageService::deleteReplacedCustomFiles('delivery_boy', $oldCustomValues, $deliveryBoy->custom_field_values);
            if (!empty($cityIds)) {
                $deliveryBoy->cities()->sync($cityIds);
            }

            // Update Admin password when password is provided
            if ($request->filled('password')) {
                $admin = Admin::find($deliveryBoy->admin_id);
                if ($admin) {
                    $admin->password = bcrypt($request->password);
                    $admin->save();
                    // The rider is signed out everywhere, unless they changed it themselves on this device.
                    CommonHelper::revokeUserTokens($admin, (int) $admin->id === (int) auth()->id());
                }
            }

            // Update Admin email when provided (after passing uniqueness validation above).
            if ($request->filled('email')) {
                $admin = Admin::find($deliveryBoy->admin_id);
                if ($admin) {
                    $admin->email = $request->email;
                    $admin->save();
                }
            }
        }

        /**  Save or Update Translation (all languages) */
        $deliveryBoy->saveTranslation($request->language_id, [
            'name'  => $request->name ?? '',
        ]);

        /** Return latest delivery boy with current language translation */
        $deliveryBoy = DeliveryBoy::withTranslation()->find($request->id);


        return CommonHelper::responseWithData([
            'delivery_boy' => $deliveryBoy,
            'message' => __('delivery_boy_updated_successfully'),
        ]);
    }

    public function updateStatus(Request $request)
    {
        if (isset($request->id)) {
            $deliveryBoy = DeliveryBoy::find($request->id);

            if ($deliveryBoy) {
                // A driver switching themselves to Deactive mid-delivery would strand the order, same
                // as going Off Duty (see DeliveryBoyController::updateDuty). Admin / seller changes
                // are unaffected - they can reassign the order.
                $isSelf = auth()->check() && (int) auth()->user()->id === (int) $deliveryBoy->admin_id;
                if ($isSelf && (int) $request->status !== DeliveryBoy::$statusActive && $deliveryBoy->pending_order_count > 0) {
                    return CommonHelper::responseError('cannot_deactivate_with_active_delivery');
                }

                $oldStatus = (int) $deliveryBoy->status;
                $newStatus = (int) $request->status;
                // "Reject permanently" (can_resubmit = 0) = Block; not for the rider's own account.
                if (!$isSelf && $newStatus === DeliveryBoy::$statusRejected && $request->has('can_resubmit')) {
                    $newStatus = \App\Services\RegistrationReviewService::rejectionStatus($request->boolean('can_resubmit'));
                }
                $deliveryBoy->status = $newStatus;
                // Unblock / re-saving a rejection without a new reason keeps the last reason.
                if (!(in_array($newStatus, [DeliveryBoy::$statusRejected, DeliveryBoy::$statusBlocked], true) && trim((string) $request->remark) === '')) {
                    $deliveryBoy->remark = $request->remark ?? "";
                }
                $deliveryBoy->save();
                // Rejection / block: history row (see RegistrationReviewService::afterStatusChange).
                if (!$isSelf) {
                    \App\Services\RegistrationReviewService::afterStatusChange($deliveryBoy, $oldStatus, $request->remark, (int) auth()->id());
                }

                if (isset($request->status) && $request->status === DeliveryBoy::$statusActive) {
                    $status_name = DeliveryBoy::$Active;
                } else {
                    $status_name = DeliveryBoy::$Rejected;
                }

                $user = Admin::where('id', $deliveryBoy->admin_id)->first();

                try {
                    CommonHelper::sendMailAdminStatus("delivery_boy", $deliveryBoy, $deliveryBoy->status, $user->email);
                } catch (\Exception $e) {
                    Log::error("Approve delivery_boy status send mail error", [$e->getMessage()]);
                }

                return CommonHelper::responseSuccess(__('delivery_boy_status_updated_successfully', ['status' => $status_name]));
            } else {
                return CommonHelper::responseSuccess(__('delivery_boy_not_found'));
            }
        }
    }

    /** Dialog data: wallet balance, active orders, documents, agreement text. */
    public function deletePreview(Request $request)
    {
        $deliveryBoy = DeliveryBoy::withTrashed()->find($request->id);
        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }
        return CommonHelper::responseWithData(\App\Services\DeliveryBoyDeletionService::impact($deliveryBoy));
    }

    /** Soft delete (login released, history kept). Needs the agreement box: confirm=1 / agreement=1. */
    public function delete(Request $request)
    {
        $deliveryBoy = DeliveryBoy::find($request->id);
        if (!$deliveryBoy) {
            return CommonHelper::responseSuccess('delivery_boy_deleted_successfully');
        }
        if (!\App\Services\DeliveryBoyDeletionService::agreed($request)) {
            return CommonHelper::responseError('delivery_boy_delete_agreement_required');
        }
        \App\Services\DeliveryBoyDeletionService::softDelete($deliveryBoy);
        return CommonHelper::responseSuccess('delivery_boy_deleted_successfully');
    }

    /** "Deleted delivery boys" tab: remove for good (documents, login, row). Needs the agreement box. */
    public function forceDelete(Request $request)
    {
        $deliveryBoy = DeliveryBoy::onlyTrashed()->find($request->id);
        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }
        if (!\App\Services\DeliveryBoyDeletionService::agreed($request)) {
            return CommonHelper::responseError('delivery_boy_delete_agreement_required');
        }
        $error = \App\Services\DeliveryBoyDeletionService::forceDelete($deliveryBoy);
        return $error === '' ? CommonHelper::responseSuccess('delivery_boy_deleted_permanently') : CommonHelper::responseError($error);
    }

    /**
     * Drivers log in through an admins row; deleting only the delivery_boys row leaves that
     * login behind and its email stays "already taken" forever.
     */
    private function deleteLoginAccount($adminId): void
    {
        if (!$adminId) {
            return;
        }
        \App\Models\AdminToken::where('user_id', $adminId)->where('type', 'Delivery Boy')->delete();
        \App\Models\Admin::where('id', $adminId)->where('role_id', \App\Models\Role::$roleDeliveryBoy)->delete();
    }

    public function getStatus(Request $request)
    {
        // A rider (or any non-admin login) reads only its own row: a body `id` let one rider read another's status and remark.
        $delivery_boy_id = $request->id ?? null;
        if (auth()->check() && in_array((int) auth()->user()->role_id, [\App\Models\Role::$roleDeliveryBoy, \App\Models\Role::$roleSeller], true)) {
            $delivery_boy_id = null;
        }

        // If no ID in request, try to get from authenticated user's delivery_boy relationship
        if (!$delivery_boy_id && auth()->check()) {
            // Get delivery boy by admin_id (more reliable than relationship)
            $deliveryBoy = DeliveryBoy::where('admin_id', auth()->user()->id)->first();
            if ($deliveryBoy) {
                $delivery_boy_id = $deliveryBoy->id;
            }
        }

        if (!$delivery_boy_id) {
            return CommonHelper::responseError('delivery_boy_id_is_required');
        }

        $deliveryBoy = DeliveryBoy::find($delivery_boy_id);

        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        $data = ['status' => $deliveryBoy->status, 'remark' => $deliveryBoy->remark, 'is_online' => (bool) $deliveryBoy->is_online];
        return CommonHelper::responseWithData($data);
    }

    public function getSalary(Request $request)
    {
        try {
            $query = DB::table('delivery_boy_salary as s')
                ->leftJoin('delivery_boys as d', 'd.id', '=', 's.delivery_boy_id')
                ->select(
                    's.*',
                    'd.name as delivery_boy_name'
                )
                ->orderBy('s.id', 'DESC');

            if ($request->filled('startDate')) {
                $query->whereDate('s.paid_on', '>=', $request->startDate);
            }

            if ($request->filled('endDate')) {
                $query->whereDate('s.paid_on', '<=', $request->endDate);
            }

            // Search (all pages): id, amount, message, date paid, delivery boy name / mobile
            if (trim((string) $request->input('search')) !== '') {
                $like = '%' . addcslashes(trim((string) $request->input('search')), '\\%_') . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('s.id', 'like', $like)->orWhere('s.amount', 'like', $like)->orWhere('s.message', 'like', $like)
                        ->orWhere('d.name', 'like', $like)->orWhere('d.mobile', 'like', $like);
                    \App\Helpers\CommonHelper::orWhereDateLike($w, 's.paid_on', $like);
                });
            }

            $user = auth('api')->user();
            if ($user && $user->role_id == \App\Models\Role::$roleDeliveryBoy) {
                $deliveryBoy = $user->deliveryBoy;
                if ($deliveryBoy) {
                    $query->where('s.delivery_boy_id', $deliveryBoy->id);
                } else {
                    $query->where('s.delivery_boy_id', 0);
                }
            } else {
                // Admin fleet only: sellers' own drivers are paid from the seller panel.
                $query->whereNull('d.seller_id');
                if ($request->filled('delivery_boy_id')) {
                    $query->where('s.delivery_boy_id', $request->delivery_boy_id);
                }
            }

            // Server-side pagination: only when the caller sends `limit`
            $total = null;
            if ($request->has('limit')) {
                $total = (clone $query)->reorder()->count();
                $query->forPage(max(1, (int) $request->input('page', 1)), max(1, (int) $request->input('limit')));
            }
            $salaries = $query->get();

            if ($user && $user->role_id == \App\Models\Role::$roleDeliveryBoy) {
                $deliveryBoy = $user->deliveryBoy;
                if ($deliveryBoy) {
                    $deliveryBoys = DeliveryBoy::where('id', $deliveryBoy->id)->select('id', 'name', 'mobile')->get();
                } else {
                    $deliveryBoys = [];
                }
            } else {
                $deliveryBoys = DeliveryBoy::whereNull('seller_id')->where('status', 1)->select('id', 'name', 'mobile')->get(); // approved riders only
            }

            return CommonHelper::responseWithData([
                'salaries' => $salaries,
                'deliveryBoys' => $deliveryBoys,
                'date_format' => CommonHelper::getDateFormat(),
            ], $total);
        } catch (\Exception $e) {
            return CommonHelper::responseException($e, 'Delivery boys list');
        }
    }
    public function addSalary(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // Only an approved rider (status 1) can be paid a salary; pending registrations cannot.
            'delivery_boy_id' => ['required', \Illuminate\Validation\Rule::exists('delivery_boys', 'id')->where('status', 1)->whereNull('deleted_at')],
            'amount' => 'required|numeric|gt:0|max:1000000', // a salary is a positive amount
            'paid_on' => 'required|date'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if (DeliveryBoy::where('id', $request->delivery_boy_id)->whereNotNull('seller_id')->exists()) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        try {
            DB::table('delivery_boy_salary')->insert([
                'delivery_boy_id' => $request->delivery_boy_id,
                'amount' => $request->amount,
                'message' => $request->message ?? '',
                'paid_on' => $request->paid_on,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return CommonHelper::responseSuccess('salary_added_successfully');
        } catch (\Exception $e) {
            Log::error("Add Salary Error", [$e->getMessage()]);
            return CommonHelper::responseError('something_went_wrong');
        }
    }
    public function updateSalary(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:delivery_boy_salary,id',
            // Only an approved rider (status 1) can be paid a salary; pending registrations cannot.
            'delivery_boy_id' => ['required', \Illuminate\Validation\Rule::exists('delivery_boys', 'id')->where('status', 1)->whereNull('deleted_at')],
            'amount' => 'required|numeric|gt:0|max:1000000', // a salary is a positive amount
            'paid_on' => 'required|date'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if (DeliveryBoy::where('id', $request->delivery_boy_id)->whereNotNull('seller_id')->exists()) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        try {
            DB::table('delivery_boy_salary')
                ->where('id', $request->id)
                ->update([
                    'delivery_boy_id' => $request->delivery_boy_id,
                    'amount' => $request->amount,
                    'message' => $request->message ?? '',
                    'paid_on' => $request->paid_on,
                    'updated_at' => now(),
                ]);

            return CommonHelper::responseSuccess('salary_updated_successfully');
        } catch (\Exception $e) {
            Log::error("Update Salary Error", [$e->getMessage()]);
            return CommonHelper::responseError('something_went_wrong');
        }
    }
    public function deleteSalary(Request $request)
    {
        if (!$request->id) {
            return CommonHelper::responseError('id_required');
        }

        try {
            DB::table('delivery_boy_salary')->where('id', $request->id)->delete();
            return CommonHelper::responseSuccess('salary_deleted_successfully');
        } catch (\Exception $e) {
            Log::error("Delete Salary Error", [$e->getMessage()]);
            return CommonHelper::responseError('something_went_wrong');
        }
    }
    public function getMySalary(Request $request)
    {
        try {
            // Get the delivery boy record linked to the logged-in user
            $deliveryBoy = auth('api')->user()->deliveryBoy;

            if (!$deliveryBoy) {
                return CommonHelper::responseError('no_delivery_boy_record_found');
            }

            $deliveryBoyId = $deliveryBoy->id;
            $query = DB::table('delivery_boy_salary as s')
                ->leftJoin('delivery_boys as d', 'd.id', '=', 's.delivery_boy_id')
                ->where('s.delivery_boy_id', $deliveryBoyId)
                ->select(
                    's.id',
                    's.amount',
                    's.message',
                    's.paid_on',
                    'd.name as delivery_boy_name'
                )
                ->orderBy('s.id', 'DESC');

            // Filters
            if ($request->filled('startDate')) {
                $query->whereDate('s.paid_on', '>=', $request->startDate);
            }

            if ($request->filled('endDate')) {
                $query->whereDate('s.paid_on', '<=', $request->endDate);
            }

            // Search (all pages): id, amount, message, date paid, delivery boy name / mobile
            if (trim((string) $request->input('search')) !== '') {
                $like = '%' . addcslashes(trim((string) $request->input('search')), '\\%_') . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('s.id', 'like', $like)->orWhere('s.amount', 'like', $like)->orWhere('s.message', 'like', $like)
                        ->orWhere('d.name', 'like', $like)->orWhere('d.mobile', 'like', $like);
                    \App\Helpers\CommonHelper::orWhereDateLike($w, 's.paid_on', $like);
                });
            }

            $limit = min(max((int) $request->input('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
            $offset = $request->input('offset', 0);

            $total = (clone $query)->count();
            $dateFormat = CommonHelper::getDateFormat();

            $salaries = $query->limit($limit)->offset($offset)->get()->map(function ($item) {
                $item->paid_on = CommonHelper::formatDate($item->paid_on);
                return $item;
            });

            return response()->json([
                'status' => 1,
                'message' => __('success'),
                'data' => [
                    'salaries' => $salaries,
                    'total' => $total,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error("Delivery Boy Salary Error", [
                'message' => $e->getMessage()
            ]);

            return response()->json([
                'status' => 0,
                'message' => __('something_went_wrong')
            ]);
        }
    }
}
