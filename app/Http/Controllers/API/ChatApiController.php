<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ChatConversation;
use App\Models\User;
use App\Services\ChatAiService;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Chat API for every party (docs: CHAT_RELATIONS.md, App\Services\ChatService):
 *   admin panel     api/chat/*                (permission chat_list)
 *   seller          api/seller/chat/*         (seller users: permission seller_chat)
 *   delivery boy    api/delivery_boy/chat/*
 *   customer        customer/chat/*
 * The caller decides the side: a customer token is the customer, a panel login is admin, seller or delivery boy.
 */
class ChatApiController extends Controller
{
    public function __construct(private ChatService $chat)
    {
    }

    private function party(Request $request): ?array
    {
        $user = $request->user();
        if ($user instanceof User) {
            return ChatService::partyFromCustomer($user);
        }
        return $user instanceof Admin ? ChatService::partyFromAdmin($user) : null;
    }

    /** The conversation, when the caller may read it. */
    private function conversation(Request $request, array $party): ?ChatConversation
    {
        $c = ChatConversation::find((int) $request->input('conversation_id'));
        return $c && $this->chat->isParticipant($c, $party) ? $c : null;
    }

    /** GET conversations?relation=&order_id=&search=&limit=&offset= (relation: one relation, or support / orders) */
    public function conversations(Request $request)
    {
        $party = $this->party($request);
        if (!$party || !ChatService::enabled()) {
            return CommonHelper::responseError('chat_disabled');
        }
        $limit = min(max((int) $request->input('limit', 20), 1), 50);
        [$rows, $total] = $this->chat->inbox($party, $limit, max((int) $request->input('offset', 0), 0),
            $request->input('relation'), $request->filled('order_id') ? (int) $request->input('order_id') : null,
            (string) $request->input('search', ''));
        return CommonHelper::responseWithData($rows, $total);
    }

    /** GET unread_count */
    public function unreadCount(Request $request)
    {
        $party = $this->party($request);
        if (!$party || !ChatService::enabled()) {
            return CommonHelper::responseWithData(['unread' => 0, 'enabled' => false]);
        }
        return CommonHelper::responseWithData(['unread' => $this->chat->unreadTotal($party), 'enabled' => true,
            'latest' => $this->chat->latestUnread($party),
            // Sellers: Settings > AI Settings > Seller AI access (a used-up monthly limit is reported when the button is used).
            'ai_available' => $party['type'] !== 'customer' && ChatAiService::available()
                && ($party['type'] !== 'seller' || \App\Services\Ai\SellerAiPolicy::allows('chat')),
            'ai_tones' => \App\Services\Ai\AiWriter::TONES,
            'attachments' => ChatService::on('chat_attachments'),
            'attachment_limits' => collect(ChatService::ATTACHMENT_KINDS)->map(fn ($r) => ['max_kb' => $r['max_kb'], 'ext' => $r['ext']])->all(),
            'max_attachments' => ChatService::MAX_ATTACHMENTS]);
    }

