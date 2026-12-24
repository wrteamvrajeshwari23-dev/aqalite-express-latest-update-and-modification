<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Helpers\SmsHelper;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cart reminders: one template per channel, used by the automatic reminder (CommonHelper::SendCartNotification) and by
 * "Send reminder" on the admin and seller Abandoned Carts pages.
 *
 *   push  - notification template `cart_reminder` (Settings > Notification Templates), placeholders in {{name}} form
 *   sms   - SMS template `cart_reminder` (Settings > SMS Templates), placeholders in [Name] form; only when SMS is on
 *   email - subject and text of the notification template; only when mail (SMTP) is set up
 */
class CartReminderService
{
    public const TEMPLATE = 'cart_reminder';
    public const CHANNELS = ['push', 'sms', 'email'];

    /** Channels the store can send on now. Push is always offered (it needs only Firebase, which every app uses). */
    public static function availability(): array
    {
        return ['push' => true, 'sms' => SmsHelper::enabled(), 'email' => self::mailReady()];
    }

    /** The requested channels that can be sent on now (unknown ones dropped). */
    public static function usable(array $requested): array
    {
        $ready = self::availability();
        return array_values(array_filter(array_unique(array_map('strval', $requested)), fn ($c) => !empty($ready[$c])));
    }

    public static function mailReady(): bool
    {
        return trim((string) Setting::get_value('smtp_host')) !== ''
            && (bool) filter_var(trim((string) Setting::get_value('smtp_from_mail')), FILTER_VALIDATE_EMAIL);
    }

    /**
     * One customer's cart (items not saved for later), optionally at one store and in one module.
     * Returns null when the customer or the cart is gone.
     */
    public static function cart(int $userId, ?int $sellerId = null, ?int $moduleId = null): ?array
    {
        $user = User::find($userId);
        if (!$user) {
            return null;
        }
        $rows = DB::table('carts')
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'carts.product_variant_id')
            ->leftJoin('sellers', 'sellers.id', '=', 'products.seller_id')
            ->where('carts.user_id', $userId)
            ->where('carts.save_for_later', 0)
            ->whereNull('products.deleted_at')
            ->when($sellerId, fn ($q) => $q->where('products.seller_id', $sellerId))
            ->when($moduleId, fn ($q) => $q->where('products.module_id', $moduleId))
            ->orderByDesc(DB::raw('COALESCE(carts.updated_at, carts.created_at)'))
            ->get(['products.name as product_name', 'products.module_id', 'product_variants.measurement',
                DB::raw('COALESCE(NULLIF(sellers.store_name, ""), sellers.name) as store_name')]);
        if ($rows->isEmpty()) {
            return null;
        }
        $first = $rows->first();
        $stores = $rows->pluck('store_name')->filter()->unique();
        return [
            'user' => $user,
            'product_name' => (string) $first->product_name,
            'measurement' => (string) ($first->measurement ?? ''),
            'item_count' => $rows->count(),
            // one store: its name; several stores (admin reminder for the whole cart): the app name
            'store_name' => $stores->count() === 1 ? (string) $stores->first() : (string) Setting::get_value('app_name'),
            'module_id' => $first->module_id,
        ];
    }

    /** {{placeholder}} values of the notification template (and the e-mail). */
    public static function placeholders(array $cart): array
    {
        return [
            'customer_name' => (string) ($cart['user']->name ?? ''),
            'product_name' => $cart['product_name'],
            'measurement' => $cart['measurement'],
            'item_count' => (string) $cart['item_count'],
            'store_name' => $cart['store_name'],
            'app_name' => (string) Setting::get_value('app_name'),
        ];
    }

    /** [Placeholder] values of the SMS template. [Store Name] is the app name, as in every other SMS template. */
    public static function smsValues(array $cart): array
    {
        return [
            '[Customer Name]' => (string) ($cart['user']->name ?? ''),
            '[Product Name]' => $cart['product_name'],
            '[Item Count]' => (string) $cart['item_count'],
            '[Seller Name]' => $cart['store_name'],
            '[Store Name]' => (string) Setting::get_value('app_name'),
        ];
    }

    /** Push notification with the `cart_reminder` template. Returns false when the customer has no device. */
    public static function push(array $cart): bool
    {
        $tokens = UserToken::where('user_id', $cart['user']->id)->where('type', 'customer')->get();
        if ($tokens->isEmpty()) {
            return false;
        }
        CommonHelper::sendNotificationByTemplate($tokens, self::TEMPLATE, self::placeholders($cart), '', 0, '', null, null,
            'cart', null, null, '', $cart['module_id'] ?? null);
        return true;
    }

    /**
     * Sends one customer's reminder on the given channels. Runs inside a queued job; SMS and e-mail are queued again on
     * their own queues by SmsHelper::queue / CommonHelper::queueMail. Returns the channels that were sent.
     */
    public static function send(int $userId, ?int $sellerId, array $channels, ?int $moduleId = null): array
    {
        $cart = self::cart($userId, $sellerId, $moduleId);
        if (!$cart) {
            return [];
        }
        $sent = [];
        $user = $cart['user'];

        if (in_array('push', $channels, true)) {
            try {
                if (self::push($cart)) {
                    $sent[] = 'push';
                }
            } catch (\Throwable $e) {
                Log::error('[CartReminder] push to user ' . $userId . ' failed: ' . $e->getMessage());
            }
        }

        if (in_array('sms', $channels, true) && SmsHelper::enabled()) {
            $phone = trim((string) $user->country_code . (string) $user->mobile);
            $values = self::smsValues($cart);
            $message = SmsHelper::render(self::TEMPLATE, $values);
            if ($message !== '' && trim((string) $user->mobile) !== '') {
                SmsHelper::queue($phone, $message, ['type' => self::TEMPLATE, 'values' => $values]);
                $sent[] = 'sms';
            }
        }

        if (in_array('email', $channels, true) && self::mailReady() && filter_var((string) $user->email, FILTER_VALIDATE_EMAIL)) {
            $content = CommonHelper::getNotificationTemplateContent(self::TEMPLATE, (int) CommonHelper::getDefaultLanguageId());
            $values = self::placeholders($cart);
            $subject = CommonHelper::replacePlaceholders((string) $content['title'], $values);
            $body = CommonHelper::replacePlaceholders((string) $content['message'], $values);
            if (trim($subject) !== '' || trim($body) !== '') {
                CommonHelper::queueMail($user->email, $subject !== '' ? $subject : (string) Setting::get_value('app_name'), [
                    'name' => $user->name,
                    'type' => 'promotional_mail',
                    // template text is plain text: escaped, line breaks kept
                    'content' => nl2br(e($body)),
                    'notify_event' => self::TEMPLATE, 'notify_audience' => 'customer',
                ]);
                $sent[] = 'email';
            }
        }

        return $sent;
    }

    /**
     * Admin rows are customer + store. Several rows of one customer become one reminder for the whole cart (seller null),
     * so nobody gets the same reminder once per store.
     *
     * @param array<int, array{0:int,1:int|null}> $pairs [user_id, seller_id]
     * @return array<int, array{0:int,1:int|null}>
     */
    public static function mergePerCustomer(array $pairs): array
    {
        $byUser = [];
        foreach ($pairs as [$userId, $sellerId]) {
            if ((int) $userId <= 0) {
                continue;
            }
            $byUser[(int) $userId][] = $sellerId ? (int) $sellerId : null;
        }
        $out = [];
        foreach ($byUser as $userId => $sellers) {
            $sellers = array_values(array_unique($sellers));
            $out[] = [$userId, count($sellers) === 1 ? $sellers[0] : null];
        }
        return $out;
    }
}
