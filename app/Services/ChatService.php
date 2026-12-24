<?php

namespace App\Services;

use App\Events\ChatMessageSent;
use App\Helpers\CommonHelper;
use App\Models\Admin;
use App\Models\AdminToken;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\DeliveryBoy;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Role;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserToken;
use App\Support\Background;
use Illuminate\Support\Facades\Log;

/**
 * Chat between the four parties (docs: CHAT_RELATIONS.md).
 *
 *  Support (always open, one thread per person): admin_customer, admin_seller, admin_delivery_boy.
 *  Order (only around an order, per order and seller):
 *   - customer_seller: the customer's order with that seller; read-only `chat_order_days_after_delivery` days after
 *     the seller's items were delivered (or once they are all cancelled / returned).
 *   - customer_delivery_boy: while that rider is assigned and the order is not delivered / cancelled.
 *   - seller_delivery_boy: pickup of the seller's items of one order; a seller and its own riders
 *     (delivery_boys.seller_id) can also talk without an order.
 *  Admins can read every order chat (disputes) but do not post in them.
 *
 * A "party" is ['type' => admin|customer|seller|delivery_boy, 'id' => int, 'staff_id' => ?int (the panel login)].
 * Phone numbers and e-mail addresses are never shared through chat.
 */
class ChatService
{
    public const RELATIONS = ['admin_customer', 'admin_seller', 'admin_delivery_boy', 'customer_seller', 'customer_delivery_boy', 'seller_delivery_boy'];
    private const ORDER_RELATIONS = ['customer_seller', 'customer_delivery_boy', 'seller_delivery_boy'];
    private const FINISHED = [6, 7, 8]; // delivered, cancelled, returned (OrderStatusList)

    /* ------------------------------------------------------------------ who is asking */

    public static function partyFromAdmin(Admin $admin): ?array
    {
        if ($admin->deliveryBoy) {
            return ['type' => 'delivery_boy', 'id' => (int) $admin->deliveryBoy->id, 'staff_id' => (int) $admin->id];
        }
        if ((int) $admin->role_id === Role::$roleSeller) {
            $seller = $admin->seller;
            return $seller ? ['type' => 'seller', 'id' => (int) $seller->id, 'staff_id' => (int) $admin->id] : null;
        }
        return ['type' => 'admin', 'id' => (int) $admin->id, 'staff_id' => (int) $admin->id];
    }

    public static function partyFromCustomer(User $user): array
    {
        return ['type' => 'customer', 'id' => (int) $user->id, 'staff_id' => null];
    }

    public static function on(string $key): bool
    {
        return (string) Setting::get_value($key) === '1';
    }

    public static function enabled(): bool
    {
        return self::on('chat_enabled');
    }

    public static function relationEnabled(string $relation): bool
    {
        if (!self::enabled() || !in_array($relation, self::RELATIONS, true)) {
            return false;
        }
        return str_starts_with($relation, 'admin_') || self::on('chat_' . $relation);
    }

    /* ------------------------------------------------------------------ opening threads */

    /** The support thread of a customer, seller or delivery boy (created on first use). */
    public function support(string $partyType, int $partyId): ChatConversation
    {
        $column = ['customer' => 'user_id', 'seller' => 'seller_id', 'delivery_boy' => 'delivery_boy_id'][$partyType];
        return ChatConversation::firstOrCreate(
            ['relation' => 'admin_' . $partyType, $column => $partyId, 'order_id' => null],
            ['kind' => 'support', 'status' => 'open']
        );
    }

    /**
     * The order chat between $party and the other side ($with = customer | seller | delivery_boy). $withId picks the
     * seller or rider when the order has several. Returns [conversation, null] or [null, error_key].
     */
    public function orderChat(array $party, int $orderId, string $with, ?int $withId = null): array
    {
        $order = Order::withoutGlobalScopes()->find($orderId);
        if (!$order) {
            return [null, 'order_not_found'];
        }
        $pair = [$party['type'], $with];
        sort($pair);
        $relation = implode('_', $pair);
        // Alphabetical order gives delivery_boy_seller; the stored relation is seller_delivery_boy.
        if ($relation === 'delivery_boy_seller') {
            $relation = 'seller_delivery_boy';
        }
        if (!in_array($relation, self::ORDER_RELATIONS, true)) {
            return [null, 'chat_not_allowed'];
        }
        if (!self::relationEnabled($relation)) {
            return [null, 'chat_disabled'];
        }

        $ids = ['user_id' => (int) $order->user_id, 'seller_id' => null, 'delivery_boy_id' => null];
        $sellers = OrderItem::where('order_id', $order->id)->distinct()->pluck('seller_id')->map(fn ($v) => (int) $v)->filter()->values()->all();
        $riders = array_values(array_unique(array_filter(array_merge(
            [(int) $order->delivery_boy_id],
            OrderItem::where('order_id', $order->id)->whereNotNull('delivery_boy_id')->pluck('delivery_boy_id')->map(fn ($v) => (int) $v)->all()
        ))));

        // Fill in the asking party, then the other side.
        foreach ([[$party['type'], $party['id']], [$with, $withId]] as [$type, $id]) {
            if ($type === 'customer') {
                if ($id !== null && (int) $id !== $ids['user_id']) {
                    return [null, 'chat_not_allowed'];
                }
            } elseif ($type === 'seller') {
                $id = $id ?? (count($sellers) === 1 ? $sellers[0] : null);
                if ($id === null || !in_array((int) $id, $sellers, true)) {
                    return [null, count($sellers) > 1 ? 'choose_a_seller' : 'chat_not_allowed'];
                }
                $ids['seller_id'] = (int) $id;
            } elseif ($type === 'delivery_boy') {
                $id = $id ?? (count($riders) === 1 ? $riders[0] : null);
                if ($id === null || !in_array((int) $id, $riders, true)) {
                    return [null, 'no_delivery_boy_assigned'];
                }
                $ids['delivery_boy_id'] = (int) $id;
            }
        }
        if ($relation !== 'customer_seller' && $relation !== 'customer_delivery_boy') {
            $ids['user_id'] = null; // seller <-> rider pickup chat: the customer is not part of it
        }
        if ($relation === 'seller_delivery_boy') {
            // The seller is already known to have items in this order and the rider to be assigned to it (checked above).
            // Items often carry delivery_boy_id 0 (not NULL) or another rider while the order's rider is this one, so a
            // per-item match wrongly blocked the chat.
            $riderSellerOk = in_array($ids['delivery_boy_id'], $riders, true);
            if (!$riderSellerOk) {
                return [null, 'chat_not_allowed'];
            }
        }
        if (in_array($relation, ['customer_seller', 'customer_delivery_boy'], true) && $party['type'] === 'customer' && (int) $order->user_id !== (int) $party['id']) {
            return [null, 'chat_not_allowed'];
        }

        $conversation = ChatConversation::firstOrCreate(
            ['relation' => $relation, 'order_id' => (int) $order->id] + array_filter([
                'user_id' => $relation === 'seller_delivery_boy' ? null : $ids['user_id'],
                'seller_id' => $relation === 'customer_delivery_boy' ? null : $ids['seller_id'],
                'delivery_boy_id' => $relation === 'customer_seller' ? null : $ids['delivery_boy_id'],
            ], fn ($v) => $v !== null),
            ['kind' => 'order', 'status' => 'open', 'module_id' => $order->module_id]
        );
        return [$conversation, null];
    }

