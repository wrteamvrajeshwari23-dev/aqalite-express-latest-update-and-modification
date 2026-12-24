<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > Notification Settings: which channels (mail, SMS, push) are sent for each notification event and audience.
 *
 * One row per (event, audience) in `notification_channel_settings` with mail / sms / push flags. No row = everything on,
 * so nothing changes until an admin turns something off. The whole map is cached forever and cleared on save, so the
 * check at the central send points (CommonHelper::queueMail, SmsHelper::queue, CommonHelper::sendNotificationByTemplate,
 * pushToSeller …) costs one cache read.
 *
 * Verification codes (OTP) and password-reset mails are always sent (REQUIRED): turning them off would lock users out.
 * Unknown events / audiences / channels are always allowed, so a new send point is never silenced by mistake.
 */
class NotificationChannels
{
    public const TABLE = 'notification_channel_settings';
    public const CACHE_KEY = 'notification_channels.map';
    public const CHANNELS = ['mail', 'sms', 'push'];
    public const AUDIENCES = ['customer', 'delivery_boy', 'seller', 'admin'];

    /** Group key => [lang key, English]. Order = display order. */
    public const GROUPS = [
        'orders' => ['notif_group_orders', 'Orders'],
        'returns' => ['notif_group_returns', 'Returns'],
        'products' => ['notif_group_products', 'Products & stock'],
        'wallet' => ['notif_group_wallet', 'Wallet & cashback'],
        'marketing' => ['notif_group_marketing', 'Cart & rewards'],
        'sellers' => ['notif_group_sellers', 'Sellers'],
        'reels' => ['notif_group_reels', 'Scroll & Shop'],
        'chat' => ['notif_group_chat', 'Chat'],
        'account' => ['notif_group_account', 'Account'],
    ];

