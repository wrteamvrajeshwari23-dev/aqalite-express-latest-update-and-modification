<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Seller-wise invoices (Store settings > Seller settings > "Seller-wise invoice", only with One Seller Cart off).
 *
 * The order itself is not split: one checkout is still one `orders` row (payment, wallet, promo use, cashback and
 * status work as before). An order placed while the setting is on, with items of 2 or more sellers, gets one row per
 * seller in `order_seller_invoices` (sequence 1, 2, 3... in cart order) and one invoice per seller, numbered
 * "<invoice no>-1", "-2"... Older orders and single-seller orders have no rows and print exactly as before.
 *
 * Each seller's invoice carries its own items (with their own tax, unchanged) and a share of the order-level amounts
 * (promo discount, delivery charge, wallet used, additional charges, cashback) weighted by that seller's items total:
 * items 100 / 200 / 25 / 25 / 150 and a promo of 50 give 10 / 20 / 2.50 / 2.50 / 15. Shares are rounded to the cent
 * with the largest-remainder rule, so they always add up to the order amount. Invoices are worked out from the
 * order's current figures (after item cancellations); the rows also keep the figures at checkout for reference.
 */
class SellerInvoiceSplit
{
    public const SETTING = 'seller_wise_invoice';
    public const TABLE = 'order_seller_invoices';

    /** Setting on and One Seller Cart off. */
    public static function enabled(): bool
    {
        return (int) trim((string) Setting::get_value('one_seller_cart')) !== 1
            && (int) trim((string) Setting::get_value(self::SETTING)) === 1;
    }

    private static function tableReady(): bool
    {
        return (bool) Cache::remember('order_seller_invoices_table_ok', 3600, fn () => Schema::hasTable(self::TABLE) ? 1 : 0);
    }