    /** Sellers a rider can chat with: the seller it belongs to, plus every seller whose order items it delivers. */
    public function riderSellerIds(int $deliveryBoyId): array
    {
        $ids = OrderItem::where('delivery_boy_id', $deliveryBoyId)->distinct()->pluck('seller_id')->all();
        $ids = array_merge($ids, OrderItem::whereIn('order_id', Order::withoutGlobalScopes()->where('delivery_boy_id', $deliveryBoyId)->select('id'))->distinct()->pluck('seller_id')->all());
        $ids[] = DeliveryBoy::where('id', $deliveryBoyId)->value('seller_id');
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** Seller <-> one of its own riders, without an order. */
    public function sellerRider(int $sellerId, int $deliveryBoyId): array
    {
        if (!self::relationEnabled('seller_delivery_boy')) {
            return [null, 'chat_disabled'];
        }
        if (!in_array($sellerId, $this->riderSellerIds($deliveryBoyId), true)) {
            return [null, 'chat_not_allowed'];
        }
        $conversation = ChatConversation::firstOrCreate(
            ['relation' => 'seller_delivery_boy', 'order_id' => null, 'seller_id' => $sellerId, 'delivery_boy_id' => $deliveryBoyId],
            ['kind' => 'support', 'status' => 'open']
        );
        return [$conversation, null];
    }

    /* ------------------------------------------------------------------ access rules */

    public function isParticipant(ChatConversation $c, array $party): bool
    {
        return match ($party['type']) {
            'admin' => true, // support threads; order threads read-only (canWrite)
            'customer' => (int) $c->user_id === $party['id'] && in_array($c->relation, ['admin_customer', 'customer_seller', 'customer_delivery_boy'], true),
            'seller' => (int) $c->seller_id === $party['id'] && in_array($c->relation, ['admin_seller', 'customer_seller', 'seller_delivery_boy'], true),
            'delivery_boy' => (int) $c->delivery_boy_id === $party['id'] && in_array($c->relation, ['admin_delivery_boy', 'customer_delivery_boy', 'seller_delivery_boy'], true),
            default => false,
        };
    }

    /** Null when the party may post now, else the reason (shown to the user). */
    public function writeBlock(ChatConversation $c, array $party): ?string
    {
        if (!self::relationEnabled($c->relation)) {
            return 'chat_disabled';
        }
        if (!$this->isParticipant($c, $party)) {
            return 'chat_not_allowed';
        }
        if ($party['type'] === 'admin' && !str_starts_with($c->relation, 'admin_')) {
            return 'chat_admin_read_only';
        }
        if ($c->status === 'closed') {
            return 'chat_closed';
        }
        if (!$c->order_id) {
            return null;
        }
        $order = Order::withoutGlobalScopes()->find($c->order_id);
        if (!$order) {
            return 'chat_closed';
        }
        if ($c->relation === 'customer_delivery_boy') {
            return in_array((int) $order->active_status, self::FINISHED, true) ? 'chat_closed_order_finished' : null;
        }
        $items = OrderItem::where('order_id', $order->id)->where('seller_id', $c->seller_id)->get(['active_status', 'delivered_at', 'updated_at']);
        $open = $items->contains(fn ($i) => !in_array((int) $i->active_status, self::FINISHED, true));
        if ($open) {
            return null;
        }
        if ($c->relation === 'seller_delivery_boy') {
            return 'chat_closed_order_finished';
        }
        $days = max(0, (int) (Setting::get_value('chat_order_days_after_delivery') ?: 7));
        $last = $items->map(fn ($i) => $i->delivered_at ?: $i->updated_at)->filter()->max();
        return $last && now()->diffInDays($last, true) <= $days ? null : 'chat_closed_order_finished';
    }

    /* ------------------------------------------------------------------ reading */

    /**
     * The party's conversations, newest first, with unread counts.
     * Admins read every conversation (their own support chats and, read-only, every order chat between customers,
     * sellers and delivery boys). $relation: one relation, or "support" (admin_*) / "orders" (the others).
     * $search: a name (customer, seller / store, delivery boy), an order number, or an email / mobile number (only where
     * Settings > Chat lets this viewer see that field in full).
     */
    public function inbox(array $party, int $limit = 20, int $offset = 0, ?string $relation = null, ?int $orderId = null, string $search = ''): array
    {
        $q = ChatConversation::query();
        match ($party['type']) {
            'admin' => $orderId ? $q->where('order_id', $orderId) : $q,
            'customer' => $q->where('user_id', $party['id'])->whereIn('relation', ['admin_customer', 'customer_seller', 'customer_delivery_boy']),
            'seller' => $q->where('seller_id', $party['id'])->whereIn('relation', ['admin_seller', 'customer_seller', 'seller_delivery_boy']),
            'delivery_boy' => $q->where('delivery_boy_id', $party['id'])->whereIn('relation', ['admin_delivery_boy', 'customer_delivery_boy', 'seller_delivery_boy']),
        };
        if ($relation && in_array($relation, self::RELATIONS, true)) {
            $q->where('relation', $relation);
        } elseif ($relation === 'support') {
            $q->where('relation', 'like', 'admin\_%');
        } elseif ($relation === 'orders') {
            $q->where('relation', 'not like', 'admin\_%');
        }
        $search = trim(mb_substr($search, 0, 80));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            // Email / mobile match only where Settings > Chat shows this viewer that field in full (a masked or hidden
            // number must not be confirmable by typing it). Mobile: the digits, 4 or more, with or without country code.
            $rules = self::contactVisibility()[$party['type']] ?? ['email' => 'hidden', 'mobile' => 'hidden'];
            $byEmail = $rules['email'] === 'full' && mb_strlen($search) >= 3;
            $digits = preg_replace('/\D+/', '', $search);
            $byMobile = $rules['mobile'] === 'full' && strlen($digits) >= 4 && preg_match('/^[\d\s+()-]+$/', $search);
            $phone = '%' . $digits . '%';
            $adminIdsByEmail = $byEmail ? \App\Models\Admin::where('email', 'like', $like)->limit(500)->pluck('id')->all() : [];
            $userIds = User::withoutGlobalScopes()->where(function ($w) use ($like, $byEmail, $byMobile, $phone) {
                $w->where('name', 'like', $like);
                if ($byEmail) $w->orWhere('email', 'like', $like);
                if ($byMobile) $w->orWhere('mobile', 'like', $phone)->orWhereRaw("CONCAT(COALESCE(country_code, ''), mobile) LIKE ?", [$phone]);
            })->limit(500)->pluck('id')->all();
            $sellerIds = Seller::withoutGlobalScopes()->where(function ($w) use ($like, $byEmail, $byMobile, $phone, $adminIdsByEmail) {
                $w->where('store_name', 'like', $like)->orWhere('name', 'like', $like);
                if ($byEmail) $w->orWhere('email', 'like', $like)->orWhereIn('admin_id', $adminIdsByEmail ?: [0]);
                if ($byMobile) $w->orWhere('mobile', 'like', $phone);
            })->limit(500)->pluck('id')->all();
            $riderIds = DeliveryBoy::withoutGlobalScopes()->where(function ($w) use ($like, $byEmail, $byMobile, $phone, $adminIdsByEmail) {
                $w->where('name', 'like', $like);
                if ($byEmail) $w->orWhereIn('admin_id', $adminIdsByEmail ?: [0]);
                if ($byMobile) $w->orWhere('mobile', 'like', $phone);
            })->limit(500)->pluck('id')->all();
            $orderIds = Order::withoutGlobalScopes()->where('orders_id', 'like', $like)->limit(500)->pluck('id')->all();
            if (ctype_digit($search)) {
                $orderIds[] = (int) $search;
            }
            $q->where(function ($w) use ($userIds, $sellerIds, $riderIds, $orderIds) {
                $w->whereIn('user_id', $userIds ?: [0])->orWhereIn('seller_id', $sellerIds ?: [0])
                    ->orWhereIn('delivery_boy_id', $riderIds ?: [0])->orWhereIn('order_id', $orderIds ?: [0]);
            });
        }
        if ($orderId && $party['type'] !== 'admin') {
            $q->where('order_id', $orderId);
        }
        $q->whereNotNull('last_message_at'); // threads opened but never written to stay out of the list
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('last_message_at')->orderByDesc('id')->skip($offset)->take($limit)->get();
        return [$rows->map(fn ($c) => $this->shapeConversation($c, $party))->values()->all(), $total];
    }

