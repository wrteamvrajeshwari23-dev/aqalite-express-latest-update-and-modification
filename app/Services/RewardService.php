<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\ScratchCard;
use App\Models\ScratchCardReward;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Scratch cards (Settings > Rewards), and the prize logic shared with spin the wheel (see SpinWheelService, the
 * home-page game, which needs no order).
 *
 * Scratch cards: earned only on a wallet recharge or a placed order (minimum amounts, payment condition for orders).
 * The reward is drawn from the scratch card rewards when the card is scratched, so a daily budget can stop wallet
 * prizes once it is spent. Wallet rewards may be a fixed amount or a percentage of the recharge / order amount.
 *
 * Order cards stay locked until the order is delivered (setting "unlock": delivered | placed) and are voided when the
 * order is cancelled before they are scratched, so cancelling cannot be used to farm rewards.
 */
class RewardService
{
    public const CARD_DEFAULTS = ['enabled' => 0, 'on_recharge' => 1, 'recharge_min_amount' => 100, 'on_order' => 1,
        'order_min_amount' => 0, 'payment' => 'both', 'unlock' => 'delivered', 'expiry_days' => 30, 'max_cards_per_day' => 3, 'daily_budget' => 0];
    public const REWARD_TYPES = ['wallet', 'promo_code', 'cashback', 'none'];   // cashback: a personal code paid back to the wallet
    public const PAYMENT = ['cod', 'online', 'both'];

    // ---------------------------------------------------------------- settings

    /**
     * Settings of one module (stored as `<key>_<module id>`; a module that never saved its own uses the old shared
     * `<key>`). $moduleId null: the module of this request (X-Module-Id, else 1).
     */
    public static function settings(string $key, ?int $moduleId = null): array
    {
        $defaults = self::CARD_DEFAULTS;
        $raw = json_decode((string) Setting::moduleValue($key, $moduleId ?: Setting::requestModuleId()), true);
        return self::normalize($key, is_array($raw) ? $raw : [], $defaults);
    }

    public static function normalize(string $key, array $in, ?array $defaults = null): array
    {
        $defaults ??= self::CARD_DEFAULTS;
        $out = [];
        foreach ($defaults as $k => $d) {
            $v = $in[$k] ?? $d;
            if ($k === 'payment') {
                $out[$k] = in_array($v, self::PAYMENT, true) ? $v : 'both';
            } elseif ($k === 'unlock') {
                $out[$k] = $v === 'placed' ? 'placed' : 'delivered';
            } elseif (in_array($k, ['enabled', 'on_recharge', 'on_order'], true)) {
                $out[$k] = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            } elseif (in_array($k, ['expiry_days', 'max_cards_per_day'], true)) {
                $out[$k] = max(0, min(3650, (int) $v));
            } else {
                $out[$k] = round(max(0, min(100000000, (float) $v)), 2);
            }
        }
        return $out;
    }

    public static function saveSettings(string $key, array $in, ?int $moduleId = null): array
    {
        $s = self::normalize($key, $in);
        Setting::set_value($key . '_' . ($moduleId ?: Setting::requestModuleId()), json_encode($s));
        Setting::flushCache();
        return $s;
    }

    /** COD or online, from the order's payment method. */
    public static function isCod(?string $method): bool
    {
        return in_array(strtolower(trim((string) $method)), ['cod', 'cash', 'cash_on_delivery', 'cashondelivery'], true);
    }

    private static function paymentAllowed(string $rule, ?string $method): bool
    {
        if ($rule === 'both') {
            return true;
        }
        return $rule === 'cod' ? self::isCod($method) : !self::isCod($method);
    }

    // ---------------------------------------------------------------- shared reward logic

    /** Weighted random pick; null when nothing has a weight. */
    public static function pick($rows)
    {
        $rows = collect($rows)->filter(fn ($r) => (int) $r->weight > 0)->values();
        $total = (int) $rows->sum('weight');
        if ($total <= 0) {
            return null;
        }
        $n = random_int(1, $total);
        foreach ($rows as $r) {
            $n -= (int) $r->weight;
            if ($n <= 0) {
                return $r;
            }
        }
        return $rows->last();
    }

