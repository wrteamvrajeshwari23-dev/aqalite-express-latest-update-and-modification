<?php

namespace App\Support\HomeBuilder;

use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;

/**
 * `seller` redirects of the Home Builder / Page Builder (banner items, title image, text section…):
 * `redirect_type: 'seller'`, `redirect_id: <seller id>`.
 *
 * A seller is a valid target only while it is an APPROVED seller of the layout's module:
 *   sellers.module_id = <module>, sellers.status = 1 (Seller::$statusActive), sellers.deleted_at IS NULL.
 * Registered / pending (0), rejected (2), deactivated (3), blocked (4), removed (7) and deleted sellers are never offered,
 * are refused on save and are dropped (sent as `none`) by the customer API.
 */
class SellerRedirects
{
    public const TYPE = 'seller';

    /** Approved sellers of one module (no request-module scope, explicit soft-delete check). */
    public static function approvedQuery(int $moduleId): Builder
    {
        return Seller::withoutGlobalScopes()
            ->where('sellers.module_id', $moduleId)
            ->where('sellers.status', Seller::$statusActive)
            ->whereNull('sellers.deleted_at');
    }

    /** Picker rows: [{id, name (store name), slug, image_url (logo)}], by store name. */
    public static function options(int $moduleId): array
    {
        return self::approvedQuery($moduleId)
            ->orderBy('sellers.store_name')
            ->get(['sellers.id', 'sellers.store_name', 'sellers.slug', 'sellers.logo'])
            ->map(fn($s) => [
                'id' => (int) $s->id,
                'name' => (string) $s->getRawOriginal('store_name'),
                'slug' => (string) ($s->slug ?? ''),
                'image_url' => $s->logo ? \App\Helpers\MediaStorage::url($s->logo) : '',
            ])->values()->all();
    }

    /** Seller ids of every `seller` redirect anywhere in a saved tree (layout config, category map, page). */
    public static function referencedIds($tree): array
    {
        $ids = [];
        $walk = function ($node) use (&$walk, &$ids) {
            if (!is_array($node)) {
                return;
            }
            if (($node['redirect_type'] ?? null) === self::TYPE) {
                $id = $node['redirect_id'] ?? '';
                if ($id !== '' && $id !== null) {
                    $ids[] = (string) $id;
                }
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($tree);
        return array_values(array_unique($ids));
    }

    /**
     * Error message when a tree links to a seller that is not an approved seller of the module, else null.
     * An empty seller id is allowed (like the other types): the customer API then sends no link.
     */
    public static function error($tree, int $moduleId): ?string
    {
        $ids = self::referencedIds($tree);
        if (empty($ids)) {
            return null;
        }
        $numeric = array_values(array_filter($ids, fn($id) => ctype_digit($id) && (int) $id > 0));
        $approved = empty($numeric) ? [] : self::approvedQuery($moduleId)->whereIn('sellers.id', array_map('intval', $numeric))
            ->pluck('sellers.id')->map(fn($id) => (string) $id)->all();
        $bad = array_values(array_diff($ids, $approved));
        if (empty($bad)) {
            return null;
        }
        $names = Seller::withoutGlobalScopes()->whereIn('id', array_map('intval', array_filter($bad, 'ctype_digit')))
            ->get(['id', 'store_name'])->map(fn($s) => (string) ($s->getRawOriginal('store_name') ?: '#' . $s->id))->all();
        $label = implode(', ', $names ?: array_map(fn($id) => '#' . $id, $bad));
        return __('redirect_seller_not_approved', ['sellers' => $label]);
    }
}