    /** Messages newest first; pass before_id to page back. */
    public function messages(ChatConversation $c, int $limit = 30, ?int $beforeId = null, ?array $party = null): array
    {
        $rows = ChatMessage::where('conversation_id', $c->id)
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')->take(min(max($limit, 1), 100))->get();
        return $rows->map(fn ($m) => $this->shapeMessage($m, $party))->values()->all();
    }

    public function markRead(ChatConversation $c, array $party): void
    {
        // Admins only read order chats between other people: the customer / seller / rider keep their unread markers.
        if ($party['type'] === 'admin' && !str_starts_with($c->relation, 'admin_')) {
            return;
        }
        ChatMessage::where('conversation_id', $c->id)->whereNull('read_at')
            ->where('sender_type', '!=', $party['type'])->update(['read_at' => now()]);
    }

    public function unreadTotal(array $party): int
    {
        $ids = collect($this->inboxIds($party));
        if ($ids->isEmpty()) {
            return 0;
        }
        return self::notDeleted(ChatMessage::whereIn('conversation_id', $ids))->whereNull('read_at')->where('sender_type', '!=', $party['type'])->count();
    }

    /**
     * The newest unread message written to the party (for the panels' header notifier: chime + browser notification).
     * Null when nothing is unread.
     */
    public function latestUnread(array $party): ?array
    {
        $ids = $this->inboxIds($party);
        if (!$ids) {
            return null;
        }
        $m = self::notDeleted(ChatMessage::whereIn('conversation_id', $ids))->whereNull('read_at')->where('sender_type', '!=', $party['type'])
            ->orderByDesc('id')->first();
        if (!$m) {
            return null;
        }
        return [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'title' => $this->partyName($m->sender_type, (int) $m->sender_id),
            'body' => $m->message ? mb_substr($m->message, 0, 120)
                : self::attachmentPreview(['type' => $m->attachment_type ?? self::typeFromPath((string) $m->attachment), 'name' => $m->attachment_name ?? null]),
            'created_at' => optional($m->created_at)->toIso8601String(),
        ];
    }

