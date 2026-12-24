<?php

namespace App\Services;

use App\Helpers\MediaStorage;
use App\Models\Admin;
use App\Models\DeliveryBoy;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Delivery boy deletion in two steps, like sellers.
 *  1. softDelete: the login is switched off and its email released (the same email can register again), tokens are
 *     revoked and the row is soft-deleted; orders, cash collections, fund transfers and salary history are kept.
 *  2. forceDelete (admin "Deleted delivery boys" tab): document uploads, login and the row itself go.
 */
class DeliveryBoyDeletionService
{
    /** The agreement box: apps send agreement=1, the panel confirm=1. Anything else: do not delete. */
    public static function agreed(Request $request): bool
    {
        return (int) $request->input('agreement') === 1 || (int) $request->input('confirm') === 1;
    }

    /**
     * Counts and texts for the delete dialog (panel and apps): wallet balance (lost for good), active orders,
     * documents, and the general agreement text the app shows beside its checkbox.
     */
    public static function impact(DeliveryBoy $boy): array
    {
        return [
            'id' => $boy->id,
            'name' => $boy->name,
            'balance' => (float) ($boy->balance ?? 0),
            'active_orders' => (int) ($boy->pending_order_count ?? 0),
            'documents' => count(self::documentFiles($boy)),
            'deleted' => method_exists($boy, 'trashed') ? $boy->trashed() : false,
            'agreement_text' => __('delete_account_agreement_text'),
            'wallet_warning' => __('delete_wallet_general_note'),
        ];
    }

    private static function documentFiles(DeliveryBoy $boy): array
    {
        $files = [];
        foreach (($boy->custom_field_values ?? []) as $value) {
            if (is_string($value) && $value !== '' && MediaStorage::exists($value)) {
                $files[] = $value;
            }
        }
        return $files;
    }

    public static function softDelete(DeliveryBoy $boy): void
    {
        DB::transaction(function () use ($boy) {
            $admin = $boy->admin_id ? Admin::where('id', $boy->admin_id)->where('role_id', Role::$roleDeliveryBoy)->first() : null;
            if ($admin) {
                $admin->email = 'deleted-delivery-boy-' . $boy->id . '-' . time() . '@deleted.invalid';
                $admin->status = 0;
                $admin->save();
                DB::table('admin_tokens')->where('user_id', $admin->id)->delete();
                if (method_exists($admin, 'tokens')) {
                    $admin->tokens()->delete();
                }
            }
            $boy->delete(); // soft delete
        });
    }

    /** @return string empty on success, otherwise the error message */
    public static function forceDelete(DeliveryBoy $boy): string
    {
        $files = self::documentFiles($boy);
        try {
            DB::transaction(function () use ($boy) {
                if ($boy->admin_id) {
                    DB::table('admin_tokens')->where('user_id', $boy->admin_id)->delete();
                    $admin = Admin::where('id', $boy->admin_id)->where('role_id', Role::$roleDeliveryBoy)->first();
                    if ($admin) {
                        if (method_exists($admin, 'tokens')) {
                            $admin->tokens()->delete();
                        }
                        $admin->delete();
                    }
                }
                $boy->forceDelete(); // translations, salary, cities go by foreign key
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return __('delivery_boy_cannot_be_deleted_permanently_in_use');
        }
        ProductDeletionService::deleteFiles($files);
        return '';
    }
}
