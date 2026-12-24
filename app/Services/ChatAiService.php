<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Setting;
use App\Services\Ai\GeminiClient;

/**
 * AI help for the person answering a chat (admin, seller, delivery boy), from SnapBuy's chat assistant:
 *  - reply:   a suggested answer to the last message;
 *  - summary: a short summary of the thread for someone picking it up;
 *  - improve: the agent's own draft, rewritten politely and clearly.
 * Every answer is written only in the language selected in the panel (the `lang` the panel sends).
 * It only suggests: the agent edits and sends. It must never promise refunds, discounts or delivery times.
 */
class ChatAiService
{
    public const MODES = ['reply', 'summary', 'improve'];

    public static function available(): bool
    {
        return ChatService::on('chat_ai_enabled') && GeminiClient::configured();
    }

    /**
     * The name of a panel language code ("hi" -> "Hindi"), from the store's supported languages. An unknown or empty
     * code falls back to the panel's current language, then English.
     */
    public static function languageName(string $code): string
    {
        $code = strtolower(trim($code));
        $try = array_values(array_unique(array_filter([$code, strtolower((string) app()->getLocale()), 'en'])));
        foreach ($try as $candidate) {
            if (!preg_match('/^[a-z]{2,3}([_-][a-z0-9]{2,4})?$/', $candidate)) {
                continue;
            }
            try {
                $name = \Illuminate\Support\Facades\DB::table('supported_languages')->where('code', $candidate)->value('name');
            } catch (\Throwable $e) {
                $name = null;
            }
            if ($name) {
                return (string) $name;
            }
            if ($candidate === 'en') {
                return 'English';
            }
        }
        return 'English';
    }

    /** Fixed topic tags for automatic chat tagging (the "Top complaints" report counts these). */
    public const TAGS = ['refund', 'return', 'delivery_delay', 'damaged_item', 'wrong_item', 'missing_item', 'payment_issue',
        'order_status', 'cancellation', 'product_question', 'coupon', 'account', 'other'];

    /** Phone numbers, e-mail addresses, long digit runs (cards, accounts, OTPs) and links removed before AI tagging. */
    public static function redact(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = preg_replace('~https?://\S+~i', '[link]', $text);
        $text = preg_replace('/\+?\d[\d\s().-]{6,}\d/', '[number]', $text);
        return (string) $text;
    }

    /**
     * Tag a conversation by topic: up to 3 tags from TAGS and a short neutral issue line (no names or numbers).
     * Only the customer's latest messages are read, redacted first. Stored on the conversation; returns the tags.
     */
    public function tag(ChatConversation $c): array
    {
        $lines = ChatService::notDeleted(ChatMessage::where('conversation_id', $c->id))->where('sender_type', 'customer')->whereNotNull('message')
            ->orderByDesc('id')->take(8)->pluck('message')->reverse()
            ->map(fn ($m) => mb_substr(self::redact((string) $m), 0, 400))->filter(fn ($m) => trim($m) !== '')->implode("\n");
        if ($lines === '') {
            \Illuminate\Support\Facades\DB::table('chat_conversations')->where('id', $c->id)->update(['ai_tagged_at' => now()]);
            return [];
        }
        $prompt = "Classify what this online-store customer is writing about. Return JSON only: "
            . "{\"tags\": [up to 3 of: " . implode(', ', self::TAGS) . "], \"issue\": \"one neutral line, at most 12 words, in English, "
            . "no names, numbers or personal details\"}. Use \"other\" when nothing fits.\nCustomer messages:\n" . $lines;
        $data = app(\App\Services\Ai\AiManager::class)->json($prompt, 'chat_tags', ['max_tokens' => 200]);
        $tags = array_values(array_unique(array_filter(array_map(
            fn ($t) => strtolower(str_replace([' ', '-'], '_', trim((string) $t))),
            is_array($data['tags'] ?? null) ? $data['tags'] : []
        ), fn ($t) => in_array($t, self::TAGS, true))));
        $tags = array_slice($tags ?: ['other'], 0, 3);
        $issue = mb_substr(trim(self::redact(strip_tags((string) ($data['issue'] ?? '')))), 0, 190);
        // Direct update: tagging must not touch updated_at (the chat list order).
        \Illuminate\Support\Facades\DB::table('chat_conversations')->where('id', $c->id)
            ->update(['ai_tags' => implode(',', $tags), 'ai_issue' => $issue ?: null, 'ai_tagged_at' => now()]);
        return $tags;
    }