    /**
     * Every event that is really sent, with the channels each audience gets. Built from the template types in
     * email_templates / sms_templates / notification_templates and the send points in CommonHelper and the services.
     * 'edit' = template page for that row (null: the text is built in code). 'required' = channels that cannot be off.
     */
    public const EVENTS = [
        'order_status' => ['group' => 'orders', 'label' => ['notif_event_order_status', 'Order status updates'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
            'seller' => ['channels' => ['mail', 'push'], 'edit' => '/notification-templates'],
            'delivery_boy' => ['channels' => ['mail', 'push'], 'edit' => '/notification-templates'],
            'admin' => ['channels' => ['mail'], 'edit' => null],
        ]],
        'order_assigned' => ['group' => 'orders', 'label' => ['notif_event_order_assigned', 'Order assigned to a delivery boy'], 'audiences' => [
            'customer' => ['channels' => ['push'], 'edit' => '/notification-templates'],
            'delivery_boy' => ['channels' => ['mail', 'push'], 'edit' => '/notification-templates'],
            'seller' => ['channels' => ['mail'], 'edit' => null],
        ]],
        'order_offer' => ['group' => 'orders', 'label' => ['notif_event_order_offer', 'New order offer (auto-assign)'], 'audiences' => [
            'delivery_boy' => ['channels' => ['push'], 'edit' => null],
        ]],
        'parcel_tracking' => ['group' => 'orders', 'label' => ['notif_event_parcel_tracking', 'Parcel tracking details added'], 'audiences' => [
            'customer' => ['channels' => ['push'], 'edit' => null],
        ]],
        'return_request' => ['group' => 'returns', 'label' => ['notif_event_return_request', 'Return request updates'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
            'seller' => ['channels' => ['push'], 'edit' => '/notification-templates'],
            'delivery_boy' => ['channels' => ['push'], 'edit' => '/notification-templates'],
        ]],
        'low_stock' => ['group' => 'products', 'label' => ['notif_event_low_stock', 'Low stock alert'], 'audiences' => [
            'seller' => ['channels' => ['mail', 'push'], 'edit' => '/notification-templates'],
        ]],
        'back_in_stock' => ['group' => 'products', 'label' => ['notif_event_back_in_stock', 'Back in stock'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'price_drop' => ['group' => 'products', 'label' => ['notif_event_price_drop', 'Price drop'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'product_request' => ['group' => 'products', 'label' => ['notif_event_product_request', 'Product request accepted / rejected'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'push'], 'edit' => '/notification-templates'],
        ]],
        'cashback_credited' => ['group' => 'wallet', 'label' => ['notif_event_cashback_credited', 'Cashback credited'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'cashback_redeemed' => ['group' => 'wallet', 'label' => ['notif_event_cashback_redeemed', 'Cashback redeemed'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'cart_reminder' => ['group' => 'marketing', 'label' => ['notif_event_cart_reminder', 'Abandoned cart reminder'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'scratch_card_earned' => ['group' => 'marketing', 'label' => ['notif_event_scratch_card_earned', 'Scratch card earned'], 'audiences' => [
            'customer' => ['channels' => ['push'], 'edit' => '/notification-templates'],
        ]],
        'spin_wheel_won' => ['group' => 'marketing', 'label' => ['notif_event_spin_wheel_won', 'Spin the wheel prize won'], 'audiences' => [
            'customer' => ['channels' => ['push'], 'edit' => '/notification-templates'],
        ]],
        'commission_update' => ['group' => 'sellers', 'label' => ['notif_event_commission_update', 'Commission changed'], 'audiences' => [
            'seller' => ['channels' => ['push'], 'edit' => null],
        ]],
        'earning_reversed' => ['group' => 'sellers', 'label' => ['notif_event_earning_reversed', 'Seller earning reversed'], 'audiences' => [
            'seller' => ['channels' => ['push'], 'edit' => null],
        ]],
        'account_status' => ['group' => 'sellers', 'label' => ['notif_event_account_status', 'Account status changed (approved, deactivated …)'], 'audiences' => [
            'seller' => ['channels' => ['mail'], 'edit' => null],
            'delivery_boy' => ['channels' => ['mail'], 'edit' => null],
        ]],
        'reel_disabled' => ['group' => 'reels', 'label' => ['notif_event_reel_disabled', 'Video disabled'], 'audiences' => [
            'seller' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'reel_deleted' => ['group' => 'reels', 'label' => ['notif_event_reel_deleted', 'Video removed'], 'audiences' => [
            'seller' => ['channels' => ['mail', 'sms', 'push'], 'edit' => '/notification-templates'],
        ]],
        'chat_message' => ['group' => 'chat', 'label' => ['notif_event_chat_message', 'New chat message'], 'audiences' => [
            'customer' => ['channels' => ['push'], 'edit' => null],
            'seller' => ['channels' => ['push'], 'edit' => null],
            'delivery_boy' => ['channels' => ['push'], 'edit' => null],
            'admin' => ['channels' => ['push'], 'edit' => null],
        ]],
        'otp' => ['group' => 'account', 'label' => ['notif_event_otp', 'Verification code (OTP)'], 'audiences' => [
            'customer' => ['channels' => ['mail', 'sms'], 'required' => ['mail', 'sms'], 'edit' => '/sms-templates'],
        ]],
        'password_reset' => ['group' => 'account', 'label' => ['notif_event_password_reset', 'Password reset link'], 'audiences' => [
            'admin' => ['channels' => ['mail'], 'required' => ['mail'], 'edit' => null],
        ]],
    ];

    /** notification_templates.type => [event, audience] (push, CommonHelper::sendNotificationByTemplate). */
    public const PUSH_TEMPLATES = [
        'order_status_customer' => ['order_status', 'customer'],
        'order_status_seller_new' => ['order_status', 'seller'],
        'order_status_seller' => ['order_status', 'seller'],
        'order_status_delivery_boy' => ['order_status', 'delivery_boy'],
        'assign_order_delivery_boy' => ['order_assigned', 'delivery_boy'],
        'assign_order_customer' => ['order_assigned', 'customer'],
        'return_request_customer' => ['return_request', 'customer'],
        'return_request_seller' => ['return_request', 'seller'],
        'return_request_delivery_boy' => ['return_request', 'delivery_boy'],
        'low_stock_single_product' => ['low_stock', 'seller'],
        'low_stock_multiple_products' => ['low_stock', 'seller'],
        'product_request_accepted' => ['product_request', 'customer'],
        'product_request_rejected' => ['product_request', 'customer'],
        'cart_reminder' => ['cart_reminder', 'customer'],
        'back_in_stock' => ['back_in_stock', 'customer'],
        'price_drop' => ['price_drop', 'customer'],
        'cashback_credited' => ['cashback_credited', 'customer'],
        'cashback_redeemed' => ['cashback_redeemed', 'customer'],
        'scratch_card_earned' => ['scratch_card_earned', 'customer'],
        'spin_wheel_won' => ['spin_wheel_won', 'customer'],
        'reel_disabled' => ['reel_disabled', 'seller'],
        'reel_deleted' => ['reel_deleted', 'seller'],
    ];

    /** sms_templates.type (SmsHelper context type) => [event, audience]. Not listed (e.g. customer_otp) = always sent. */
    public const SMS_TYPES = [
        'customer_place_order' => ['order_status', 'customer'],
        'customer_order_payment_pending' => ['order_status', 'customer'],
        'customer_order_received' => ['order_status', 'customer'],
        'customer_order_processed' => ['order_status', 'customer'],
        'customer_order_shipped' => ['order_status', 'customer'],
        'customer_order_out_for_delivery' => ['order_status', 'customer'],
        'customer_order_delivered' => ['order_status', 'customer'],
        'customer_order_cancelled' => ['order_status', 'customer'],
        'customer_order_self_pickup_pending' => ['order_status', 'customer'],
        'customer_order_ready_for_pickup' => ['order_status', 'customer'],
        'customer_order_picked_up' => ['order_status', 'customer'],
        'customer_order_return_request' => ['return_request', 'customer'],
        'customer_order_confirm_return_request' => ['return_request', 'customer'],
        'customer_order_reject_return_request' => ['return_request', 'customer'],
        'return_request' => ['return_request', 'customer'],
        'cart_reminder' => ['cart_reminder', 'customer'],
        'back_in_stock' => ['back_in_stock', 'customer'],
        'price_drop' => ['price_drop', 'customer'],
        'cashback_credited' => ['cashback_credited', 'customer'],
        'cashback_redeemed' => ['cashback_redeemed', 'customer'],
        'reel_disabled' => ['reel_disabled', 'seller'],
        'reel_deleted' => ['reel_deleted', 'seller'],
    ];

    /** Is this channel sent for the event and audience? Never throws; anything unknown or failing = true. */
    public static function enabled(string $event, string $audience, string $channel): bool
    {
        if (!self::isKnown($event, $audience, $channel) || self::isRequired($event, $audience, $channel)) {
            return true;
        }
        try {
            $row = self::map()[$event . '|' . $audience] ?? null;
            return $row === null ? true : (bool) ($row[$channel] ?? true);
        } catch (\Throwable $e) {
            Log::warning('[NotificationChannels] ' . $e->getMessage());
            return true;
        }
    }

    /** Push by notification template type (types not in PUSH_TEMPLATES are always sent). */
    public static function pushTemplateEnabled(string $templateType): bool
    {
        $pair = self::PUSH_TEMPLATES[$templateType] ?? null;
        return $pair ? self::enabled($pair[0], $pair[1], 'push') : true;
    }

    /** SMS by sms template type / SmsHelper context type (types not in SMS_TYPES are always sent). */
    public static function smsTypeEnabled(?string $type): bool
    {
        $pair = self::SMS_TYPES[(string) $type] ?? null;
        return $pair ? self::enabled($pair[0], $pair[1], 'sms') : true;
    }

    public static function isKnown(string $event, string $audience, ?string $channel = null): bool
    {
        $aud = self::EVENTS[$event]['audiences'][$audience] ?? null;
        return $aud !== null && ($channel === null || in_array($channel, $aud['channels'], true));
    }

    public static function isRequired(string $event, string $audience, string $channel): bool
    {
        return in_array($channel, self::EVENTS[$event]['audiences'][$audience]['required'] ?? [], true);
    }

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** "event|audience" => ['mail' => bool, 'sms' => bool, 'push' => bool] for stored rows only. */
    public static function map(): array
    {
        if (!self::tableReady()) {
            return []; // not cached: works as soon as the table is created
        }
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $map = [];
            foreach (DB::table(self::TABLE)->get(['event', 'audience', 'mail', 'sms', 'push']) as $r) {
                $map[$r->event . '|' . $r->audience] = ['mail' => (bool) $r->mail, 'sms' => (bool) $r->sms, 'push' => (bool) $r->push];
            }
            return $map;
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Rows for the settings page, in GROUPS / EVENTS order. */
    public static function rows(): array
    {
        $map = self::map();
        $rows = [];
        foreach (self::GROUPS as $groupKey => $groupLabel) {
            foreach (self::EVENTS as $event => $def) {
                if ($def['group'] !== $groupKey) {
                    continue;
                }
                foreach ($def['audiences'] as $audience => $aud) {
                    $stored = $map[$event . '|' . $audience] ?? [];
                    $channels = [];
                    foreach (self::CHANNELS as $ch) {
                        $available = in_array($ch, $aud['channels'], true);
                        $required = $available && self::isRequired($event, $audience, $ch);
                        $channels[$ch] = [
                            'available' => $available,
                            'required' => $required,
                            'on' => $available && ($required || ($stored[$ch] ?? true)),
                        ];
                    }
                    $rows[] = [
                        'event' => $event, 'audience' => $audience, 'group' => $groupKey,
                        'group_key' => $groupLabel[0], 'group_label' => $groupLabel[1],
                        'label_key' => $def['label'][0], 'label' => $def['label'][1],
                        'channels' => $channels, 'edit' => $aud['edit'] ?? null,
                    ];
                }
            }
        }
        return $rows;
    }

    /**
     * Apply a list of changes [['event', 'audience', 'channel', 'on' => bool], ...]. All are checked first; nothing
     * is saved when one is invalid. Returns null on success, else an English error message.
     */
    public static function save(array $changes): ?string
    {
        if (!$changes) {
            return 'Nothing to save.';
        }
        if (count($changes) > 300) {
            return 'Too many changes at once.';
        }
        $clean = [];
        foreach ($changes as $c) {
            $event = (string) ($c['event'] ?? '');
            $audience = (string) ($c['audience'] ?? '');
            $channel = (string) ($c['channel'] ?? '');
            if (!self::isKnown($event, $audience) || !in_array($channel, self::CHANNELS, true) || !self::isKnown($event, $audience, $channel)) {
                return "Unknown notification: {$event} / {$audience} / {$channel}.";
            }
            $value = filter_var($c['on'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($value === null) {
                return "Invalid value for {$event} / {$audience} / {$channel}.";
            }
            if (self::isRequired($event, $audience, $channel) && !$value) {
                return 'This notification is required and cannot be turned off.';
            }
            $clean[$event . '|' . $audience][$channel] = $value;
        }
        if (!self::tableReady()) {
            return 'The notification settings table is missing. Run php artisan migrate.';
        }
        DB::transaction(function () use ($clean) {
            $now = now();
            foreach ($clean as $key => $values) {
                [$event, $audience] = explode('|', $key, 2);
                $existing = DB::table(self::TABLE)->where('event', $event)->where('audience', $audience)->first();
                if ($existing) {
                    DB::table(self::TABLE)->where('id', $existing->id)->update($values + ['updated_at' => $now]);
                } else {
                    DB::table(self::TABLE)->insert(array_merge(['event' => $event, 'audience' => $audience, 'mail' => true, 'sms' => true,
                        'push' => true, 'created_at' => $now, 'updated_at' => $now], $values));
                }
            }
        });
        self::forget();
        return null;
    }
}
