<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Helpers\SmsHelper;
use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\PromoCode;
use App\Models\ReturnStatusList;
use App\Models\Setting;
use App\Models\UserToken;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Promo code cashback: a promo code with benefit_type "cashback" takes nothing off the bill. The order keeps the amount
 * as pending cashback, which goes to the customer's wallet once the return period of every kept item has ended
 * (`promo:credit-cashback`, hourly). The customer may take it at once from the order page instead ("redeem now"): the
 * wallet is credited straight away and the order's items can no longer be returned (orders.cashback_redeemed_early).
 *
 * Cancelled or returned items reduce the cashback (worked out again on the kept amount with the code's own rule and
 * minimum order); an order with nothing kept gets none.
 */
class PromoCashbackService
{
    public const PENDING = 'pending';
    public const CREDITED = 'credited';
    public const CANCELLED = 'cancelled';

    /** Delivered for cashback purposes: home delivery and self-pickup collected. */
    private static function deliveredStatuses(): array
    {
        return [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked];
    }

    private static function goneStatuses(): array
    {
        return [OrderStatusList::$cancelled, OrderStatusList::$returned];
    }

    /** The cashback a code gives on an amount (same rule as the discount: percentage capped, or a flat amount). */
    public static function amountFor(PromoCode $code, float $total): float
    {
        if ($code->discount_type === 'percentage') {
            $amount = $total / 100 * (float) $code->discount;
            if ((float) $code->max_discount_amount > 0) {
                $amount = min($amount, (float) $code->max_discount_amount);
            }
        } else {
            $amount = (float) $code->discount;
        }
        return round(max(0, min($amount, $total)), 2);
    }

    public static function isCashback(?PromoCode $code): bool
    {
        return $code && ($code->benefit_type ?? 'discount') === 'cashback';
    }

    private static function items(Order $order)
    {
        return DB::table('order_items')->where('order_id', $order->id)->whereNull('deleted_at')
            ->get(['id', 'active_status', 'sub_total', 'return_status', 'return_days', 'delivered_at']);
    }

    /** Return requests still open (not rejected or cancelled) on an item that has not come back yet. */
    private static function openReturns(Order $order): bool
    {
        return DB::table('return_requests')->join('order_items', 'order_items.id', '=', 'return_requests.order_item_id')
            ->where('order_items.order_id', $order->id)
            ->whereNotIn('return_requests.status', [ReturnStatusList::$rRejected, ReturnStatusList::$rCancelled])
            ->where('order_items.active_status', '!=', OrderStatusList::$returned)
            ->exists();
    }

    /** The cashback still due on what the customer kept. */
    public static function dueAmount(Order $order): float
    {
        $items = self::items($order);
        $all = (float) $items->sum('sub_total');
        $kept = (float) $items->whereNotIn('active_status', self::goneStatuses())->sum('sub_total');
        if ($kept <= 0 || $all <= 0) {
            return 0.0;
        }
        $original = (float) $order->cashback_amount;
        if ($kept >= $all - 0.001) {
            return round($original, 2);
        }
        $keptTotal = (float) $order->total * ($kept / $all);
        $code = $order->promo_code_id ? PromoCode::withoutGlobalScopes()->find($order->promo_code_id) : null;
        if (!$code) {
            return round($original * $kept / $all, 2);
        }
        if ($keptTotal < (float) $code->minimum_order_amount) {
            return 0.0;
        }
        return round(min($original, self::amountFor($code, $keptTotal)), 2);
    }

    /**
     * When the cashback can be credited: the day after the last kept item's return period ends (items that cannot be
     * returned count from delivery). Null while an item is still on its way or a return request is open.
     */
    public static function releaseAt(Order $order): ?Carbon
    {
        $kept = self::items($order)->whereNotIn('active_status', self::goneStatuses());
        if ($kept->isEmpty() || self::openReturns($order)) {
            return null;
        }
        $latest = null;
        foreach ($kept as $item) {
            if (!in_array((int) $item->active_status, self::deliveredStatuses(), true)) {
                return null;
            }
            $from = Carbon::parse($item->delivered_at ?? $order->created_at)->startOfDay();
            $days = (int) $item->return_status === 1 ? max(0, (int) $item->return_days) : 0;
            $end = $from->copy()->addDays($days + 1);   // returnable through day N, credited from day N + 1
            $latest = !$latest || $end->gt($latest) ? $end : $latest;
        }
        return $latest;
    }

