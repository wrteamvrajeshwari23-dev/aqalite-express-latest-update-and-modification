<?php

/*
| Per-form server checks used by App\Http\Middleware\PanelWriteGuard, keyed by the API path without "api/".
| Everything the field NAME already tells (email, mobile, link, slug, colour, amounts, min/max, from/to, passwords,
| repeated rows, real images) is checked for every form by the guard itself; this file only adds what cannot be
| read from the name: which fields a form requires, which values must be unique, and a few extra Laravel rules.
|
|   'required'    => [field => label]
|   'required_if' => [field => [label, [other_field => [values]]]]
|   'unique'      => [[field, table, column, label, module (scope to X-Module-Id), scope [column => request key],
|                      ignore (request key with the id being edited), sub (key inside a translations array)]]
|   'rules'       => Laravel rules, 'labels' => readable names for them, 'messages' => language keys (translated by the guard)
*/

$brand = ['unique' => [['field' => 'name', 'table' => 'brands', 'column' => 'name', 'label' => 'brand', 'module' => true]]];
$attribute = ['unique' => [['field' => 'translations', 'sub' => 'name', 'table' => 'attributes', 'column' => 'name', 'label' => 'attribute', 'module' => true]]];
$promo = [
    'required' => ['discount' => 'discount'],
    'unique' => [['field' => 'promo_code', 'table' => 'promo_codes', 'column' => 'promo_code', 'label' => 'promo code', 'module' => true]],
    'rules' => ['promo_code' => ['nullable', 'regex:/^[A-Za-z0-9_-]+$/', 'max:50']],
    'labels' => ['promo_code' => 'promo code'],
    'messages' => ['promo_code.regex' => 'the_promo_code_may_only_contain_letters_numbers_dash_underscore'],
];
$customField = ['unique' => [['field' => 'translations', 'sub' => 'name', 'table' => 'custom_fields', 'column' => 'name', 'label' => 'field name', 'module' => true, 'scope' => ['module' => 'module']]]];
$emailTemplate = ['unique' => [['field' => 'type', 'table' => 'email_templates', 'column' => 'type', 'label' => 'template type']]];
$blogCategory = ['unique' => [['field' => 'translations', 'sub' => 'name', 'table' => 'blog_categories', 'column' => 'name', 'label' => 'blog category', 'module' => true]]];
$faq = [
    'required' => ['question' => 'question', 'answer' => 'answer'],
    'unique' => [['field' => 'question', 'table' => 'faqs', 'column' => 'question', 'label' => 'question']],
];
$country = ['unique' => [['field' => 'translations', 'sub' => 'name', 'table' => 'countries', 'column' => 'name', 'label' => 'country']]];
$city = ['unique' => [['field' => 'name', 'table' => 'cities', 'column' => 'name', 'label' => 'city', 'scope' => ['state' => 'state']]]];
$systemUser = ['unique' => [['field' => 'username', 'table' => 'admins', 'column' => 'username', 'label' => 'username']]];
$seller = ['unique' => [['field' => 'mobile', 'table' => 'sellers', 'column' => 'mobile', 'label' => 'mobile number']]];
$rider = ['unique' => [['field' => 'mobile', 'table' => 'delivery_boys', 'column' => 'mobile', 'label' => 'mobile number']]];
$language = ['required' => ['display_name' => 'display name']];
$bulk = ['required' => ['file' => 'file']];
$salary = ['required' => ['amount' => 'salary']];
$timeSlot = [
    'rules' => ['last_order_time' => 'nullable|date_format:H:i,H:i:s|before_or_equal:from_time'],
    'labels' => ['last_order_time' => 'last order time', 'from_time' => 'from time'],
    'messages' => ['last_order_time.before_or_equal' => 'the_last_order_time_must_be_at_or_before_the_slot_start'],
];

// Invoice & delivery receipt settings (admin defaults, one seller's copy from the admin side, the seller's own copy).
$invoiceSettings = [
    'rules' => [
        'invoice_paper_size' => 'nullable|in:a4,a5,letter,thermal_80,thermal_58,custom',
        'receipt_default_size' => 'nullable|in:a4,a5,label,thermal_80,thermal_58',
        'invoice_custom_width' => 'nullable|numeric|min:40|max:400',
        'invoice_custom_height' => 'nullable|numeric|min:50|max:1200',
        'invoice_font_size' => 'nullable|numeric|min:6|max:20',
        'receipt_font_size' => 'nullable|numeric|min:6|max:20',
        'invoice_logo_height' => 'nullable|numeric|min:10|max:120',
        'receipt_logo_height' => 'nullable|numeric|min:10|max:120',
        'invoice_print_logo' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:2048',
        'invoice_signature' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:2048',
        'receipt_logo' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:2048',
    ],
    'labels' => [
        'invoice_paper_size' => 'paper size', 'receipt_default_size' => 'paper size',
        'invoice_custom_width' => 'paper width', 'invoice_custom_height' => 'paper height',
        'invoice_font_size' => 'font size', 'receipt_font_size' => 'font size',
        'invoice_logo_height' => 'logo height', 'receipt_logo_height' => 'logo height',
        'invoice_print_logo' => 'invoice logo', 'invoice_signature' => 'signature image', 'receipt_logo' => 'receipt logo',
    ],
];