    private function inboxIds(array $party): array
    {
        $q = ChatConversation::query();
        match ($party['type']) {
            'admin' => $q->where('relation', 'like', 'admin\_%'),
            'customer' => $q->where('user_id', $party['id'])->whereIn('relation', ['admin_customer', 'customer_seller', 'customer_delivery_boy']),
            'seller' => $q->where('seller_id', $party['id'])->whereIn('relation', ['admin_seller', 'customer_seller', 'seller_delivery_boy']),
            'delivery_boy' => $q->where('delivery_boy_id', $party['id'])->whereIn('relation', ['admin_delivery_boy', 'customer_delivery_boy', 'seller_delivery_boy']),
        };
        return $q->pluck('id')->all();
    }

    /* ------------------------------------------------------------------ writing */

    /** @param array|string|null $attachment path, or ['path','type','name','size'] from storeAttachment() */
    public function post(ChatConversation $c, array $party, ?string $text, $attachment = null, ?int $replyToId = null): ChatMessage
    {
        $meta = is_array($attachment) ? $attachment : ($attachment ? ['path' => $attachment, 'type' => 'image', 'name' => null, 'size' => null] : null);
        $text = $text !== null ? trim(mb_substr($text, 0, 4000)) : null;
        $message = ChatMessage::create([
            'conversation_id' => $c->id,
            'sender_type' => $party['type'],
            'sender_id' => $party['id'],
            'sender_staff_id' => $party['staff_id'] ?? null,
            'message' => $text !== '' ? $text : null,
            'attachment' => $meta['path'] ?? null,
        ] + (self::hasReplyTo() && $replyToId && ChatMessage::where('conversation_id', $c->id)->where('id', $replyToId)->exists() ? ['reply_to_id' => $replyToId] : [])
          + ($meta && self::hasAttachmentMeta() ? [
            'attachment_type' => $meta['type'],
            'attachment_name' => $meta['name'] ? mb_substr((string) $meta['name'], 0, 190) : null,
            'attachment_size' => $meta['size'],
        ] : []));
        $c->forceFill([
            'last_message' => $text !== null && $text !== '' ? mb_substr($text, 0, 255) : self::attachmentPreview($meta),
            'last_sender_type' => $party['type'],
            'last_message_at' => now(),
        ])->save();

        // Push to the other side and broadcast on Pusher / Reverb, in the background with plain values only.
        $conversationId = (int) $c->id;
        $messageId = (int) $message->id;
        Background::call(function () use ($conversationId, $messageId) {
            app(ChatService::class)->deliver($conversationId, $messageId);
        }, Background::NOTIFICATIONS);

        return $message;
    }

    /** Background part of post(): broadcast + push notification to the other participant(s). */
    public function deliver(int $conversationId, int $messageId): void
    {
        $c = ChatConversation::find($conversationId);
        $m = ChatMessage::find($messageId);
        if (!$c || !$m) {
            return;
        }
        $payload = ['conversation_id' => $c->id, 'relation' => $c->relation, 'message' => $this->shapeMessage($m)];
        try {
            if (!in_array(config('broadcasting.default'), [null, '', 'null', 'log'], true)) {
                broadcast(new ChatMessageSent($c->id, $this->inboxes($c), $payload));
            }
        } catch (\Throwable $e) {
            Log::warning('[Chat] broadcast failed: ' . $e->getMessage());
        }
        try {
            $this->push($c, $m);
        } catch (\Throwable $e) {
            Log::warning('[Chat] push failed: ' . $e->getMessage());
        }
    }

    private function inboxes(ChatConversation $c): array
    {
        $out = [];
        if (str_starts_with($c->relation, 'admin_')) {
            $out[] = 'admin';
        }
        if ($c->user_id) {
            $out[] = 'customer.' . $c->user_id;
        }
        if ($c->seller_id) {
            $out[] = 'seller.' . $c->seller_id;
        }
        if ($c->delivery_boy_id) {
            $out[] = 'delivery_boy.' . $c->delivery_boy_id;
        }
        return $out;
    }