    /** Whether any kept item could still be returned today (the thing the customer gives up by redeeming now). */
    public static function hasReturnableItems(Order $order): bool
    {
        foreach (self::items($order)->whereNotIn('active_status', self::goneStatuses()) as $item) {
            if ((int) $item->return_status === 1 && (int) $item->active_status === OrderStatusList::$delivered) {
                $from = Carbon::parse($item->delivered_at ?? $order->created_at)->startOfDay();
                if (now()->startOfDay()->lte($from->copy()->addDays((int) $item->return_days))) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Early redeem is offered once every kept item is delivered, with no open return request. */
    public static function canRedeemNow(Order $order): bool
    {
        if ($order->cashback_status !== self::PENDING || (float) $order->cashback_amount <= 0) {
            return false;
        }
        $kept = self::items($order)->whereNotIn('active_status', self::goneStatuses());
        if ($kept->isEmpty() || self::openReturns($order)) {
            return false;
        }
        return $kept->every(fn ($i) => in_array((int) $i->active_status, self::deliveredStatuses(), true)) && self::dueAmount($order) > 0;
    }

    /** What the customer and admin screens show. Null when the order has no cashback. */
    public static function summary(?Order $order): ?array
    {
        if (!$order || !$order->cashback_status) {
            return null;
        }
        $pending = $order->cashback_status === self::PENDING;
        $release = $pending ? self::releaseAt($order) : null;
        return [
            'amount' => (float) $order->cashback_amount,
            'due_amount' => $pending ? self::dueAmount($order) : (float) $order->cashback_amount,
            'status' => $order->cashback_status,
            'release_on' => $release ? $release->toDateString() : null,
            'credited_at' => $order->cashback_credited_at ? Carbon::parse($order->cashback_credited_at)->toIso8601String() : null,
            'redeemed_early' => (int) $order->cashback_redeemed_early === 1,
            'returns_closed' => (int) $order->cashback_redeemed_early === 1,
            'can_redeem_now' => $pending && self::canRedeemNow($order),
            'redeem_gives_up_returns' => $pending && self::hasReturnableItems($order),
        ];
    }

    /**
     * Credit (or cancel) one order's cashback. $early = the customer chose "redeem now": returns on the order end.
     * Returns the status after the call. Safe to call twice: the order row is locked and only a pending one changes.
     */
    public function settle(int $orderId, bool $early = false): ?string
    {
        $result = DB::transaction(function () use ($orderId, $early) {
            $order = Order::withoutGlobalScopes()->lockForUpdate()->find($orderId);
            if (!$order || $order->cashback_status !== self::PENDING) {
                return [$order?->cashback_status, null, 0.0];
            }
            if ($early && !self::canRedeemNow($order)) {
                return [self::PENDING, null, 0.0];
            }
            if (!$early) {
                $release = self::releaseAt($order);
                $nothingKept = self::items($order)->whereNotIn('active_status', self::goneStatuses())->isEmpty();
                if (!$nothingKept && (!$release || now()->lt($release))) {
                    return [self::PENDING, null, 0.0];
                }
            }
            $amount = self::dueAmount($order);
            if ($amount <= 0) {
                $order->forceFill(['cashback_status' => self::CANCELLED])->save();
                return [self::CANCELLED, null, 0.0];
            }
            CommonHelper::creditUserWallet((int) $order->user_id, $amount);
            CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'credit', $amount,
                $early ? 'wallet_promo_cashback_redeemed' : 'wallet_promo_cashback');
            $order->forceFill([
                'cashback_amount' => $amount,
                'cashback_status' => self::CREDITED,
                'cashback_credited_at' => now(),
                'cashback_redeemed_early' => $early ? 1 : 0,
            ])->save();
            return [self::CREDITED, $order, $amount];
        });
        [$status, $order, $amount] = $result;
        if ($order && $amount > 0) {
            try {
                $this->notify($order, $amount, $early ? 'cashback_redeemed' : 'cashback_credited');
            } catch (\Throwable $e) {
                Log::warning('[Cashback] notify order ' . $orderId . ': ' . $e->getMessage());
            }
        }
        return $status;
    }

    /** Scheduler: settle every pending cashback whose return period is over (or whose order kept nothing). */
    public function releaseDue(int $batch = 200): array
    {
        $done = ['credited' => 0, 'cancelled' => 0, 'waiting' => 0];
        // Every pending order is looked at, in batches: with a cap, old orders that are still waiting kept newer due ones out.
        $ids = Order::withoutGlobalScopes()->where('cashback_status', self::PENDING)->select('id')->lazyById($batch)->pluck('id');
        foreach ($ids as $id) {
            try {
                $status = $this->settle((int) $id);
                $done[$status === self::CREDITED ? 'credited' : ($status === self::CANCELLED ? 'cancelled' : 'waiting')]++;
            } catch (\Throwable $e) {
                Log::error('[Cashback] order ' . $id . ': ' . $e->getMessage());
            }
        }
        return $done;
    }

    /** Push, SMS and e-mail from the cashback_credited / cashback_redeemed templates (each skipped when not set up). */
    private function notify(Order $order, float $amount, string $type): void
    {
        $user = \App\Models\User::find($order->user_id);
        if (!$user) {
            return;
        }
        $currency = (string) Setting::get_value('currency');
        $appName = (string) (Setting::get_value('app_name') ?: config('app.name'));
        $money = number_format($amount, 2, '.', '');
        $values = ['customer_name' => (string) $user->name, 'order_id' => (string) $order->id, 'amount' => $money,
            'currency' => $currency, 'store_name' => $appName, 'app_name' => $appName];

        $tokens = UserToken::where('user_id', $user->id)->where('type', 'customer')->get();
        if ($tokens->isNotEmpty()) {
            CommonHelper::sendNotificationByTemplate($tokens, $type, $values, 'order', $order->id, '', null, null,
                'order', $order->id, null, $order->id, $order->module_id ?? null);
        }
        if (trim((string) ($user->mobile ?? '')) !== '') {
            $sms = ['[Customer Name]' => $values['customer_name'], '[Order ID]' => $values['order_id'],
                '[Amount]' => $currency . $money, '[Store Name]' => $appName];
            $message = SmsHelper::render($type, $sms);
            if ($message !== '') {
                SmsHelper::queue(trim((string) ($user->country_code ?? '') . $user->mobile), $message, ['type' => $type, 'values' => $sms]);
            }
        }
        if (filter_var((string) ($user->email ?? ''), FILTER_VALIDATE_EMAIL)) {
            // The e-mail template (Emails > Templates, editable); the notification text when it was removed.
            $tpl = DB::table('email_templates')->where('type', $type)->first();
            $escaped = array_map(fn ($v) => e((string) $v), $values);
            if ($tpl) {
                $subject = CommonHelper::replacePlaceholders((string) $tpl->title, $values);
                $body = CommonHelper::replacePlaceholders((string) $tpl->message, $escaped);
            } else {
                $content = CommonHelper::getNotificationTemplateContent($type, (int) CommonHelper::getDefaultLanguageId());
                $subject = CommonHelper::replacePlaceholders((string) ($content['title'] ?? ''), $values);
                $body = nl2br(e(CommonHelper::replacePlaceholders((string) ($content['message'] ?? ''), $values)));
            }
            if (trim(strip_tags($subject . $body)) !== '') {
                CommonHelper::queueMail($user->email, $subject !== '' ? $subject : $appName,
                    ['name' => $user->name, 'type' => 'promotional_mail', 'content' => $body, 'notify_event' => $type, 'notify_audience' => 'customer']);
            }
        }
    }
}