    /** $tone: friendly | formal | short | urgent | festive (reply and improve); empty = polite default. */
    public function suggest(ChatConversation $c, array $party, string $mode, string $draft = '', string $language = 'English', string $tone = ''): string
    {
        $chat = app(ChatService::class);
        $rows = ChatService::notDeleted(ChatMessage::where('conversation_id', $c->id))->orderByDesc('id')->take(20)->get()->reverse();
        $transcript = $rows->map(function ($m) use ($chat, $party) {
            $who = $m->sender_type === $party['type'] ? 'You' : ucfirst(str_replace('_', ' ', $m->sender_type)) . ' (' . $chat->partyName($m->sender_type, (int) $m->sender_id) . ')';
            return $who . ': ' . ($m->message ?? '[' . ($m->attachment_type ?: 'image') . ($m->attachment_name ? ': ' . $m->attachment_name : '') . ']');
        })->implode("\n");
        if ($mode !== 'improve' && trim($transcript) === '') {
            throw new \RuntimeException('ai_chat_no_messages');
        }
        $store = (string) (Setting::get_value('app_name') ?: 'the store');
        $role = ['admin' => 'the support team of ' . $store, 'seller' => 'a seller on ' . $store, 'delivery_boy' => 'a delivery partner of ' . $store][$party['type']] ?? $store;
        $context = $this->orderContext($c);
        $lang = "Write ONLY in {$language}, whatever language the chat or the draft is written in; translate if needed. Do not mix languages and do not add a translation or a note about the language.";
        $toneLine = in_array($tone, \App\Services\Ai\AiWriter::TONES, true)
            ? 'Tone: ' . ['friendly' => 'warm and friendly', 'formal' => 'formal and professional', 'short' => 'very short and direct', 'urgent' => 'calm but prompt, showing it is being handled now', 'festive' => 'cheerful'][$tone] . '. '
            : '';
        $rules = $toneLine . "Rules: be polite, short (1 to 3 sentences) and specific; never promise refunds, discounts, delivery times or anything the chat and the order details do not support; if something must be checked, say it will be checked. Never ask for or share phone numbers, e-mail addresses, passwords or payment details. Return only the message text.";

        $scope = "If the message to rewrite is not a message to the other person in this chat about the store, an order, a product or a delivery "
            . "(for example a general question to you, personal help, code or another business), reply with exactly OFF_TOPIC and nothing else.";
        $prompt = match ($mode) {
            'summary' => "Summarise this chat for a colleague of {$role} in 3 short bullet points: the request, what was done, what is still open.\n{$lang}\n{$context}\nChat:\n{$transcript}",
            'improve' => "Rewrite this message from {$role} so it is clear, friendly and correct. Keep its meaning.\n{$lang}\n{$rules}\n{$scope}\n" . ($transcript !== '' ? "Chat so far, for context only:\n{$transcript}\n" : '') . "Message to rewrite:\n{$draft}",
            default => "You are {$role}. Write the next reply in this chat.\n{$lang}\n{$rules}\n{$context}\nChat so far:\n{$transcript}",
        };
        $text = GeminiClient::text($prompt);
        if (preg_match('/^\W*OFF_TOPIC\W*$/', trim($text))) {
            throw new \App\Services\Ai\AiException('ai_off_topic');
        }
        return $text;
    }

    private function orderContext(ChatConversation $c): string
    {
        if (!$c->order_id) {
            return '';
        }
        $order = Order::withoutGlobalScopes()->find($c->order_id);
        if (!$order) {
            return '';
        }
        $items = OrderItem::where('order_id', $order->id)->when($c->seller_id, fn ($q) => $q->where('seller_id', $c->seller_id))
            ->take(10)->get(['product_name', 'variant_name', 'quantity', 'active_status']);
        $lines = $items->map(fn ($i) => '- ' . $i->product_name . ($i->variant_name ? ' (' . $i->variant_name . ')' : '') . ' x' . $i->quantity
            . ': ' . (OrderStatusList::where('id', (int) $i->active_status)->value('status') ?: $i->active_status))->implode("\n");
        return "Order #" . ($order->orders_id ?: $order->id) . " status: " . (OrderStatusList::where('id', (int) $order->active_status)->value('status') ?: $order->active_status) . "\nItems:\n" . $lines;
    }
}