    private function push(ChatConversation $c, ChatMessage $m): void
    {
        $title = $this->partyName($m->sender_type, (int) $m->sender_id);
        $body = $m->message ? mb_substr($m->message, 0, 120)
            : self::attachmentPreview(['type' => $m->attachment_type ?? self::typeFromPath((string) $m->attachment), 'name' => $m->attachment_name ?? null]);
        $targets = [];
        if ($m->sender_type !== 'customer' && $c->user_id) {
            $targets[] = UserToken::where('type', 'customer')->where('user_id', $c->user_id)->get();
        }
        $adminIds = [];
        if ($m->sender_type !== 'seller' && $c->seller_id) {
            $adminIds = array_merge($adminIds, array_filter([(int) Seller::where('id', $c->seller_id)->value('admin_id')]));
        }
        if ($m->sender_type !== 'delivery_boy' && $c->delivery_boy_id) {
            $adminIds = array_merge($adminIds, array_filter([(int) DeliveryBoy::where('id', $c->delivery_boy_id)->value('admin_id')]));
        }
        if ($m->sender_type !== 'admin' && str_starts_with($c->relation, 'admin_')) {
            $adminIds = array_merge($adminIds, Admin::whereIn('role_id', [Role::$roleSuperAdmin, Role::$roleAdmin])->whereNull('seller_id')->pluck('id')->all());
        }
        if ($adminIds) {
            $targets[] = AdminToken::whereIn('user_id', array_unique($adminIds))->get();
        }
        foreach ($targets as $tokens) {
            foreach ($tokens as $t) {
                $token = trim((string) $t->fcm_token);
                if ($token !== '' && !in_array(strtolower($token), ['null', 'undefined'], true)) {
                    // Web tokens (browser panels): type_slug names the panel, so a tap opens that panel's chat.
                    $panel = !($t instanceof AdminToken) ? null
                        : match ((string) $t->type) { 'Seller' => 'seller', 'Delivery Boy' => 'delivery_boy', default => 'admin' };
                    // Settings > Notification Settings: chat push turned off for this audience.
                    if (!\App\Support\NotificationChannels::enabled('chat_message', $panel ?? 'customer', 'push')) {
                        continue;
                    }
                    CommonHelper::sendNotification([$t->platform ?: 'android' => $token], $title, $body, 'chat', $c->id, '', 'chat', $c->id, $panel, (string) ($c->order_id ?? ''), $c->module_id);
                }
            }
        }
    }

    /* ------------------------------------------------------------------ shaping */

    /**
     * Deletes a message for everyone in the chat: only the one who wrote it may. The row, its text and its file are kept.
     * Returns a lang key when refused.
     */
    public function removeMessage(ChatConversation $c, array $party, int $messageId): ?string
    {
        $m = self::hasDeletedAt() ? ChatMessage::where('conversation_id', $c->id)->where('id', $messageId)->first() : null;
        if (!$m || !$this->wrote($m, $party)) {
            return 'chat_message_cannot_be_deleted';
        }
        if (!$m->deleted_at) {
            $m->forceFill(['deleted_at' => now()])->save();
        }
        return null;
    }

    /** Minutes after sending in which the writer may change a message's text. */
    public const EDIT_MINUTES = 15;

    /** Changes the text of an own message. Returns a lang key when refused. */
    public function editMessage(ChatConversation $c, array $party, int $messageId, string $text): ?string
    {
        $m = self::hasEditedAt() ? ChatMessage::where('conversation_id', $c->id)->where('id', $messageId)->first() : null;
        if (!$m || !$this->editable($m, $party)) {
            return 'chat_message_cannot_be_edited';
        }
        $text = trim(mb_substr($text, 0, 4000));
        if ($text === '') {
            return 'chat_message_empty';
        }
        if ($text === $m->message) {
            return null;
        }
        $m->forceFill(['original_message' => $m->original_message ?? $m->message, 'message' => $text, 'edited_at' => now()])->save();
        // The chat list keeps a copy of the newest message.
        if ((int) ChatMessage::where('conversation_id', $c->id)->max('id') === (int) $m->id) {
            $c->forceFill(['last_message' => mb_substr($text, 0, 255)])->save();
        }
        return null;
    }

    /** Own text message, not deleted, still inside the edit window. */
    private function editable(ChatMessage $m, array $party): bool
    {
        return self::hasEditedAt() && !$m->deleted_at && !$m->attachment && $this->wrote($m, $party)
            && $m->created_at && $m->created_at->gt(now()->subMinutes(self::EDIT_MINUTES));
    }

    /** chat_messages.reply_to_id exists (4.0.5 migration step 2). */
    public static function hasReplyTo(): bool
    {
        return self::$hasReplyTo ??= \Illuminate\Support\Facades\Schema::hasColumn('chat_messages', 'reply_to_id');
    }

    private static ?bool $hasReplyTo = null;

    /** The quoted message of a reply: who wrote it and a short preview. A deleted original shows no text. */
    private function replyPreview(ChatMessage $m): ?array
    {
        if (!self::hasReplyTo() || !$m->reply_to_id) {
            return null;
        }
        $o = ChatMessage::where('conversation_id', $m->conversation_id)->where('id', $m->reply_to_id)->first();
        if (!$o) {
            return null;
        }
        $deleted = (bool) $o->deleted_at;
        $type = $o->attachment ? ($o->attachment_type ?? self::typeFromPath((string) $o->attachment)) : null;
        return [
            'id' => (int) $o->id,
            'sender_type' => $o->sender_type,
            'sender_id' => (int) $o->sender_id,
            'sender_name' => $this->partyName($o->sender_type, (int) $o->sender_id),
            'message' => $deleted ? null : ($o->message !== null && $o->message !== '' ? mb_substr($o->message, 0, 140) : null),
            'attachment_type' => $deleted ? null : $type,
            'attachment_name' => !$deleted && $o->attachment ? ($o->attachment_name ?? basename((string) $o->attachment)) : null,
            'is_deleted' => $deleted,
        ];
    }

    public static function hasEditedAt(): bool
    {
        return self::$hasEditedAt ??= \Illuminate\Support\Facades\Schema::hasColumn('chat_messages', 'edited_at');
    }