    /** At checkout, inside the order transaction, after the items are written. No-op unless it applies. */
    public static function recordAtCheckout(Order $order): void
    {
        if (!self::enabled() || !self::tableReady() || DB::table(self::TABLE)->where('order_id', $order->id)->exists()) {
            return;
        }
        $items = DB::table('order_items')->where('order_id', $order->id)->orderBy('id')
            ->get(['seller_id', 'sub_total', 'active_status']);
        $sellerIds = $items->pluck('seller_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (count($sellerIds) < 2) {
            return;
        }
        $shares = self::shares($order, $items, $sellerIds);
        $now = now();
        foreach ($sellerIds as $i => $sellerId) {
            $s = $shares[$sellerId];
            DB::table(self::TABLE)->insert([
                'order_id' => $order->id,
                'seller_id' => $sellerId,
                'sequence' => $i + 1,
                'items_total' => $s['items_total'],
                'delivery_charge' => $s['delivery_charge'],
                'additional_charges_total' => $s['additional_charges_total'],
                'promo_discount' => $s['promo_discount'],
                'wallet_balance' => $s['wallet_balance'],
                'cashback_amount' => $s['cashback_amount'],
                'final_total' => $s['final_total'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** seller_id => sequence for a split order; empty for every other order. */
    public static function sequences(int $orderId): array
    {
        if (!self::tableReady()) {
            return [];
        }
        return DB::table(self::TABLE)->where('order_id', $orderId)->orderBy('sequence')->pluck('sequence', 'seller_id')
            ->mapWithKeys(fn ($seq, $sellerId) => [(int) $sellerId => (int) $seq])->all();
    }

    /**
     * Per-seller share of the order's current amounts.
     *
     * @param object $order   needs remaining_total (or total), remaining_final (or final_total), delivery_charge,
     *                        promo_discount, wallet_balance, additional_charges (JSON or array), cashback_amount
     * @param iterable $items rows with seller_id, sub_total, active_status
     * @param int[] $sellerIds in invoice order
     * @return array<int, array> seller_id => [items_total, delivery_charge, additional_charges (list), additional_charges_total,
     *                           promo_discount, wallet_balance, cashback_amount, final_total, weight]
     */
    public static function shares(object $order, iterable $items, array $sellerIds): array
    {
        $kept = array_fill_keys($sellerIds, 0.0);
        $all = array_fill_keys($sellerIds, 0.0);
        foreach ($items as $item) {
            $sid = (int) (is_array($item) ? $item['seller_id'] : $item->seller_id);
            if (!array_key_exists($sid, $all)) {
                continue;
            }
            $sub = (float) (is_array($item) ? $item['sub_total'] : $item->sub_total);
            $status = (int) (is_array($item) ? ($item['active_status'] ?? 0) : ($item->active_status ?? 0));
            $all[$sid] += $sub;
            if (!in_array($status, [OrderStatusList::$cancelled, OrderStatusList::$returned], true)) {
                $kept[$sid] += $sub;
            }
        }
        // Weights: the items still in the order; when everything was cancelled, the items as ordered.
        $weights = array_sum($kept) > 0 ? $kept : $all;
        if (array_sum($weights) <= 0) {
            $weights = array_fill_keys($sellerIds, 1.0);
        }

        $itemsTotal = (float) ($order->remaining_total ?? $order->total ?? 0);
        // The items listed on each invoice are the seller's own: use their real sums when they match the order total
        // (the usual case); otherwise share the order figure out by weight so the invoices still add up to it.
        $itemsShare = abs(array_sum($kept) - $itemsTotal) < 0.01 * max(1, count($sellerIds))
            ? self::allocate(array_sum($kept), $kept)
            : self::allocate($itemsTotal, $weights);

        $charges = $order->additional_charges ?? [];
        // Some older orders hold the list JSON-encoded twice.
        for ($i = 0; $i < 2 && is_string($charges); $i++) {
            $charges = json_decode($charges, true) ?? [];
        }
        $charges = is_array($charges) ? array_values($charges) : [];
        $chargeShares = [];
        foreach ($charges as $k => $charge) {
            $chargeShares[$k] = self::allocate((float) ($charge['amount'] ?? 0), $weights);
        }

        $delivery = self::allocate((float) ($order->delivery_charge ?? 0), $weights);
        $promo = self::allocate((float) ($order->promo_discount ?? 0), $weights);
        $wallet = self::allocate((float) ($order->wallet_balance ?? 0), $weights);
        $cashback = self::allocate((float) ($order->cashback_amount ?? 0), $weights);

        $out = [];
        foreach ($sellerIds as $sid) {
            $sellerCharges = [];
            $chargesTotal = 0.0;
            foreach ($charges as $k => $charge) {
                $amount = $chargeShares[$k][$sid];
                $chargesTotal += $amount;
                $sellerCharges[] = array_merge($charge, ['amount' => number_format($amount, 2, '.', '')]);
            }
            $out[$sid] = [
                'weight' => array_sum($weights) > 0 ? $weights[$sid] / array_sum($weights) : 0,
                'items_total' => $itemsShare[$sid],
                'delivery_charge' => $delivery[$sid],
                'additional_charges' => $sellerCharges,
                'additional_charges_total' => round($chargesTotal, 2),
                'promo_discount' => $promo[$sid],
                'wallet_balance' => $wallet[$sid],
                'cashback_amount' => $cashback[$sid],
                'final_total' => round($itemsShare[$sid] + $delivery[$sid] + $chargesTotal - $promo[$sid] - $wallet[$sid], 2),
            ];
        }

        // The order's amount payable stays the reference: a difference (refund adjustments on cancel, rounding) is
        // shared out by weight too, so the invoices add up to exactly what the customer pays.
        $payable = round((float) ($order->remaining_final ?? $order->final_total ?? 0), 2);
        $diff = round($payable - array_sum(array_column($out, 'final_total')), 2);
        if (abs($diff) >= 0.01) {
            foreach (self::allocate($diff, $weights) as $sid => $add) {
                $out[$sid]['final_total'] = round($out[$sid]['final_total'] + $add, 2);
            }
        }
        return $out;
    }

    /**
     * Shares $total out by $weights in whole cents (largest remainder), so the parts add up to $total exactly.
     *
     * @param array<int,float> $weights key => weight
     * @return array<int,float> key => amount
     */
    public static function allocate(float $total, array $weights): array
    {
        $cents = (int) round($total * 100);
        $sum = array_sum($weights);
        if ($sum <= 0 || !$weights) {
            return array_map(fn () => 0.0, $weights);
        }
        $parts = [];
        $fractions = [];
        foreach ($weights as $key => $w) {
            $exact = $cents * $w / $sum;
            $parts[$key] = (int) floor($exact);
            $fractions[$key] = $exact - $parts[$key];
        }
        $left = $cents - array_sum($parts);
        arsort($fractions);
        foreach (array_keys($fractions) as $key) {
            if ($left <= 0) {
                break;
            }
            $parts[$key]++;
            $left--;
        }
        return array_map(fn ($c) => (float) ($c / 100), $parts);
    }

    /**
     * One invoice data set per seller for a split order (getOrderDetails() output), or null when the order is not
     * split. $onlySellerId: a seller's own invoice. Each set gets 'invoice_suffix' ("-2") and the seller's header.
     */
    public static function invoiceDataSets(array $data, ?int $onlySellerId = null): ?array
    {
        $order = $data['order'] ?? null;
        $orderId = (int) ($order->order_id ?? $order->id ?? 0);
        if (!$order || !$orderId) {
            return null;
        }
        $sequences = self::sequences($orderId);
        if (!$sequences) {
            return null;
        }
        $items = collect($data['order_items'] ?? []);
        // Shares use every item of the order, also when a seller only sees their own.
        $allItems = DB::table('order_items')->where('order_id', $orderId)->get(['seller_id', 'sub_total', 'active_status']);
        $raw = DB::table('orders')->where('id', $orderId)->first();
        if (!$raw) {
            return null;
        }
        $shares = self::shares($raw, $allItems, array_keys($sequences));
        $sellers = DB::table('sellers')->whereIn('id', array_keys($sequences))->get()->keyBy('id');

        $sets = [];
        foreach ($sequences as $sellerId => $seq) {
            if ($onlySellerId !== null && $sellerId !== $onlySellerId) {
                continue;
            }
            $sellerItems = $items->filter(fn ($it) => (int) (is_array($it) ? $it['seller_id'] : $it->seller_id) === $sellerId)->values();
            if ($sellerItems->isEmpty()) {
                continue;
            }
            $share = $shares[$sellerId];
            $copy = clone $order;
            $copy->remaining_total = $share['items_total'];
            $copy->delivery_charge = $share['delivery_charge'];
            $copy->promo_discount = $share['promo_discount'];
            $copy->wallet_balance = $share['wallet_balance'];
            $copy->remaining_final = $share['final_total'];
            $copy->final_total = $share['final_total'];
            $copy->cashback_amount = $share['cashback_amount'];
            $copy->additional_charges = $share['additional_charges'];
            if ($seller = $sellers->get($sellerId)) {
                $copy->seller_id = $sellerId;
                $copy->seller_name = $seller->name;
                $copy->seller_mobile = $seller->mobile;
                $copy->seller_email = $seller->email;
                $copy->store_name = $seller->store_name;
                $copy->seller_formatted_address = $seller->formatted_address ?? null;
            }
            $set = $data;
            $set['order'] = $copy;
            $set['order_items'] = is_array($data['order_items'] ?? null) ? $sellerItems->all() : $sellerItems;
            $set['invoice_suffix'] = '-' . $seq;
            $set['invoice_seller_id'] = $sellerId;
            $sets[] = $set;
        }
        return $sets ?: null;
    }

    /** The order's per-seller invoices for an API response (customer app / panel), [] when not split. */
    public static function summary(int $orderId): array
    {
        $sequences = self::sequences($orderId);
        if (!$sequences) {
            return [];
        }
        try {
            $raw = DB::table('orders')->where('id', $orderId)->first();
            $items = DB::table('order_items')->where('order_id', $orderId)->get(['seller_id', 'sub_total', 'active_status']);
            $shares = self::shares($raw, $items, array_keys($sequences));
            $names = DB::table('sellers')->whereIn('id', array_keys($sequences))->pluck('store_name', 'id');
            $out = [];
            foreach ($sequences as $sellerId => $seq) {
                $s = $shares[$sellerId];
                if ($s['weight'] <= 0) {
                    continue; // every item of this seller was cancelled / returned: no invoice for it (as in the PDF)
                }
                unset($s['weight']);
                $out[] = ['sequence' => $seq, 'suffix' => '-' . $seq, 'seller_id' => $sellerId, 'store_name' => (string) ($names[$sellerId] ?? '')] + $s;
            }
            return $out;
        } catch (\Throwable $e) {
            Log::error('[SellerInvoiceSplit] summary failed for order ' . $orderId . ': ' . $e->getMessage());
            return [];
        }
    }
}
