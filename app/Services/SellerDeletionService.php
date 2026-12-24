<?php

namespace App\Services;

use App\Helpers\MediaStorage;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Support\Facades\DB;

/**
 * Seller deletion in two steps.
 *  1. softDelete: every product of the seller is deleted completely (variants, product and variant images, carts,
 *     favourites; see ProductDeletionService), the login is switched off and its email released (so the same email
 *     can register again), tokens are revoked, and the seller row is soft-deleted (kept for orders and payouts).
 *     Its seller users get the same (switched off, emails released, signed out).
 *  2. forceDelete (from the "Deleted sellers" tab): anything still listed is deleted, the seller's files (logo,
 *     invoice logo, document uploads) and login go, its seller users and Seller roles, then the seller row itself.
 * Orders, payouts and commissions are kept: they store what they need to display.
 */
class SellerDeletionService
{
    /** Counts for the delete dialog. */
    public static function impact(Seller $seller): array
    {
        $productIds = Product::where('seller_id', $seller->id)->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $productIds)->count()
            + DB::table('products')->whereIn('id', $productIds)->whereNotNull('image')->where('image', '!=', '')->count();
        return [
            'id' => $seller->id,
            'name' => $seller->store_name ?: $seller->name,
            'products' => $productIds->count(),
            'variants' => DB::table('product_variants')->whereIn('product_id', $productIds)->count(),
            'images' => $images,
            // Removed on permanent delete: the seller's Media library uploads and own files.
            'media' => DB::table('media')->where('seller_id', $seller->id)->count(),
            'seller_files' => count(self::sellerOwnFiles($seller)),
            'balance' => (float) ($seller->balance ?? 0),
            'deleted' => $seller->trashed(),
            'agreement_text' => __('delete_account_agreement_text'),
            'wallet_warning' => __('delete_wallet_general_note'),
        ];
    }

    /** Media library file path of a media row (sub_directory + name). */
    private static function mediaPath($row): string
    {
        $dir = (string) $row->sub_directory;
        return ($dir !== '' && !str_ends_with($dir, '/') ? $dir . '/' : $dir) . $row->name;
    }

    /** Files that belong to the seller itself: logo, invoice logo, document uploads, own attribute value images. */
    private static function sellerOwnFiles(Seller $seller): array
    {
        $files = array_filter([$seller->logo, $seller->invoice_logo]);
        // EM-114: only the values of file-type fields that lie in the seller's own document folders are deleted (a raw
        // path stored by an older build could name somebody else's file).
        $fileFieldIds = DB::table('custom_fields')->where('module', 'seller')->where('type', 'file')->pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach (($seller->custom_field_values ?? []) as $fieldId => $value) {
            if (!in_array((string) $fieldId, $fileFieldIds, true) || !is_string($value) || $value === '') {
                continue;
            }
            $path = ltrim($value, '/');
            $own = MediaStorage::isPrivate($path) || str_starts_with($path, 'sellers/');
            if ($own && !str_contains($path, '..') && MediaStorage::exists($value)) {
                $files[] = $value;
            }
        }
        $attributeIds = DB::table('attributes')->where('seller_id', $seller->id)->pluck('id');
        $files = array_merge($files, DB::table('attribute_values')->whereIn('attribute_id', $attributeIds)
            ->whereNotNull('image')->where('image', '!=', '')->pluck('image')->all());
        return array_values(array_unique($files));
    }

    public static function deleteProducts(Seller $seller): void
    {
        foreach (Product::where('seller_id', $seller->id)->get() as $product) {
            ProductDeletionService::deleteCompletely($product);
        }
    }

    public static function softDelete(Seller $seller): void
    {
        self::deleteProducts($seller);
        DB::transaction(function () use ($seller) {
            $admin = $seller->admin_id ? Admin::find($seller->admin_id) : null;
            if ($admin) {
                // Release the email (registration checks admins.email) and block the login.
                $admin->email = 'deleted-seller-' . $seller->id . '-' . time() . '@deleted.invalid';
                $admin->status = 0;
                $admin->save();
                DB::table('admin_tokens')->where('user_id', $admin->id)->delete();
                if (method_exists($admin, 'tokens')) {
                    $admin->tokens()->delete();
                }
            }
            // Its seller users: switched off, emails released, signed out (rows kept for POS history).
            \App\Support\SellerUserAccess::removeSellerUsers((int) $seller->id, false);
            $seller->delete(); // soft delete (deleted_at)
        });
    }

    /** @return string empty on success, otherwise the error message */
    public static function forceDelete(Seller $seller): string
    {
        self::deleteProducts($seller);
        $files = self::sellerOwnFiles($seller);
        $media = DB::table('media')->where('seller_id', $seller->id)->get(['id', 'sub_directory', 'name']);
        foreach ($media as $row) {
            $files[] = self::mediaPath($row);
        }
        try {
            DB::transaction(function () use ($seller, $media) {
                DB::table('media')->whereIn('id', $media->pluck('id'))->delete();
                if ($seller->admin_id) {
                    DB::table('admin_tokens')->where('user_id', $seller->admin_id)->delete();
                    $admin = Admin::find($seller->admin_id);
                    if ($admin) {
                        if (method_exists($admin, 'tokens')) {
                            $admin->tokens()->delete();
                        }
                        $admin->delete();
                    }
                }
                // Its seller users (logins and rows) and the Seller roles it made.
                \App\Support\SellerUserAccess::removeSellerUsers((int) $seller->id, true);
                $seller->forceDelete(); // translations, own attributes, custom fields, add-ons go by foreign key
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return __('seller_cannot_be_deleted_permanently_in_use');
        }
        ProductDeletionService::deleteFiles($files);
        return '';
    }
}