    private static ?bool $hasEditedAt = null;

    private function wrote(ChatMessage $m, array $party): bool
    {
        return $m->sender_type === $party['type'] && (int) $m->sender_id === (int) $party['id'];
    }

    public static function notDeleted($query)
    {
        return self::hasDeletedAt() ? $query->whereNull('deleted_at') : $query;
    }

    public static function hasDeletedAt(): bool
    {
        return self::$hasDeletedAt ??= \Illuminate\Support\Facades\Schema::hasColumn('chat_messages', 'deleted_at');
    }

    private static ?bool $hasDeletedAt = null;

    /** $party: the reader, for `can_delete`. A deleted message is sent without its text and file. */
    public function shapeMessage(ChatMessage $m, ?array $party = null): array
    {
        $row = [
            'id' => (int) $m->id,
            'conversation_id' => (int) $m->conversation_id,
            'sender_type' => $m->sender_type,
            'sender_id' => (int) $m->sender_id,
            'sender_name' => $this->partyName($m->sender_type, (int) $m->sender_id),
            'message' => $m->message,
            // null when the file is gone from storage (a browser may still hold it in its cache).
            'attachment_url' => $m->attachment && self::attachmentStored($m->attachment) ? \App\Helpers\MediaStorage::url($m->attachment) : null,
            // image | video | audio | file (rows from before 4.0.5 hold images only)
            'attachment_type' => $m->attachment ? ($m->attachment_type ?? self::typeFromPath($m->attachment)) : null,
            'attachment_name' => $m->attachment ? ($m->attachment_name ?? basename((string) $m->attachment)) : null,
            'attachment_size' => $m->attachment && $m->attachment_size ? (int) $m->attachment_size : null,
            'read_at' => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
            'is_deleted' => (bool) $m->deleted_at,
            'can_delete' => $party && !$m->deleted_at && self::hasDeletedAt() && $this->wrote($m, $party),
            'is_edited' => !$m->deleted_at && (bool) $m->edited_at,
            'can_edit' => $party && $this->editable($m, $party),
            'reply_to' => $m->deleted_at ? null : $this->replyPreview($m),
        ];
        if ($m->deleted_at) {
            $row = array_merge($row, array_fill_keys(['message', 'attachment_url', 'attachment_type', 'attachment_name', 'attachment_size'], null));
        }
        return $row;
    }

    /** Looked up on this server only when no bucket is set: asking a bucket for every message would be a call each. */
    private static function attachmentStored(string $path): bool
    {
        return \App\Helpers\MediaStorage::isConfigured() || \App\Helpers\MediaStorage::exists($path);
    }

    /** The chat list preview: the newest message may have been deleted since it was copied to the conversation. */
    private function preview(ChatConversation $c): ?string
    {
        $latest = self::hasDeletedAt() ? ChatMessage::where('conversation_id', $c->id)->orderByDesc('id')->first(['deleted_at']) : null;
        return $latest && $latest->deleted_at ? __('chat_message_deleted') : $c->last_message;
    }

    /** Who sees the other side's email / mobile in chat: viewer => [email, mobile] = full | masked | hidden (Settings > Chat). */
    public const CONTACT_MODES = ['full', 'masked', 'hidden'];
    public const CONTACT_DEFAULTS = [
        'admin' => ['email' => 'full', 'mobile' => 'full'],
        'seller' => ['email' => 'masked', 'mobile' => 'masked'],
        'delivery_boy' => ['email' => 'hidden', 'mobile' => 'full'],
        'customer' => ['email' => 'hidden', 'mobile' => 'masked'],
    ];

    public static function contactVisibility(): array
    {
        $saved = json_decode((string) Setting::get_value('chat_contact_visibility'), true);
        $out = self::CONTACT_DEFAULTS;
        foreach ($out as $viewer => $fields) {
            foreach ($fields as $field => $mode) {
                $v = $saved[$viewer][$field] ?? null;
                if (in_array($v, self::CONTACT_MODES, true)) {
                    $out[$viewer][$field] = $v;
                }
            }
        }
        return $out;
    }

    /** Email and mobile of a party (admin = the store's support contact). */
    public function partyContact(string $type, ?int $id): array
    {
        try {
            switch ($type) {
                case 'customer':
                    $u = User::withoutGlobalScopes()->where('id', (int) $id)->first(['email', 'mobile', 'country_code']);
                    $cc = $u && $u->country_code ? '+' . ltrim((string) $u->country_code, '+') . ' ' : '';
                    return ['email' => $u?->email, 'mobile' => $u && $u->mobile ? $cc . $u->mobile : null];
                case 'seller':
                    $sl = Seller::withoutGlobalScopes()->where('id', (int) $id)->first(['email', 'mobile', 'admin_id']);
                    $email = $sl?->email ?: ($sl && $sl->admin_id ? \App\Models\Admin::where('id', $sl->admin_id)->value('email') : null);
                    return ['email' => $email, 'mobile' => $sl?->mobile];
                case 'delivery_boy':
                    $d = DeliveryBoy::withoutGlobalScopes()->where('id', (int) $id)->first(['mobile', 'admin_id']);
                    return ['email' => $d && $d->admin_id ? \App\Models\Admin::where('id', $d->admin_id)->value('email') : null, 'mobile' => $d?->mobile];
                default:
                    return ['email' => Setting::get_value('support_email') ?: null, 'mobile' => Setting::get_value('support_number') ?: null];
            }
        } catch (\Throwable $e) {
            return ['email' => null, 'mobile' => null];
        }
    }

