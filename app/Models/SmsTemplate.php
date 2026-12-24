<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsTemplate extends Model
{
    use HasFactory;
    // Specify the table if it's different from the default plural form
    protected $table = 'sms_templates';

    // Specify the fields that are mass assignable
    protected $fillable = [
        'title',
        'message',
        'type',
        'gateway_template_ids',
    ];

    /** Per-gateway DLT / Flow template id, e.g. {"msg91": "6650…", "fast2sms": "1707…"} (SMS Templates). */
    protected $casts = ['gateway_template_ids' => 'array'];

    /** Values every order SMS gets (CommonHelper::orderSmsParts). */
    private const ORDER_VARIABLES = ['[Customer Name]', '[Order ID]', '[Product Name]', '[Support Contact]', '[Store Name]'];

    /** Values a template type has that are not the order ones. [Store Name] is the app name everywhere. */
    private const VARIABLES = [
        'customer_otp' => ['[OTP]', '[Store Name]'],
        'cart_reminder' => ['[Customer Name]', '[Product Name]', '[Item Count]', '[Seller Name]', '[Store Name]'],
        'back_in_stock' => ['[Customer Name]', '[Product Name]', '[Variant]', '[Price]', '[Store Name]'],
        'price_drop' => ['[Customer Name]', '[Product Name]', '[Variant]', '[Price]', '[Old Price]', '[Store Name]'],
        'customer_order_reject_return_request' => [...self::ORDER_VARIABLES, '[Reason]'],
        'cashback_credited' => ['[Customer Name]', '[Order ID]', '[Amount]', '[Store Name]'],
        'cashback_redeemed' => ['[Customer Name]', '[Order ID]', '[Amount]', '[Store Name]'],
        'reel_disabled' => ['[Seller Name]', '[Reel Title]', '[Store Name]', '[Reason]'],
        'reel_deleted' => ['[Seller Name]', '[Reel Title]', '[Store Name]', '[Reason]'],
    ];

    /**
     * The [Placeholder] variables the code fills for a template type (shown and click-to-insert on SMS Templates, like the
     * notification templates' placeholders). Order templates (customer_*) get the order values; any other type gets the
     * [tokens] already in its message.
     */
    public static function variablesFor(string $type, string $message = ''): array
    {
        if (isset(self::VARIABLES[$type])) {
            return self::VARIABLES[$type];
        }
        if (str_starts_with($type, 'customer_')) {
            return self::ORDER_VARIABLES;
        }
        preg_match_all('/\[[^\]]+\]/', $message, $m);
        return array_values(array_unique($m[0]));
    }
}