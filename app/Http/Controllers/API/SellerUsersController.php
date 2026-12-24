<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\SellerUserAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Seller roles and Seller users (migration step 30), seller (owner) login only: the seller's own roles, built from the
 * permissions the Seller role has (the menu x View / Add / Edit / Delete matrix, SellerUserAccess::MATRIX), and the
 * seller's users under them. Seller users sign in on the normal seller login (panel and seller app) and work as the
 * seller, limited to their role (App\Support\SellerUserAccess). Admins never see or change these roles.
 */
class SellerUsersController extends Controller
{
    /* ------------------------------------------------------------------ roles */

    /** GET seller/roles : this seller's roles with their permission names and user count. */
    public function roles()
    {
        [$seller, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        $roles = DB::table('roles')->where('seller_id', $seller->id)->orderBy('name')->get(['id', 'name', 'created_at', 'updated_at']);
        $ids = $roles->pluck('id')->all() ?: [0];
        $perms = DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('role_has_permissions.role_id', $ids)->get(['role_has_permissions.role_id', 'permissions.name'])->groupBy('role_id');
        $counts = DB::table('admins')->where('seller_id', $seller->id)->whereIn('role_id', $ids)
            ->selectRaw('role_id, COUNT(*) as c')->groupBy('role_id')->pluck('c', 'role_id');

        $data = $roles->map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => $r->name,
            'permissions' => $perms->get($r->id, collect())->pluck('name')->values()->all(),
            'permissions_count' => $perms->get($r->id, collect())->count(),
            'users_count' => (int) ($counts[$r->id] ?? 0),
            'created_at' => $r->created_at,
        ])->values();
        return CommonHelper::responseWithData($data, $data->count());
    }

    /**
     * GET seller/roles/permissions : the role editor matrix, in seller menu order:
     * [{group, label_key, label, items:[{key, label_key, label, operations:{view?, add?, edit?, delete?}}]}]
     * (each operation = a permission name; only those the Seller role holds).
     */
    public function permissionMatrix()
    {
        [, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        return CommonHelper::responseWithData(SellerUserAccess::matrix());
    }

    /** POST seller/roles/save {id?, name, permissions:[names]} : name unique per seller, permissions from the matrix. */
    public function saveRole(Request $request)
    {
        [$seller, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        $role = null;
        if ($request->filled('id')) {
            $role = DB::table('roles')->where('id', (int) $request->id)->where('seller_id', $seller->id)->first();
            if (!$role) {
                return CommonHelper::responseError('seller_role_not_found');
            }
        }
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100', 'not_regex:/[<>"\'&]/'],
            'permissions' => 'required|array|min:1',
            'permissions.*' => 'required|string|max:191',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $name = trim((string) $request->name);
        $dup = DB::table('roles')->where('seller_id', $seller->id)->where('name', $name);
        if ($role) {
            $dup->where('id', '!=', $role->id);
        }
        // Never the name of a system / admin role either (role names are looked up by name in places).
        if ($dup->exists() || DB::table('roles')->whereNull('seller_id')->where('name', $name)->exists()) {
            return CommonHelper::responseError('seller_role_name_taken');
        }
        $wanted = array_values(array_unique(array_map('strval', $request->permissions)));
        if (array_diff($wanted, SellerUserAccess::assignableNames())) {
            return CommonHelper::responseError('seller_role_permission_not_allowed');
        }
        // Add / Edit / Delete of an item needs its View (otherwise the user cannot open the page it may change).
        if ($missing = SellerUserAccess::itemsMissingView($wanted)) {
            return response()->json(['status' => 0, 'message' => __('seller_role_view_required'), 'data' => ['items' => $missing]]);
        }
        $permissionIds = DB::table('permissions')->whereIn('name', $wanted)->pluck('id')->unique()->values()->all();

        $id = DB::transaction(function () use ($role, $seller, $name, $permissionIds) {
            if ($role) {
                DB::table('roles')->where('id', $role->id)->update(['name' => $name, 'updated_at' => now()]);
                $id = (int) $role->id;
            } else {
                $guard = DB::table('roles')->where('id', \App\Models\Role::$roleSeller)->value('guard_name') ?? 'web';
                $id = (int) DB::table('roles')->insertGetId([
                    'name' => $name, 'guard_name' => $guard, 'seller_id' => $seller->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('role_has_permissions')->where('role_id', $id)->delete();
            DB::table('role_has_permissions')->insert(array_map(fn ($p) => ['permission_id' => $p, 'role_id' => $id], $permissionIds));
            return $id;
        });
        $this->forgetPermissionCache();

        return CommonHelper::responseSuccessWithData($role ? 'seller_role_updated' : 'seller_role_created', ['id' => $id]);
    }

    /** POST seller/roles/delete {id} : refused while a seller user has the role. */
    public function deleteRole(Request $request)
    {
        [$seller, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        $role = DB::table('roles')->where('id', (int) $request->input('id'))->where('seller_id', $seller->id)->first();
        if (!$role) {
            return CommonHelper::responseError('seller_role_not_found');
        }
        // Disabled users (switched off, or deleted with POS history) do not hold the role; they need a new one to be
        // switched on again (blockReason: seller_user_role_missing).
        $used = DB::table('admins')->where('role_id', $role->id)->where('status', 1)->count();
        if ($used > 0) {
            return CommonHelper::responseError('seller_role_in_use');
        }
        DB::transaction(function () use ($role) {
            DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        });
        $this->forgetPermissionCache();
        return CommonHelper::responseSuccess('seller_role_deleted');
    }

    private function forgetPermissionCache(): void
    {
        try {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (\Throwable $e) {
            // no Spatie cache configured: nothing to clear
        }
    }

    /* ------------------------------------------------------------------ users */

    /** GET seller/users : this seller's users. */
    public function users()
    {
        [$seller, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        $rows = DB::table('seller_users')->join('admins', 'admins.id', '=', 'seller_users.admin_id')
            ->leftJoin('roles', 'roles.id', '=', 'admins.role_id')
            ->where('seller_users.seller_id', $seller->id)->orderBy('seller_users.name')
            ->get(['seller_users.*', 'admins.email', 'admins.role_id', 'admins.login_at', 'admins.last_active_at', 'roles.name as role_name']);
        $adminIds = $rows->pluck('admin_id')->all() ?: [0];
        $orders = DB::table('pos_orders')->where('store_id', $seller->id)->whereIn('admin_id', $adminIds)
            ->selectRaw('admin_id, COUNT(*) as c')->groupBy('admin_id')->pluck('c', 'admin_id');
        $open = DB::table('pos_registers')->where('seller_id', $seller->id)->whereIn('admin_id', $adminIds)->whereNull('closed_at')->pluck('id', 'admin_id');

        $data = $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'admin_id' => (int) $r->admin_id,
            'name' => $r->name,
            'email' => $r->email,
            'mobile' => $r->mobile,
            'role_id' => (int) $r->role_id,
            'role_name' => $r->role_name,
            'status' => (int) $r->status,
            'pos_orders_count' => (int) ($orders[$r->admin_id] ?? 0),
            'open_register_id' => isset($open[$r->admin_id]) ? (int) $open[$r->admin_id] : null,
            'login_at' => $r->login_at,
            'last_active_at' => $r->last_active_at,
            'created_at' => $r->created_at,
        ])->values();
        return CommonHelper::responseWithData($data, $data->count());
    }

    /** POST seller/users/save {id?, name, email, mobile?, password (create: required, min 8), role_id, status} */
    public function saveUser(Request $request)
    {
        [$seller, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        $row = null;
        if ($request->filled('id')) {
            $row = DB::table('seller_users')->where('id', (int) $request->id)->where('seller_id', $seller->id)->first();
            if (!$row) {
                return CommonHelper::responseError('seller_user_not_found');
            }
        }
        // Spaces, dashes and brackets typed in a phone number are dropped; what is stored is digits and a leading +.
        if (is_string($request->mobile)) {
            $request->merge(['mobile' => preg_replace('/[\s().-]+/', '', $request->mobile)]);
        }
        $validator = Validator::make($request->all(), [
            // Same character rule as a role name: the name is printed on receipts and shown in lists.
            'name' => ['required', 'string', 'max:191', 'not_regex:/[<>"\'&]/'],
            'email' => 'required|email|max:191|unique:admins,email' . ($row ? ',' . (int) $row->admin_id : ''),
            'mobile' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9]{4,31}$/'], // digits and one leading +
            'password' => ($row ? 'nullable' : 'required') . '|string|min:8|max:191',
            'role_id' => 'required|integer',
            'status' => 'nullable|in:0,1',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $roleId = (int) $request->role_id;
        if (!DB::table('roles')->where('id', $roleId)->where('seller_id', $seller->id)->exists()) {
            return CommonHelper::responseError('seller_role_not_found');
        }
        // An edit that leaves `status` out keeps the stored value (it used to switch a disabled user back on).
        $status = $request->filled('status')
            ? (int) $request->status
            : ($row ? (int) ($row->status ?? 1) : 1);
        // Email or role changed: the old tokens carry the old identity / permissions.
        $accessChanged = false;
        if ($row) {
            $before = DB::table('admins')->where('id', $row->admin_id)->first(['email', 'role_id']);
            $accessChanged = $before && (strtolower((string) $before->email) !== strtolower((string) $request->email) || (int) $before->role_id !== $roleId);
        }

        return DB::transaction(function () use ($request, $seller, $row, $roleId, $status, $accessChanged) {
            $adminRow = [
                'username' => $request->name,
                'email' => $request->email,
                'role_id' => $roleId,
                'seller_id' => $seller->id,
                'status' => $status,
                'updated_at' => now(),
            ];
            if ($request->filled('password')) {
                $adminRow['password'] = Hash::make($request->password);
            }
            if ($row) {
                DB::table('admins')->where('id', $row->admin_id)->update($adminRow);
                DB::table('seller_users')->where('id', $row->id)->update([
                    'name' => $request->name, 'mobile' => $request->mobile ?: null, 'status' => $status, 'updated_at' => now(),
                ]);
                $id = (int) $row->id;
                $adminId = (int) $row->admin_id;
            } else {
                $adminId = (int) DB::table('admins')->insertGetId($adminRow + ['created_by' => auth()->id(), 'created_at' => now()]);
                $id = (int) DB::table('seller_users')->insertGetId([
                    'admin_id' => $adminId, 'seller_id' => $seller->id, 'name' => $request->name, 'mobile' => $request->mobile ?: null,
                    'status' => $status, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($status !== 1 || $accessChanged || ($row && $request->filled('password'))) {
                CommonHelper::revokeUserTokens(Admin::find($adminId)); // disabled, new password, new email or role: signed out at once
            }
            if ($status !== 1) {
                self::closeOpenRegisters($adminId);
            }
            return CommonHelper::responseSuccessWithData($row ? 'seller_user_updated' : 'seller_user_created', ['id' => $id, 'admin_id' => $adminId]);
        });
    }

    /** POST seller/users/delete {id} : deleted when it has no POS activity, else disabled (history keeps its name). */
    public function deleteUser(Request $request)
    {
        [$seller, $error] = SellerPosOperationsController::ownerSeller();
        if ($error) {
            return $error;
        }
        $row = DB::table('seller_users')->where('id', (int) $request->input('id'))->where('seller_id', $seller->id)->first();
        if (!$row) {
            return CommonHelper::responseError('seller_user_not_found');
        }
        return DB::transaction(function () use ($row) {
            CommonHelper::revokeUserTokens(Admin::find((int) $row->admin_id));
            self::closeOpenRegisters((int) $row->admin_id);
            $used = DB::table('pos_orders')->where('admin_id', $row->admin_id)->exists()
                || DB::table('pos_returns')->where('admin_id', $row->admin_id)->exists()
                || DB::table('pos_registers')->where('admin_id', $row->admin_id)->exists()
                || DB::table('pos_cash_movements')->where('admin_id', $row->admin_id)->exists();
            DB::table('admin_tokens')->where('user_id', $row->admin_id)->delete();
            if ($used) {
                // Kept for the POS history, but the email is released (same scheme as a seller delete) so it can be
                // used again, and the login is switched off.
                DB::table('seller_users')->where('id', $row->id)->update(['status' => 0, 'updated_at' => now()]);
                DB::table('admins')->where('id', $row->admin_id)->update([
                    'email' => 'deleted-seller-user-' . (int) $row->admin_id . '-' . time() . '@deleted.invalid',
                    'status' => 0, 'updated_at' => now(),
                ]);
                return CommonHelper::responseSuccessWithData('seller_user_disabled_kept', ['id' => (int) $row->id, 'deleted' => false]);
            }
            DB::table('seller_users')->where('id', $row->id)->delete();
            if (\App\Support\PanelNotificationAccess::readsReady()) {
                DB::table('panel_notification_reads')->where('admin_id', $row->admin_id)->delete();
            }
            DB::table('admins')->where('id', $row->admin_id)->delete();
            return CommonHelper::responseSuccessWithData('seller_user_deleted', ['id' => (int) $row->id, 'deleted' => true]);
        });
    }

    /** A disabled / deleted user's open cash registers are closed (counted = expected), else nobody could close them. */
    private static function closeOpenRegisters(int $adminId): void
    {
        \App\Services\PosRegisterService::closeOpenRegistersOf($adminId, (int) auth()->id());
    }

    /**
     * POST seller/change_password {current_password, password, password_confirmation} : the signed-in seller or seller
     * user changes its own password; its other sessions are signed out (this one stays).
     */
    public function changePassword(Request $request)
    {
        $user = auth()->user();
        if (!$user || (int) ($user->role_id ?? 0) !== \App\Models\Role::$roleSeller) {
            return response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403);
        }
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|max:191|confirmed|different:current_password',
        ], [
            'password.different' => __('new_password_must_differ_from_old'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if (!Hash::check((string) $request->current_password, (string) $user->password)) {
            return CommonHelper::responseError('incorrect_current_password');
        }
        DB::table('admins')->where('id', $user->id)->update(['password' => Hash::make($request->password), 'updated_at' => now()]);
        CommonHelper::revokeUserTokens($user, true);
        return CommonHelper::responseSuccess('password_changed_successfully');
    }

}
