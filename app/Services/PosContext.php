<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Seller;
use App\Support\SellerUserAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who the Point of Sale works for.
 *
 *  - Seller login (role 3): the seller's own store.
 *  - Seller user login (admins.seller_id, migration step 30): the store of its seller (the employer), while the
 *    seller user, its role and the seller are active (SellerUserAccess::blockReason). It reads as role 3 (App\Models\Admin).
 *
 * Every other login has no POS store (null).
 */
class PosContext
{
    /** True for a seller user. */
    public static function isSellerUser($user): bool
    {
        return $user && method_exists($user, 'isSellerUser') && $user->isSellerUser();
    }

    /** Seller (store) id the POS of this login works for, or null. */
    public static function sellerId($user = null): ?int
    {
        $user = $user ?? auth()->user();
        if (!$user || (int) ($user->role_id ?? 0) !== Role::$roleSeller) {
            return null;
        }
        if (self::isSellerUser($user) && SellerUserAccess::blockReason($user) !== null) {
            return null;
        }
        $id = optional($user->seller)->id;
        return $id ? (int) $id : null;
    }

    /** The Seller model of this login's POS store, or null. */
    public static function seller($user = null): ?Seller
    {
        $user = $user ?? auth()->user();
        return self::sellerId($user) ? $user->seller : null;
    }

    /** Seller setting "Company invoice" in POS (company name + tax ID on a bill); off until the seller switches it on. */
    public static function companyInvoiceEnabled(int $sellerId): bool
    {
        if (!Schema::hasColumn('sellers', 'pos_company_invoice')) {
            return false;
        }
        return (int) DB::table('sellers')->where('id', $sellerId)->value('pos_company_invoice') === 1;
    }

    /** Seller setting "Use open / close register (cash counter)": on unless the seller switched it off. */
    public static function registerEnabled(int $sellerId): bool
    {
        static $hasColumn = null;
        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn('sellers', 'pos_register_enabled');
        }
        if (!$hasColumn) {
            return true;
        }
        $value = DB::table('sellers')->where('id', $sellerId)->value('pos_register_enabled');
        return $value === null || (int) $value === 1;
    }

    /** Must this login have an open register to sell / return? Seller users only, and only while the seller uses registers. */
    public static function requiresOpenRegister($user, int $sellerId): bool
    {
        return self::isSellerUser($user) && self::registerEnabled($sellerId);
    }
}
