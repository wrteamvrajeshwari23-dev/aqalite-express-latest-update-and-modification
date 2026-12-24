<?php

namespace App\Services\Ai;

use App\Models\Setting;

/**
 * AI drafts for the panel ("Write with AI"). It only drafts: the screen fills its form and a person edits and saves.
 *
 *  - template(): notification / SMS / e-mail template text from an instruction, using only the template's placeholders;
 *    SMS stays within one 160-character message.
 *  - promo():    promo code form values from a goal ("bring back customers inactive for 60 days"), kept inside the
 *    form's own limits. Customers are never sent to the AI: the answer says who the offer is for, the admin picks them.
 *  - product():  product description (HTML), SEO title / description / keywords and tags from the name, category,
 *    brand and the admin's notes.
 *
 * Nothing personal is sent: the inputs are what the admin typed plus store-level facts (store name, currency).
 */
final class AiWriter
{
    public const TONES = ['friendly', 'formal', 'short', 'urgent', 'festive'];
    public const SMS_LIMIT = 160;

    private const TONE_TEXT = [
        'friendly' => 'warm and friendly',
        'formal'   => 'polite and professional',
        'short'    => 'as short and direct as possible',
        'urgent'   => 'urgent, with a clear call to act now (no false claims)',
        'festive'  => 'cheerful and festive',
    ];

    public function __construct(private AiManager $ai)
    {
    }

    /**
     * Keeps the model on the screen's task. Anything else typed in the box (general questions, personal help, code,
     * other sites, or work the person's panel does not cover) gets {"off_topic": true}, which offTopic() turns into a
     * polite "not related to your store work" message instead of an answer.
     */
    public static function scope(string $task): string
    {
        return "Scope: you only help with {$task} for this store's admin panel. If the instruction asks for anything else "
            . '(general knowledge, personal advice, coding, other websites or businesses, opinions, or changing settings, prices, '
            . 'orders, payments, users or permissions), do not answer it: reply with exactly {"off_topic": true} and nothing else.';
    }

    /** Throws the polite refusal when the model flagged the request as unrelated. */
    public static function offTopic(array $data): void
    {
        if (!empty($data['off_topic'])) {
            throw new AiException('ai_off_topic');
        }
    }

    public static function tone(?string $tone): string
    {
        return in_array($tone, self::TONES, true) ? $tone : 'friendly';
    }

    /** Store-level context only (no customer data). */
    private static function store(): string
    {
        $name = (string) (Setting::get_value('app_name') ?: 'our store');
        $currency = (string) (Setting::get_value('currency') ?: '');
        return 'Store: ' . $name . ($currency !== '' ? ' (currency ' . $currency . ')' : '') . '.';
    }

    private static function language(?string $language): string
    {
        $language = trim(strip_tags((string) $language));
        return $language !== '' && mb_strlen($language) <= 40 ? $language : 'English';
    }

    // ----- templates ---------------------------------------------------------------------------------------------------

    /**
     * @param string $channel notification | sms | email
     * @param array  $placeholders the exact tokens the template allows, e.g. ["{{user_name}}"] or ["[order_id]"]
     * @return array{title: string, message: string, removed: array, length: int, over_limit: bool}
     */
    public function template(string $channel, string $type, array $placeholders, string $instruction, ?string $tone, ?string $language, string $currentTitle = '', string $currentMessage = ''): array
    {
        $placeholders = array_values(array_unique(array_filter(array_map(fn ($p) => mb_substr(trim((string) $p), 0, 60), $placeholders))));
        $lang = self::language($language);
        $toneText = self::TONE_TEXT[self::tone($tone)];
        $what = [
            'sms' => 'an SMS text message. "message" must be plain text of at most ' . self::SMS_LIMIT . ' characters INCLUDING the placeholders, no emojis, no links. "title" is a short internal name (max 60 characters)',
            'email' => 'an e-mail. "title" is the subject line (max 80 characters). "message" is the body as simple HTML using only <p>, <strong>, <em>, <ul>, <li> and <br>; no <html>/<body>, no images, no links, no styles',
            'notification' => 'a mobile push notification. "title" max 50 characters, "message" max 150 characters, plain text, at most one emoji',
        ][$channel] ?? 'a message';

        $prompt = "You write customer messages for an online store. Write {$what}.\n"
            . self::store() . "\n"
            . 'Template purpose (internal type): ' . mb_substr($type, 0, 80) . "\n"
            . "Tone: {$toneText}. Language: write ONLY in {$lang}; keep placeholders exactly as given, untranslated.\n"
            . ($placeholders
                ? 'Placeholders you may use, copied exactly (they are replaced with real values when sent): ' . implode(', ', $placeholders) . ". Use no other placeholder, bracket or brace token.\n"
                : "Use no placeholders, brackets or braces.\n")
            . 'Never invent discounts, prices, dates, phone numbers or links that the instruction does not give.' . "\n"
            . ($currentMessage !== '' ? 'Current text, for reference: ' . mb_substr(strip_tags($currentMessage), 0, 600) . "\n" : '')
            . 'Instruction from the store admin: ' . mb_substr(trim($instruction) !== '' ? $instruction : 'Write a clear message for this template.', 0, 500) . "\n"
            . self::scope('writing the text of this ' . $channel . ' template') . "\n"
            . 'Otherwise answer with a JSON object only: {"title": "...", "message": "..."}';

        $draft = $this->templateCall($prompt, $channel, $placeholders);
        if ($channel === 'sms' && $draft['length'] > self::SMS_LIMIT) {
            // One retry asking for a shorter text; if it is still long the screen shows the count.
            $draft = $this->templateCall($prompt . "\nYour last answer was " . $draft['length'] . ' characters. Rewrite it in at most ' . (self::SMS_LIMIT - 10) . ' characters.', $channel, $placeholders);
        }
        return $draft;
    }

