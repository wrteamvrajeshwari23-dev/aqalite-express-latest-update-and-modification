<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\City;
use App\Models\CustomField;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\Seller;
use App\Models\SellerWalletTransaction;
use App\Models\Setting;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SellerApiController extends Controller
{
    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    /**
     * Decode custom_field_values (JSON string or array keyed by custom_field_id) coming from
     * the admin panel create/edit forms, store any uploaded files for 'file' type custom fields
     * (same time()_rand().ext + Storage::putFileAs pattern used for logo/national id etc. in
     * this controller), and return a plain array ready to be stored as JSON.
     */
    private function normalizeCustomFieldValues(Request $request, $existing = [])
    {
        $values = $request->input('custom_field_values');
        if (is_string($values)) {
            $decoded = json_decode($values, true);
            $values = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [];
        }
        if (!is_array($values)) {
            $values = is_array($existing) ? $existing : [];
        }

        $fileFields = CustomField::where('module', 'seller')->where('type', 'file')->get();
        foreach ($fileFields as $field) {
            // EM-114: a file field holds only what is already stored or a new upload. A path string typed into the
            // request is dropped (it could name another stored file, which a later replace / delete would remove).
            if (is_array($existing) && array_key_exists($field->id, $existing)) {
                $values[$field->id] = $existing[$field->id];
            } else {
                unset($values[$field->id]);
            }
            if ($request->hasFile('custom_field_file_' . $field->id)) {
                \App\Helpers\SafeUpload::checkDocument($request->file('custom_field_file_' . $field->id)); // picture or PDF, 5 MB, by content (same as product fields)
                // Identity cards, licences, address proofs: private storage, random name (see MediaStorage::putPrivate).
                $values[$field->id] = \App\Helpers\MediaStorage::putPrivate('sellers', $request->file('custom_field_file_' . $field->id));
            }
        }

        return $values;
    }

    public function getSellers(Request $request)
    {
        $filterStatus = $request->filterStatus;
        $search = $request->search;

        // Eager load translations for all sellers
        // "Deleted sellers" tab lists soft-deleted sellers; the normal list never shows them.
        $sellers = ($request->boolean('deleted') ? Seller::onlyTrashed() : Seller::query())->withAllTranslations()->with('city', 'categories');

        if (isset($filterStatus) && $filterStatus !== "") {
            if (!is_array($filterStatus)) {
                $filterStatus = [$filterStatus];
            }
            $sellers = $sellers->whereIn("status", $filterStatus);
        }

        // Manage Sellers lists approved / handled sellers only: registration requests (status 0) belong to
        // "Seller requests". Filtered here so page sizes and the total match the rows the table shows.
        if ($request->boolean('exclude_registered')) {
            $sellers = $sellers->where('status', '!=', Seller::$statusRegistered);
        }

        // Search (name, store, email, mobile, id, status words); also used for the tab counts below.
        $applySearch = function ($q) use ($search) {
            if (!$search) {
                return $q;
            }
            return $q->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('store_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%");

                if (is_numeric($search)) {
                    $query->orWhere('id', $search);
                }

                // Map status keywords
                $searchLower = strtolower($search);
                $statusMap = [
                    'registered' => 0,
                    'approved' => 1,
                    'active' => 1,
                    'rejected' => 2,
                    'not approved' => 2,
                    'deactive' => 3,
                    'deactivated' => 3,
                    'blocked' => 4,
                    'removed' => 7,
                ];

                foreach ($statusMap as $keyword => $statusId) {
                    if (str_contains($keyword, $searchLower) || str_contains($searchLower, $keyword)) {
                        $query->orWhere('status', $statusId);
                    }
                }
            });
        };
        $sellers = $applySearch($sellers);

        // Tabs (Manage Sellers: approved / inactive; Seller Requests: registered / rejected / blocked). Filtered here so
        // paging and totals match; `tab_counts` gives every tab's count for the same search.
        $tabStatuses = ['registered' => Seller::$statusRegistered, 'approved' => Seller::$statusActive, 'rejected' => Seller::$statusRejected,
            'inactive' => Seller::$statusDeactivated, 'blocked' => Seller::$statusBlocked];
        $tab = strtolower((string) $request->input('tab', ''));
        $tabCounts = null;
        if ($tab !== '') {
            if (isset($tabStatuses[$tab]) && !$request->boolean('deleted')) {
                $sellers = $sellers->where('status', $tabStatuses[$tab]);
            }
            $byStatus = $applySearch(Seller::query())->reorder()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
            $tabCounts = [];
            foreach ($tabStatuses as $key => $status) {
                $tabCounts[$key] = (int) ($byStatus[$status] ?? 0);
            }
            $tabCounts['deleted'] = $applySearch(Seller::onlyTrashed())->count();
        }

        $sellers = $sellers->orderBy('id', 'DESC');

        // Server-side pagination: only when the caller sends `limit`
        $total = null;
        if ($request->has('limit')) {
            $total = (clone $sellers)->reorder()->count();
            $sellers->forPage(max(1, (int) $request->input('page', 1)), max(1, (int) $request->input('limit')));
        }
        $sellers = $sellers->get();

    
        $sellers->each(function (Seller $seller) {
            $seller->makeHidden([
                'tax_name', 'tax_number', 'pan_number',
                'national_identity_card_url', 'address_proof_url',
            ]);

            // $seller->categories is the comma-separated "categories" DB column, NOT the
            // categories() relation - Eloquent's getAttribute() always resolves a real column
            // before a same-named relation, so the eager-loaded relation has to be read via
            // getRelation() instead, or this iterates the raw string and blows up.
            if ($seller->relationLoaded('categories')) {
                foreach ($seller->getRelation('categories') as $category) {
                    $category->makeHidden(['has_child', 'has_active_child', 'translations', 'image_url']);
                }
            }
        });

        // Registration review: how often each request was rejected (badge "Rejected 2x" in Seller Requests).
        $rejectionCounts = \App\Services\RegistrationReviewService::counts('seller', $sellers->pluck('id')->all());

        // Format created_at after toArray() so JSON is not re-serialized as ISO by Eloquent date cast
        $sellers = $sellers->map(function (Seller $seller) use ($rejectionCounts) {
            $row = $seller->toArray();
            $row['rejection_count'] = $rejectionCounts[$seller->id] ?? 0;
            $rawCreated = $seller->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        $response = CommonHelper::responseWithData($sellers, $total);
        if ($tabCounts !== null) {
            $payload = $response->getData(true);
            $payload['tab_counts'] = $tabCounts;
            $response->setData($payload);
        }
        return $response;
    }

    public function save(Request $request)
    {
        // 'all' = every category of the module (no list needed), 'selected' = categories_ids (required).
        $categoryAccess = Seller::categoryAccessFromRequest($request);
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'email|required|unique:admins',
            'mobile' => 'required|numeric',
            'password' => 'min:6|required_with:confirm_password|same:confirm_password',
            'store_name' => 'required',
            'categories_ids' => $categoryAccess === Seller::CATEGORY_ACCESS_SELECTED ? 'required' : 'nullable',
            'commission' => 'nullable|numeric|min:0|max:100', // required for the seller-wise type (invalidCommissionInput)
            'store_logo' => 'required|mimes:jpeg,jpg,png,gif,webp',
            'city_id' => 'required',
            'latitude' => 'required',
            'longitude' => 'required',
            'pickup_store_address' => 'required_if:self_pickup_mode,1',
            'pickup_latitude' => 'required_if:self_pickup_mode,1',
            'pickup_longitude' => 'required_if:self_pickup_mode,1',
            'pickup_store_timings' => 'required_if:self_pickup_mode,1',
            'module_id' => 'required|exists:modules,id'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if ($bad = $this->invalidCommissionInput($request, $categoryAccess, (int) $request->module_id)) {
            return $bad;
        }
        DB::beginTransaction();
        try {
            $data = array();
            $data['username'] = $request->name;
            $data['email'] = $request->email;
            $data['password'] = bcrypt($request->password);
            $data['role_id'] = Role::$roleSeller;
            $data['created_by'] = 0;
            $admin = Admin::create($data);

            $record = new Seller();
            $record->admin_id = $admin->id;
            $record->module_id = $request->module_id;
            $record->name = $request->name;
            $record->email = $request->email;
            $record->mobile = $request->mobile;
            $record->store_name = $request->store_name;
            $record->street = $request->street;
            $record->pincode_id = ($request->pincode_id) ?? 0;
            $record->city_id = $request->city_id;
            // With 'all' a sent list is still kept, so switching back to 'selected' later restores it.
            $record->categories = $request->categories_ids ?? '';
            $record->category_access = $categoryAccess;
            $record->state = $request->state;
            $record->commission = $request->commission ?? 0;
            $record->commission_type = in_array($request->commission_type, ['seller', 'category'], true) ? $request->commission_type : 'seller';
            $record->latitude = $request->latitude;
            $record->longitude = $request->longitude;
            $record->place_name = $request->place_name;
            $record->formatted_address = $request->formatted_address;

            // Get default language to check if this is default language save
            $defaultLanguage = $this->languageService->getDefaultLanguage();
            $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

            // Only save translatable fields to main table if default language
            if ($isDefaultLanguage) {
                $record->name = $request->name;
                $record->store_name = $request->store_name;
                $record->store_description = $request->store_description;
            } else {
                // For non-default languages, keep existing values or set defaults
                if (!$record->name) {
                    $record->name = $request->name;
                }
                if (!$record->store_name) {
                    $record->store_name = $request->store_name;
                }
                if (!$record->store_description) {
                    $record->store_description = $request->store_description;
                }
            }

            $record->require_products_approval = $request->require_products_approval;
            $record->customer_privacy = $request->customer_privacy;
            $record->view_order_otp = $request->view_order_otp;
            $record->assign_delivery_boy = $request->assign_delivery_boy;
            $record->change_order_status_delivered = $request->change_order_status_delivered;
            $record->self_pickup_mode = $request->self_pickup_mode ?? 0;
            $record->pickup_store_address = $request->pickup_store_address;
            $record->pickup_latitude = $request->pickup_latitude;
            $record->pickup_longitude = $request->pickup_longitude;
            $record->pickup_store_timings = $request->pickup_store_timings;
            $record->door_step_mode = $request->door_step_mode ?? 1;
            // Admin-only field (plan §2b) - a seller can never set/change this themselves,
            // only via an admin creating/editing them here.
            $record->delivery_boy_source = $request->delivery_boy_source ?: 'shared';

            $record->status = Seller::$statusActive;
            if ($record->status == Seller::$statusActive || $record->status == Seller::$statusRegistered) {
                $record->remark = null;
            }
            $record->slug = Str::slug($request->name);

            if ($request->hasFile('store_logo')) {
                $file = $request->file('store_logo');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('sellers', $file, $fileName);
                $record->logo = $image;
            }

            $record->custom_field_values = $this->normalizeCustomFieldValues($request);
            $record->save();
            if ($record->commission_type === 'category') {
                $this->syncCategoryCommissions($record, $request, $categoryAccess);
            }

            // Save translations - can accept single language_id or multiple translations array (JSON string)
            if ($request->has('translations')) {
                $translations = $request->translations;

                // If translations is a JSON string, decode it
                if (is_string($translations)) {
                    $translations = json_decode($translations, true);
                }

                // Multiple translations sent as array
                if (is_array($translations)) {
                    foreach ($translations as $translation) {
                        if (isset($translation['language_id'])) {
                            $translationData = [
                                'name' => $translation['name'] ?? '',
                                'store_name' => $translation['store_name'] ?? '',
                                'store_description' => $translation['store_description'] ?? '',
                            ];
                            $record->saveTranslation($translation['language_id'], $translationData);
                        }
                    }
                }
            } elseif ($request->has('language_id')) {
                // Single translation (backward compatibility)
                $translationData = [
                    'name' => $request->name ?? '',
                    'store_name' => $request->store_name ?? '',
                    'store_description' => $request->store_description ?? '',
                ];
                $record->saveTranslation($request->language_id, $translationData);
            }

            DB::commit();
        } catch (\Exception $e) {
            Log::info("Error : " . $e->getMessage());
            DB::rollBack();
            return CommonHelper::responseException($e);
        }

        try {
            CommonHelper::sendMailAdminStatus("seller", $record, $record->status, $request->email);
        } catch (\Exception $e) {
            Log::error("Add Seller status send mail error", [$e->getMessage()]);
        }

        // Return seller ID in response so frontend can save translations for other languages
        return CommonHelper::responseSuccessWithData('seller_saved_successfully', ['id' => $record->id]);
    }
    public function edit($id)
    {
        // Eager load translations for edit modal
        $seller = Seller::with('admin', 'translations')->where('id', $id)->first();

        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }

        if ($seller->city_id && $seller->admin && $seller->admin->seller) {
            $cityIds = explode(',', $seller->city_id);
            $cities = City::whereIn('id', $cityIds)->get(['id', 'name']);

            $seller->admin->seller->cities = $cities;
        }

        Seller::setOptimizedResponse(false);

        return CommonHelper::responseWithData($seller);
    }

    public function update(Request $request)
    {
        // The login being edited is the seller's own; admin_id from the form is only a fallback (it is missing
        // when the seller has no linked login loaded, which made the unique check fail on the seller's own email).
        $adminId = (isset($request->id) ? Seller::where('id', $request->id)->value('admin_id') : null) ?? $request->admin_id;
        $callerIsSeller = (int) auth()->user()->role_id === \App\Models\Role::$roleSeller;
        // Only the admin changes a seller's category access; the list is required only for 'selected'.
        $existingSeller = isset($request->id) ? Seller::find($request->id) : null;
        $categoryAccess = Seller::categoryAccessFromRequest($request, $existingSeller, $callerIsSeller);
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'email|required|unique:admins,email,' . (int) $adminId,
            'mobile' => 'required|numeric',
            'confirm_password' => 'same:password',
            'store_name' => 'required',
            'store_logo' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:5120',
            'categories_ids' => $categoryAccess === Seller::CATEGORY_ACCESS_SELECTED ? 'required' : 'nullable',
            'commission' => 'nullable|numeric|min:0|max:100',
            'city_id' => 'required',
            'latitude' => 'required',
            'longitude' => 'required',
            'pickup_store_address' => 'required_if:self_pickup_mode,1',
            'pickup_latitude' => 'required_if:self_pickup_mode,1',
            'pickup_longitude' => 'required_if:self_pickup_mode,1',
            'pickup_store_timings' => 'required_if:self_pickup_mode,1',
            'module_id' => 'nullable|exists:modules,id'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if (!$callerIsSeller && ($bad = $this->invalidCommissionInput($request, $categoryAccess, (int) ($existingSeller->module_id ?? 0)))) {
            return $bad;
        }
        if ($request->self_pickup_mode == 0 && $request->door_step_mode == 0) {
            return CommonHelper::responseError('at_least_one_delivery_mode_must_be_enabled');
        }
        // A seller changing their own login email or password proves it with the current password (an admin editing a seller does not).
        if ($callerIsSeller && $adminId && ($ownAdmin = Admin::find($adminId)) && (int) $ownAdmin->id === (int) auth()->id()) {
            $changesLogin = strcasecmp((string) $ownAdmin->email, (string) $request->email) !== 0 || $request->filled('password');
            if ($loginError = AdminAuthController::currentPasswordError($request, $ownAdmin, $changesLogin)) {
                return CommonHelper::responseError($loginError);
            }
        }
        if (isset($request->id)) {
            $record = Seller::find($request->id);

            if ($record) {

                $oldStatus = $record->status;
                DB::beginTransaction();

                $data = array();
                $data['username'] = $request->name;
                $data['email'] = $request->email;

                if (isset($request->password) && $request->password != "") {

                    $data['password'] = bcrypt($request->password);
                }
                Admin::where('id', $adminId)->update($data);
                if (!empty($data['password']) && ($changedAdmin = Admin::find($adminId))) {
                    CommonHelper::revokeUserTokens($changedAdmin, (int) $adminId === (int) auth()->id());
                }

                $record->name = $request->name;
                $record->email = $request->email;

                $record->mobile = $request->mobile;

                // Get default language to check if this is default language update
                $defaultLanguage = $this->languageService->getDefaultLanguage();
                $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

                // Only update translatable fields in main table if default language
                if ($isDefaultLanguage) {
                    $record->name = $request->name;
                    $record->store_name = $request->store_name;
                    $record->store_description = $request->store_description;
                }

                $record->street = $request->street;
                $record->pincode_id = ($request->pincode_id) ?? 0;
                $record->city_id = $request->city_id;
                // Not sent (e.g. 'all' from an app without the list): keep the stored list for a later switch back.
                // Which categories a seller may sell in is the admin's decision: a seller saving its own profile keeps it.
                if (!$callerIsSeller && $request->has('categories_ids')) {
                    $record->categories = $request->categories_ids ?? '';
                }
                if (!$callerIsSeller) {
                    $record->category_access = $categoryAccess;
                }
                $record->state = $request->state;
                // Only an admin changes the commission; a seller saving their profile must not.
                if ((int) auth()->user()->role_id !== \App\Models\Role::$roleSeller && $request->filled('commission')) {
                    $record->commission = $request->commission;
                }
                if ((int) auth()->user()->role_id !== \App\Models\Role::$roleSeller && in_array($request->commission_type, ['seller', 'category'], true)
                    && $record->commission_type !== $request->commission_type) {
                    $record->commission_type = $request->commission_type;
                    $commissionTypeChanged = true;
                }
                $record->latitude = $request->latitude;
                $record->longitude = $request->longitude;
                $record->place_name = $request->place_name;
                $record->formatted_address = $request->formatted_address;
                // The admin's per-seller privilege switches: a seller saving its own profile could turn off its product
                // approval or grant itself the OTP view, so only an admin writes them.
                if (!$callerIsSeller) {
                    $record->require_products_approval = $request->require_products_approval;
                    if ($request->has('customer_privacy')) {
                        $record->customer_privacy = (int) $request->customer_privacy;
                    }
                    $record->view_order_otp = $request->view_order_otp;
                    $record->assign_delivery_boy = $request->assign_delivery_boy;
                    $record->change_order_status_delivered = $request->change_order_status_delivered;
                }
                $record->self_pickup_mode = $request->self_pickup_mode ?? 0;
                $record->pickup_store_address = $request->pickup_store_address;
                $record->pickup_latitude = $request->pickup_latitude;
                $record->pickup_longitude = $request->pickup_longitude;
                $record->pickup_store_timings = $request->pickup_store_timings;
                $record->door_step_mode = $request->door_step_mode ?? 1;
                // Admin-only field (plan §2b) - this update() endpoint is admin-authenticated
                // only, so this is exactly the "only admin can change it afterward" path.
                // Sellers edit their own profile through this same endpoint, so the role is checked
                // here too - the disabled radio in the UI alone could be bypassed with a raw request.
                if ($request->filled('delivery_boy_source') && auth()->user()->role_id != Role::$roleSeller) {
                    $record->delivery_boy_source = $request->delivery_boy_source;
                }

                // A seller saving their own profile cannot change their approval status (admin decides).
                if (!$callerIsSeller) {
                    $record->status = $request->status;
                }
                if ($record->status == Seller::$statusActive || $request->status == Seller::$statusRegistered) {
                    $record->remark = null;
                } elseif (!$callerIsSeller) {
                    $record->remark = $request->remark;
                }
                // Reject with can_resubmit = 0 = Block (reject permanently); admin only.
                if (!$callerIsSeller && (int) $record->status === Seller::$statusRejected && $request->has('can_resubmit')) {
                    $record->status = \App\Services\RegistrationReviewService::rejectionStatus($request->boolean('can_resubmit'));
                }
                $record->slug = Str::slug($request->name);

                $oldLogo = $record->getRawOriginal('logo');
                $oldCustomValues = $record->custom_field_values ?? [];
                if ($request->hasFile('store_logo')) {
                    $file = $request->file('store_logo');
                    $fileName = \App\Helpers\SafeUpload::imageName($file);
                    $image = \App\Helpers\MediaStorage::disk()
                        ->putFileAs('sellers', $file, $fileName);
                    $record->logo = $image;
                }
                $record->custom_field_values = $this->normalizeCustomFieldValues($request, $record->custom_field_values ?? []);
                $record->save();
                if (!$callerIsSeller) {
                    \App\Services\RegistrationReviewService::afterStatusChange($record, $oldStatus, $record->remark, (int) auth()->id());
                }
                if (!$callerIsSeller && $record->commission_type === 'category') {
                    $this->syncCategoryCommissions($record, $request, $categoryAccess);
                }
                if (!empty($commissionTypeChanged)) {
                    CommonHelper::notifySellerCommissionType($record);
                }
                // Replaced logo / document uploads: old files go unless still used elsewhere.
                if ($request->hasFile('store_logo')) {
                    \App\Services\MediaUsageService::deleteReplaced($oldLogo, $record->getRawOriginal('logo'));
                }
                \App\Services\MediaUsageService::deleteReplacedCustomFiles('seller', $oldCustomValues, $record->custom_field_values);

                // Save/update translations - can accept single language_id or multiple translations array (JSON string)
                if ($request->has('translations')) {
                    $translations = $request->translations;

                    // If translations is a JSON string, decode it
                    if (is_string($translations)) {
                        $translations = json_decode($translations, true);
                    }

                    // Multiple translations sent as array
                    if (is_array($translations)) {
                        foreach ($translations as $translation) {
                            if (isset($translation['language_id'])) {
                                $translationData = [
                                    'name' => $translation['name'] ?? '',
                                    'store_name' => $translation['store_name'] ?? '',
                                    'store_description' => $translation['store_description'] ?? '',
                                ];
                                $record->saveTranslation($translation['language_id'], $translationData);
                            }
                        }
                    }
                } elseif ($request->has('language_id')) {
                    // Single translation (backward compatibility)
                    $translationData = [
                        'name' => $request->name ?? '',
                        'store_name' => $request->store_name ?? '',
                        'store_description' => $request->store_description ?? '',
                    ];
                    $record->saveTranslation($request->language_id, $translationData);
                }

                DB::commit();

                if ($oldStatus !== $record->status) {
                    try {
                        CommonHelper::sendMailAdminStatus("seller", $record, $record->status, $request->email);
                    } catch (\Exception $e) {
                        Log::error("Seller Update status send mail error", [$e->getMessage()]);
                    }
                }
            } else {
                // Deleted or unknown seller: report an error, not success (the form would say "saved").
                return CommonHelper::responseError('seller_not_found');
            }
        }
        return CommonHelper::responseSuccess('seller_updated_successfully');
    }

    /** Counts for the delete dialog (products, variants, images that go with the seller). */
    public function deletePreview(Request $request)
    {
        $seller = Seller::withTrashed()->find($request->id);
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        return CommonHelper::responseWithData(\App\Services\SellerDeletionService::impact($seller));
    }

    /** Delete a seller: all their products (with variants and images) go, the seller is soft-deleted. Needs confirm=1. */
    public function delete(Request $request)
    {
        $seller = Seller::find($request->id);
        if (!$seller) {
            return CommonHelper::responseSuccess('seller_already_deleted');
        }
        if (!\App\Services\DeliveryBoyDeletionService::agreed($request)) { // confirm=1 or agreement=1
            return CommonHelper::responseError('seller_delete_confirm_required');
        }
        \App\Services\SellerDeletionService::softDelete($seller);
        return CommonHelper::responseSuccess('seller_deleted_successfully');
    }

    /** "Deleted sellers" tab: remove a soft-deleted seller for good (files, login, row). Needs confirm=1. */
    public function forceDelete(Request $request)
    {
        $seller = Seller::onlyTrashed()->find($request->id);
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        if (!\App\Services\DeliveryBoyDeletionService::agreed($request)) { // confirm=1 or agreement=1
            return CommonHelper::responseError('seller_delete_confirm_required');
        }
        $error = \App\Services\SellerDeletionService::forceDelete($seller);
        return $error === '' ? CommonHelper::responseSuccess('seller_deleted_permanently') : CommonHelper::responseError($error);
    }

    public function updateStatus(Request $request)
    {
        $seller_id = $request->id ?? auth()->user()->seller->id ?? null;
        // Seller logins (seller/update_seller_status): their own account only, and they cannot approve /
        // unblock themselves - only step down (deactivate / remove). Approval stays with the admin.
        $callerIsSeller = (int) auth()->user()->role_id === \App\Models\Role::$roleSeller;
        if ($callerIsSeller) {
            $seller_id = auth()->user()->seller->id ?? null;
        }

        if ($seller_id) {
            $seller = Seller::find($seller_id);

            if ($seller && $callerIsSeller && (int) $request->status !== (int) $seller->status) {
                // A seller may step down (deactivate / remove) and switch itself back on, but only from its own
                // deactivation: approval, unblocking and an admin's deactivation stay with the admin.
                $to = (int) $request->status;
                $from = (int) $seller->status;
                $selfOn = $to === Seller::$statusActive && $from === Seller::$statusDeactivated && (bool) $seller->self_deactivated;
                if (!$selfOn && !in_array($to, [Seller::$statusDeactivated, Seller::$statusRemoved], true)) {
                    return CommonHelper::responseError('unauthorized_access_2');
                }
                // Switching off needs every order delivered, cancelled or returned first.
                if ($to === Seller::$statusDeactivated && $from === Seller::$statusActive) {
                    $open = \App\Models\OrderItem::where('seller_id', $seller->id)
                        ->whereNotIn('active_status', array_merge(\App\Models\OrderStatusList::finalStatuses(), [\App\Models\OrderStatusList::$paymentPending]))
                        ->distinct('order_id')->count('order_id');
                    if ($open > 0) {
                        return CommonHelper::responseError(__('seller_switch_off_open_orders', ['count' => $open]));
                    }
                }
            }

            if ($seller) {
                $oldStatus = (int) $seller->status;
                $newStatus = (int) $request->status;
                // "Reject permanently" (can_resubmit = 0) = Block; admin only.
                if (!$callerIsSeller && $newStatus === Seller::$statusRejected && $request->has('can_resubmit')) {
                    $newStatus = \App\Services\RegistrationReviewService::rejectionStatus($request->boolean('can_resubmit'));
                }
                $seller->status = $newStatus;
                // Only the seller's own switch-off is marked; any other change (admin, approval) clears it.
                $seller->self_deactivated = $callerIsSeller && $newStatus === Seller::$statusDeactivated;
                // Unblock / re-saving a rejection without a new reason keeps the last reason.
                if (!(in_array($newStatus, [Seller::$statusRejected, Seller::$statusBlocked], true) && trim((string) $request->remark) === '')) {
                    $seller->remark = $request->remark ?? "";
                }
                $seller->save();
                // Rejection / block: history row (see RegistrationReviewService::afterStatusChange).
                \App\Services\RegistrationReviewService::afterStatusChange($seller, $oldStatus, $request->remark, (int) auth()->id());

                // Match status with strict comparison
                $status_name = match ((int) $request->status) {
                    Seller::$statusActive => Seller::$Active,
                    Seller::$statusDeactivated => Seller::$Deactivated,
                    Seller::$statusRejected => Seller::$Rejected,
                    Seller::$statusRegistered => Seller::$Registered,
                    Seller::$statusRemoved => Seller::$Removed,
                    Seller::$statusBlocked => Seller::$Blocked,
                    default => 'Unknown Status', // Handles unexpected cases
                };

                // Send admin notification email
                $user = Admin::find($seller->admin_id);
                if ($user) {
                    try {
                        CommonHelper::sendMailAdminStatus("seller", $seller, $seller->status, $user->email);
                    } catch (\Exception $e) {
                        Log::error("Approve Seller status send mail error", [$e->getMessage()]);
                    }
                }

                return CommonHelper::responseSuccess(__('seller_status_successfully', ['status' => $status_name]));
            } else {
                return CommonHelper::responseError('seller_not_found');
            }
        }

        return CommonHelper::responseError('seller_id_is_required');
    }
    public function getStatus(Request $request)
    {
        $seller_id = $request->id ?? auth()->user()->seller->id ?? null;
        if ((int) auth()->user()->role_id === \App\Models\Role::$roleSeller) {
            $seller_id = auth()->user()->seller->id ?? null; // sellers (and their staff: the employer) read their own status only
        }

        if (!$seller_id) {
            return CommonHelper::responseError('seller_id_is_required');
        }

        $seller = Seller::find($seller_id);

        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }

        $data = ['status' => $seller->status,'remark' => $seller->remark ?? ""];

        return CommonHelper::responseWithData($data);
    }

    /**
     * Admin only. When the seller is on the category-wise type, every selected category needs its own rate
     * (0 to 100, 0 = no commission). Returns an error response, or null when the input is fine.
     */
    private function invalidCommissionInput(Request $request, string $categoryAccess = Seller::CATEGORY_ACCESS_SELECTED, int $moduleId = 0)
    {
        $type = $request->commission_type === 'category' ? 'category' : 'seller';
        if ($type === 'seller') {
            if (!$request->has('commission') || !is_numeric($request->commission) || (float) $request->commission < 0 || (float) $request->commission > 100) {
                return CommonHelper::responseError('commission_percentage_invalid');
            }
            return null;
        }
        $rates = json_decode((string) $request->category_commissions, true);
        $rates = is_array($rates) ? $rates : [];
        $ids = $this->commissionCategoryIds($request, $categoryAccess, $moduleId);
        foreach ($ids as $id) {
            $v = $rates[$id] ?? null;
            if ($v === null || $v === '' || !is_numeric($v) || (float) $v < 0 || (float) $v > 100) {
                return CommonHelper::responseError('commission_required_for_each_category');
            }
        }
        return null;
    }

    /**
     * Categories that need a rate on the category-wise type: the chosen list for 'selected', and every active root
     * category of the module for 'all' (sub-categories use their parent's rate, see CommissionResolver).
     */
    private function commissionCategoryIds(Request $request, string $categoryAccess, int $moduleId): array
    {
        if ($categoryAccess === Seller::CATEGORY_ACCESS_ALL) {
            $query = \App\Models\Category::withoutGlobalScopes()->where('status', 1)->where('parent_id', 0);
            if ($moduleId) {
                $query->where('module_id', $moduleId);
            }
            return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        return array_values(array_filter(array_map('intval', explode(',', (string) $request->categories_ids))));
    }

    /** Save the per-category rates (category-wise type): one rate per selected category; others are removed. */
    private function syncCategoryCommissions(Seller $seller, Request $request, string $categoryAccess = Seller::CATEGORY_ACCESS_SELECTED): void
    {
        $rates = json_decode((string) $request->category_commissions, true);
        $rates = is_array($rates) ? $rates : [];
        $ids = $this->commissionCategoryIds($request, $categoryAccess, (int) $seller->module_id);

        \App\Models\CommissionRule::where('seller_id', $seller->id)->whereNotIn('category_id', $ids ?: [0])->delete();
        $changed = [];
        foreach ($ids as $id) {
            $rate = round((float) $rates[$id], 2);
            $rule = \App\Models\CommissionRule::where(['seller_id' => $seller->id, 'category_id' => $id])->first();
            if (!$rule || (float) $rule->rate_percent !== $rate) {
                $changed[(string) (\App\Models\Category::withoutGlobalScopes()->find($id)->name ?? $id)] = $rate;
            }
            \App\Models\CommissionRule::updateOrCreate(
                ['seller_id' => $seller->id, 'category_id' => $id],
                ['rate_percent' => $rate, 'status' => 1, 'created_by' => auth()->id()]
            );
        }
        if ($changed) {
            CommonHelper::notifySellerCategoryRates($seller, $changed);
        }
    }

    /** Category access new sellers start with (Settings > Seller Setting): 'all' or 'selected'. Public (registration form). */
    public function getDefaultCategoryAccess()
    {
        return CommonHelper::responseWithData(['category_access' => Seller::defaultCategoryAccess()]);
    }

    /**
     * Kept for older apps that still read it at registration: there is no global commission any more, so this
     * returns 0 (the admin sets a seller's default rate and the category rates).
     */
    public function getSellerCommission()
    {
        return CommonHelper::responseWithData(['variable' => 'seller_commission', 'value' => '0']);
    }
}
