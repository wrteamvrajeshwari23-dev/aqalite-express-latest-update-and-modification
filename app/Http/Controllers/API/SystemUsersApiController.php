<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\WithdrawalRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class SystemUsersApiController extends Controller
{
    /** Seller / delivery boy accounts live in the same table but are managed elsewhere. */
    private function nonAdminRoleIds(): array
    {
        return [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy];
    }

    private function isSuperAdmin($user): bool
    {
        return (int) ($user->role_id ?? 0) === 1;
    }

    /** Checks shared by save/update: a real admin role, and only a Super Admin hands out Super Admin. */
    private function roleError($roleId): ?string
    {
        $roleId = (int) $roleId;
        if (in_array($roleId, $this->nonAdminRoleIds(), true) || !$this->adminRoles()->where('id', $roleId)->exists()) {
            return 'Choose a valid admin role.';
        }
        if ($roleId === 1 && !$this->isSuperAdmin(auth()->user())) {
            return 'Only a Super Admin can give the Super Admin role.';
        }
        if ($roleId === 1 && $this->zoneLimit() !== null) {
            return 'Only the main Super Admin can give the Super Admin role.';
        }
        // Same cap as role editing (RoleApiController): only a Super Admin may hand out a role that carries permissions the
        // caller does not hold, otherwise a limited admin could make a new login with more rights than its own.
        $me = auth()->user();
        if (!$this->isSuperAdmin($me)) {
            $wanted = \DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_id', $roleId)->pluck('permissions.name')->all();
            if (array_diff($wanted, (array) ($me->allPermissions ?? []))) {
                return 'You cannot give a role with permissions you do not have.';
            }
        }
        return null;
    }

    /**
     * Zones of the caller when it is a zone Super Admin (it manages only the users of these zones), null for the main
     * Super Admin.
     */
    private function zoneLimit(): ?array
    {
        $me = auth()->user();
        return \App\Support\AdminZones::isZoneSuperAdmin($me) ? \App\Support\AdminZones::ids($me) : null;
    }

    /**
     * May the caller edit / delete this login? The main Super Admin: yes. A zone Super Admin: only a login of another
     * role whose zones are all inside its own (never a Super Admin, a login without zones, or a seller user).
     */
    private function canManage(Admin $admin): bool
    {
        $limit = $this->zoneLimit();
        if ($limit === null) {
            return true;
        }
        return (int) $admin->role_id !== 1 && empty($admin->seller_id)
            && \App\Support\AdminZones::within(\App\Support\AdminZones::decode($admin->zone_ids), $limit);
    }

    /**
     * Zones of a login from the request (any admin role): [] = every zone, else checked city ids. A zone Super Admin
     * always gives zones: its own when none are picked, and never one outside them. Returns [ids, error].
     */
    private function zonesFromRequest(Request $request, int $roleId, ?Admin $admin = null): array
    {
        $ids = \App\Support\AdminZones::decode($request->input('zone_ids', []));
        $limit = $this->zoneLimit();
        if ($limit !== null) {
            $ids = $ids ?: $limit;
            if (!\App\Support\AdminZones::within($ids, $limit)) {
                return [[], 'You can only choose your own zones.'];
            }
        }
        if (!$ids) {
            return [[], null];
        }
        if ($admin && (int) $admin->id === 1) {
            return [[], 'The main admin account always works in every zone.'];
        }
        if ($admin && (int) $admin->id === (int) auth()->id()) {
            return [[], 'You cannot limit your own account to zones.'];
        }
        // DB::table, not City: the City model is itself limited to the caller's zones.
        if (\DB::table('cities')->whereIn('id', $ids)->count() !== count($ids)) {
            return [[], 'Choose zones from the list.'];
        }
        return [$ids, null];
    }

    /** Admin-side roles: never a Seller role a seller made for its users (roles.seller_id). */
    private function adminRoles()
    {
        return \App\Support\SellerUserAccess::adminRoles();
    }

    public function index(){
        $recordsQuery = Admin::with('role')->whereNotIn('role_id', $this->nonAdminRoleIds())->orderBy('id', 'DESC');
        if (\App\Support\SellerUserAccess::ready()) {
            $recordsQuery->whereNull('seller_id'); // seller users are managed by their seller
        }
        if (config('runtime.demo_mode')) {
            $recordsQuery->where('id', '!=', 1);
        }
        // A zone Super Admin sees only the logins it manages: other roles, limited to zones that are all its own.
        $limit = $this->zoneLimit();
        if ($limit !== null) {
            $recordsQuery->where('role_id', '!=', 1)->whereNotNull('zone_ids')
                ->whereRaw('JSON_LENGTH(CAST(zone_ids AS JSON)) > 0')
                ->whereRaw('JSON_CONTAINS(CAST(? AS JSON), CAST(zone_ids AS JSON))', [json_encode($limit)]);
        }
        // Optional filters (System Users page): ?role_id= (from the Roles page "Users" count), ?search= on name / email.
        if ((int) request()->input('role_id') > 0) {
            $recordsQuery->where('role_id', (int) request()->input('role_id'));
        }
        $search = trim((string) request()->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $recordsQuery->where(fn ($q) => $q->where('username', 'like', $like)->orWhere('email', 'like', $like)
                ->when(ctype_digit($search), fn ($w) => $w->orWhere('id', (int) $search)));
        }
        // Extra field last_sign_in_at: the latest successful panel sign-in in the activity log (4.0.5), else admins.login_at.
        if (\Illuminate\Support\Facades\Schema::hasTable('activity_logs')) {
            $recordsQuery->select('admins.*')->addSelect(['last_sign_in_at' => \DB::table('activity_logs')->selectRaw('MAX(created_at)')
                ->whereColumn('activity_logs.admin_id', 'admins.id')->where('activity_logs.action', 'login')]);
        }

        $total = null;
        if (request()->has('limit')) {
            $total = (clone $recordsQuery)->reorder()->count();
            $recordsQuery->forPage(max(1, (int) request()->input('page', 1)), min(100, max(1, (int) request()->input('limit'))));
        }
        $records = $recordsQuery->get();
        $roles = $this->adminRoles()->whereNotIn('id', $this->nonAdminRoleIds())
            ->when($limit !== null, fn ($q) => $q->where('id', '!=', 1))->get();
        $data = [
            'records' => $records,
            'roles' => $roles,
            // Zones (cities) a login can be limited to; a zone Super Admin picks from its own only.
            'zones' => \DB::table('cities')->select('id', 'name', 'zone')
                ->when($limit !== null, fn ($q) => $q->whereIn('id', $limit))->orderBy('name')->get(),
        ];
        return CommonHelper::responseWithData($data, $total);
    }

    public function save(Request $request){
        $validator = Validator::make($request->all(),[
            'username' => 'required',
            'email' => 'required|email|unique:admins,email',
            'role_id' => 'required|integer',
            'password' => 'required|min:6|required_with:confirm_password|same:confirm_password',
            'confirm_password' => 'min:6',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if ($error = $this->roleError($request->role_id)) {
            return CommonHelper::responseError($error);
        }
        [$zones, $zoneError] = $this->zonesFromRequest($request, (int) $request->role_id);
        if ($zoneError) {
            return CommonHelper::responseError($zoneError);
        }

        $admin = new Admin();
        $admin->username = $request->username;
        $admin->email = $request->email;
        $admin->password = bcrypt($request->password);
        $admin->created_by = auth()->user()->id;
        $admin->role_id = (int) $request->role_id;
        $admin->zone_ids = $zones ?: null;
        $admin->save();
        return CommonHelper::responseSuccess(__('system_user_saved_successfully'));
    }

    public function update(Request $request){
        $rules = [
            'id' => 'required|integer',
            'role_id' => 'required|integer',
            'username' => 'required',
            'email' => 'required|email|unique:admins,email,' . (int) $request->id,
        ];
        if (isset($request->password) && $request->password != '') {
            $rules['password'] = 'min:6|required_with:confirm_password|same:confirm_password';
            $rules['confirm_password'] = 'min:6';
        }
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $me = auth()->user();
        $admin = Admin::find((int) $request->id);
        if (!$admin || in_array((int) $admin->role_id, $this->nonAdminRoleIds(), true) || !$this->canManage($admin)) {
            return CommonHelper::responseError('system_user_not_found');
        }
        if ((int) $admin->id === 1 && (int) $me->id !== 1) {
            return CommonHelper::responseError('only_the_main_admin_can_change_this_account');
        }
        if ($this->isSuperAdmin($admin) && !$this->isSuperAdmin($me)) {
            return CommonHelper::responseError('only_a_super_admin_can_change_a_super_admin_account');
        }
        if ((int) $admin->id === (int) $me->id && (int) $request->role_id !== (int) $admin->role_id) {
            return CommonHelper::responseError('you_cannot_change_your_own_role');
        }
        if ((int) $request->role_id !== (int) $admin->role_id && ($error = $this->roleError($request->role_id))) {
            return CommonHelper::responseError($error);
        }

        [$zones, $zoneError] = $this->zonesFromRequest($request, (int) $request->role_id, $admin);
        if ($zoneError) {
            return CommonHelper::responseError($zoneError);
        }

        // Email, role or zones changed: the old tokens carry the old identity / permissions, so they stop working too.
        $accessChanged = strtolower((string) $admin->email) !== strtolower((string) $request->email)
            || (int) $admin->role_id !== (int) $request->role_id
            || \App\Support\AdminZones::decode($admin->zone_ids) !== $zones;
        $admin->zone_ids = $zones ?: null;
        $admin->username = $request->username;
        $admin->email = $request->email;
        $admin->role_id = (int) $request->role_id;
        $passwordChanged = isset($request->password) && $request->password != '';
        if ($passwordChanged) {
            $admin->password = bcrypt($request->password);
            $passwordChanged = true;
        }
        $admin->save();
        if ($passwordChanged || $accessChanged) {
            CommonHelper::revokeUserTokens($admin, (int) $admin->id === (int) $me->id);
        }
        return CommonHelper::responseSuccess(__('system_user_updated_successfully'));
    }

    public function delete(Request $request){
        $me = auth()->user();
        $admin = Admin::find((int) $request->input('id'));
        if (!$admin || in_array((int) $admin->role_id, $this->nonAdminRoleIds(), true) || !$this->canManage($admin)) {
            return CommonHelper::responseError('system_user_not_found');
        }
        if ((int) $admin->id === 1) {
            return CommonHelper::responseError('the_main_admin_account_cannot_be_deleted');
        }
        if ((int) $admin->id === (int) $me->id) {
            return CommonHelper::responseError('you_cannot_delete_your_own_account');
        }
        if ($this->isSuperAdmin($admin) && !$this->isSuperAdmin($me)) {
            return CommonHelper::responseError('only_a_super_admin_can_delete_a_super_admin_account');
        }
        $admin->delete();
        return CommonHelper::responseSuccess(__('system_user_deleted_successfully'));
    }

    /** Own profile picture only: always the logged-in user, never an id from the request. */
    public function updateProfileImage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'profile_image' => 'required|file|image|mimes:jpeg,jpg,png,webp|max:2048|dimensions:max_width=4000,max_height=4000',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = auth()->user();
        $file = $request->file('profile_image');
        // Random name and an extension taken from the real file content, never from the client's file name.
        $fileName = 'u' . $user->id . '_' . bin2hex(random_bytes(8)) . '.' . $file->extension();
        $path = \App\Helpers\MediaStorage::disk()->putFileAs('admin_profiles', $file, $fileName);

        $old = $user->getRawOriginal('profile_image');
        $user->profile_image = $path;
        $user->save();
        if ($old) {
            \App\Helpers\MediaStorage::delete($old);
        }

        return CommonHelper::responseSuccessWithData('profile_picture_updated', ['profile_image_url' => $user->profile_image_url]);
    }

    public function removeProfileImage(Request $request)
    {
        $user = auth()->user();
        $old = $user->getRawOriginal('profile_image');
        $user->profile_image = null;
        $user->save();
        if ($old) {
            \App\Helpers\MediaStorage::delete($old);
        }
        return CommonHelper::responseSuccessWithData('profile_picture_removed', ['profile_image_url' => null]);
    }

    public function changePassword(Request $request){
        $validator = Validator::make($request->all(),[
            'username' => 'required',
            'current_password' => 'required',
            'password' => 'required|min:6|required_with:confirm_password|same:confirm_password|different:current_password',
            'confirm_password' => 'required|min:6',
        ], [
            'password.different' => __('new_password_must_differ_from_old'),
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = auth()->user();

        // Two panel (admin-side) logins must not share a username; sellers and riders use their own names, so they are not counted.
        if (Admin::where('username', $request->username)->where('id', '!=', $user->id)->whereNotIn('role_id', $this->nonAdminRoleIds())->exists()) {
            return CommonHelper::responseError('username_has_already_taken');
        }

        if (!Hash::check(request()->current_password, $user->password)) {
            return CommonHelper::responseError(__('incorrect_current_password'));
        }

        $user->username = $request->username;
        $user->password = bcrypt($request->password);
        $user->save();
        CommonHelper::revokeUserTokens($user, true);

        return CommonHelper::responseSuccess(__('username_password_changed_successfully'));
    }
}