    private function templateCall(string $prompt, string $channel, array $placeholders): array
    {
        $data = $this->ai->json($prompt, 'template_writer_' . $channel);
        self::offTopic($data);
        $title = trim(strip_tags((string) ($data['title'] ?? '')));
        $message = (string) ($data['message'] ?? '');
        $message = $channel === 'email'
            ? trim(strip_tags($message, '<p><strong><em><ul><ol><li><br><b><i>'))
            : trim(strip_tags($message));
        $removed = [];
        [$title, $removed1] = self::keepPlaceholders($title, $placeholders);
        [$message, $removed2] = self::keepPlaceholders($message, $placeholders);
        $removed = array_values(array_unique(array_merge($removed1, $removed2)));
        $length = mb_strlen($message);
        return [
            'title' => mb_substr($title, 0, $channel === 'email' ? 191 : 100),
            'message' => $message,
            'removed' => $removed,
            'length' => $length,
            'over_limit' => $channel === 'sms' && $length > self::SMS_LIMIT,
        ];
    }

    /**
     * Removes placeholder-looking tokens ({{x}}, {x}, [x]) the template does not allow. Returns [text, removed tokens].
     */
    public static function keepPlaceholders(string $text, array $allowed): array
    {
        $removed = [];
        $text = preg_replace_callback('/\{\{\s*[\w.\-]+\s*\}\}|\{[\w.\-]+\}|\[[\w.\-]+\]/u', function ($m) use ($allowed, &$removed) {
            if (in_array($m[0], $allowed, true)) {
                return $m[0];
            }
            // "{{ name }}" with spaces: accept when the tight form is allowed.
            $tight = preg_replace('/\s+/', '', $m[0]);
            if (in_array($tight, $allowed, true)) {
                return $tight;
            }
            $removed[] = $m[0];
            return '';
        }, $text);
        return [trim(preg_replace('/[ \t]{2,}/', ' ', $text)), $removed];
    }

    // ----- promo codes -------------------------------------------------------------------------------------------------

