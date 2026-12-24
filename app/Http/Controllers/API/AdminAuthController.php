<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\City;
use App\Models\CustomField;
use App\Models\DeliveryBoy;
use App\Models\Role;
use App\Models\Seller;
use App\Models\AdminToken;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AdminAuthController extends Controller
{
    public function login(Request $request)
    {
        $requestData = $request->all();
        $validator = Validator::make($requestData, [
            'email' => 'email|required',
            'password' => 'required'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // Per account on top of the route's per-IP throttle: many addresses cannot guess one login's password. A wrong
        // email and a wrong password get the same answer and the same work, so the response does not tell which emails exist.
        // Two counters: this address on this account (10 wrong tries) and the account from anywhere (100). A stranger can
        // therefore not lock the owner out of the account with a handful of bad tries from one place; the owner's own
        // address keeps its own budget.
        $loginKey = 'panel_login:' . sha1(strtolower((string) $request->email) . '|' . $request->ip());
        $loginKeyAny = 'panel_login_any:' . sha1(strtolower((string) $request->email));
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($loginKey, 10)
            || \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($loginKeyAny, 100)) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        if ($request->type == 3) {
            // Not eager-loaded: a seller user's `seller` (its employer) only resolves lazily (see Admin::seller()).
            $user = Admin::where('email', request()->email)->first();

            // The seller login (panel and seller app) also signs in seller users; `seller` is then the employer.
            if ($user && !$user->seller) {
                $user = null;
            }
        } elseif ($request->type == 4) {
            $user = Admin::with('deliveryBoy')->where('email', request()->email)->first();
            if ($user && !$user->deliveryBoy) {
                $user = null;
            }
        } else {
            $user = Admin::where('email', request()->email)->first();
        }

        // Unknown email: still run one password hash check so the time taken does not give it away.
        $passwordOk = Hash::check((string) request()->password, $user ? (string) $user->password : '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if (!$user || !$passwordOk) {
            if ($user) {
                \App\Support\ActivityRecorder::recordLogin($user, $request, false);
            }
            \Illuminate\Support\Facades\RateLimiter::hit($loginKey, 900);
            \Illuminate\Support\Facades\RateLimiter::hit($loginKeyAny, 900);
            return CommonHelper::responseError('email_password_is_wrong');
        }
        \Illuminate\Support\Facades\RateLimiter::clear($loginKey);

        $otherRoleIds = array(Role::$roleSeller, Role::$roleDeliveryBoy);

        // Seller users: only on the seller login, and refused while the seller user, its role or its seller is not active.
        $isSellerUser = $user->isSellerUser();
        if ($isSellerUser) {
            if ((int) $request->type !== 3) {
                return CommonHelper::responseError('email_password_is_wrong');
            }
            if ($reason = \App\Support\SellerUserAccess::blockReason($user)) {
                return CommonHelper::responseError($reason);
            }
        }

        if ($user->role_id == Role::$roleSeller && isset($user->seller) && $user->seller->status == Seller::$statusRegistered) {
            return CommonHelper::responseError('your_request_under_review_you_will_get_notification_after_get_approval');
        }

        if ($user->role_id == Role::$roleSeller && isset($user->seller) && $user->seller->status == Seller::$statusRejected) {
            return $this->rejectedLoginResponse($request, $user, $user->seller);
        }

        if ($user->role_id == Role::$roleSeller && isset($user->seller) && $user->seller->status == Seller::$statusBlocked) {
            return CommonHelper::responseError('your_account_is_blocked_please_contact_to_administrator_for_activate');
        }

        //If delivery boy
        if ($user->role_id == Role::$roleDeliveryBoy && isset($user->deliveryBoy) && $user->deliveryBoy->status == DeliveryBoy::$statusRegistered) {
            return CommonHelper::responseError('your_request_under_review_you_will_get_notification_after_get_approval');
        }

        if ($user->role_id == Role::$roleDeliveryBoy && isset($user->deliveryBoy) && $user->deliveryBoy->status == DeliveryBoy::$statusRejected) {
            return $this->rejectedLoginResponse($request, $user, $user->deliveryBoy);
        }

        if ($user->role_id == Role::$roleDeliveryBoy && isset($user->deliveryBoy) && $user->deliveryBoy->status == DeliveryBoy::$statusBlocked) {
            return CommonHelper::responseError('your_account_is_blocked_please_contact_to_administrator_for_activate');
        }

        Auth::login($user, false);

        if (isset($request->fcm_token) && !empty($request->fcm_token)) {
            $type = "";
            $user_id = $user->id;

            if ($user->role_id == Role::$roleSeller) {
                $type = Role::$roleNameSeller;
            } elseif ($user->role_id == Role::$roleDeliveryBoy) {
                $type = Role::$roleNameDeliveryBoy;
            } elseif ($user->role_id == Role::$roleAdmin) {
                $type = Role::$roleNameAdmin;
            } elseif ($user->role_id == Role::$roleSuperAdmin) {
                $type = Role::$roleNameSuperAdmin;
            }

            $language_id = $request->input('language_id') ?: CommonHelper::getDefaultLanguageId();
            AdminToken::updateOrCreate(
                ['user_id' => $user_id, 'fcm_token' => $request->fcm_token],
                ['type' => $type, 'platform' => $request->platform ?? 'android', 'language_id' => $language_id]
            );
        }

        $tokenResult = $user->createToken('authToken');
        $accessToken = $tokenResult->accessToken;
        \App\Support\ActivityRecorder::recordLogin($user, $request, true);

        // Build user array; seller/delivery_boy name at root from main table (not lang-wise)
        $userArray = $user->toArray();
        if (!empty($userArray['seller'])) {
            $userArray['seller']['name'] = $user->seller->getAttributeValue('name') ?? '';
            $userArray['seller']['store_name'] = $user->seller->getAttributeValue('store_name') ?? '';
        }
        if ((int) $request->type === 3) {
            $userArray = array_merge($userArray, self::sellerUserFields($user));
        }
        // A staff login (seller user) gets only what the panel shell needs of the employer's record; never the
        // tax number, PAN, identity / address-proof links, balance, commission or contact details.
        if ($isSellerUser && !empty($userArray['seller']) && is_array($userArray['seller'])) {
            $userArray['seller'] = self::staffSellerView($userArray['seller']);
        }
        if ($user->deliveryBoy) {
            $key = isset($userArray['delivery_boy']) ? 'delivery_boy' : 'deliveryBoy';
            if (!empty($userArray[$key])) {
                $userArray[$key]['name'] = $user->deliveryBoy->getAttributeValue('name') ?? '';
            }
        }
        // The web panel (axios sends X-Requested-With) gets its token as an httpOnly cookie and never sees it in the
        // response body, so a script on the page cannot read it. The mobile apps still receive `access_token`.
        if ($request->header('X-Requested-With') === 'XMLHttpRequest') {
            $expiresAt = $tokenResult->token->expires_at ?? null;
            $minutes = $expiresAt ? max(1, (int) now()->diffInMinutes($expiresAt, false)) : 60 * 24 * 7;
            // Own cookie and session key per panel, so the admin, seller and delivery boy panels can be signed in at once.
            $panel = \App\Support\PanelSession::panelForRole($user->role_id);
            if ($request->hasSession()) {
                $request->session()->put('panel_user.' . $panel, (int) $user->id);
            }
            return CommonHelper::responseWithData(['user' => $userArray])
                ->withCookie(cookie(\App\Support\PanelSession::cookieName($panel), $accessToken, $minutes, '/', null, $request->isSecure(), true, false, 'strict'))
                ->withCookie(cookie()->forget(\App\Http\Middleware\PanelTokenCookie::COOKIE));
        }

        $res = ['user' => $userArray, 'access_token' => $accessToken];
        return CommonHelper::responseWithData($res);
    }

    /**
     * Rejected seller / delivery boy. Same shape as before (error + data {status, remark}) plus can_resubmit and
     * rejection_count. When the request may be corrected (can_resubmit), the account signs in in "resubmission mode":
     * the apps get `resubmit_token` (a normal access token; EnsurePanelAccess limits it to the person's own
     * registration form, logout and the look-ups that form needs), the web panel gets the usual httpOnly cookie plus
     * `resubmit_mode` and `user`. Permanently rejected: no token, as before.
     */
    private function rejectedLoginResponse(Request $request, Admin $user, $subject)
    {
        $summary = \App\Services\RegistrationReviewService::summary($subject);
        $data = [
            'status' => $subject->status,
            'remark' => $subject->remark ?? '',
            'can_resubmit' => $summary['can_resubmit'],
            'rejection_count' => $summary['rejection_count'],
        ];
        if (!$summary['can_resubmit']) {
            return CommonHelper::responseErrorWithData('your_request_rejected_please_contact_to_administrator_for_approval', $data);
        }

        $tokenResult = $user->createToken('authToken');
        $data['resubmit_mode'] = true;
        if ($request->header('X-Requested-With') === 'XMLHttpRequest') {
            $user->unsetRelation('seller')->unsetRelation('deliveryBoy');
            $user->load($subject instanceof Seller ? 'seller' : 'deliveryBoy');
            $data['user'] = $user->toArray();
            $expiresAt = $tokenResult->token->expires_at ?? null;
            $minutes = $expiresAt ? max(1, (int) now()->diffInMinutes($expiresAt, false)) : 60 * 24 * 7;
            $panel = \App\Support\PanelSession::panelForRole($user->role_id);
            if ($request->hasSession()) {
                $request->session()->put('panel_user.' . $panel, (int) $user->id);
            }
            return CommonHelper::responseErrorWithData('your_request_needs_changes_please_correct_and_resubmit', $data)
                ->withCookie(cookie(\App\Support\PanelSession::cookieName($panel), $tokenResult->accessToken, $minutes, '/', null, $request->isSecure(), true, false, 'strict'));
        }
        $data['resubmit_token'] = $tokenResult->accessToken;
        return CommonHelper::responseErrorWithData('your_request_rejected_please_contact_to_administrator_for_approval', $data);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->token();
        if ($token) {
            $token->revoke();
        }
        // Sign out of THIS panel only: its session key and cookie. Other panels signed in in the same browser stay signed in.
        $panel = \App\Support\PanelSession::panelForRole($request->user()->role_id);
        try {
            if ($request->hasSession()) {
                $request->session()->forget('panel_user.' . $panel);
                $webUser = Auth::guard('web')->user();
                if ($webUser && (int) $webUser->id === (int) $request->user()->id) {
                    Auth::guard('web')->logout();
                }
                $request->session()->regenerateToken();
            }
        } catch (\Throwable $e) {
            // no session on this request
        }
        if (isset($request->fcm_token)) {
            AdminToken::where('user_id', $request->user()->id)
                ->where('fcm_token', $request->fcm_token)
                ->delete();
        }
        return CommonHelper::responseSuccess(__('you_have_been_successfully_logged_out'))
            ->withCookie(cookie()->forget(\App\Support\PanelSession::cookieName($panel)))
            ->withCookie(cookie()->forget(\App\Http\Middleware\PanelTokenCookie::COOKIE));
    }

    /**
     * Changing the login email or password of a seller / rider needs the current password: a stolen or left-open session
     * must not be able to take the account over. 5 wrong tries per account in 15 minutes. Returns an error key or null.
     */
    public static function currentPasswordError(Request $request, Admin $admin, bool $changesLogin): ?string
    {
        if (!$changesLogin) {
            return null;
        }
        $limiter = \Illuminate\Support\Facades\RateLimiter::class;
        $key = 'login_change:' . $admin->id;
        if ($limiter::tooManyAttempts($key, 5)) {
            return 'too_many_attempts_try_again_later';
        }
        if (!$request->filled('current_password')) {
            return 'current_password_is_required';
        }
        if (!Hash::check((string) $request->input('current_password'), (string) $admin->password)) {
            $limiter::hit($key, 900);
            return 'current_password_is_wrong';
        }
        $limiter::clear($key);
        return null;
    }

    public function forgetPassword(Request $request)
    {

        $requestData = $request->all();
        $validator = Validator::make($requestData, [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Deleting a seller removes the sellers row but leaves its login in `admins`, so `exists:admins` alone still
        // passes for a deleted seller. A seller login with no seller behind it is not a registered account.
        $account = Admin::where('email', $request->email)->first();
        // The answer is the same for a registered and an unknown email, so the form cannot be used to find out who has an account.
        if (!$account || ($account->role_id == Role::$roleSeller && !$account->seller)) {
            return CommonHelper::responseSuccess('we_have_e_mailed_your_password_reset_link');
        }

        $token = time() . Str::random(30);

        // Only a hash of the token is stored; the mailed token is the only copy.
        DB::table('password_resets')->insert([
            'email' => $request->email,
            'token' => hash('sha256', $token),
            'created_at' => Carbon::now()
        ]);

        $data = array();
        $data['type'] = "forgot_password";
        $data['token'] = $token;
        CommonHelper::sendMail($request->email, "Reset Password", $data);

        return CommonHelper::responseSuccess('we_have_e_mailed_your_password_reset_link');
    }

    public function resetPassword(Request $request)
    {

        $requestData = $request->all();
        // One endpoint for every panel login (admins, sellers, seller users, delivery boys): min 8, the same as
        // seller/change_password and seller users' own passwords (SellerUsersController), so a reset cannot set a
        // shorter password than a change would accept.
        $validator = Validator::make($requestData, [
            'password' => 'required|string|min:8|max:191|confirmed',
            'password_confirmation' => 'required'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Tokens expire after config('auth.passwords.users.expire') minutes (60), like Laravel's own broker.
        // The token is used up and the password changed in one transaction: the delete is the claim (only one request can
        // delete the row), so two parallel resets cannot both succeed and a failure leaves the token usable.
        $tokenHash = hash('sha256', (string) $request->token);
        $done = DB::transaction(function () use ($request, $tokenHash) {
            $row = DB::table('password_resets')->where('token', $tokenHash)
                ->where('created_at', '>=', Carbon::now()->subMinutes((int) config('auth.passwords.users.expire', 60)))
                ->lockForUpdate()->first();
            if (!$row || !DB::table('password_resets')->where('token', $tokenHash)->delete()) {
                return false;
            }
            $admin = Admin::where('email', $row->email)->first();
            if ($admin) {
                $admin->update(['password' => bcrypt($request->password), 'remember_token' => Str::random(60)]);
                CommonHelper::revokeTokensAfterPasswordChange($admin);
                // Web sessions of this login end too (database session driver); other drivers have no per-user list.
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                        DB::table('sessions')->where('user_id', $admin->id)->delete();
                    }
                } catch (\Throwable $e) {
                    // sessions without a user_id column: nothing to end
                }
            }
            DB::table('password_resets')->where(['email' => $row->email])->delete();
            return true;
        });

        if (!$done) {
            return CommonHelper::responseError('invalid_token');
        }

        return CommonHelper::responseSuccess('password_updated_successfully');
    }

    /*Seller*/
    /**
     * Decode the custom_field_values payload (JSON string or array keyed by custom_field_id),
     * store any uploaded files for 'file' type custom fields (mirrors the same
     * time()_rand().ext + Storage::putFileAs pattern used for the other seller/delivery boy
     * uploads in this controller), verify every active + required custom field for the given
     * module has a non-empty value, and return the normalized array ready to be stored as JSON.
     *
     * Returns ['error' => 'message'] on validation failure, otherwise ['values' => array].
     */
    private function processCustomFieldValues(Request $request, $module, $storageFolder, array $extra = [])
    {
        $values = $request->input('custom_field_values');
        if (is_string($values)) {
            $decoded = json_decode($values, true);
            $values = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [];
        }
        if (!is_array($values)) {
            $values = [];
        }
        $values = array_replace($extra, $values);

        $customFields = CustomField::where('module', $module)->where('status', 1)->get();

        foreach ($customFields as $field) {
            if ($field->type !== 'file') {
                continue;
            }

            // EM-114: only the stored value or a new upload; a path string from the request is dropped.
            if (array_key_exists($field->id, $extra)) {
                $values[$field->id] = $extra[$field->id];
            } else {
                unset($values[$field->id]);
            }
            if ($request->hasFile('custom_field_file_' . $field->id)) {
                \App\Helpers\SafeUpload::checkDocument($request->file('custom_field_file_' . $field->id)); // picture or PDF, 5 MB, by content (same as product fields)
                // Identity cards, licences, address proofs: private storage, random name (see MediaStorage::putPrivate).
                $values[$field->id] = \App\Helpers\MediaStorage::putPrivate($storageFolder, $request->file('custom_field_file_' . $field->id));
            }
        }

        foreach ($customFields as $field) {
            if (!$field->is_required) {
                continue;
            }
            $value = $values[$field->id] ?? null;
            if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                return ['error' => $field->name . ' is required.'];
            }
        }

        return ['values' => $values];
    }

    /**
     * tax_name/tax_number/pan_number/national_id_card/address_proof/bank_* columns were dropped
     * from sellers - SellerRegister.vue and SellerDetails.vue still submit them under their old
     * plain field names, so map those onto the matching module=seller CustomField (seeded with
     * the same name in version_4_0_0) instead of a DB column.
     */
    private function sellerCustomFieldIds(): array
    {
        return CustomField::where('module', 'seller')
            ->whereIn('name', ['Tax Name', 'Tax Number', 'PAN Number', 'NID (National ID)', 'Address Proof', 'Bank Name', 'Bank A/C No.', 'Bank IFSC', 'A/C Name'])
            ->pluck('id', 'name')
            ->all();
    }

    private function mapLegacySellerFieldsToCustomFieldValues(Request $request, array $existingValues = []): array
    {
        $ids = $this->sellerCustomFieldIds();
        $values = $existingValues;

        $textFields = [
            'tax_name' => 'Tax Name',
            'tax_number' => 'Tax Number',
            'pan_number' => 'PAN Number',
            'bank_name' => 'Bank Name',
            'account_number' => 'Bank A/C No.',
            'ifsc_code' => 'Bank IFSC',
            'account_name' => 'A/C Name',
        ];
        foreach ($textFields as $requestKey => $fieldName) {
            if (!$request->filled($requestKey) || !isset($ids[$fieldName])) {
                continue;
            }
            $values[$ids[$fieldName]] = $request->input($requestKey);
        }

        $fileFields = [
            'national_id_card' => 'NID (National ID)',
            'address_proof' => 'Address Proof',
        ];
        foreach ($fileFields as $requestKey => $fieldName) {
            if (!$request->hasFile($requestKey) || !isset($ids[$fieldName])) {
                continue;
            }
            $file = $request->file($requestKey);
            // Identity and address documents: a picture or a PDF up to 5 MB, in private storage with a random name.
            \App\Helpers\SafeUpload::checkDocument($file);
            $values[$ids[$fieldName]] = \App\Helpers\MediaStorage::putPrivate('sellers', $file);
        }

        return $values;
    }

    /**
     * The store cities a seller serves, from the form: one id, a comma list ("3,5") or an array. Returns the unique ids that
     * exist, or null when none is valid. The first one gives the store's map point (as the single city did).
     */
    private function sellerCityIds($raw): ?array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = collect($parts)->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->values();
        if ($ids->isEmpty()) {
            return null;
        }
        $found = City::whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v);
        $ids = $ids->filter(fn ($v) => $found->contains($v))->values();
        return $ids->isEmpty() ? null : $ids->all();
    }

    /**
     * Same idea as sellerCustomFieldIds()/mapLegacySellerFieldsToCustomFieldValues() above, for
     * delivery_boy - driving_license/national_identity_card/ifsc_code/bank_name/
     * bank_account_number/account_name/address/other_payment_information were dropped as columns.
     */
    private function deliveryBoyCustomFieldIds(): array
    {
        return CustomField::where('module', 'delivery_boy')
            ->whereIn('name', ['Driving License', 'National ID Card', 'Bank Name', 'Bank A/C No.', 'Bank IFSC Code', 'A/C Name', 'Address', 'Other Payment Info'])
            ->pluck('id', 'name')
            ->all();
    }

    private function mapLegacyDeliveryBoyFieldsToCustomFieldValues(Request $request, array $existingValues = []): array
    {
        $ids = $this->deliveryBoyCustomFieldIds();
        $values = $existingValues;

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
            $file = $request->file($requestKey);
            \App\Helpers\SafeUpload::checkDocument($file);
            $values[$ids[$fieldName]] = \App\Helpers\MediaStorage::putPrivate($folder, $file);
        }

        return $values;
    }

    public function sellerRegister(Request $request)
    {
        // Sellers pick their store city; with no cities added yet, registration is closed (the form says so too).
        if (!\App\Models\City::query()->exists()) {
            return CommonHelper::responseError(__('seller_registration_no_cities'));
        }

        $requestData = $request->all();
        // 'all' = every category of the module (no list needed); 'selected' = categories_ids. Older apps that send only
        // categories_ids get 'selected'; nothing sent = the admin's default for new sellers.
        $categoryAccess = Seller::categoryAccessFromRequest($request);

        // This public route never reuses an existing login. It used to hand the login of a rejected applicant to anyone who
        // typed that email (new password, record overwritten, owner's tokens revoked). A rejected applicant corrects the
        // request through seller/details, behind the token it already holds; here the email is simply taken.
        $reusableAdmin = null;
        $existingSeller = null;

        $validator = Validator::make($requestData, [
            'name' => 'required|string|max:255',
            'email' => ['email', 'required', Rule::unique('admins', 'email')->ignore($reusableAdmin->id ?? null)],
            'mobile' => 'required|string|max:30',
            'password' => 'min:6|required_with:confirm_password|same:confirm_password',
            'categories_ids' => $categoryAccess === Seller::CATEGORY_ACCESS_SELECTED ? 'required' : 'nullable',
            'store_name' => 'required',
            'city_id' => 'required',
            'store_logo' => 'required|mimes:jpeg,jpg,png,gif,webp,pdf',
            'store_description' => 'required',
            'module_id' => 'required|exists:modules,id',
            'delivery_boy_source' => 'nullable|in:shared,own',
        ], [
            // Neutral on purpose: it must not tell a stranger which emails already have a panel account.
            'email.unique' => 'registration_could_not_be_completed_with_this_email',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Sellers pick main categories of their module; with none added yet, registration is closed.
        $hasCategories = \App\Models\Category::withoutGlobalScopes()
            ->where('module_id', $request->module_id)->where('parent_id', 0)->exists();
        if (!$hasCategories) {
            return CommonHelper::responseError(__('seller_registration_no_categories'));
        }

        $oldSellerCustomValues = $existingSeller ? ($existingSeller->custom_field_values ?? []) : [];
        $customFieldResult = $this->processCustomFieldValues($request, 'seller', 'sellers', $this->mapLegacySellerFieldsToCustomFieldValues($request, $oldSellerCustomValues));
        if (isset($customFieldResult['error'])) {
            return CommonHelper::responseError($customFieldResult['error']);
        }

        DB::beginTransaction();
        try {
            if ($reusableAdmin) {
                $reusableAdmin->update([
                    'username' => $request->name,
                    'email' => $request->email,
                    'password' => bcrypt($request->password),
                ]);
                CommonHelper::revokeTokensAfterPasswordChange($reusableAdmin);
                $admin = $reusableAdmin;
                $seller = $existingSeller;
                $seller->remark = null;
                $seller->resubmitted_at = now();
            } else {
                $admin = Admin::create([
                    'username' =>  $request->name,
                    'store_name' => $request->store_name ?? "",
                    'email' => $request->email,
                    'password' => bcrypt($request->password),
                    'role_id' => Role::$roleSeller,
                    'created_by' => 0,
                ]);
                $seller = new Seller();
            }
            $oldSellerLogo = $existingSeller ? $existingSeller->getRawOriginal('logo') : null;
            $seller->admin_id = $admin->id;
            $seller->module_id = $request->module_id ?: 1;
            $seller->name = $request->name;
            $seller->slug = $request->store_name ?? "";
            $seller->store_name = $request->store_name;
            $seller->email = $request->email;
            $seller->mobile = $request->mobile;
            $seller->status = Seller::$statusRegistered;
            $seller->categories = $request->categories_ids ?? '';
            $seller->category_access = $categoryAccess;
            $sellerCityIds = $this->sellerCityIds($request->city_id);
            if (!$sellerCityIds) {
                DB::rollBack();
                return CommonHelper::responseError('select_or_search_city');
            }
            $seller->city_id = implode(',', $sellerCityIds);
            $seller->store_description = $request->store_description;
            $seller->commission = 0; // never trust the request; the admin sets the seller's default rate and category rates
            // Chosen once at registration (plan §2b) - only an admin can change this
            // afterward via SellerApiController::save/update, never the seller themselves.
            $seller->delivery_boy_source = $request->delivery_boy_source ?: 'shared';

            // Store latitude and longitude from the first selected city
            $city = City::find($sellerCityIds[0]);
            if ($city) {
                $seller->latitude = $city->latitude;
                $seller->longitude = $city->longitude;
                $seller->formatted_address = $city->formatted_address;
                $seller->place_name = $city->zone;
                $seller->street = $city->formatted_address;
            }

            if ($request->hasFile('store_logo')) {
                $file = $request->file('store_logo');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('sellers', $file, $fileName);
                $seller->logo = $image;
            }

            $seller->custom_field_values = $customFieldResult['values'];
            $seller->save();
            if ($existingSeller) {
                if ($request->hasFile('store_logo')) {
                    \App\Services\MediaUsageService::deleteReplaced($oldSellerLogo, $seller->getRawOriginal('logo'));
                }
                \App\Services\MediaUsageService::deleteReplacedCustomFiles('seller', $oldSellerCustomValues, $seller->custom_field_values);
                \App\Services\RegistrationReviewService::notifyResubmitted($seller);
            }

            try {
                CommonHelper::sendMailAdminStatus("seller", $seller, $seller->status, $request->email);
            } catch (\Exception $e) {
                Log::error("Register Seller status send mail error", [$e->getMessage()]);
            }

            DB::commit();
            return CommonHelper::responseSuccess('seller_registration_successful_your_request_send_to_admin_and_will_approve_soon_thank_you');
        } catch (\Exception $e) {
            Log::info("Seller Register Error : ", [$e->getMessage()]);
            DB::rollBack();
            return CommonHelper::responseError('something_went_wrong');
        }
    }

    /**
     * POST seller/details: the seller's registration form again (Complete profile / resubmit after a rejection).
     * Same fields and rules as sellerRegister() (SellerRegister.vue is used for both pages, mode "details"), except:
     * the password is optional (changed only when filled), the email may stay the seller's own, and files already on
     * the record count as present (re-uploading is optional). Fields older apps still send (street, state, latitude,
     * longitude, place_name, formatted_address, pincode_id, tax / bank fields, national_id_card, address_proof, the
     * store options) are accepted and saved when present, never required.
     */
    public function saveSellerDetails(Request $request)
    {
        $admin = auth()->user();

        $record = Seller::withoutGlobalScopes()->where('admin_id', $admin->id)->whereNull('deleted_at')->first();
        if (!$record) {
            $record = new Seller();
            $record->admin_id = $admin->id;
            $record->name = $admin->username;
            $record->email = $admin->email;
            $record->status = Seller::$statusRegistered;
            $record->category_access = Seller::defaultCategoryAccess();
            $record->module_id = $request->module_id ?: 1;
            $record->save();
        }
        // A rejected request (status 2) is saved like one in registration and then sent again.
        $isResubmission = (int) $record->status === Seller::$statusRejected;
        $inRegistration = $isResubmission || (int) $record->status === Seller::$statusRegistered;
        // Only a seller still in registration may pick their category access; afterwards only the admin changes it.
        $categoryAccess = Seller::categoryAccessFromRequest($request, $record, !$inRegistration);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['email', 'required', Rule::unique('admins', 'email')->ignore($admin->id)],
            'mobile' => 'required|string|max:30',
            'password' => 'nullable|min:6|same:confirm_password',
            // Like registration: 'selected' needs a list (an older app that sends none keeps the stored list).
            'categories_ids' => $categoryAccess === Seller::CATEGORY_ACCESS_SELECTED
                && ($request->has('categories_ids') || trim((string) $record->getRawOriginal('categories')) === '') ? 'required' : 'nullable',
            'store_name' => 'required',
            'city_id' => 'required',
            'store_logo' => (($record->getRawOriginal('logo') ?? '') === '' ? 'required|' : 'nullable|') . 'mimes:jpeg,jpg,png,gif,webp,pdf',
            'store_description' => 'required',
            'module_id' => 'nullable|exists:modules,id',
            'delivery_boy_source' => 'nullable|in:shared,own',
            // Older apps:
            'national_id_card' => 'nullable|mimes:jpeg,jpg,png,gif,webp,pdf',
            'address_proof' => 'nullable|mimes:jpeg,jpg,png,gif,webp,pdf',
        ], [
            // Neutral on purpose: it must not tell a stranger which emails already have a panel account.
            'email.unique' => 'registration_could_not_be_completed_with_this_email',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($loginError = self::currentPasswordError($request, $admin, strcasecmp((string) $admin->email, (string) $request->email) !== 0 || $request->filled('password'))) {
            return CommonHelper::responseError($loginError);
        }

        // Custom fields: same check as registration; values already on the record (files too) count as present.
        $existingCustomFieldValues = $record->custom_field_values ?? [];
        $customFieldResult = $this->processCustomFieldValues($request, 'seller', 'sellers', $this->mapLegacySellerFieldsToCustomFieldValues($request, $existingCustomFieldValues));
        if (isset($customFieldResult['error'])) {
            return CommonHelper::responseError($customFieldResult['error']);
        }

        $record->name = $request->name;
        $record->email = $request->email;
        $record->mobile = $request->mobile;
        $record->store_name = $request->store_name;
        $record->store_description = $request->store_description;
        if ($request->has('categories_ids') || $request->has('categories')) {
            $record->categories = $request->input('categories_ids', $request->input('categories')) ?? '';
        }
        $record->category_access = $categoryAccess;
        if ($inRegistration && $request->filled('module_id')) {
            $record->module_id = $request->module_id;
        } elseif (!$record->module_id) {
            $record->module_id = $request->module_id ?: 1;
        }
        if ($inRegistration && $request->filled('delivery_boy_source')) {
            // Chosen during registration; afterwards only an admin changes it.
            $record->delivery_boy_source = $request->delivery_boy_source;
        }

        // Location: from the chosen city (as at registration) unless an older app sends its own map point.
        $detailCityIds = $this->sellerCityIds($request->city_id);
        if (!$detailCityIds) {
            return CommonHelper::responseError('select_or_search_city');
        }
        $cityChanged = (string) $record->city_id !== implode(',', $detailCityIds);
        $record->city_id = implode(',', $detailCityIds);
        $city = City::find($detailCityIds[0]);
        if ($city && ($cityChanged || !$record->latitude)) {
            $record->latitude = $city->latitude;
            $record->longitude = $city->longitude;
            $record->formatted_address = $city->formatted_address;
            $record->place_name = $city->zone;
            $record->street = $city->formatted_address;
        }
        foreach (['street', 'state', 'latitude', 'longitude', 'place_name', 'formatted_address'] as $legacy) {
            if ($request->filled($legacy)) {
                $record->{$legacy} = $request->input($legacy);
            }
        }
        if ($request->filled('pincode_id')) {
            $record->pincode_id = $request->pincode_id;
        }
        // The privilege switches (product approval, customer details, order OTP, assign rider, set Delivered) are the
        // admin's decision after review; an applicant filling its own registration form must not set them.

        $oldLogo = $record->getRawOriginal('logo');
        if ($request->hasFile('store_logo')) {
            $file = $request->file('store_logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $record->logo = \App\Helpers\MediaStorage::disk()->putFileAs('sellers', $file, $fileName);
        }

        $record->custom_field_values = $customFieldResult['values'];
        $record->save();

        // The login follows the form: name, email and (when filled) the password.
        $admin->username = $request->name;
        $admin->email = $request->email;
        if ($request->filled('password')) {
            $admin->password = bcrypt($request->password);
        }
        $admin->save();
        if ($request->filled('password')) {
            CommonHelper::revokeTokensAfterPasswordChange($admin, true);
        }

        // Replaced logo / document uploads: old files go unless still used elsewhere.
        if ($request->hasFile('store_logo')) {
            \App\Services\MediaUsageService::deleteReplaced($oldLogo, $record->getRawOriginal('logo'));
        }
        \App\Services\MediaUsageService::deleteReplacedCustomFiles('seller', $existingCustomFieldValues, $record->custom_field_values);

        if ($isResubmission) {
            \App\Services\RegistrationReviewService::markResubmitted($record);
            return CommonHelper::responseSuccess('your_request_resubmitted_successfully');
        }

        if ($record->status == Seller::$statusRegistered) {
            return CommonHelper::responseSuccess('your_request_send_to_admin_and_will_approve_soon_thank_you');
        } else {
            return CommonHelper::responseSuccess('your_updated_successfully_thank_you');
        }
    }

    /*Delivery Boy*/
    public function deliveryBoyRegister(Request $request)
    {
        // Delivery boys pick their city; with no cities added yet, registration is closed (the form says so too).
        if (!\App\Models\City::query()->exists()) {
            return CommonHelper::responseError(__('delivery_boy_registration_no_cities'));
        }

        $requestData = $request->all();

        // Never reuse an existing login from this public route (same reason as sellerRegister): a rejected rider corrects the
        // request through delivery_boy/details with the token it holds, and a login left by a deleted driver is cleared by
        // the admin. The email is simply taken here (neutral message from the unique rule).
        $reusableAdmin = null;

        $cityIds = DeliveryBoy::cityIdsFromRequest($request);

        $validator = Validator::make($requestData, [
            'name' => 'required|string|max:255',
            'email' => ['email', 'required', Rule::unique('admins', 'email')->ignore($reusableAdmin->id ?? null)],
            'mobile' => 'required|string|max:30',
            'dob' => 'required',
            'password' => 'required|min:6|same:confirm_password',
            'city_id' => Rule::requiredIf(empty($cityIds)),
            // The bonus is set by the store, not by the person registering: these are still accepted (older apps send
            // them) but ignored, and the admin's default bonus settings are used below.
            'bonus_type' => 'nullable',
            'bonus_percentage' => 'nullable|numeric',
            'register_to' => 'nullable|in:admin,seller',
            'seller_id' => [
                'required_if:register_to,seller',
                'nullable',
                Rule::exists('sellers', 'id')->where(fn ($q) => $q
                    ->whereIn('id', Seller::registrableForDeliveryBoy($cityIds)->select('sellers.id'))),
            ],
        ], [
            // Neutral on purpose: it must not tell a stranger which emails already have a panel account.
            'email.unique' => 'registration_could_not_be_completed_with_this_email',
            'seller_id.required_if' => __('please_select_a_seller'),
            'seller_id.exists' => __('selected_seller_is_not_available_in_your_city'),
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Request goes to the chosen seller (who accepts/rejects it) or, by default, to admin.
        $sellerId = $request->register_to === 'seller' ? (int) $request->seller_id : null;

        $customFieldResult = $this->processCustomFieldValues($request, 'delivery_boy', 'delivery_boy/custom_fields', $this->mapLegacyDeliveryBoyFieldsToCustomFieldValues($request));
        if (isset($customFieldResult['error'])) {
            return CommonHelper::responseError($customFieldResult['error']);
        }

        DB::beginTransaction();
        try {
            $data = array();
            $data['username'] = $request->name;
            $data['email'] = $request->email;
            $data['password'] = bcrypt($request->password);
            $data['role_id'] = Role::$roleDeliveryBoy;
            $data['created_by'] = 0;
            if ($reusableAdmin) {
                $reusableAdmin->update($data);
                CommonHelper::revokeTokensAfterPasswordChange($reusableAdmin);
                $admin = $reusableAdmin;
                $deliveryBoy = DeliveryBoy::where('admin_id', $admin->id)->first() ?? new DeliveryBoy();
                $deliveryBoy->remark = null;
                // The same delivery_boys row is updated (no duplicate); a rejected one counts as resubmitted.
                $wasRejectedRider = $deliveryBoy->exists && (int) $deliveryBoy->status === (int) DeliveryBoy::$statusRejected;
                if ($wasRejectedRider) {
                    $deliveryBoy->resubmitted_at = now();
                }
            } else {
                $admin = Admin::create($data);
                $deliveryBoy = new DeliveryBoy();
            }
            $deliveryBoy->city_id = $cityIds[0] ?? $request->city_id;
            $deliveryBoy->admin_id = $admin->id;
            $deliveryBoy->seller_id = $sellerId;
            $deliveryBoy->name = $request->name;
            $deliveryBoy->mobile = $request->mobile;
            $deliveryBoy->dob = $request->dob;
            // Store default bonus (Settings > Delivery Boy bonus). A rider cannot pick their own rate when signing up;
            // an admin can still edit it per rider when approving.
            $bonusDefaults = CommonHelper::getDeliveryBoyBonusSettings();
            $useDefaults = (int) $bonusDefaults['delivery_boy_bonus_settings'] === 1;
            $deliveryBoy->bonus_type = $useDefaults ? $bonusDefaults['delivery_boy_bonus_type'] : 0;
            $deliveryBoy->bonus_percentage = $useDefaults ? $bonusDefaults['delivery_boy_bonus_percentage'] : 0;
            $deliveryBoy->bonus_min_amount = $useDefaults ? $bonusDefaults['delivery_boy_bonus_min_amount'] : 0;
            $deliveryBoy->bonus_max_amount = $useDefaults ? $bonusDefaults['delivery_boy_bonus_max_amount'] : 0;

            $deliveryBoy->status = DeliveryBoy::$statusRegistered;

            $deliveryBoy->custom_field_values = $customFieldResult['values'];
            $deliveryBoy->save();
            if (!empty($cityIds)) {
                $deliveryBoy->cities()->sync($cityIds);
            }
            if (!empty($wasRejectedRider)) {
                \App\Services\RegistrationReviewService::notifyResubmitted($deliveryBoy);
            }

            try {
                CommonHelper::sendMailAdminStatus("delivery_boy", $deliveryBoy, $deliveryBoy->status, $request->email);
            } catch (\Exception $e) {
                Log::error("Register delivery_boy status send mail error", [$e->getMessage()]);
            }

            DB::commit();
            return CommonHelper::responseSuccess('delivery_boy_registration_successful');
        } catch (\Exception $e) {
            Log::info("Delivery Boy Register Error : ", [$e->getMessage()]);
            DB::rollBack();
            return CommonHelper::responseError('something_went_wrong');
        }
    }
    /**
     * POST delivery_boy/details: the rider's registration form again (Complete profile / resubmit after a rejection).
     * Same fields and rules as deliveryBoyRegister() (DeliveryBoyRegister.vue is used for both pages, mode "details"),
     * except: the password is optional (changed only when filled), the email may stay the rider's own, and documents
     * already on the record count as present. Fields older apps still send (ifsc_code, bank_name, bank_account_number,
     * account_name, address, other_payment_information, driving_license, national_identity_card) are accepted and
     * saved when present, never required.
     */
    public function saveDeliveryBoyDetails(Request $request)
    {
        $admin = auth()->user();
        // Update the driver's own row when there is one; submitting again used to add a second delivery_boys row.
        $deliveryBoy = DeliveryBoy::where('admin_id', $admin->id)->first();
        $isResubmission = $deliveryBoy && (int) $deliveryBoy->status === DeliveryBoy::$statusRejected;
        $inRegistration = !$deliveryBoy || $isResubmission || (int) $deliveryBoy->status === DeliveryBoy::$statusRegistered;

        $cityIds = DeliveryBoy::cityIdsFromRequest($request);
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['nullable', 'email', Rule::unique('admins', 'email')->ignore($admin->id)],
            'mobile' => 'required|string|max:30',
            'dob' => 'required',
            'password' => 'nullable|min:6|same:confirm_password',
            'city_id' => Rule::requiredIf(empty($cityIds)),
            'bonus_type' => 'nullable',
            'bonus_percentage' => 'nullable|numeric',
            'register_to' => 'nullable|in:admin,seller',
            'seller_id' => [
                'required_if:register_to,seller',
                'nullable',
                Rule::exists('sellers', 'id')->where(fn ($q) => $q
                    ->whereIn('id', Seller::registrableForDeliveryBoy($cityIds)->select('sellers.id'))),
            ],
        ], [
            'email.unique' => 'registration_could_not_be_completed_with_this_email',
            'seller_id.required_if' => __('please_select_a_seller'),
            'seller_id.exists' => __('selected_seller_is_not_available_in_your_city'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($loginError = self::currentPasswordError($request, $admin, ($request->filled('email') && strcasecmp((string) $admin->email, (string) $request->email) !== 0) || $request->filled('password'))) {
            return CommonHelper::responseError($loginError);
        }

        $existingCustomFieldValues = $deliveryBoy ? ($deliveryBoy->custom_field_values ?? []) : [];
        $customFieldResult = $this->processCustomFieldValues($request, 'delivery_boy', 'delivery_boy/custom_fields',
            $this->mapLegacyDeliveryBoyFieldsToCustomFieldValues($request, $existingCustomFieldValues));
        if (isset($customFieldResult['error'])) {
            return CommonHelper::responseError($customFieldResult['error']);
        }

        if (!$deliveryBoy) {
            $deliveryBoy = new DeliveryBoy();
            $deliveryBoy->admin_id = $admin->id;
            $deliveryBoy->status = DeliveryBoy::$statusRegistered;
        }
        $deliveryBoy->name = $request->name;
        $deliveryBoy->mobile = $request->mobile;
        $deliveryBoy->dob = $request->dob;
        $deliveryBoy->city_id = $cityIds[0] ?? $request->city_id;
        // Admin or a seller reviews the request (chosen at registration); only while still in registration.
        if ($inRegistration && $request->filled('register_to')) {
            $deliveryBoy->seller_id = $request->register_to === 'seller' ? (int) $request->seller_id : null;
        }
        $deliveryBoy->custom_field_values = $customFieldResult['values'];
        $deliveryBoy->save();
        if (!empty($cityIds)) {
            $deliveryBoy->cities()->sync($cityIds);
        }

        // The login follows the form: name, email (when sent) and the password (when filled).
        $admin->username = $request->name;
        if ($request->filled('email')) {
            $admin->email = $request->email;
        }
        if ($request->filled('password')) {
            $admin->password = bcrypt($request->password);
        }
        $admin->save();
        if ($request->filled('password')) {
            CommonHelper::revokeTokensAfterPasswordChange($admin, true);
        }
        \App\Services\MediaUsageService::deleteReplacedCustomFiles('delivery_boy', $existingCustomFieldValues, $deliveryBoy->custom_field_values);

        if ($isResubmission) {
            \App\Services\RegistrationReviewService::markResubmitted($deliveryBoy);
            return CommonHelper::responseSuccess('your_request_resubmitted_successfully');
        }

        if ($deliveryBoy->status == DeliveryBoy::$statusRegistered) {
            return CommonHelper::responseSuccess('your_request_send_to_admin_and_will_approve_soon_thank_you');
        } else {
            return CommonHelper::responseSuccess('your_updated_successfully_thank_you');
        }
    }

    /**
     * GET seller/registration_details: the signed-in seller's own registration data (to pre-fill the form) plus the
     * review state: status, latest reason (remark), can_resubmit, rejection_count and the short rejection history.
     */
    public function sellerRegistrationDetails()
    {
        $seller = Seller::withoutGlobalScopes()->where('admin_id', auth()->id())->whereNull('deleted_at')->first();
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        $ids = $this->sellerCustomFieldIds();
        $values = $seller->custom_field_values ?? [];
        $row = $seller->toArray();
        foreach (['bank_name' => 'Bank Name', 'account_number' => 'Bank A/C No.', 'ifsc_code' => 'Bank IFSC', 'account_name' => 'A/C Name'] as $key => $name) {
            $row[$key] = isset($ids[$name]) ? ($values[$ids[$name]] ?? '') : '';
        }
        $row['custom_field_file_urls'] = $this->customFieldFileUrls('seller', $values);
        // sellers.city_id is a comma-separated list; send {id, name} so the form can show the chosen cities.
        $cityIds = array_values(array_filter(array_map('intval', explode(',', (string) $seller->city_id))));
        // The form field is store_logo: return it as a full URL (logo stays the stored path, logo_url the same URL).
        $row['store_logo'] = $seller->logo_url ?: '';
        $row['cities'] = $cityIds ? City::whereIn('id', $cityIds)->get(['id', 'name'])->toArray() : [];
        $row['review'] = \App\Services\RegistrationReviewService::summary($seller);
        $row['review']['history'] = \App\Services\RegistrationReviewService::history('seller', (int) $seller->id);
        return CommonHelper::responseWithData($row);
    }

    /** GET delivery_boy/registration_details: same as sellerRegistrationDetails() for the signed-in delivery boy. */
    public function deliveryBoyRegistrationDetails()
    {
        $deliveryBoy = DeliveryBoy::where('admin_id', auth()->id())->first();
        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }
        $row = $deliveryBoy->toArray();
        $row['email'] = auth()->user()->email;
        $pivotIds = $deliveryBoy->cities()->pluck('cities.id')->map(fn ($id) => (int) $id)->all();
        $row['city_ids'] = array_values(array_unique(array_filter(array_merge([(int) $deliveryBoy->city_id], $pivotIds))));
        // {id, name} of the chosen cities, so the form can show them instead of an empty required field.
        $row['cities'] = $row['city_ids'] ? City::whereIn('id', $row['city_ids'])->get(['id', 'name'])->toArray() : [];
        $row['register_to'] = $deliveryBoy->seller_id ? 'seller' : 'admin';
        $row['custom_field_file_urls'] = $this->customFieldFileUrls('delivery_boy', $deliveryBoy->custom_field_values ?? []);
        $row['review'] = \App\Services\RegistrationReviewService::summary($deliveryBoy);
        $row['review']['history'] = \App\Services\RegistrationReviewService::history('delivery_boy', (int) $deliveryBoy->id);
        return CommonHelper::responseWithData($row);
    }

    /** [custom_field_id => url] of the files already uploaded for file-type custom fields (public or private storage). */
    private function customFieldFileUrls(string $module, $values): array
    {
        $values = is_array($values) ? $values : [];
        $urls = [];
        foreach (CustomField::where('module', $module)->where('type', 'file')->pluck('id') as $id) {
            if (!empty($values[$id]) && is_string($values[$id])) {
                $urls[$id] = \App\Helpers\MediaStorage::url($values[$id]);
            }
        }
        return $urls;
    }

    /**
     * Seller-login fields that tell a seller owner from a seller user (added to the login answer; welcome.blade.php
     * sets the same for the panel). Owner: is_seller_user false, panel_role "Seller". Seller user: is_seller_user true,
     * panel_role "Seller", role_name (their own role), permissions (their role's), seller_user {id, name, mobile, role_id,
     * role_name}. `seller` (the employer) and role_id 3 / role.name "Seller" come with the user itself.
     */
    /** Allow-list of the employer's seller fields a seller user (staff) login may receive. */
    public static function staffSellerView(array $seller): array
    {
        return array_intersect_key($seller, array_flip([
            'id', 'module_id', 'name', 'store_name', 'slug', 'logo', 'logo_url', 'status',
            'self_pickup_mode', 'door_step_mode', 'category_access',
        ]));
    }

    public static function sellerUserFields($user): array
    {
        if (!$user || !method_exists($user, 'isSellerUser') || !$user->isSellerUser()) {
            return ['is_seller_user' => false, 'panel_role' => Role::$roleNameSeller];
        }
        $row = \App\Support\SellerUserAccess::userRow($user);
        $roleName = (string) (\Illuminate\Support\Facades\DB::table('roles')->where('id', $user->sellerRoleId())->value('name') ?? '');
        return [
            'is_seller_user' => true,
            'panel_role' => Role::$roleNameSeller,
            'role_name' => $roleName,
            'permissions' => array_values((array) $user->allPermissions),
            'seller_user' => [
                'id' => $row ? (int) $row->id : null,
                'name' => $row->name ?? $user->username,
                'mobile' => $row->mobile ?? null,
                'role_id' => $user->sellerRoleId(),
                'role_name' => $roleName,
            ],
        ];
    }

    public function validateLogin()
    {
        $login = validateLogin();
        if (isset($login['is_login']) && $login['is_login'] == true) {
            return CommonHelper::responseSuccess('success');
        }
        return CommonHelper::responseError('success');
    }

    public function addFcmToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = $request->user('api');
        $user_id = $user ? $user->id : 0;
        $type = $this->getAdminRoleType($user);
        $language_id = $request->input('language_id') ?: CommonHelper::getDefaultLanguageId();

        $token = AdminToken::where('fcm_token', $request->fcm_token)->first();

        if ($token) {
            if ($token->user_id == 0 && $user_id != 0) {
                $token->user_id = $user_id;
                $token->type = $type;
                $token->platform = $request->platform ?? 'android';
                $token->language_id = $language_id;
                $token->save();
                return CommonHelper::responseSuccess(__('token_updated_successfully'));
            }
            if ($request->has('language_id')) {
                $token->language_id = $language_id;
                $token->save();
            }
            return CommonHelper::responseSuccess(__('token_already_exists'));
        }

        // A new token for this user+type+platform means the old one is stale (reinstall, re-login,
        // FCM refresh) - without removing it, both rows get pushed to and the same physical device
        // receives every notification twice.
        // if ($user_id != 0) {
        //     AdminToken::where('user_id', $user_id)
        //         ->where('type', $type)
        //         ->where('platform', $request->platform ?? 'android')
        //         ->where('fcm_token', '!=', $request->fcm_token)
        //         ->delete();
        // }

        AdminToken::create([
            'user_id' => $user_id,
            'type' => $type,
            'fcm_token' => $request->fcm_token,
            'platform' => $request->platform ?? 'android',
            'language_id' => $language_id,
        ]);

        return CommonHelper::responseSuccess(__('token_added_successfully'));
    }

    public function updateFcmToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = $request->user('api');
        $user_id = $user ? $user->id : 0;
        $type = $this->getAdminRoleType($user);

        $token = AdminToken::where('fcm_token', $request->fcm_token)->first();
        $language_id = $request->input('language_id') ?: CommonHelper::getDefaultLanguageId();

        if ($token && ($token->user_id == 0 || $token->user_id == '')) {
            $token->user_id = $user_id;
            $token->type = $type;
            $token->platform = $request->platform ?? 'android';
            $token->language_id = $language_id;
            $token->save();
            return CommonHelper::responseSuccess(__('token_updated_successfully'));
        }
        if ($token && $request->has('language_id')) {
            $token->language_id = $language_id;
            $token->save();
        }

        // Same reason as addFcmToken() - drop any other token row for this user+type+platform so
        // a refreshed/re-registered token doesn't leave the old one still receiving pushes too.
        // if ($user_id != 0) {
        //     AdminToken::where('user_id', $user_id)
        //         ->where('type', $type)
        //         ->where('platform', $request->platform ?? 'android')
        //         ->where('fcm_token', '!=', $request->fcm_token)
        //         ->delete();
        // }

        AdminToken::updateOrCreate(
            ['user_id' => $user_id, 'fcm_token' => $request->fcm_token],
            ['type' => $type, 'platform' => $request->platform ?? 'android', 'language_id' => $language_id]
        );
        return CommonHelper::responseSuccess(__('token_added_successfully'));
    }

    private function getAdminRoleType($user)
    {
        if (!$user || !isset($user->role_id)) {
            return Role::$roleNameAdmin;
        }
        if ($user->role_id == Role::$roleSeller) {
            return Role::$roleNameSeller;
        }
        if ($user->role_id == Role::$roleDeliveryBoy) {
            return Role::$roleNameDeliveryBoy;
        }
        if ($user->role_id == Role::$roleSuperAdmin) {
            return Role::$roleNameSuperAdmin;
        }
        return Role::$roleNameAdmin;
    }
}
