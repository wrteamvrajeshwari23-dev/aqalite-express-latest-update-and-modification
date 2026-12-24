<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Permission;
use App\Models\PermissionCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

/**
 * Admin roles. Seller roles (roles.seller_id, made by a seller for its users, migration step 30) are never listed, edited
 * or deleted here, and a seller's role name does not block an admin role of the same name. The seller_panel permissions
 * (seller menu operations) are not offered to admin roles.
 */
class RoleApiController extends Controller
{
    /** Admin-side roles only (roles.seller_id NULL). */
    private function adminRoles()
    {
        return \App\Support\SellerUserAccess::adminRoles();
    }

    /** Ids of the seller_panel (seller menu) permissions: hidden here, never granted or removed by this editor. */
    private function sellerPanelPermissionIds(): array
    {
        $category = PermissionCategory::where('name', \App\Support\SellerUserAccess::CATEGORY)->value('id');
        return $category ? Permission::where('category_id', $category)->pluck('id')->map(fn ($i) => (int) $i)->all() : [];
    }

    /** Permission categories offered to admin roles (without the seller_panel one). */
    private function adminPermissionCategories()
    {
        return PermissionCategory::with('permissions')->where('name', '!=', \App\Support\SellerUserAccess::CATEGORY)->get();
    }

    public function index(){
        // Anonymous callers (the panel reads the role names before login) get only id and name.
        $rolesQuery = $this->adminRoles();
        $caller = auth('api')->user();
        // Sellers, their staff and delivery boys get only id and name of their own role: the rest are for admin users.
        $limited = !$caller || !empty($caller->seller_id)
            || in_array((int) ($caller->role_id ?? 0), [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true);
        if ($limited) {
            $rolesQuery->select('id', 'name');
            if ($caller) {
                $rolesQuery->whereKey((int) $caller->role_id);
            }
        } else {
            // Optional (Roles page): ?search= on the name, and users_count = admin logins holding the role
            // (seller users excluded: they are managed by their seller).
            $search = trim((string) request()->input('search', ''));
            if ($search !== '') {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
                $rolesQuery->where(fn ($q) => $q->where('name', 'like', $like)
                    ->when(ctype_digit($search), fn ($w) => $w->orWhere('id', (int) $search)));
            }
            if (request()->boolean('with_users_count') && !in_array((int) (auth('api')->user()->role_id ?? 0), [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true)) {
                $rolesQuery->select('roles.*')->addSelect(['users_count' => Admin::query()->selectRaw('count(*)')
                    ->whereColumn('admins.role_id', 'roles.id')
                    ->when(\App\Support\SellerUserAccess::ready(), fn ($q) => $q->whereNull('admins.seller_id'))]);
            }
        }
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $rolesQuery)->reorder()->count();
            $rolesQuery->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $roles = $rolesQuery->get();
        return CommonHelper::responseWithData($roles, $total);
    }

    public function getPermissions(){
        $categories = $this->adminPermissionCategories();
        $data['categories'] = $categories;
        return CommonHelper::responseWithData($data);
    }

    /**
     * Permission ids from the request as plain, existing integers, or a string error.
     * Nested values ([[99]]) and unknown ids are rejected. Only a Super Admin may hand out a permission
     * it does not hold itself; everyone else is limited to their own permissions (plus those the role
     * being edited already has, so editing a role does not silently strip them).
     */
    private function requestedPermissionIds(Request $request, ?Role $existing = null)
    {
        $raw = $request->input('permissions', []);
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_array($raw)) {
            return 'Invalid permissions.';
        }
        $ids = [];
        foreach ($raw as $value) {
            if (is_array($value) || !is_scalar($value) || !preg_match('/^\d+$/', (string) $value)) {
                return 'Invalid permissions.';
            }
            $ids[] = (int) $value;
        }
        $ids = array_values(array_unique($ids));
        if (Permission::whereIn('id', $ids)->count() !== count($ids)) {
            return 'Invalid permissions.';
        }
        // Seller menu operations (seller_panel) belong to Seller roles only. Editing a role that holds them (the Seller
        // role): the ids sent back are ignored here and the role keeps its own (see update()).
        $sellerPanel = $this->sellerPanelPermissionIds();
        if ($existing) {
            $ids = array_values(array_diff($ids, $sellerPanel));
        } elseif (array_intersect($ids, $sellerPanel)) {
            return 'Invalid permissions.';
        }

        $me = auth()->user();
        if ((int) ($me->role_id ?? 0) !== 1) {
            $held = Permission::whereIn('name', $me->allPermissions)->pluck('id')->map(fn ($i) => (int) $i)->all();
            if ($existing) {
                $held = array_merge($held, \DB::table('role_has_permissions')->where('role_id', $existing->id)->pluck('permission_id')->map(fn ($i) => (int) $i)->all());
            }
            if (array_diff($ids, $held)) {
                return 'You cannot grant a permission you do not have.';
            }
        }
        return $ids;
    }

