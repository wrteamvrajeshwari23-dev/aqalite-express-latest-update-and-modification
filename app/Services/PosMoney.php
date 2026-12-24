<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Money rules of a POS bill, shared by the sale, the bill edit, returns and the invoice so every place works the
 * same figures: unit and add-on prices, the bill discount and the tax of a line.
 */
class PosMoney
{
    /** Bill discount: fixed amount + percentage of the subtotal, never below 0 or above the subtotal. */
    public static function discount(float $subtotal, $amount, $percentage): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }
        $pct = min(100.0, max(0.0, (float) $percentage));
        return min($subtotal, max(0.0, (float) $amount) + $subtotal * $pct / 100);
    }

    /** Share of each line left after the bill discount (0..1). */
    public static function keptShare(float $subtotal, $amount, $percentage): float
    {
        return $subtotal > 0 ? ($subtotal - self::discount($subtotal, $amount, $percentage)) / $subtotal : 1.0;
    }

    /** Price of one unit of a variant: the discounted price when set. */
    public static function variantPrice($variant): float
    {
        return (float) ($variant->discounted_price > 0 ? $variant->discounted_price : $variant->price);
    }

    /** Effective price of an add-on option: the discounted price when it is set and lower, else the price. */
    public static function addonPrice($option): float
    {
        $price = (float) ($option->price ?? 0);
        $discounted = (float) ($option->discounted_price ?? 0);
        return ($discounted > 0 && $discounted < $price) ? $discounted : $price;
    }

    /**
     * Add-on options of these bill lines, keyed "product_id:option_id", in one query. Only options of an add-on group
     * attached to that product resolve (same rule as the customer cart).
     */
    public static function addonOptions(array $items): Collection
    {
        $ids = collect($items)->flatMap(fn ($item) => (array) ($item['selected_addon_ids'] ?? []))->map(fn ($v) => (int) $v)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }
        return \App\Models\AddonOption::whereIn('addon_options.id', $ids)
            ->join('addon_groups', 'addon_groups.id', '=', 'addon_options.addon_group_id')
            ->join('product_addon_groups', 'product_addon_groups.addon_group_id', '=', 'addon_groups.id')
            ->select('product_addon_groups.product_id', 'addon_options.id as option_id', 'addon_options.price', 'addon_options.discounted_price',
                'addon_options.name as option_name', 'addon_options.status as option_status', 'addon_groups.id as group_id',
                'addon_groups.status as group_status')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . ':' . $row->option_id);
    }

    /**
     * Active add-on groups of these products that limit the choice (required, or "single" / max_select), keyed by
     * product id, each with how many active options it has. One query.
     */
    public static function addonGroupRules(array $productIds): Collection
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (!$productIds) {
            return collect();
        }
        return \Illuminate\Support\Facades\DB::table('product_addon_groups')
            ->join('addon_groups', 'addon_groups.id', '=', 'product_addon_groups.addon_group_id')
            ->whereIn('product_addon_groups.product_id', $productIds)
            ->where('addon_groups.status', 1)
            ->select('product_addon_groups.product_id', 'addon_groups.id', 'addon_groups.name', 'addon_groups.selection_type',
                'addon_groups.is_required', 'addon_groups.max_select')
            ->selectSub(fn ($q) => $q->from('addon_options')->whereColumn('addon_options.addon_group_id', 'addon_groups.id')
                ->where('addon_options.status', 1)->selectRaw('COUNT(*)'), 'active_options')
            ->get()
            ->groupBy('product_id');
    }

    /**
     * The add-on rules of the screen's add-on dialog, checked on the server: every chosen option active (and its group),
     * a required group (with active options) has a choice, a "single" group at most one, a "multiple" group at most
     * max_select (0 = no limit). Returns the error message, or null when the choice is fine.
     * $chosen: the line's resolved options (addonOptions rows), $groups: addonGroupRules() of the product.
     */
    public static function addonError(string $productName, array $chosen, $groups): ?string
    {
        $perGroup = [];
        foreach ($chosen as $option) {
            if ((int) $option->option_status !== 1 || (int) $option->group_status !== 1) {
                return __('pos_addon_unavailable', ['addon' => (string) $option->option_name, 'name' => $productName]);
            }
            $perGroup[(int) $option->group_id] = ($perGroup[(int) $option->group_id] ?? 0) + 1;
        }
        foreach ($groups ?? [] as $group) {
            $count = $perGroup[(int) $group->id] ?? 0;
            if ((int) $group->is_required === 1 && (int) $group->active_options > 0 && $count === 0) {
                return __('pos_addon_required', ['group' => (string) $group->name, 'name' => $productName]);
            }
            $max = $group->selection_type === 'single' ? 1 : (int) $group->max_select;
            if ($max > 0 && $count > $max) {
                return __('pos_addon_too_many', ['max' => $max, 'group' => (string) $group->name, 'name' => $productName]);
            }
        }
        return null;
    }

    /** Tax of a line amount (after its discount share), rounded to 2 places: the tax inside it when included, else on top. */
    public static function lineTax(float $net, float $percentage, bool $included): float
    {
        if ($percentage <= 0) {
            return 0.0;
        }
        return round($included ? $net * $percentage / (100 + $percentage) : $net * $percentage / 100, 2);
    }
}
