<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Setting;
use App\Models\UserBusinessDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer business details (legal company name + tax ID) on invoices.
 *
 *  - One saved set per customer (user_business_details, user_id unique). Profile and checkout edit the same row.
 *  - Checkout: place order sends use_business_details (1/0) and the legal_name / tax_id shown on screen. The values are
 *    cleaned and checked before the order is written; inside the order transaction the saved row is created or updated
 *    only when something changed, and the values are copied onto the order.
 *  - Invoices print only the order's copy, never the saved row, so old invoices never change.
 *  - An order's copy may be added or corrected only until its invoice is issued (an invoice number exists) or the order
 *    is delivered / cancelled / returned (locked()).
 *
 * Settings (Invoice Settings > Customer business details, global): business_invoice_enabled, business_tax_id_label,
 * invoice_tax_column_label (plain texts; empty = GSTIN / Tax).
 *
 * No format rules: values are only cleaned (tags, spaces) and cut to the column length. Both empty = no details.
 */
class BusinessDetailsService
{
    // ----- settings --------------------------------------------------------------------------------------------------

    /**
     * Business details for customers (web and apps) are switched per module (Admin > Invoice Settings): the module's own
     * switch (setting business_invoice_modules, {module id: 0|1}) when it has one, else the general switch. No module
     * given = the general switch (on when any module is on).
     */
    public static function enabled(?int $moduleId = null): bool
    {
        if ($moduleId) {
            $map = self::moduleMap();
            if (array_key_exists($moduleId, $map)) {
                return $map[$moduleId] === 1;
            }
        }
        return in_array((string) Setting::get_value('business_invoice_enabled'), ['1', 'true'], true);
    }

    /** Module id of the request (X-Module-Id header or module_id), null when none. */
    public static function requestModuleId(): ?int
    {
        $id = (int) (request()->header('X-Module-Id') ?: request()->input('module_id', 0));
        return $id > 0 ? $id : null;
    }