    /**
     * POST open: with = admin | customer | seller | delivery_boy, id = that party (admins: who to write to; order
     * chats: which seller / rider when the order has several), order_id = the order (order chats).
     */
    public function open(Request $request)
    {
        $party = $this->party($request);
        if (!$party || !ChatService::enabled()) {
            return CommonHelper::responseError('chat_disabled');
        }
        $validator = Validator::make($request->all(), [
            'with' => 'required|in:admin,customer,seller,delivery_boy',
            'id' => 'nullable|integer|min:1',
            'order_id' => 'nullable|integer|min:1',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $with = $request->input('with');
        $id = $request->filled('id') ? (int) $request->input('id') : null;
        $orderId = $request->filled('order_id') ? (int) $request->input('order_id') : null;

        [$conversation, $error] = [null, 'chat_not_allowed'];
        if ($party['type'] === 'admin') {
            if ($with !== 'admin' && $id) {
                $conversation = $this->chat->support($with, $id);
                $error = null;
            }
        } elseif ($with === 'admin') {
            $conversation = $this->chat->support($party['type'], $party['id']);
            $error = null;
        } elseif ($orderId) {
            [$conversation, $error] = $this->chat->orderChat($party, $orderId, $with, $id);
        } elseif ($id && $party['type'] === 'seller' && $with === 'delivery_boy') {
            [$conversation, $error] = $this->chat->sellerRider($party['id'], $id);
        } elseif ($party['type'] === 'delivery_boy' && $with === 'seller') {
            // The seller the rider belongs to, or any seller whose orders it delivers.
            $sellerIds = $this->chat->riderSellerIds($party['id']);
            $sellerId = $id ?: (count($sellerIds) === 1 ? $sellerIds[0] : 0);
            if ($sellerId) {
                [$conversation, $error] = $this->chat->sellerRider($sellerId, $party['id']);
            } else {
                $error = count($sellerIds) > 1 ? 'choose_a_seller' : 'chat_not_allowed';
            }
        }
        if (!$conversation) {
            return CommonHelper::responseError($error ?: 'chat_not_allowed');
        }
        return CommonHelper::responseWithData($this->chat->shapeConversation($conversation, $party, true));
    }

    /** GET messages?conversation_id=&limit=&before_id= (newest first; marks them read) */
    public function messages(Request $request)
    {
        $party = $this->party($request);
        $c = $party ? $this->conversation($request, $party) : null;
        if (!$c) {
            return CommonHelper::responseError('chat_not_found');
        }
        $rows = $this->chat->messages($c, (int) $request->input('limit', 30), $request->filled('before_id') ? (int) $request->input('before_id') : null, $party);
        if (!$request->filled('before_id')) {
            $this->chat->markRead($c, $party);
        }
        return CommonHelper::responseWithData(['conversation' => $this->chat->shapeConversation($c, $party, true), 'messages' => $rows], count($rows));
    }

    /**
     * POST send: conversation_id, message and / or attachments (as in SnapBuy): images[] (5 MB), videos[], audios[],
     * files[] (documents; 20 MB each), up to 10 per send. `image` (one image) still works for older apps.
     * One message per attachment, then the text. Response data: the last message, plus `messages` (all of them).
     */
    public function send(Request $request)
    {
        $party = $this->party($request);
        $c = $party ? $this->conversation($request, $party) : null;
        if (!$c) {
            return CommonHelper::responseError('chat_not_found');
        }
        if ($block = $this->chat->writeBlock($c, $party)) {
            return CommonHelper::responseError($block);
        }
        $validator = Validator::make($request->all(), ['message' => 'nullable|string|max:4000', 'reply_to_id' => 'nullable|integer']);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // The message being answered (reply_to_id): it belongs to the first message sent now.
        $replyTo = (int) $request->input('reply_to_id') ?: null;
        // Every uploaded file by kind; `image` is the single-image field of older apps.
        $uploads = [];
        foreach (ChatService::ATTACHMENT_KINDS as $kind => $rule) {
            foreach (array_filter((array) $request->file($rule['field'])) as $file) {
                $uploads[] = [$kind, $file];
            }
        }
        if ($request->hasFile('image')) {
            $uploads[] = ['image', $request->file('image')];
        }
        $text = trim((string) $request->input('message', ''));
        if ($text === '' && !$uploads) {
            return CommonHelper::responseError('message_or_attachment_required');
        }
        if ($uploads && !ChatService::on('chat_attachments')) {
            return CommonHelper::responseError('chat_attachments_off');
        }
        if (count($uploads) > ChatService::MAX_ATTACHMENTS) {
            return CommonHelper::responseError('chat_too_many_attachments');
        }
        // Check and store all files first: a bad one refuses the whole send, nothing half-posted.
        $stored = [];
        try {
            foreach ($uploads as [$kind, $file]) {
                $stored[] = ChatService::storeAttachment($file, $kind);
            }
        } catch (\RuntimeException $e) {
            foreach ($stored as $meta) {
                try { \App\Helpers\MediaStorage::disk()->delete($meta['path']); } catch (\Throwable $ignored) {}
            }
            return CommonHelper::responseError($e->getMessage());
        }
        $out = [];
        foreach ($stored as $meta) {
            $out[] = $this->chat->shapeMessage($this->chat->post($c, $party, null, $meta, $replyTo), $party);
            $replyTo = null;
        }
        if ($text !== '') {
            $out[] = $this->chat->shapeMessage($this->chat->post($c, $party, $text, null, $replyTo), $party);
        }
        return CommonHelper::responseSuccessWithData('message_sent', end($out) + ['messages' => $out]);
    }

    /** POST delete_message: conversation_id, message_id. Own messages only; the row stays in the database. */
    public function deleteMessage(Request $request)
    {
        $party = $this->party($request);
        $c = $party ? $this->conversation($request, $party) : null;
        if (!$c) {
            return CommonHelper::responseError('chat_not_found');
        }
        if ($error = $this->chat->removeMessage($c, $party, (int) $request->input('message_id'))) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccess('chat_message_deleted_successfully');
    }

    /** POST edit_message: conversation_id, message_id, message. Own text messages, within ChatService::EDIT_MINUTES. */
    public function editMessage(Request $request)
    {
        $party = $this->party($request);
        $c = $party ? $this->conversation($request, $party) : null;
        if (!$c) {
            return CommonHelper::responseError('chat_not_found');
        }
        if ($block = $this->chat->writeBlock($c, $party)) {
            return CommonHelper::responseError($block);
        }
        $validator = Validator::make($request->all(), ['message' => 'required|string|max:4000']);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if ($error = $this->chat->editMessage($c, $party, (int) $request->input('message_id'), (string) $request->input('message'))) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccess('chat_message_edited_successfully');
    }

    /** POST read: conversation_id */
    public function read(Request $request)
    {
        $party = $this->party($request);
        $c = $party ? $this->conversation($request, $party) : null;
        if (!$c) {
            return CommonHelper::responseError('chat_not_found');
        }
        $this->chat->markRead($c, $party);
        return CommonHelper::responseSuccess('ok');
    }

    /** Tag counts and the most common issue lines for admin "Top complaints" (days = 7 | 30). Aggregates only. */
    private function complaintData(int $days): array
    {
        $since = now()->subDays($days);
        $rows = \Illuminate\Support\Facades\DB::table('chat_conversations')->whereNotNull('ai_tags')->where('ai_tags', '!=', '')
            ->where('last_message_at', '>=', $since)->get(['ai_tags', 'ai_issue']);
        $counts = array_fill_keys(ChatAiService::TAGS, 0);
        $issues = [];
        foreach ($rows as $r) {
            foreach (explode(',', (string) $r->ai_tags) as $t) {
                if (isset($counts[$t])) {
                    $counts[$t]++;
                }
            }
            if ($r->ai_issue) {
                $k = mb_strtolower(trim($r->ai_issue));
                $issues[$k] = ['text' => $r->ai_issue, 'count' => ($issues[$k]['count'] ?? 0) + 1];
            }
        }
        arsort($counts);
        usort($issues, fn ($a, $b) => $b['count'] <=> $a['count']);
        $untagged = \Illuminate\Support\Facades\DB::table('chat_conversations')->where('last_message_at', '>=', $since)
            ->where(fn ($q) => $q->whereNull('ai_tagged_at')->orWhereColumn('last_message_at', '>', 'ai_tagged_at'))->count();
        return [
            'days' => $days,
            'tagged' => $rows->count(),
            'untagged' => $untagged,
            'tags' => collect($counts)->filter()->map(fn ($n, $t) => ['tag' => $t, 'count' => $n])->values()->all(),
            'issues' => array_slice($issues, 0, 10),
        ];
    }

    /** GET chat/complaints?days=7|30 (admin): what customers wrote about most, from the AI chat tags. */
    public function complaints(Request $request)
    {
        $days = (int) $request->input('days', 7) === 30 ? 30 : 7;
        return CommonHelper::responseWithData($this->complaintData($days) + ['ai_available' => ChatAiService::available()]);
    }

    /** POST chat/complaints/summary (admin): a short AI read of the counts above. Only the aggregates are sent, no chats. */
    public function complaintsSummary(Request $request)
    {
        if (!ChatAiService::available()) {
            return CommonHelper::responseError('ai_chat_not_available');
        }
        $d = $this->complaintData((int) $request->input('days', 7) === 30 ? 30 : 7);
        if (!$d['tagged']) {
            return CommonHelper::responseError('ai_complaints_no_data');
        }
        $lang = ChatAiService::languageName((string) $request->input('lang', ''));
        $prompt = "You help the admin of an online store. From these counts of customer chat topics over the last {$d['days']} days, "
            . "write 3 short bullet points in {$lang}: the main problems, what probably causes them, and one concrete action for each. "
            . "No greeting.\nTopic counts: " . json_encode(array_column($d['tags'], 'count', 'tag'))
            . "\nMost common issues: " . json_encode(array_map(fn ($i) => $i['text'] . ' (' . $i['count'] . ')', $d['issues']));
        try {
            $text = app(\App\Services\Ai\AiManager::class)->text($prompt, 'chat_report');
        } catch (\RuntimeException $e) {
            return CommonHelper::responseError($e->getMessage());
        }
        return CommonHelper::responseWithData(['text' => trim($text)]);
    }

    /** POST ai (panels only): conversation_id, mode = reply | summary | improve, text (improve) */
    public function ai(Request $request)
    {
        $party = $this->party($request);
        if (!$party || $party['type'] === 'customer') {
            return CommonHelper::responseError('chat_not_allowed');
        }
        if (!ChatAiService::available()) {
            return CommonHelper::responseError('ai_chat_not_available');
        }
        $c = $this->conversation($request, $party);
        if (!$c) {
            return CommonHelper::responseError('chat_not_found');
        }
        $mode = in_array($request->input('mode'), ChatAiService::MODES, true) ? $request->input('mode') : 'reply';
        if ($mode === 'improve' && trim((string) $request->input('text')) === '') {
            return CommonHelper::responseError('ai_chat_nothing_to_improve');
        }
        try {
            $text = app(ChatAiService::class)->suggest($c, $party, $mode, mb_substr((string) $request->input('text', ''), 0, 4000),
                ChatAiService::languageName((string) $request->input('lang', '')), (string) $request->input('tone', ''));
        } catch (\RuntimeException $e) {
            return CommonHelper::responseError($e->getMessage());
        } catch (\Throwable $e) {
            Log::warning('[Chat] AI suggestion failed: ' . $e->getMessage());
            return CommonHelper::responseError('ai_request_failed');
        }
        return CommonHelper::responseWithData(['mode' => $mode, 'text' => $text]);
    }

    /**
     * GET people?type=&search= : who the caller can start a chat with (the "New chat" picker), at most 20.
     * Admin: customer | seller | delivery_boy. Seller: delivery_boy = its own riders. Names only, no contact details.
     */
    public function people(Request $request)
    {
        $party = $this->party($request);
        if (!$party || !ChatService::enabled()) {
            return CommonHelper::responseError('chat_disabled');
        }
        $type = (string) $request->input('type');
        $search = trim((string) $request->input('search', ''));
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $rows = collect();
        if ($party['type'] === 'admin' && $type === 'customer') {
            $rows = \App\Models\User::withoutGlobalScopes()->whereNull('deleted_at')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like)))
                ->orderByDesc('id')->take(20)->get(['id', 'name'])->map(fn ($u) => ['id' => (int) $u->id, 'name' => (string) ($u->name ?: '#' . $u->id)]);
        } elseif ($party['type'] === 'admin' && $type === 'seller') {
            $rows = \App\Models\Seller::withoutGlobalScopes()->whereNull('deleted_at')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('store_name', 'like', $like)->orWhere('name', 'like', $like)))
                ->orderBy('store_name')->take(20)->get(['id', 'store_name', 'name'])->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) ($s->store_name ?: $s->name)]);
        } elseif ($type === 'delivery_boy' && in_array($party['type'], ['admin', 'seller'], true)) {
            $rows = \App\Models\DeliveryBoy::withoutGlobalScopes()->whereNull('deleted_at')
                ->when($party['type'] === 'seller', fn ($q) => $q->where('seller_id', $party['id']))
                ->when($search !== '', fn ($q) => $q->where('name', 'like', $like))
                ->orderByDesc('id')->take(20)->get(['id', 'name'])->map(fn ($d) => ['id' => (int) $d->id, 'name' => (string) ($d->name ?: '#' . $d->id)]);
        } elseif ($type === 'seller' && $party['type'] === 'delivery_boy') {
            $rows = \App\Models\Seller::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('id', $this->chat->riderSellerIds($party['id']))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('store_name', 'like', $like)->orWhere('name', 'like', $like)))
                ->orderBy('store_name')->take(20)->get(['id', 'store_name', 'name'])->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) ($s->store_name ?: $s->name)]);
        } else {
            return CommonHelper::responseError('chat_not_allowed');
        }
        return CommonHelper::responseWithData($rows->values(), $rows->count());
    }

    /** POST status (admin, support threads): conversation_id, status = open | closed */
    public function status(Request $request)
    {
        $party = $this->party($request);
        $c = $party && $party['type'] === 'admin' ? $this->conversation($request, $party) : null;
        if (!$c || !str_starts_with($c->relation, 'admin_')) {
            return CommonHelper::responseError('chat_not_found');
        }
        $c->status = $request->input('status') === 'closed' ? 'closed' : 'open';
        $c->save();
        return CommonHelper::responseWithData($this->chat->shapeConversation($c, $party, true));
    }
}