    /**
     * Who may change or delete an existing role. The four built-in roles (Super Admin, Admin, Seller, Delivery Boy)
     * only by the Super Admin, and the Super Admin role by nobody; any other role only by someone who holds every
     * permission it has (a lower role cannot strip, rename or delete a stronger one). Returns an error key or null.
     */
    private function roleTargetError(Role $role): ?string
    {
        $me = auth()->user();
        $isSuper = (int) ($me->role_id ?? 0) === 1;
        if ((int) $role->id === 1) {
            return 'the_super_admin_role_cannot_be_changed';
        }
        if ((int) $role->id <= 4) {
            return $isSuper ? null : 'only_the_super_admin_can_change_this_role';
        }
        if ($isSuper) {
            return null;
        }
        $roleNames = \DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_has_permissions.role_id', $role->id)->pluck('permissions.name')->all();
        if (array_diff($roleNames, (array) $me->allPermissions)) {
            return 'you_cannot_change_a_role_with_permissions_you_do_not_have';
        }
        return null;
    }

    public function save(Request $request){
        $validator = Validator::make($request->all(),[
            'name' => ['required', 'string', 'max:100', 'not_regex:/[<>"\'&]/'],
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $permissionIds = $this->requestedPermissionIds($request);
        if (is_string($permissionIds)) {
            return CommonHelper::responseError($permissionIds);
        }

        // Only admin roles clash: Seller roles (roles.seller_id) are each seller's own, never listed or chosen here, and
        // the table has no unique name index (Spatie keys roles by id here), so a seller's "Cashier" does not block one.
        $role = $this->adminRoles()->where('name',$request->name)->first();
        if(!$role){
            $role = new Role();
            $role->name = $request->name;
            $role->guard_name = 'web';
            $role->save();

            foreach ($permissionIds as $permission) {
                $role->givePermissionTo(Permission::find($permission));
            }

            return CommonHelper::responseSuccess('role_saved_successfully');

        }else{
            return CommonHelper::responseError('role_already_exist');
        }

    }

    public function edit($id){
        $role = $this->adminRoles()->find($id);
        $data = array();
        if($role){
            $categories = $this->adminPermissionCategories();
            // Without the hidden seller_panel ones (not on this screen; kept on save).
            $userPermissions = array_values(array_diff($role->permissions()->pluck('id')->map(fn ($i) => (int) $i)->all(), $this->sellerPanelPermissionIds()));

            $data['categories'] = $categories;
            $data['user_permissions'] = $userPermissions;
        }
        return CommonHelper::responseWithData($data);
    }

    public function update(Request $request){

        Log::info("Permission Update", ['role_id' => $request->id, 'by_admin_id' => auth()->id(), 'permission_count' => is_array($request->permissions) ? count($request->permissions) : null]);

        $role = $this->adminRoles()->find($request->id);
        Log::info("Role : ", ["id" => $role->id ?? null]);

        if($role){
            if ($error = $this->roleTargetError($role)) {
                return CommonHelper::responseError($error);
            }
            $permissionIds = $this->requestedPermissionIds($request, $role);
            if (is_string($permissionIds)) {
                return CommonHelper::responseError($permissionIds);
            }
            // Same checks as save(): a name is required (the column is NOT NULL) and must not be another role's.
            if (trim((string) $request->name) === '') {
                return CommonHelper::responseError(__('validation.required', ['attribute' => 'name']));
            }
            if (mb_strlen((string) $request->name) > 100 || preg_match('/[<>"\'&]/', (string) $request->name)) {
                return CommonHelper::responseError('invalid_role_name');
            }
            if ($this->adminRoles()->where('name', $request->name)->where('id', '!=', $role->id)->exists()) {
                return CommonHelper::responseError('role_already_exist');
            }
            $role->name = $request->name;
            $role->save();

            // The seller_panel permissions are not on this screen (the Seller role holds them for its sellers' roles):
            // keep the ones the role has instead of removing them with the rest.
            $oldPermission = \DB::table('role_has_permissions')
                ->where('role_id',$role->id)
                ->whereNotIn('permission_id', $this->sellerPanelPermissionIds() ?: [0])
                ->get()->pluck('permission_id')->toArray();
            if(count($oldPermission)>0){
                $oldPermission = Permission::whereIn('id',$oldPermission)->get();
                $role->revokePermissionTo($oldPermission);
            }

            foreach ($permissionIds as $permission) {
                $role->givePermissionTo(Permission::find($permission));
            }
        }

        return CommonHelper::responseSuccess('role_updated_successfully');
    }

    public function delete(Request $request){
        if(isset($request->id)){
            $role = $this->adminRoles()->find($request->id);
            if($role){
                if ($error = $this->roleTargetError($role)) {
                    return CommonHelper::responseError($error);
                }
                $admins = Admin::where('role_id',$role->id)->get()->count();
                if($admins>0){
                    return CommonHelper::responseError('you_cannot_delete_this_role_this_role_assigned_to_users', ['users' => $admins]);
                }
                $role->delete();
                return CommonHelper::responseSuccess('role_deleted_successfully');
            }else{
                return CommonHelper::responseSuccess('role_already_deleted');
            }
        }
    }
}