    /** Contact of a party as $viewerType may see it: values masked or null per Settings > Chat. */
    public function visibleContact(string $viewerType, string $type, ?int $id): array
    {
        $rules = self::contactVisibility()[$viewerType] ?? ['email' => 'hidden', 'mobile' => 'hidden'];
        if ($rules['email'] === 'hidden' && $rules['mobile'] === 'hidden') {
            return ['email' => null, 'mobile' => null];
        }
        $c = $this->partyContact($type, $id);
        return [
            'email' => $rules['email'] === 'hidden' || !$c['email'] ? null : ($rules['email'] === 'masked' ? self::maskEmail((string) $c['email']) : (string) $c['email']),
            'mobile' => $rules['mobile'] === 'hidden' || !$c['mobile'] ? null : ($rules['mobile'] === 'masked' ? self::maskMobile((string) $c['mobile']) : (string) $c['mobile']),
        ];
    }

    /** +91 9876543210 -> +91 98*****210 */
    public static function maskMobile(string $mobile): string
    {
        $mobile = trim($mobile);
        $prefix = '';
        if (preg_match('/^(\+\d{1,4}\s+)(.*)$/', $mobile, $m)) {
            [$prefix, $mobile] = [$m[1], $m[2]];
        }
        $digits = preg_replace('/\D/', '', $mobile);
        $len = strlen($digits);
        if ($len <= 4) {
            return $prefix . str_repeat('*', $len);
        }
        return $prefix . substr($digits, 0, 2) . str_repeat('*', max(1, $len - 5)) . substr($digits, -3);
    }