    /** @return array<int,int> module id => 0|1 */
    private static function moduleMap(): array
    {
        $raw = json_decode((string) Setting::get_value('business_invoice_modules'), true);
        $map = [];
        foreach ((is_array($raw) ? $raw : []) as $id => $on) {
            $map[(int) $id] = filter_var($on, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        return $map;
    }

    /** Label of the customer's tax ID (GSTIN, VAT No. ...). */
    public static function taxIdLabel(): string
    {
        $label = trim((string) Setting::get_value('business_tax_id_label'));
        return $label !== '' ? mb_substr($label, 0, 30) : 'GSTIN';
    }

    /** Heading of the invoice tax column / summary (Tax, GST, VAT ...). */
    public static function taxColumnLabel(): string
    {
        $label = trim((string) Setting::get_value('invoice_tax_column_label'));
        return $label !== '' ? mb_substr($label, 0, 30) : __('tax');
    }

    /** The four settings, for the admin form and the customer settings API. */
    public static function settings(): array
    {
        $modules = [];
        if (Schema::hasTable('modules')) {
            foreach (DB::table('modules')->orderBy('row_order')->orderBy('id')->get(['id', 'name']) as $m) {
                $modules[] = ['id' => (int) $m->id, 'name' => (string) $m->name, 'enabled' => self::enabled((int) $m->id) ? 1 : 0];
            }
        }
        return [
            'modules' => $modules,
            'business_invoice_enabled' => self::enabled() ? 1 : 0,
            'business_tax_id_label' => self::taxIdLabel(),
            'invoice_tax_column_label' => trim((string) Setting::get_value('invoice_tax_column_label')) ?: 'Tax',
        ];
    }

    /** Saves the three settings (empty labels fall back to GSTIN / Tax when printed). */
    public static function saveSettings(Request $request): void
    {
        if (is_array($request->input('modules'))) {
            // One switch per module; the general switch follows (on when any module is on) for callers without a module.
            $map = [];
            foreach ($request->input('modules') as $m) {
                if (is_array($m) && (int) ($m['id'] ?? 0) > 0) {
                    $map[(int) $m['id']] = filter_var($m['enabled'] ?? 0, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
                }
            }
            Setting::set_value('business_invoice_modules', json_encode($map));
            Setting::set_value('business_invoice_enabled', in_array(1, $map, true) ? '1' : '0');
        } else {
            Setting::set_value('business_invoice_enabled', filter_var($request->input('business_invoice_enabled'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0');
        }
        Setting::set_value('business_tax_id_label', mb_substr(trim(strip_tags((string) $request->input('business_tax_id_label', ''))), 0, 30));
        Setting::set_value('invoice_tax_column_label', mb_substr(trim(strip_tags((string) $request->input('invoice_tax_column_label', ''))), 0, 30));
        Setting::flushCache();
    }

    // ----- values ----------------------------------------------------------------------------------------------------

    /** Legal name: no tags, single spaces, trimmed, at most 191 characters. */
    public static function cleanName($value): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value))), 0, 191);
    }

    /** Tax ID: no tags, upper-case, no spaces, at most 30 characters. */
    public static function cleanTaxId($value): string
    {
        return mb_substr(mb_strtoupper(preg_replace('/\s+/u', '', strip_tags((string) $value))), 0, 30);
    }

    public static function find(int $userId): ?UserBusinessDetail
    {
        if ($userId <= 0 || !Schema::hasTable('user_business_details')) {
            return null;
        }
        return UserBusinessDetail::where('user_id', $userId)->first();
    }

    /** The customer's saved details for the API, or null. */
    public static function forUser(int $userId): ?array
    {
        $row = self::find($userId);
        return $row ? self::present($row) : null;
    }

    public static function present(UserBusinessDetail $row): array
    {
        return [
            'legal_name' => $row->legal_name,
            'tax_id' => $row->tax_id,
            'use_by_default' => $row->use_by_default ? 1 : 0,
            'updated_at' => optional($row->updated_at)->toIso8601String(),
        ];
    }

    /**
     * Creates or updates the customer's row only when something changed (no write when identical). $useByDefault null
     * leaves the switch as it is (a new row starts with it on). Returns the row.
     */
    public static function store(int $userId, string $name, string $taxId, ?bool $useByDefault = null): UserBusinessDetail
    {
        $row = UserBusinessDetail::where('user_id', $userId)->lockForUpdate()->first();
        if (!$row) {
            return UserBusinessDetail::create([
                'user_id' => $userId, 'legal_name' => $name, 'tax_id' => $taxId, 'use_by_default' => $useByDefault ?? true,
            ]);
        }
        $row->legal_name = $name;
        $row->tax_id = $taxId;
        if ($useByDefault !== null) {
            $row->use_by_default = $useByDefault;
        }
        if ($row->isDirty()) {
            $row->save();
        }
        return $row;
    }

    public static function delete(int $userId): bool
    {
        return (bool) UserBusinessDetail::where('user_id', $userId)->delete();
    }

    // ----- checkout ----------------------------------------------------------------------------------------------------

    /**
     * Reads the checkout fields of place order (before anything is written).
     *  ['skip' => true]                       feature off, an app that does not send use_business_details, or the
     *                                         switch on with both values empty (nothing to add)
     *  ['use' => false]                       switch off
     *  ['use' => true, 'legal_name', 'tax_id'] switch on, values cleaned
     * Values not sent fall back to the saved row, so an app may send only the switch.
     */
    public static function fromCheckout(Request $request, int $userId): array
    {
        if (!self::enabled(self::requestModuleId()) || !$request->has('use_business_details')) {
            return ['skip' => true];
        }
        if (!filter_var($request->input('use_business_details'), FILTER_VALIDATE_BOOLEAN)) {
            return ['use' => false];
        }
        $saved = ($request->has('legal_name') && $request->has('tax_id')) ? null : self::find($userId);
        $name = self::cleanName($request->has('legal_name') ? $request->input('legal_name') : ($saved->legal_name ?? ''));
        $taxId = self::cleanTaxId($request->has('tax_id') ? $request->input('tax_id') : ($saved->tax_id ?? ''));
        if ($name === '' && $taxId === '') {
            return ['skip' => true];
        }
        return ['use' => true, 'legal_name' => $name, 'tax_id' => $taxId];
    }

    /**
     * Inside the order transaction: copies the details onto the (unsaved) order and remembers them on the customer's row,
     * writing only what changed. Switch off: nothing on the order; the remembered switch is turned off if it was on.
     */
    public static function applyCheckout(Order $order, array $checkout, int $userId): void
    {
        if (!empty($checkout['skip'])) {
            return;
        }
        if (empty($checkout['use'])) {
            UserBusinessDetail::where('user_id', $userId)->where('use_by_default', true)->update(['use_by_default' => false, 'updated_at' => now()]);
            return;
        }
        $order->business_legal_name = $checkout['legal_name'] !== '' ? $checkout['legal_name'] : null;
        $order->business_tax_id = $checkout['tax_id'] !== '' ? $checkout['tax_id'] : null;
        self::store($userId, $checkout['legal_name'], $checkout['tax_id'], true);
    }

    // ----- after the order ---------------------------------------------------------------------------------------------

    /** True once the order's invoice was issued (it has an invoice number) or the order is delivered / cancelled / returned. */
    public static function locked(Order $order): bool
    {
        if (in_array((int) $order->active_status, [OrderStatusList::$delivered, OrderStatusList::$cancelled, OrderStatusList::$returned, OrderStatusList::$selfPickupPicked], true)) {
            return true;
        }
        return Schema::hasTable('invoice_numbers')
            && DB::table('invoice_numbers')->where('doc_type', 'invoice')->where('ref_id', $order->id)->exists();
    }

    /** The order's copy for the API / panel. */
    public static function ofOrder(Order $order): ?array
    {
        if (($order->business_legal_name ?? '') === '' && ($order->business_tax_id ?? '') === '') {
            return null;
        }
        return ['legal_name' => $order->business_legal_name, 'tax_id' => $order->business_tax_id];
    }

    /**
     * Adds / corrects / removes the business details of one order before its invoice is issued. Returns an error key, or
     * null. $remember: also save them as the customer's details (customer edits do; admin corrections do not).
     */
    public static function updateOrder(Order $order, ?string $name, ?string $taxId, bool $remember): ?string
    {
        if (self::locked($order)) {
            return 'business_details_locked_invoice_issued';
        }
        $name = self::cleanName($name);
        $taxId = self::cleanTaxId($taxId);
        if ($name === '' && $taxId === '') {
            $order->business_legal_name = null;
            $order->business_tax_id = null;
            $order->save();
            return null;
        }
        DB::transaction(function () use ($order, $name, $taxId, $remember) {
            $order->business_legal_name = $name !== '' ? $name : null;
            $order->business_tax_id = $taxId !== '' ? $taxId : null;
            $order->save();
            if ($remember) {
                self::store((int) $order->user_id, $name, $taxId);
            }
        });
        return null;
    }
}