return [
    'products/brands/save' => $brand,
    'products/brands/update' => $brand,
    'seller/brands/save' => $brand,
    'seller/brands/update' => $brand,

    'products/attributes/save' => $attribute,
    'products/attributes/update' => $attribute,

    'promo_code/save' => $promo,
    'promo_code/update' => $promo,

    'custom_fields/save' => $customField,
    'custom_fields/update' => $customField,

    'email_templates/save' => $emailTemplate + ['required' => ['type' => 'type', 'title' => 'title', 'message' => 'message']],
    'email_templates/update' => $emailTemplate,

    'blog_categories/save' => $blogCategory,
    'blog_categories/update' => $blogCategory,
    'blogs/save' => [
        'required' => ['image' => 'image'],
        'unique' => [['field' => 'translations', 'sub' => 'title', 'table' => 'blogs', 'column' => 'title', 'label' => 'blog title', 'module' => true]],
    ],

    'faqs/save' => $faq,
    'faqs/update' => $faq,
    'subscription_faqs/save' => [
        'unique' => [['field' => 'translations', 'sub' => 'question', 'table' => 'subscription_faqs', 'column' => 'question', 'label' => 'question']],
    ],

    'home_layouts/save' => ['unique' => [['field' => 'name', 'table' => 'home_layouts', 'column' => 'name', 'label' => 'page name', 'module' => true]]],
    'page_layouts/save' => ['unique' => [['field' => 'name', 'table' => 'page_layouts', 'column' => 'name', 'label' => 'page name', 'module' => true]]],

    'countries/save' => $country,
    'countries/update' => $country,
    'cities/save' => $city,
    'cities/update' => $city,

    'system_users/save' => $systemUser,
    'system_users/update' => $systemUser,
    'sellers/save' => $seller,
    'sellers/update' => $seller,
    'delivery_boys/save' => $rider,
    'delivery_boys/update' => $rider,

    'languages/save' => $language,
    'languages/update' => $language,

    'notifications/save' => ['required' => ['title' => 'title', 'message' => 'message']],
    'emails/save' => ['required' => ['type' => 'type', 'title' => 'title', 'message' => 'message']],

    'return_requests/update' => ['required_if' => ['remark' => ['remark (reason for rejecting)', ['status' => [3]]]]],
    // Rejecting a registered delivery boy (status 2) needs the reason.
    'delivery_boys/update-status' => ['required_if' => ['remark' => ['reason for rejection', ['status' => [2]]]]],
    // Rejecting a seller request needs a reason (stored as sellers.remark and shown to the seller).
    'sellers/update_status' => [
        'required_if' => ['remark' => ['reason for rejection', ['status' => [2]]]],
        'rules' => ['remark' => ['nullable', 'string', 'max:500']],
        'labels' => ['remark' => 'reason'],
    ],

    'products/bulk_upload' => $bulk,
    'products/bulk_update' => $bulk,
    'seller/products/bulk_upload' => $bulk,
    'seller/products/bulk_update' => $bulk,

    'delivery_boy_salary/add' => $salary,
    'delivery_boy_salary/update' => $salary,
    'delivery_boys/salary/add' => $salary,
    'delivery_boys/salary/update' => $salary,

    // Time slots: orders for a slot close at or before it starts (To Time > From Time is a generic rule).
    'delivery_settings/save' => $timeSlot,
    'delivery_settings/update' => $timeSlot,

    'module_delivery_settings/save' => [
        'rules' => ['max_rounds' => 'nullable|integer|min:1|max:20', 'total_wait_cap_seconds' => 'nullable|integer|gte:response_timeout_seconds'],
        'labels' => ['max_rounds' => 'max rounds', 'total_wait_cap_seconds' => 'total wait cap', 'response_timeout_seconds' => 'response timeout'],
    ],
    'store_settings/save_cart_setting' => [
        'rules' => ['max_cart_items_count' => 'nullable|integer|min:1|max:1000'],
        'labels' => ['max_cart_items_count' => 'maximum items allowed in cart'],
    ],
    'store_settings/invoice_settings/save' => $invoiceSettings,
    'sellers/invoice_settings/update' => $invoiceSettings + ['required' => ['seller_id' => 'seller']],
    'seller/invoice_settings/save' => $invoiceSettings,
    'store_settings/save_smtp_mail_setting' => [
        'rules' => ['smtp_from_mail' => ['nullable', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/'], 'smtp_reply_to' => ['nullable', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/'], 'smtp_port' => 'nullable|integer|between:1,65535'],
        'labels' => ['smtp_from_mail' => 'from email ID', 'smtp_reply_to' => 'reply-to email', 'smtp_port' => 'SMTP port'],
        'messages' => ['smtp_from_mail.regex' => 'the_from_email_id_must_be_a_valid_email_address', 'smtp_reply_to.regex' => 'the_reply_to_email_must_be_a_valid_email_address'],
    ],
];