    /** sophia@gmail.com -> so****@gmail.com */
    public static function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return mb_substr($email, 0, 2) . '****';
        }
        return mb_substr(substr($email, 0, $at), 0, 2) . '****' . substr($email, $at);
    }

    /**
     * $detail: the open conversation (adds contact details, as Settings > Chat allows); the inbox list stays light.
     * Admins reading an order chat see both sides: title "Customer ⇄ Store" and `participants`.
     */
    public function shapeConversation(ChatConversation $c, array $party, bool $detail = false): array
    {
        $other = $this->counterpart($c, $party);
        $participants = null;
        if ($party['type'] === 'admin' && !str_starts_with($c->relation, 'admin_')) {
            $participants = [];
            foreach (['customer' => $c->user_id, 'seller' => $c->seller_id, 'delivery_boy' => $c->delivery_boy_id] as $type => $pid) {
                if ($pid) {
                    $row = ['type' => $type, 'id' => (int) $pid, 'name' => $this->partyName($type, (int) $pid)];
                    if ($detail) {
                        $row += $this->visibleContact('admin', $type, (int) $pid);
                    }
                    $participants[] = $row;
                }
            }
        }
        $contact = $detail && $participants === null ? $this->visibleContact($party['type'], $other['type'], $other['id']) : ['email' => null, 'mobile' => null];
        return [
            'id' => (int) $c->id,
            'relation' => $c->relation,
            'kind' => $c->kind,
            'order_id' => $c->order_id ? (int) $c->order_id : null,
            // Module of the order: the app / website opens the order under this module (X-Module-Id), whichever module is active.
            'order_module_id' => $c->order_id ? (int) (Order::withoutGlobalScopes()->where('id', $c->order_id)->value('module_id') ?: $c->module_id) : null,
            'order_number' => $c->order_id ? (string) (Order::withoutGlobalScopes()->where('id', $c->order_id)->value('orders_id') ?: $c->order_id) : null,
            'title' => $participants ? implode(' ⇄ ', array_column($participants, 'name')) : $other['name'],
            'participants' => $participants,
            'counterpart_email' => $contact['email'],
            'counterpart_mobile' => $contact['mobile'],
            'counterpart_type' => $other['type'],
            'counterpart_id' => $other['id'],
            'counterpart_image' => $other['image'],
            'last_message' => $this->preview($c),
            'last_sender_type' => $c->last_sender_type,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'unread_count' => $party['type'] === 'admin' && !str_starts_with($c->relation, 'admin_') ? 0
                : self::notDeleted(ChatMessage::where('conversation_id', $c->id))->whereNull('read_at')->where('sender_type', '!=', $party['type'])->count(),
            'admin_reading' => $party['type'] === 'admin' && !str_starts_with($c->relation, 'admin_'),
            'can_write' => $this->writeBlock($c, $party) === null,
            'read_only_reason' => $this->writeBlock($c, $party),
            // AI topic tags (chat:ai-tag); staff only, never shown to the customer
            'ai_tags' => $party['type'] !== 'customer' && $c->ai_tags ? explode(',', (string) $c->ai_tags) : [],
            'ai_issue' => $party['type'] !== 'customer' ? $c->ai_issue : null,
        ];
    }

    /** The other side of the thread as seen by $party (for admins: the customer / seller / rider of the support thread). */
    private function counterpart(ChatConversation $c, array $party): array
    {
        $sides = [];
        if ($c->user_id) $sides[] = ['customer', (int) $c->user_id];
        if ($c->seller_id) $sides[] = ['seller', (int) $c->seller_id];
        if ($c->delivery_boy_id) $sides[] = ['delivery_boy', (int) $c->delivery_boy_id];
        if (str_starts_with($c->relation, 'admin_')) $sides[] = ['admin', 0];
        foreach ($sides as [$type, $id]) {
            if ($type !== $party['type']) {
                return ['type' => $type, 'id' => $id ?: null, 'name' => $this->partyName($type, $id), 'image' => $this->partyImage($type, $id)];
            }
        }
        return ['type' => $party['type'], 'id' => $party['id'], 'name' => $this->partyName($party['type'], $party['id']), 'image' => null];
    }

    public function partyName(string $type, int $id): string
    {
        return match ($type) {
            'customer' => (string) (User::withoutGlobalScopes()->where('id', $id)->value('name') ?: __('customer')),
            'seller' => (string) (optional(Seller::withoutGlobalScopes()->find($id))->store_name ?: optional(Seller::withoutGlobalScopes()->find($id))->name ?: __('seller')),
            'delivery_boy' => (string) (optional(DeliveryBoy::withoutGlobalScopes()->find($id))->name ?: __('delivery_boy')),
            default => (string) (Setting::get_value('app_name') ?: __('support')),
        };
    }

    private function partyImage(string $type, int $id): ?string
    {
        try {
            $path = match ($type) {
                'customer' => User::withoutGlobalScopes()->where('id', $id)->value('profile'),
                'seller' => Seller::withoutGlobalScopes()->where('id', $id)->value('logo'),
                default => null,
            };
            return $path ? \App\Helpers\MediaStorage::url($path) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /* ------------------------------------------------------------------ attachments */

    /**
     * Attachments, as in SnapBuy: images (5 MB), videos, audio and documents (20 MB each). Each kind has its own
     * folder, so the type never depends on an extension that audio and video share (mp4, webm, 3gp).
     */
    public const ATTACHMENT_KINDS = [
        'image' => ['field' => 'images', 'dir' => 'chat', 'max_kb' => 5120, 'ext' => ['jpg', 'jpeg', 'png', 'gif', 'webp']],
        'video' => ['field' => 'videos', 'dir' => 'chat/video', 'max_kb' => 20480, 'ext' => ['mp4', 'm4v', 'mov', 'webm', '3gp', 'mkv', 'avi', 'mpg', 'mpeg']],
        'audio' => ['field' => 'audios', 'dir' => 'chat/audio', 'max_kb' => 20480, 'ext' => ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav', 'amr', 'webm', 'mp4', 'mpga', '3gp', 'caf']],
        'file' => ['field' => 'files', 'dir' => 'chat/file', 'max_kb' => 20480, 'ext' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'ppt', 'pptx', 'odt', 'ods', 'rtf', 'zip']],
    ];
    public const MAX_ATTACHMENTS = 10;

    /** Stores an uploaded chat image; returns its path. Images only, 5 MB. (Kept for older callers.) */
    public static function storeImage(\Illuminate\Http\UploadedFile $file): string
    {
        return \App\Helpers\MediaStorage::disk()->putFileAs('chat', $file, \App\Helpers\SafeUpload::imageName($file, false));
    }

    /**
     * Checks and stores one attachment of $kind. Returns ['path','type','name','size'], or throws \RuntimeException with
     * a lang key. Images must really be images; other kinds need an allowed extension, and a file whose bytes are
     * something a browser would run (HTML, SVG, script) is refused.
     */
    public static function storeAttachment(\Illuminate\Http\UploadedFile $file, string $kind): array
    {
        $rule = self::ATTACHMENT_KINDS[$kind] ?? null;
        if (!$rule || !$file->isValid()) {
            throw new \RuntimeException('chat_attachment_invalid');
        }
        if ($file->getSize() > $rule['max_kb'] * 1024) {
            throw new \RuntimeException($kind === 'image' ? 'chat_image_too_large' : 'chat_attachment_too_large');
        }
        $original = (string) $file->getClientOriginalName();
        if ($kind === 'image') {
            $name = \App\Helpers\SafeUpload::imageName($file, false); // extension from the bytes; refuses non-images
        } else {
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if (!in_array($ext, $rule['ext'], true)) {
                throw new \RuntimeException('chat_attachment_type_not_allowed');
            }
            $sniffed = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
            if (preg_match('#(html|xml|svg|javascript|php|x-sh|x-msdownload|x-executable)#i', $sniffed)) {
                throw new \RuntimeException('chat_attachment_type_not_allowed');
            }
            if ($kind !== 'file' && !preg_match('#^(' . ($kind === 'video' ? 'video' : 'audio') . '/|application/octet-stream|video/)#', $sniffed)) {
                throw new \RuntimeException('chat_attachment_type_not_allowed');
            }
            $base = substr(trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($original, PATHINFO_FILENAME)), '-_'), 0, 40) ?: 'file';
            $name = $base . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        }
        $path = \App\Helpers\MediaStorage::disk()->putFileAs($rule['dir'], $file, $name);
        return ['path' => $path, 'type' => $kind, 'name' => mb_substr($original !== '' ? $original : $name, 0, 190), 'size' => (int) $file->getSize()];
    }

    /** image | video | audio | file, from the folder (rows without attachment_type). */
    public static function typeFromPath(string $path): string
    {
        if (str_contains($path, 'chat/video/')) return 'video';
        if (str_contains($path, 'chat/audio/')) return 'audio';
        if (str_contains($path, 'chat/file/')) return 'file';
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'image' : 'file';
    }

    /** List / push preview for a message without text. */
    public static function attachmentPreview(?array $meta): string
    {
        $type = $meta['type'] ?? 'image';
        return match ($type) {
            'video' => '🎥 ' . __('video'),
            'audio' => '🎤 ' . __('audio'),
            'file' => '📄 ' . ($meta['name'] ?? __('file')),
            default => '📷 ' . __('image'),
        };
    }

    private static ?bool $hasMeta = null;

    /** attachment_type / _name / _size exist (4.0.5 migration step 2 adds them). */
    public static function hasAttachmentMeta(): bool
    {
        return self::$hasMeta ??= \Illuminate\Support\Facades\Schema::hasColumn('chat_messages', 'attachment_type');
    }
}