    /**
     * Promo form values for a goal. Every number is clamped to what the form accepts; dates start today or later.
     * @return array form fields + 'audience' (who it is for) + 'reason' (why these values)
     */
    public function promo(string $goal, ?string $language): array
    {
        $today = now()->format('Y-m-d');
        $prompt = "You help an online store admin set up a promo code. Suggest sensible values for the goal below.\n"
            . self::store() . "\nToday is {$today}.\n"
            . 'Goal: ' . mb_substr(trim($goal), 0, 500) . "\n"
            . 'Write "message", "audience" and "reason" ONLY in ' . self::language($language) . ".\n"
            . self::scope('setting up a promo code for this store') . "\n"
            . "Otherwise answer with a JSON object only, with these keys:\n"
            . "promo_code: 4-15 characters, upper-case letters and digits only, memorable;\n"
            . "message: one line shown to customers (max 80 characters);\n"
            . "discount_type: \"percentage\" or \"amount\"; discount: number (percentage 1-90, or an amount);\n"
            . "max_discount_amount: number cap for percentage codes (0 for amount codes);\n"
            . "minimum_order_amount: number;\n"
            . "start_date and end_date: YYYY-MM-DD, start today or later, usually 7-30 days long;\n"
            . "user_limit_type: \"limited\" or \"unlimited\"; no_of_users: number of customers who may use it (0 when unlimited);\n"
            . "repeat_usage: 1 if one customer may use it more than once, else 0; no_of_repeat_usage: times per customer (0 when not allowed);\n"
            . "applicable_type: \"all\" or \"specific\" (specific when the goal targets a group of customers the admin must pick);\n"
            . "is_hidden: 1 when customers must type the code (not listed in offers), else 0;\n"
            . "audience: one sentence saying which customers this is for and how the admin can reach them;\n"
            . "reason: one or two sentences explaining the chosen values.";

        $d = $this->ai->json($prompt, 'promo_writer');
        self::offTopic($d);
        $num = fn ($v, $min, $max) => max($min, min($max, round((float) $v, 2)));
        $type = ($d['discount_type'] ?? '') === 'amount' ? 'amount' : 'percentage';
        $discount = $type === 'percentage' ? $num($d['discount'] ?? 10, 1, 90) : $num($d['discount'] ?? 50, 1, 1000000);
        $min = $num($d['minimum_order_amount'] ?? 0, 0, 10000000);
        if ($type === 'amount' && $min < $discount) {
            $min = $discount; // the form refuses an amount larger than the minimum order
        }
        $start = self::date($d['start_date'] ?? '', now());
        if ($start->lt(now()->startOfDay())) {
            $start = now()->startOfDay();
        }
        $end = self::date($d['end_date'] ?? '', $start->copy()->addDays(14));
        if ($end->lte($start)) {
            $end = $start->copy()->addDays(14);
        }
        $limited = ($d['user_limit_type'] ?? 'unlimited') === 'limited';
        $repeat = (int) ($d['repeat_usage'] ?? 0) === 1;
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($d['promo_code'] ?? '')));

        return [
            'promo_code' => mb_substr($code !== '' ? $code : 'SAVE' . (int) $discount, 0, 15),
            'message' => mb_substr(trim(strip_tags((string) ($d['message'] ?? ''))), 0, 120),
            'discount_type' => $type,
            'discount' => $discount,
            'max_discount_amount' => $type === 'percentage' ? $num($d['max_discount_amount'] ?? 0, 0, 10000000) : 0,
            'minimum_order_amount' => $min,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'applicable_type' => ($d['applicable_type'] ?? 'all') === 'specific' ? 'specific' : 'all',
            'user_limit_type' => $limited ? 'limited' : 'unlimited',
            'no_of_users' => $limited ? (int) $num($d['no_of_users'] ?? 100, 1, 1000000) : 0,
            'repeat_usage' => $repeat ? 1 : 0,
            'no_of_repeat_usage' => $repeat ? (int) $num($d['no_of_repeat_usage'] ?? 1, 1, 1000) : 0,
            'is_hidden' => (int) ($d['is_hidden'] ?? 0) === 1 ? 1 : 0,
            'audience' => mb_substr(trim(strip_tags((string) ($d['audience'] ?? ''))), 0, 300),
            'reason' => mb_substr(trim(strip_tags((string) ($d['reason'] ?? ''))), 0, 400),
        ];
    }

    private static function date($value, \Carbon\Carbon $fallback): \Carbon\Carbon
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? \Carbon\Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : $fallback->copy()->startOfDay();
        } catch (\Throwable $e) {
            return $fallback->copy()->startOfDay();
        }
    }

    // ----- products ----------------------------------------------------------------------------------------------------

    /**
     * @return array{description: string, meta_title: string, meta_description: string, meta_keywords: string, tags: array}
     */
    public function product(string $name, string $category, string $brand, string $notes, ?string $tone, ?string $language): array
    {
        $lang = self::language($language);
        $prompt = "You write product pages for an online store.\n" . self::store() . "\n"
            . 'Product name: ' . mb_substr($name, 0, 191) . "\n"
            . ($category !== '' ? 'Category: ' . mb_substr($category, 0, 120) . "\n" : '')
            . ($brand !== '' ? 'Brand: ' . mb_substr($brand, 0, 120) . "\n" : '')
            . ($notes !== '' ? 'Notes from the admin (facts to use, keywords, style): ' . mb_substr($notes, 0, 800) . "\n" : '')
            . 'Tone: ' . self::TONE_TEXT[self::tone($tone)] . ". Write ONLY in {$lang}.\n"
            . "Use only facts from the name, category, brand and notes; do not invent sizes, weights, ingredients, certifications, warranties or prices.\n"
            . self::scope('writing this product\'s description, SEO texts and tags') . "\n"
            . "Otherwise answer with a JSON object only:\n"
            . "description: HTML using only <p>, <strong>, <em>, <ul>, <li>: a short overview paragraph, a <strong>Key features</strong> list and a <strong>Why you will like it</strong> paragraph;\n"
            . "meta_title: max 60 characters; meta_description: max 155 characters; meta_keywords: 5-8 comma-separated keywords;\n"
            . 'tags: an array of 3-6 short search tags (1-3 words each).';

        $d = $this->ai->json($prompt, 'product_writer');
        self::offTopic($d);
        $tags = array_values(array_unique(array_filter(array_map(
            fn ($t) => mb_substr(trim(strip_tags((string) $t)), 0, 40),
            is_array($d['tags'] ?? null) ? $d['tags'] : explode(',', (string) ($d['tags'] ?? ''))
        ))));
        return [
            'description' => trim(strip_tags((string) ($d['description'] ?? ''), '<p><strong><em><ul><ol><li><br><b><i>')),
            'meta_title' => mb_substr(trim(strip_tags((string) ($d['meta_title'] ?? ''))), 0, 70),
            'meta_description' => mb_substr(trim(strip_tags((string) ($d['meta_description'] ?? ''))), 0, 170),
            'meta_keywords' => mb_substr(trim(strip_tags((string) ($d['meta_keywords'] ?? ''))), 0, 255),
            'tags' => array_slice($tags, 0, 6),
        ];
    }
}