    /** Scratch card wallet money given today in a module (for its daily budget). */
    private static function walletToday(int $moduleId): float
    {
        return (float) ScratchCard::where('module_id', $moduleId)->where('reward_type', 'wallet')->where('scratched_at', '>=', today())->sum('reward_value');
    }

    /** The wallet amount a reward gives on a base amount (fixed, or a percentage capped by max_amount). */
    public static function walletAmount($def, float $base): float
    {
        $amount = $def->value_type === 'percentage' ? $base * (float) $def->value / 100 : (float) $def->value;
        if ((float) $def->max_amount > 0) {
            $amount = min($amount, (float) $def->max_amount);
        }
        return round(max(0, $amount), 2);
    }

    /**
     * Give a reward. Returns ['reward_type', 'reward_value', 'promo_code_id', 'promo_code'].
     * wallet: credited at once with a wallet history row; promo_code: a personal, single-use, hidden code.
     */
    public function grant(int $userId, $def, float $base, ?int $moduleId, string $feature, int $refId, string $prefix = ''): array
    {
        $type = in_array($def->reward_type, self::REWARD_TYPES, true) ? $def->reward_type : 'none';
        if ($type === 'wallet') {
            $amount = self::walletAmount($def, $base);
            if ($amount <= 0) {
                return ['reward_type' => 'none', 'reward_value' => 0, 'promo_code_id' => null, 'promo_code' => null];
            }
            CommonHelper::creditUserWallet($userId, $amount);
            CommonHelper::addWalletTransaction(0, 0, $userId, 'credit', $amount, $feature === 'spin' ? 'wallet_spin_wheel_reward' : 'wallet_scratch_card_reward');
            return ['reward_type' => 'wallet', 'reward_value' => $amount, 'promo_code_id' => null, 'promo_code' => null];
        }
        if (in_array($type, ['promo_code', 'cashback'], true) && (float) $def->value > 0) {
            $code = new PromoCode();
            do {
                $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix)) ?: ($feature === 'spin' ? 'SPIN' : 'SCRATCH');
                $text = substr($p, 0, 10) . strtoupper(Str::random(6));
            } while (PromoCode::withoutGlobalScopes()->where('promo_code', $text)->exists());
            $code->promo_code = $text;
            $code->message = (string) ($def->label ?? $def->title ?? 'Reward');
            $code->start_date = today()->toDateString();
            $code->end_date = today()->addDays(max(1, (int) $def->validity_days))->toDateString();
            $code->no_of_users = 0;
            $code->user_limit_type = 'unlimited';
            $code->minimum_order_amount = (float) $def->min_order_amount;
            $code->discount = (float) $def->value;
            $code->discount_type = $def->value_type === 'percentage' ? 'percentage' : 'amount';
            $code->max_discount_amount = $def->value_type === 'percentage' ? (float) ($def->max_amount ?: $def->value * 100) : 0;
            $code->repeat_usage = 0;
            $code->no_of_repeat_usage = 0;
            $code->status = 1;
            $code->applicable_type = 'specific';
            $code->is_hidden = 1;
            if ($type === 'cashback' && \Illuminate\Support\Facades\Schema::hasColumn('promo_codes', 'benefit_type')) {
                $code->benefit_type = 'cashback';   // nothing off the bill; the amount goes to the wallet after the return period
            }
            $code->image = '';
            if ($moduleId) {
                $code->module_id = $moduleId;
            }
            $code->save();
            $code->users()->sync([$userId]);
            return ['reward_type' => $type, 'reward_value' => (float) $def->value, 'promo_code_id' => $code->id, 'promo_code' => $text];
        }
        return ['reward_type' => 'none', 'reward_value' => 0, 'promo_code_id' => null, 'promo_code' => null];
    }

    /**
     * Push to the customer's devices. Payload: type = $type (spin_wheel_won | scratch_card_earned), id = the spin / card id,
     * module_id = the module of the spin / card; the app opens Settings > Rewards of that module.
     */
    public function notify(int $userId, string $type, ?int $moduleId = null, ?int $refId = null): void
    {
        try {
            $user = \App\Models\User::find($userId);
            $tokens = \App\Models\UserToken::where('user_id', $userId)->where('type', 'customer')->get();
            if ($user && $tokens->isNotEmpty()) {
                $app = (string) (Setting::get_value('app_name') ?: config('app.name'));
                CommonHelper::sendNotificationByTemplate($tokens, $type, ['customer_name' => (string) $user->name, 'app_name' => $app], 'default', 0, '', null, null, $type, $refId, null, '', $moduleId);
            }
        } catch (\Throwable $e) {
            Log::warning('[Rewards] notify: ' . $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- order and recharge hooks

    /** A placed order: issue a scratch card when the settings allow. Safe to call twice. */
    public function onOrderPlaced(Order $order): void
    {
        try {
            $amount = (float) $order->total;
            $moduleId = (int) $order->module_id ?: 1;   // the order's module: its settings, its card
            $card = self::settings('scratch_cards', $moduleId);
            if ($card['enabled'] && $card['on_order'] && $amount >= $card['order_min_amount']
                && self::paymentAllowed($card['payment'], $order->payment_method)
                && $this->underDailyCardLimit((int) $order->user_id, $card, $moduleId)) {
                $locked = $card['unlock'] === 'delivered';
                $created = ScratchCard::firstOrCreate(['source' => 'order', 'source_ref' => 'order:' . $order->id], [
                    'user_id' => $order->user_id, 'module_id' => $moduleId, 'order_id' => $order->id, 'source_amount' => $amount,
                    'status' => $locked ? 'locked' : 'available', 'available_at' => $locked ? null : now(),
                    'expires_at' => $card['expiry_days'] ? now()->addDays($card['expiry_days']) : null,
                ]);
                if ($created->wasRecentlyCreated) {
                    $this->rememberEarned($created);
                    if (!$locked) {
                        $this->notify((int) $order->user_id, 'scratch_card_earned', $moduleId, (int) $created->id);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('[Rewards] order ' . $order->id . ': ' . $e->getMessage());
        }
    }

    /**
     * A successful wallet recharge: issue a scratch card. $ref must be unique per recharge (transaction id).
     * The wallet is shared, so the card goes to the module being browsed (X-Module-Id; 1 when the recharge is
     * confirmed by a gateway callback, which sends no module).
     */
    public function onWalletRecharge(int $userId, float $amount, string $ref, ?int $moduleId = null): void
    {
        try {
            $moduleId = $moduleId ?: Setting::requestModuleId();
            $card = self::settings('scratch_cards', $moduleId);
            if (!$card['enabled'] || !$card['on_recharge'] || $amount < $card['recharge_min_amount'] || !$this->underDailyCardLimit($userId, $card, $moduleId)) {
                return;
            }
            $created = ScratchCard::firstOrCreate(['source' => 'recharge', 'source_ref' => 'recharge:' . $ref], [
                'user_id' => $userId, 'module_id' => $moduleId, 'source_amount' => $amount, 'status' => 'available', 'available_at' => now(),
                'expires_at' => $card['expiry_days'] ? now()->addDays($card['expiry_days']) : null,
            ]);
            if ($created->wasRecentlyCreated) {
                $this->rememberEarned($created);
                $this->notify($userId, 'scratch_card_earned', $moduleId, (int) $created->id);
            }
        } catch (\Throwable $e) {
            Log::error('[Rewards] recharge ' . $ref . ': ' . $e->getMessage());
        }
    }

    private function underDailyCardLimit(int $userId, array $card, int $moduleId): bool
    {
        return !$card['max_cards_per_day'] || ScratchCard::where('user_id', $userId)->where('module_id', $moduleId)
            ->where('created_at', '>=', today())->count() < $card['max_cards_per_day'];
    }

    /** Order delivered (every item): unlock its card. */
    public function onOrderDelivered(Order $order): void
    {
        $locked = ScratchCard::where('source', 'order')->where('order_id', $order->id)->where('status', 'locked');
        $first = (clone $locked)->orderBy('id')->first(['id', 'module_id']);
        $n2 = $locked->update(['status' => 'available', 'available_at' => now()]);
        if ($n2 && $first) {
            $this->notify((int) $order->user_id, 'scratch_card_earned', (int) $first->module_id ?: null, (int) $first->id);
        }
    }

    /** Order cancelled or fully returned: unscratched cards of the order are voided. */
    public function onOrderCancelled(Order $order): void
    {
        ScratchCard::where('source', 'order')->where('order_id', $order->id)->whereIn('status', ['locked', 'available'])->update(['status' => 'void']);
    }

    /**
     * Keep order rewards in step with the order: called after any item status change. All kept items delivered:
     * unlock. Nothing kept (all cancelled / returned): void.
     */
    public function syncOrder(int $orderId): void
    {
        $order = Order::withoutGlobalScopes()->find($orderId);
        if (!$order) {
            return;
        }
        $statuses = DB::table('order_items')->where('order_id', $orderId)->whereNull('deleted_at')->pluck('active_status')->map(fn ($s) => (int) $s);
        if ($statuses->isEmpty()) {
            return;
        }
        $gone = [\App\Models\OrderStatusList::$cancelled, \App\Models\OrderStatusList::$returned];
        $kept = $statuses->reject(fn ($s) => in_array($s, $gone, true));
        if ($kept->isEmpty()) {
            $this->onOrderCancelled($order);
        } elseif ($kept->every(fn ($s) => in_array($s, [\App\Models\OrderStatusList::$delivered, \App\Models\OrderStatusList::$selfPickupPicked], true))) {
            $this->onOrderDelivered($order);
        }
    }

    // ---------------------------------------------------------------- upkeep

    private function expireOld(int $userId): void
    {
        ScratchCard::where('user_id', $userId)->whereIn('status', ['available', 'locked'])->whereNotNull('expires_at')->where('expires_at', '<', now())->update(['status' => 'expired']);
    }

    /** Bring the customer's order cards up to date with their orders (unlock delivered, void cancelled). */
    public function syncUser(int $userId): void
    {
        $ids = ScratchCard::where('user_id', $userId)->where('source', 'order')->whereIn('status', ['locked', 'available'])->pluck('order_id')
            ->filter()->unique()->take(50);
        foreach ($ids as $id) {
            $this->syncOrder((int) $id);
        }
    }

    /** Scheduler: expire old cards, unlock delivered orders' cards and void cancelled ones. */
    public function syncAll(int $limit = 500): array
    {
        $expired = ScratchCard::whereIn('status', ['available', 'locked'])->whereNotNull('expires_at')->where('expires_at', '<', now())->update(['status' => 'expired']);
        $ids = ScratchCard::where('source', 'order')->whereIn('status', ['locked', 'available'])->pluck('order_id')
            ->filter()->unique()->take($limit);
        foreach ($ids as $id) {
            try {
                $this->syncOrder((int) $id);
            } catch (\Throwable $e) {
                Log::error('[Rewards] sync order ' . $id . ': ' . $e->getMessage());
            }
        }
        return ['expired' => $expired, 'orders_checked' => $ids->count()];
    }

    /** The card earned while this request ran, so the place_order / wallet recharge reply can carry it (null when none). */
    private function rememberEarned(ScratchCard $card): void
    {
        app()->instance('reward.earned_card', $this->cardPayload($card));
    }

    public static function pullEarnedCard(): ?array
    {
        if (!app()->bound('reward.earned_card')) {
            return null;
        }
        $card = app('reward.earned_card');
        app()->forgetInstance('reward.earned_card');
        return $card;
    }

    // ---------------------------------------------------------------- scratch cards

    /** The customer's cards of one module (X-Module-Id), with that module's settings. */
    public function cards(int $userId, ?int $moduleId = null): array
    {
        $moduleId = $moduleId ?: Setting::requestModuleId();
        $this->syncUser($userId);
        $this->expireOld($userId);
        $s = self::settings('scratch_cards', $moduleId);
        $rows = ScratchCard::where('user_id', $userId)->where('module_id', $moduleId)->whereIn('status', ['locked', 'available', 'scratched'])->orderByRaw("FIELD(status,'available','locked','scratched')")
            ->orderByDesc('id')->limit(100)->get();
        return [
            'enabled' => (bool) $s['enabled'],
            'how_to_earn' => ['on_recharge' => (bool) $s['on_recharge'], 'recharge_min_amount' => $s['recharge_min_amount'],
                'on_order' => (bool) $s['on_order'], 'order_min_amount' => $s['order_min_amount'], 'payment' => $s['payment'], 'unlock' => $s['unlock']],
            'cards' => $rows->map(fn ($c) => $this->cardPayload($c))->values(),
        ];
    }

    public function cardPayload(ScratchCard $c): array
    {
        $scratched = $c->status === 'scratched';
        $promo = $scratched && $c->promo_code_id ? PromoCode::withoutGlobalScopes()->where('id', $c->promo_code_id)->first(['promo_code', 'end_date', 'minimum_order_amount']) : null;
        return [
            'id' => $c->id,
            'source' => $c->source,
            'order_id' => $c->order_id,
            'source_amount' => (float) $c->source_amount,
            'status' => $c->status,
            'expires_at' => $c->expires_at ? Carbon::parse($c->expires_at)->toIso8601String() : null,
            'created_at' => $c->created_at?->toIso8601String(),
            // Hidden until scratched
            'title' => $scratched ? $c->title : null,
            'reward_type' => $scratched ? $c->reward_type : null,
            'reward_value' => $scratched ? (float) $c->reward_value : null,
            'promo_code' => $promo?->promo_code,
            'promo_valid_till' => $promo?->end_date,
            'promo_min_order_amount' => $promo ? (float) $promo->minimum_order_amount : null,
            'scratched_at' => $c->scratched_at ? Carbon::parse($c->scratched_at)->toIso8601String() : null,
        ];
    }

    /** Scratch a card of the module being browsed: drawn from, and limited by, the card's own module. */
    public function scratch(int $userId, int $cardId, ?int $moduleId = null): array
    {
        $moduleId = $moduleId ?: Setting::requestModuleId();
        $this->expireOld($userId);
        return DB::transaction(function () use ($userId, $cardId, $moduleId) {
            $card = ScratchCard::where('id', $cardId)->where('user_id', $userId)->where('module_id', $moduleId)->lockForUpdate()->first();
            if (!$card) {
                throw new \RuntimeException('scratch_card_not_found');
            }
            $s = self::settings('scratch_cards', $moduleId);
            if (!$s['enabled'] && $card->status !== 'scratched') {
                throw new \RuntimeException('scratch_cards_not_available');
            }
            if ($card->status === 'scratched') {
                return $this->cardPayload($card);   // scratching twice just shows the same reward
            }
            if ($card->status !== 'available') {
                throw new \RuntimeException($card->status === 'locked' ? 'scratch_card_locked' : 'scratch_card_expired');
            }
            $pool = ScratchCardReward::withoutGlobalScope('module')->where('module_id', $moduleId)
                ->where('status', 1)->whereIn('trigger', [$card->source, 'both'])->get();
            if ($s['daily_budget'] > 0 && self::walletToday($moduleId) >= $s['daily_budget']) {
                $pool = $pool->reject(fn ($r) => $r->reward_type === 'wallet');
            }
            $def = self::pick($pool);
            $r = $def ? $this->grant($userId, $def, (float) $card->source_amount, $moduleId, 'card', $card->id)
                : ['reward_type' => 'none', 'reward_value' => 0, 'promo_code_id' => null, 'promo_code' => null];
            $card->forceFill(['status' => 'scratched', 'scratched_at' => now(), 'reward_id' => $def?->id,
                'title' => $def ? $def->title : 'Better luck next time', 'reward_type' => $r['reward_type'],
                'reward_value' => $r['reward_value'], 'promo_code_id' => $r['promo_code_id']])->save();
            return $this->cardPayload($card);
        });
    }
}
