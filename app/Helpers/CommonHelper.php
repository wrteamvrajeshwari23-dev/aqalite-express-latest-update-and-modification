<?php

namespace App\Helpers;

use App\Jobs\SendEmailJob;
use App\Models\Admin;
use App\Models\AdminToken;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\City;
use App\Models\DeliveryBoy;
use App\Models\Favorite;
use App\Models\FundTransfer;
use App\Models\MailSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\OrderStatusList;
use App\Models\Product;
use App\Models\ProductImages;
use App\Models\ProductVariant;
use App\Models\RecentlyVisitedProduct;
use App\Models\PromoCode;
use App\Models\ReturnRequest;
use App\Models\ReturnStatusList;
use App\Services\LanguageService;
use App\Models\Seller;
use App\Models\Setting;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\UserToken;
use App\Models\UserSubscription;
use App\Models\WalletTransaction;
use App\Models\SellerWalletTransaction;
use App\Models\AdminCommissionTransaction;
use App\Models\SmsTemplate;
use App\Helpers\TwilioHelper;
use DateTime;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Response;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Illuminate\Validation\Rule;
use App\Models\RatingImages;
use App\Models\ProductRating;
use Carbon\Carbon;
use App\Notifications\OrderNotification;
use App\Models\CartNotification;
use App\Models\NotificationTemplate;
use App\Models\NotificationTemplateTranslation;
use Illuminate\Support\Facades\Config;
use App\Mail\LowStockMail;
use App\Models\Language;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class CommonHelper
{

    public static function fixAdminImagePaths($html)
    {
        if (!$html) return $html;

        $baseUrl = rtrim(url('/'), '/');

        return preg_replace_callback(
            '/<img[^>]+src=["\']([^"\']+)["\']/i',
            function ($matches) use ($baseUrl) {

                $fullTag = $matches[0];
                $src = $matches[1];

                // Skip base64
                if (preg_match('#^data:#i', $src)) {
                    return $fullTag;
                }

                // Find storage/
                $pos = strpos($src, 'storage/');
                if ($pos !== false) {
                    $cleanPath = substr($src, $pos);
                    $newSrc = $baseUrl . '/' . ltrim($cleanPath, '/');

                    // Carefully replace the exact src attribute to avoid partial match issues
                    return str_replace(['src="' . $src . '"', "src='" . $src . "'"], 'src="' . $newSrc . '"', $fullTag);
                }

                return $fullTag;
            },
            $html
        );
    }
    public static function fixDescriptionImageUrls($html)
    {
        if (!$html) return $html;

        //  IMPORTANT: Skip for admin panel
        if (request()->is('admin/*')) {
            return $html;
        }

        $baseUrl = request()->getSchemeAndHttpHost();

        return preg_replace_callback(
            '/<img[^>]+src=["\']([^"\']+)["\']/i',
            function ($matches) use ($baseUrl) {

                $fullTag = $matches[0];
                $src = $matches[1];

                // 1. Base64 → keep
                if (preg_match('#^data:#i', $src)) {
                    return $fullTag;
                }

                // 2. If contains "storage/"
                $storagePos = strpos($src, 'storage/');
                if ($storagePos !== false) {

                    $cleanPath = substr($src, $storagePos);
                    $newSrc = rtrim($baseUrl, '/') . '/' . ltrim($cleanPath, '/');

                    return str_replace($matches[1], $newSrc, $fullTag);
                }

                // 3. Relative path fallback
                if (!preg_match('#^https?://#i', $src)) {

                    $cleanPath = ltrim(preg_replace('#^(\.\./|\./)+#', '', $src), '/');
                    $newSrc = rtrim($baseUrl, '/') . '/storage/' . $cleanPath;

                    return str_replace($matches[1], $newSrc, $fullTag);
                }

                // 4. External URL → keep
                return $fullTag;
            },
            $html
        );
    }
    /** True when any text inside the data starts with a script-carrying scheme (javascript:, vbscript:, data:). */
    public static function containsUnsafeUrl($data): bool
    {
        if (is_array($data)) {
            foreach ($data as $value) {
                if (self::containsUnsafeUrl($value)) {
                    return true;
                }
            }
            return false;
        }
        if (!is_string($data)) {
            return false;
        }
        // Look at the value the way a browser reads a link: entities and percent-escapes decoded, and the control
        // characters and spaces a browser ignores inside a scheme removed ("java&#9;script:", "&#106;avascript:").
        $value = $data;
        for ($i = 0; $i < 3; $i++) {
            // A browser also decodes a numeric reference with no closing ";" ("&#106avascript:"), PHP does not.
            $numeric = preg_replace_callback('/&#(x[0-9a-f]+|[0-9]+);?/i', function ($m) {
                $code = strtolower($m[1][0]) === 'x' ? hexdec(substr($m[1], 1)) : (int) $m[1];
                return ($code > 0 && $code <= 0x10FFFF) ? mb_chr($code, 'UTF-8') : '';
            }, $value) ?? $value;
            $decoded = rawurldecode(html_entity_decode($numeric, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($decoded === $value) {
                break;
            }
            $value = $decoded;
        }
        $value = preg_replace('/[\x00-\x20\x7f\xc2\xa0]+/', '', $value) ?? $value;
        return (bool) preg_match('/^(javascript|vbscript|data):/i', $value);
    }

    /**
     * The record id from a panel field that carries a record: a JSON string ({"id":5,...}), an array, or a plain number.
     * Anything else gives null (json_decode on an array used to throw and answer 500).
     */
    public static function entityIdFromInput($raw): ?int
    {
        $data = null;
        if (is_array($raw)) {
            $data = $raw;
        } elseif (is_string($raw)) {
            $data = json_decode($raw, true);
            if (!is_array($data) && ctype_digit(trim($raw))) {
                $data = ['id' => trim($raw)];
            }
        }
        $id = is_array($data) ? ($data['id'] ?? null) : null;

        return (is_numeric($id) && (int) $id > 0) ? (int) $id : null;
    }

    /**
     * How many minor units one major unit of this currency has, as card gateways (Stripe, Razorpay) count them:
     * 0-decimal currencies (JPY, KRW, ...) are 1, 3-decimal ones (KWD, BHD, ...) are 1000, everything else 100.
     */
    public static function currencyMinorUnit(?string $currency): int
    {
        $currency = strtoupper(trim((string) $currency));
        if (in_array($currency, ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true)) {
            return 1;
        }
        if (in_array($currency, ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'], true)) {
            return 1000;
        }
        return 100;
    }

    /** An amount in the currency's minor units, as a whole number (3-decimal currencies are rounded to 10, as Stripe requires). */
    public static function toMinorUnits($amount, ?string $currency): int
    {
        $unit = self::currencyMinorUnit($currency);
        $minor = (int) round((float) $amount * $unit);
        return $unit === 1000 ? (int) (round($minor / 10) * 10) : $minor;
    }

    /** A gateway's minor-unit amount back as a normal amount. */
    public static function fromMinorUnits($minor, ?string $currency): float
    {
        return round((float) $minor / self::currencyMinorUnit($currency), 3);
    }

    /**
     * A new delivery OTP for an order (the old one may have been guessed at or lost). The riders' wrong-code
     * counters for this order are cleared so the rider can try the new code. Returns the new code, 0 when the store
     * does not use delivery OTPs.
     */
    public static function regenerateDeliveryOtp(\App\Models\Order $order): int
    {
        if (\App\Models\Setting::get_value('generate_otp') != 1) {
            return 0;
        }
        $otp = random_int(100000, 999999);
        $order->otp = $otp;
        $order->save();
        $riders = \App\Models\OrderItem::where('order_id', $order->id)->pluck('delivery_boy_id')->all();
        $riders[] = (int) ($order->delivery_boy_id ?? 0);
        foreach (array_unique(array_filter($riders)) as $riderId) {
            // delivery_boy_id is a delivery_boys.id; the limiter key uses the rider's login (admin) id.
            $adminId = \App\Models\DeliveryBoy::where('id', $riderId)->value('admin_id');
            foreach (array_filter([$riderId, $adminId]) as $id) {
                \Illuminate\Support\Facades\RateLimiter::clear('delivery_otp:' . $order->id . ':' . $id);
            }
        }
        return $otp;
    }

    /**
     * Cash the customer still owes on a COD order after one item (not the last) is cancelled: what was owed before,
     * minus the cash part of the cancelled item (its price, less its share of the promo discount, plus its share of the
     * refundable charges, less the wallet money already paid for it). The old recomputation started from the remaining
     * items again and forgot the wallet, the promo and the delivery charge, so the rider was booked the wrong cash.
     */
    public static function codCashDueAfterItemCancel($order, $orderItem, float $walletRefund, float $refundableChargesTotal): float
    {
        $all = (float) \App\Models\OrderItem::where('order_id', $order->id)->sum('sub_total');
        $share = $all > 0 ? ((float) $orderItem->sub_total / $all) : 0;
        $itemCash = (float) $orderItem->sub_total
            - ((float) ($order->promo_discount ?? 0)) * $share
            + $refundableChargesTotal * $share
            - $walletRefund;

        return max(0.0, round((float) $order->remaining_final - max(0.0, $itemCash), 2));
    }

    /**
     * Sign a user out everywhere after a password change. Passport's tokens() is scoped to the user's own
     * provider (customer or admin), so a customer id never touches an admin's tokens or the reverse.
     * Pass $keepCurrent = true to leave the token of the request in use (the user who just changed it).
     */
    public static function revokeUserTokens($user, bool $keepCurrent = false): void
    {
        if (!$user || !method_exists($user, 'tokens')) {
            return;
        }
        $keepId = ($keepCurrent && method_exists($user, 'token') && $user->token()) ? $user->token()->id : null;
        $query = $user->tokens();
        if ($keepId) {
            $query->where('id', '!=', $keepId);
        }
        $query->get()->each->revoke();
    }

    /**
     * One CSV cell as safe text: a text that starts with = + - @ tab or carriage return is read as a formula by a
     * spreadsheet, so it gets a leading quote. Plain numbers (a negative amount) are left alone.
     */
    public static function csvSafe($value)
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }
        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    /**
     * Escape a user search term for a SQL LIKE pattern, so %, _ and \ match themselves instead of acting as
     * wildcards. Use: ->where('col', 'like', '%' . CommonHelper::escapeLike($search) . '%').
     */
    public static function escapeLike($value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $value);
    }

    /**
     * Customer sign-in and OTP answers the apps match by KEY, not by text ("invalid_password", "invalid_or_expired_otp", ...).
     * Release 4.0.3 had no translation for them, so `__()` returned the key; later language files added the English /
     * Arabic ... text, and the apps then showed "User not registered" for a wrong password and sent Google / phone users to
     * sign-up. On the customer API (`customer/*`) these keys are sent as they are, whatever the language files contain.
     * Panel and other routes still get the translated text.
     */
    public const RAW_KEY_MESSAGES = [
        // sign-in
        'invalid_password', 'user_does_not_exist', 'user_not_exist', 'email_not_verified', 'user_exist_password_blank',
        'user_deactivated', 'user_exist_with_google', 'user_exist_with_apple', 'user_exist_with_phone', 'user_exist_with_email',
        'user_already_exist', 'user_not_found', 'email_is_not_registered', 'email_has_already_taken', 'mobile_number_has_already_taken',
        // codes (verify_user / send_sms / verify_email / forgot_password / login with OTP)
        'invalid_or_expired_otp', 'too_many_otp_attempts', 'too_many_attempts_try_again_later', 'invalid_verification_code',
        'otp_sent_successfully', 'otp_is_valid_user_found', 'otp_valid_but_user_not_found', 'sms_gateway_error',
        'verification_mail_sent_successfully', 'failed_to_send_verification_email', 'please_wait_a_minute_before_requesting_a_new_code',
    ];

    /** The message of a response: the key itself for RAW_KEY_MESSAGES on the customer API, else the translation. */
    public static function messageText($messageKey)
    {
        if (is_string($messageKey) && $messageKey === 'invalid_password') {
            return __('incorrect_password_try_again');
        }
        return __($messageKey);
    }

    /**
     * Customer API contract: `message` is the readable translated sentence, `error_code` is the stable key
     * ("invalid_password", "user_not_exist", "too_many_attempts_try_again_later", ...). Apps match on `error_code`.
     * Sent on every failure of `customer/*`: free text gets "validation_error" or "something_went_wrong". Null elsewhere.
     */
    public static function errorCodeFor($messageKey): ?string
    {
        if (!request()->is('customer/*')) {
            return null;
        }
        if (is_string($messageKey) && preg_match('/^[a-z0-9_]+$/', $messageKey)) {
            return $messageKey;
        }
        // Free text: an internal error (shown as a generic message) or a validation sentence.
        return \App\Support\DatabaseErrorMessage::isInternal($messageKey) ? 'something_went_wrong' : 'validation_error';
    }

    public static function responseError($messageKey)
    {
        if ($messageKey === 'unauthorized_access_2') {
            \App\Support\AccessDenialLog::write();
        }
        self::resolveResponseLanguage();
        $body = ['status' => 0, 'message' => self::hideInternalError($messageKey)];
        if ($code = self::errorCodeFor($messageKey)) {
            $body['error_code'] = $code;
        }
        return Response::json($body);
    }

    // Many catch blocks pass $e->getMessage() straight to responseError(). DB/framework exceptions
    // carry raw SQL, table names or file paths - log those server-side and send a generic message.
    private static function hideInternalError($messageKey)
    {
        // A database error becomes a field message ("The name may not be greater than 191 characters.") instead of
        // a generic one; anything else internal still becomes "Something went wrong" (App\Support\DatabaseErrorMessage).
        if (\App\Support\DatabaseErrorMessage::isInternal($messageKey)) {
            return \App\Support\DatabaseErrorMessage::friendly($messageKey);
        }
        return self::messageText($messageKey);
    }

    /** An unexpected exception: the detail goes to the log, the caller only sees a generic message. */
    public static function responseException(\Throwable $e, string $context = '')
    {
        Log::error(($context !== '' ? $context . ': ' : '') . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        return self::responseError('something_went_wrong');
    }

    public static function responseErrorWithData($messageKey, $data)
    {
        self::resolveResponseLanguage();
        $body = ['status' => 0, 'message' => self::messageText($messageKey), 'data' => $data];
        if ($code = self::errorCodeFor($messageKey)) {
            $body['error_code'] = $code;
        }
        return Response::json($body);
    }

    public static function responseSuccess($messageKey)
    {
        self::resolveResponseLanguage();
        return Response::json([
            'status'  => 1,
            'message' => self::messageText($messageKey),
        ]);
    }

    public static function responseWithData($data, $total = null)
    {
        self::resolveResponseLanguage();
        $total = $total ?? 1;

        return Response::json([
            'status'  => 1,
            'message' => __('success'),
            'total'   => $total,
            'data'    => $data,
        ]);
    }

    public static function responseSuccessWithData($messageKey, $data)
    {
        self::resolveResponseLanguage();
        return Response::json([
            'status'  => 1,
            'message' => self::messageText($messageKey),
            'data'    => $data,
        ]);
    }

    /**
     * Resolve response language based on Content-Language header and available lang files.
     * - If header Content-Language matches a folder in resources/lang or a {code}.json file, use that.
     * - Otherwise fall back to current app locale.
     */
    public static function resolveResponseLanguage(): void
    {
        // Default: current app locale
        $default = App::getLocale();

        if (!app()->has('request') || !request()) {
            App::setLocale($default);
            return;
        }

        $header = request()->header('Content-Language');
        if (!$header) {
            App::setLocale($default);
            return;
        }

        $code = trim(strtolower($header));
        // A language code is a short tag: anything else (a path, "..", a slash) is never joined to a file path.
        if ($code === '' || !preg_match('/^[a-z]{2,3}([_-][a-z0-9]{2,8})?$/', $code)) {
            App::setLocale($default);
            return;
        }

        $langDir  = resource_path('lang/' . $code);
        $langJson = resource_path('lang/' . $code . '.json');

        if (File::isDirectory($langDir) || File::exists($langJson)) {
            App::setLocale($code);
            return;
        }

        App::setLocale($default);
        return;
    }

    public static function getColumnComment($tableName, $columnName)
    {
        $databaseName = DB::connection()->getDatabaseName();
        $comments = DB::select("SELECT COLUMN_COMMENT FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$databaseName' AND TABLE_NAME = '$tableName' AND COLUMN_NAME = '$columnName'");
        return $comments[0]->COLUMN_COMMENT;
    }

    public static function slugify($text, $table = 'products', $field = 'slug', $key = NULL, $value = NULL)
    {
        // replace non letter or digits by -
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);

        $text = trim($text, '-');

        // remove duplicate -
        $text = preg_replace('~-+~', '-', $text);

        // lowercase
        $slug = strtolower($text);

        if (empty($slug)) {
            return 'n-a';
        }
        $total = DB::select(DB::raw("SELECT COUNT(id) AS total_slugs FROM $table WHERE $field  LIKE '$slug%'"));

        return ($total[0]->total_slugs > 0) ? ($slug . '-' . $total[0]->total_slugs) : $slug;
    }

    public static function getTimezoneOptions()
    {
        $list = DateTimeZone::listAbbreviations();
        $idents = DateTimeZone::listIdentifiers();

        $data = $offset = $added = array();
        foreach ($list as $abbr => $info) {
            foreach ($info as $zone) {
                if (
                    !empty($zone['timezone_id'])
                    and
                    !in_array($zone['timezone_id'], $added)
                    and
                    in_array($zone['timezone_id'], $idents)
                ) {
                    $z = new DateTimeZone($zone['timezone_id']);
                    $c = new DateTime('', $z);
                    $zone['time'] = $c->format('H:i a');
                    $offset[] = $zone['offset'] = $z->getOffset($c);
                    $data[] = $zone;
                    $added[] = $zone['timezone_id'];
                }
            }
        }
        array_multisort($offset, SORT_ASC, $data);
        $i = 0;
        $temp = array();
        foreach ($data as $key => $row) {
            $temp[0] = $row['time'];
            $temp[1] = self::formatOffset($row['offset']);
            $temp[2] = $row['timezone_id'];
            $options[$i++] = $temp;
        }
        return $options;
    }

    public static function formatOffset($offset)
    {
        $hours = $offset / 3600;
        $remainder = $offset % 3600;
        $sign = $hours > 0 ? '+' : '-';
        $hour = (int)abs($hours);
        $minutes = (int)abs($remainder / 60);

        if ($hour == 0 and $minutes == 0) {
            $sign = ' ';
        }
        return $sign . str_pad($hour, 2, '0', STR_PAD_LEFT) . ':' . str_pad($minutes, 2, '0');
    }

    public static function convertSettingsInArray($settings): array
    {
        $imageArray = array("play_store_logo", "ios_store_logo", "favicon", "web_logo", "loading", "logo", "popup_image", "placeholder_image");
        $data = array();
        foreach ($settings as $setting) {
            if (in_array($setting->variable, $imageArray)) {
                $data[$setting->variable] = self::getImage($setting->value);
            } else {
                $data[$setting->variable] = $setting->value;
            }
        }
        return $data;
    }

    public static function getSettings($variables)
    {
        $settings = Setting::whereIn('variable', $variables)->get();
        $settingsArray = self::convertSettingsInArray($settings);

        // Set default values if not present
        $defaults = [
            'currency' => '₹',
            'currency_code' => 'INR',
            'decimal_point' => 2,
        ];

        // Ensure all requested variables exist in the response, default to empty string if not set
        foreach ($variables as $variable) {
            if (!isset($defaults[$variable])) {
                $defaults[$variable] = "";
            }
        }

        return array_merge($defaults, $settingsArray);
    }

    public static function getDefaultCity()
    {
        $default_city_id = Setting::get_value('default_city_id');
        return City::select('id', 'name', 'state', 'formatted_address', 'latitude', 'longitude')->where('id', $default_city_id)->first();
    }


    private static ?string $cachedDateFormat = null;
    private static ?string $cachedTimeFormat = null;

    public static function getDateFormat(): string
    {
        if (self::$cachedDateFormat === null) {
            $format = Setting::get_value('date_format');
            self::$cachedDateFormat = !empty($format) ? $format : 'd-m-Y';
        }
        return self::$cachedDateFormat;
    }

    public static function getTimeFormat(): string
    {
        if (self::$cachedTimeFormat === null) {
            $format = Setting::get_value('time_format');
            self::$cachedTimeFormat = !empty($format) ? $format : 'h:i A';
        }
        return self::$cachedTimeFormat;
    }

    public static function formatDate($date): string
    {
        if (empty($date)) {
            return '';
        }
        try {
            $carbon = Carbon::parse($date);
            $tz = config('app.timezone', 'UTC');
            $carbon = $carbon->setTimezone($tz);
            return $carbon->format(self::getDateFormat());
        } catch (\Exception $e) {
            return '';
        }
    }
    public static function formatTime($time): string
    {
        if (empty($time)) {
            return '';
        }
        try {
            $carbon = Carbon::parse($time);
            $tz = config('app.timezone', 'UTC');
            $carbon = $carbon->setTimezone($tz);
            return $carbon->format(self::getTimeFormat());
        } catch (\Exception $e) {
            return '';
        }
    }

    public static function formatDateTime($date): string
    {
        if (empty($date)) {
            return '';
        }
        try {
            $carbon = Carbon::parse($date);
            $tz = config('app.timezone', 'UTC');
            $carbon = $carbon->setTimezone($tz);
            $dateFormat = self::getDateFormat();
            $timeFormat = self::getTimeFormat();
            return $carbon->format($dateFormat . ' ' . $timeFormat);
        } catch (\Exception $e) {
            return '';
        }
    }

    public static function getDeliveryBoyBonusSettings(): array
    {
        $variablesArray = array("delivery_boy_bonus_settings", "delivery_boy_bonus_type", "delivery_boy_bonus_percentage", "delivery_boy_bonus_min_amount", "delivery_boy_bonus_max_amount");
        $bonus =  self::getSettings($variablesArray);
        $bonus['delivery_boy_bonus_settings'] = intval($bonus['delivery_boy_bonus_settings']);
        $bonus['delivery_boy_bonus_type'] = intval($bonus['delivery_boy_bonus_type']);
        $bonus['delivery_boy_bonus_percentage'] = floatval($bonus['delivery_boy_bonus_percentage']);
        $bonus['delivery_boy_bonus_min_amount'] = floatval($bonus['delivery_boy_bonus_min_amount']);
        $bonus['delivery_boy_bonus_max_amount'] = floatval($bonus['delivery_boy_bonus_max_amount']);
        return $bonus;
    }

    public static function getMainCategories($request)
    {
        $query = Category::orderBy('id', 'DESC')
            ->where(['parent_id' => 0, 'status' => 1]);

        if (isset($request->search) && !empty($request->search)) {
            $searchTerm = $request->search;
            $query->where('name', 'LIKE', '%' . $searchTerm . '%');
        }

        $useContentLanguage = $request
            && $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';

        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }

        $query->with('translations');

        $categories = $query->get();

        if ($useContentLanguage && $categories->isNotEmpty()) {
            $langId = app(LanguageService::class)->getCurrentId();

            // Read translatable fields from the model, same pattern as CountryApiController
            $translatableFields = (function () {
                return $this->getTranslatableAttributes();
            })->call($categories->first() ?? new Category());

            $categories = $categories->map(function ($category) use ($langId, $translatableFields) {
                $translation = $category->getRelation('translations')
                    ->where('language_id', $langId)
                    ->first();

                $transData = ['language_id' => $langId];
                foreach ($translatableFields as $field) {
                    // If translation value exists, use it; otherwise use base-table value
                    $transData[$field] = ($translation && isset($translation->$field) && $translation->$field !== '')
                        ? $translation->$field
                        : ($category->getAttributeValue($field) ?? '');
                }

                $categoryArray = $category->toArray();
                $categoryArray['translations'] = $transData;

                // Hide internal flags and nested active children completely on parent
                unset(
                    $categoryArray['has_child'],
                    $categoryArray['has_active_child'],
                    $categoryArray['cat_active_childs']
                );

                return $categoryArray;
            });
        } else {
            // When not using Content-Language, keep original model collection but hide internals
            $categories = $categories->makeHidden(['has_child', 'has_active_child', 'cat_active_childs']);
        }

        return $categories;
    }

    public static function categoryTree($parent_id = 0, $sub_mark = '', $default = NULL, $dont_include = array(), $only_last_selecatble = false, $multiple_default = array(), $exclude_id = 0, $seller_id = 0)
    {
        if ($seller_id != 0) {
            $categories = Category::with('parent')->where('parent_id', $parent_id)->whereIn('id', Seller::allowedCategoryIdsFor($seller_id));
        } else {
            $categories = Category::with('parent')->where('parent_id', $parent_id);
        }

        if ($exclude_id != 0) {
            $categories = $categories->where('id', '!=', $exclude_id);
        }

        if (count($dont_include) > 0) {
            foreach ($dont_include as $dontInclude) {
                $categories->where('id', '!=', $dontInclude);
                $categories->where('parent_id', '!=', $dontInclude);
            }
        }

        $categories = $categories->get();

        if (count($categories) > 0) {
            foreach ($categories as $category) {
                $selected = '';
                if (isset($default) and $default == $category->id) {
                    $selected = 'selected';
                }

                $multiSelected = '';
                if (isset($multiple_default) and in_array($category->id, $multiple_default)) {
                    $multiSelected = 'selected';
                }

                if ($only_last_selecatble) {
                    if ($category->childs->count() == 0) {
                        echo '<option value="' . $category->id . '"  ' . $selected . ' ' . $multiSelected . ' >' . $sub_mark . $category->name . '</option>';
                    } else {
                        echo '<optgroup label="' . $sub_mark . $category->name . '">';
                        self::categoryTree($category->id, $sub_mark . '&nbsp;&nbsp;', $default, $dont_include, $only_last_selecatble, $multiple_default, $exclude_id);
                        echo '</optgroup>';
                    }
                } else {
                    echo '<option value="' . $category->id . '"  ' . $selected . ' ' . $multiSelected . '>' . $sub_mark . $category->name . '</option>';
                    self::categoryTree($category->id, $sub_mark . '&nbsp;&nbsp;', $default, $dont_include, $only_last_selecatble, $multiple_default, $exclude_id);
                }
            }
        }
    }

    public static function uploadProductImages($images, $product_id, $variant_id = 0)
    {
        foreach ($images as $file) {
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            // The extension comes from the file's content, never from the client's file name.
            $extension = strtolower((string) $file->guessExtension());
            $fileName = time() . '_' . random_int(1111, 99999) . '.' . $extension;
            // The file itself must be a raster image of an allowed type and at most 10 MB: the name's extension is the
            // client's word (an SVG or HTML file renamed .png passed).
            $realMime = (string) $file->getMimeType();
            $isImage = in_array($realMime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
                && @getimagesize($file->getRealPath()) !== false
                && $file->getSize() <= 10 * 1024 * 1024;
            if ($isImage && in_array(strtolower($extension), $allowedExtensions)) {
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('products', $file, $fileName);
                $productImages = new ProductImages();
                $productImages->product_id = $product_id;
                $productImages->product_variant_id = $variant_id;
                $productImages->image = $image;
                $productImages->save();
            }
        }
    }

    public static function validatePromoCode($user_id, $promo_code, $total)
    {
        $code = PromoCode::where('promo_code', $promo_code)->first();
        if (empty($code)) {
            $response['is_applicable'] = 0;
            $response['message'] = __('promo_code_not_available');
            return $response;
        }
        $promo_code_id = $code->id;
        // Hidden codes never confirm they exist: every eligibility failure reads "not available".
        $hidden = !empty($code->is_hidden);
        $unavailable = function () {
            return ['is_applicable' => 0, 'message' => __('promo_code_not_available')];
        };
        if ($code->status == 0) {
            return $hidden ? $unavailable() : ['is_applicable' => 0, 'message' => __('this_promo_code_is_either_expired_invalid')];
        }
        $user = auth()->user();
        if (empty($user)) {
            $response['is_applicable'] = 0;
            $response['message'] = "Invalid user data.";
            return $response;
        }
        if (!$code->isAvailableToUser($user_id)) {
            return $hidden ? $unavailable() : ['is_applicable' => 0, 'message' => __('this_promo_code_is_not_available_for_your_account')];
        }
        $start_date = $code->start_date;
        $end_date = $code->end_date;
        $date = date('Y-m-d');
        if ($date < $start_date) {
            return $hidden ? $unavailable() : ['is_applicable' => 0, 'message' => __('this_promo_code_cant_be_used_before_date', ['date' => date('d-m-Y', strtotime($start_date))])];
        }
        if ($date > $end_date) {
            return $hidden ? $unavailable() : ['is_applicable' => 0, 'message' => __('this_promo_code_cant_be_used_after_date', ['date' => date('d-m-Y', strtotime($end_date))])];
        }
        if ($total < $code->minimum_order_amount) {
            $response['is_applicable'] = 0;
            $response['message'] = "This promo code is applicable only for order amount greater than or equal to " . $code->minimum_order_amount;
            return $response;
        }
        //check how many users have used this promo code and no of users used this promo code crossed max users or not
        if ($code->user_limit_type !== 'unlimited') {
            $order = Order::select('id')->where('promo_code_id', $promo_code_id)->groupBy('user_id')->get()->toArray();
            if (count($order) >= $code->no_of_users) {
                $response['is_applicable'] = 0;
                $response['message'] = "This promo code is applicable only for first " . $code->no_of_users . " users.";
                return $response;
            }
        }
        //check how many times user have used this promo code and count crossed max limit or not
        if ($code->repeat_usage == 1) {
            // Count the user's orders with this code (grouping by user_id here always gave 0 or 1,
            // so a "use N times" limit above 1 was never reached).
            $total_usage = Order::where('user_id', $user_id)->where('promo_code_id', $promo_code_id)->count();
            if ($total_usage >= $code->no_of_repeat_usage && $code->no_of_repeat_usage != 0) {
                $response['is_applicable'] = 0;
                $response['message'] = "This promo code is applicable only for " . $code->no_of_repeat_usage . " times.";
                return $response;
            }
        }
        //check if repeat usage is not allowed and user have already used this promo code
        if ($code->repeat_usage == 0) {
            $order = Order::select('id')->where('user_id', $user_id)->where('promo_code_id', $promo_code_id)->groupBy('user_id')->get()->toArray();
            $total_usage = count($order);
            if ($total_usage >= 1) {
                $response['is_applicable'] = 0;
                $response['message'] = "This promo code is applicable only for 1 time.";
                return $response;
            }
        }
        // Cashback codes take nothing off the bill: the amount goes to the wallet after the return period.
        if (($code->benefit_type ?? 'discount') === 'cashback') {
            $cashback = \App\Services\PromoCashbackService::amountFor($code, (float) $total);
            $response['promo_code_id'] = $code->id;
            $response['is_applicable'] = 1;
            $response['message'] = __('promo_cashback_applied', ['amount' => $cashback]) !== 'promo_cashback_applied'
                ? __('promo_cashback_applied', ['amount' => $cashback]) : "Cashback of {$cashback} will be added to your wallet after the return period.";
            $response['promo_code'] = $promo_code;
            $response['image_url'] = $code->image_url;
            $response['promo_code_message'] = $code->message;
            $response['total'] = $total;
            $response['discount'] = 0;
            $response['discounted_amount'] = $total;
            $response['benefit_type'] = 'cashback';
            $response['cashback_amount'] = $cashback;
            return $response;
        }
        if ($code->discount_type == 'percentage') {
            $percentage = $code->discount;
            $discount = $total / 100 * $percentage;
            if ($discount > $code->max_discount_amount) {
                $discount = $code->max_discount_amount;
            }
        } else {
            $discount = $code->discount;
        }
        // A discount can never exceed the order amount (it would make the total negative).
        $discount = min($discount, max(0, $total));
        $discounted_amount = $total - $discount;

        $response['promo_code_id'] = $code->id;
        $response['is_applicable'] = 1;
        $response['message'] = "Promo code applied successfully.";
        $response['promo_code'] = $promo_code;
        $response['image_url'] = $code->image_url;
        $response['promo_code_message'] = $code->message;
        $response['total'] = $total;
        $response['discount'] = $discount;
        $response['discounted_amount'] = $discounted_amount;
        $response['benefit_type'] = 'discount';
        $response['cashback_amount'] = 0;
        return $response;
    }

    public static function getValidatedPromoCode($promocode_id, $total, $user_id)
    {
        $code = PromoCode::find($promocode_id);
        if (empty($code)) {
            $response['is_applicable'] = 0;
            $response['message'] = __('promo_code_not_available');
            return $response;
        }

        return self::validatePromoCode($user_id, $code->promo_code, $total);
    }

    public static function getDeliverableCity($latitude, $longitude)
    {
        $point = ['lat' => $latitude, 'lng' => $longitude];

        // Retrieve cities with boundary points
        $cities = City::all();

        $cityIds = '';

        foreach ($cities as $city) {
            if ($city->geolocation_type == 'polygon') {
                $polygon = json_decode($city->boundary_points, true);

                if (is_array($polygon) && !empty($polygon) && self::isPointInPolygon($point, $polygon)) {
                    $cityIds = $city->id;
                }
            } elseif ($city->geolocation_type == 'circle') {
                $boundaryPoints  = json_decode($city->boundary_points, true);
                $radius = $city->radius; // Assuming radius is stored in meters

                if (is_array($boundaryPoints) && !empty($boundaryPoints)) {
                    $center = $boundaryPoints[0]; // Assuming the first element is the center point
                    if (self::isPointInCircle($point, $center, $radius)) {
                        $cityIds = $city->id;
                    }
                }
            }
        }

        $city = city::select('cities.*')
            ->leftJoin("sellers", "sellers.city_id", "cities.id")
            ->where("cities.id", $cityIds)
            ->first();
        return $city;
    }
    function boundaryPointsToPolygon($boundaryPoints)
    {
        $pointsArray = json_decode($boundaryPoints, true);
        $wkt = 'POLYGON((' . implode(',', array_map(function ($point) {
            return "{$point['lng']} {$point['lat']}";
        }, $pointsArray)) . '))';
        return $wkt;
    }

    public static function getSellerIds($latitude, $longitude)
    {

        // Helper function to convert boundary points to polygon WKT
        $point = ['lat' => $latitude, 'lng' => $longitude];

        // Retrieve cities with boundary points
        $cities = City::select('id', 'geolocation_type', 'boundary_points', 'radius')->get();

        $cityIds = [];

        foreach ($cities as $city) {
            if ($city->geolocation_type == 'polygon') {
                $polygon = json_decode($city->boundary_points, true);

                if (is_array($polygon) && !empty($polygon) && self::isPointInPolygon($point, $polygon)) {
                    $cityIds[] = $city->id;
                }
            } elseif ($city->geolocation_type == 'circle') {
                $boundaryPoints  = json_decode($city->boundary_points, true);
                $radius = $city->radius; // Assuming radius is stored in meters

                if (is_array($boundaryPoints) && !empty($boundaryPoints)) {
                    $center = $boundaryPoints[0]; // Assuming the first element is the center point
                    if (self::isPointInCircle($point, $center, $radius)) {
                        $cityIds[] = $city->id;
                    }
                }
            }
        }

        $sellerIds = self::getSellerIdsfromCityIds($cityIds);
        return $sellerIds;
    }
    public static function isPointInPolygon($point, $polygon)
    {
        if (empty($polygon) || !is_array($polygon)) {
            return false; // Return false if polygon data is not valid
        }

        $x = $point['lng'];
        $y = $point['lat'];

        $vertices = $polygon;
        $count = count($vertices);

        if ($count < 3) {
            return false; // A polygon must have at least 3 vertices
        }

        $inside = false;
        $p1x = $vertices[0]['lng'];
        $p1y = $vertices[0]['lat'];

        for ($i = 1; $i <= $count; $i++) {
            $p2x = $vertices[$i % $count]['lng'];
            $p2y = $vertices[$i % $count]['lat'];

            if ($y > min($p1y, $p2y)) {
                if ($y <= max($p1y, $p2y)) {
                    if ($x <= max($p1x, $p2x)) {
                        if ($p1y != $p2y) {
                            $xinters = ($y - $p1y) * ($p2x - $p1x) / ($p2y - $p1y) + $p1x;
                        }
                        if ($p1x == $p2x || $x <= $xinters) {
                            $inside = !$inside;
                        }
                    }
                }
            }

            $p1x = $p2x;
            $p1y = $p2y;
        }

        return $inside;
    }
    public static function isPointInCircle($point, $center, $radius)
    {
        $earthRadius = 6371000; // Earth's radius in meters

        $latFrom = deg2rad((float)$center['lat']);
        $lngFrom = deg2rad((float)$center['lng']);
        $latTo = deg2rad((float)$point['lat']);
        $lngTo = deg2rad((float)$point['lng']);

        $latDelta = $latTo - $latFrom;
        $lngDelta = $lngTo - $lngFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lngDelta / 2), 2)));

        $distance = $angle * $earthRadius;

        return $distance <= $radius;
    }
    public static function getSellerIdsfromCityIds(array $cityIds)
    {
        if (empty($cityIds)) {
            return [];
        }

        $query = Seller::where('status', 1); // Adding the status condition

        $query->where(function ($q) use ($cityIds) {
            foreach ($cityIds as $cityId) {
                // Check if city_id is a comma-separated string (e.g., '1,2')
                $q->orWhereRaw('FIND_IN_SET(?, city_id)', [$cityId])
                    // Check if city_id is an individual integer or an array
                    ->orWhereIn('city_id', $cityIds);
            }
        });

        $sellerIds = $query->pluck('id');
        return $sellerIds;
    }
    public static function getProductByVariantId($arr)
    {
        if (!empty($arr)) {
            $variants = ProductVariant::select(
                "pv.*",
                "pv.id",
                "pv.type as product_type",
                "p.seller_id",
                "p.name as product_name",
                "p.is_unlimited_stock",
                "p.return_status",
                "p.return_days",
                "p.cancelable_status",
                "p.till_status",
                DB::raw("(SELECT t.title FROM taxes t WHERE t.id = p.tax_id) as tax_title"),
                DB::raw("(SELECT t.percentage FROM taxes t WHERE t.id = p.tax_id) as tax_percentage"),
                DB::raw("(SELECT short_code FROM attribute_values as av WHERE av.id = pv.attribute_value_id) as short_code"),
                // Same image resolution CommonHelper::getOrderDetails() falls back to on a live
                // join - captured here so it can be snapshotted onto order_items at checkout.
                DB::raw("COALESCE(
                    NULLIF(p.image, ''),
                    (SELECT pi.image FROM product_images pi WHERE pi.product_variant_id = pv.id ORDER BY pi.id ASC LIMIT 1),
                    (SELECT pi.image FROM product_images pi WHERE pi.product_id = p.id AND pi.product_variant_id = 0 ORDER BY pi.id ASC LIMIT 1)
                ) as resolved_image")
            )
                ->from("product_variants as pv")
                ->leftJoin("products as p", "pv.product_id", "=", "p.id")
                ->whereIn("pv.id", $arr)
                ->orderByRaw("FIELD(pv.id, " . implode(',', array_map('intval', $arr)) . ")")
                ->get();

            if (!empty($variants)) {
                // Region-aware tax (only when checkout set the customer's region).
                \App\Services\TaxService::applyToItems($variants);
                return $variants;
            }
        }
    }

    public static function getUserAddress($id)
    {
        $address = UserAddress::where("id", $id)->first();
        return $address;
    }

    public static function addUserWalletBalance($amount, $id)
    {
        // Locked add (gateway wallet top-ups): a read-then-write lost one of two credits arriving together.
        \App\Services\PaymentGuard::creditWallet((int) $id, (float) $amount);
        return User::where("id", $id)->value('balance');
    }

    /** Locked add to a seller's wallet balance. The caller writes the ledger row. */
    public static function creditSellerWallet($sellerId, $amount): void
    {
        DB::transaction(function () use ($sellerId, $amount) {
            $seller = Seller::withoutGlobalScopes()->where('id', $sellerId)->lockForUpdate()->first();
            if ($seller) {
                $seller->balance = round((float) $seller->balance + (float) $amount, 2);
                $seller->save();
            }
        });
    }

    public static function getUserWalletBalance($id)
    {
        $user = User::find($id);
        $balance = 0;
        if ($user) {
            $balance = $user->balance;
        }
        return $balance;
    }

    public static function getUserActiveSubscription($user_id = null)
    {
        try {
            if ($user_id === null) {
                $user = auth()->user();
                if (!$user) {
                    return null;
                }
                $user_id = $user->id;
            }
            $userSubscription = UserSubscription::where('user_id', $user_id)
                ->where('status', 'active')
                ->where('end_date', '>=', now()->toDateString())
                ->with('plan')
                ->orderBy('id', 'desc')
                ->first();
            return $userSubscription;
        } catch (\Exception $e) {
            Log::error('Error getting user active subscription: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * May the signed-in seller see the customer's name, phone and address on orders? The admin's per-seller switch
     * `customer_privacy` (1 = may see). Any other caller (admin roles, riders) is not restricted here. It was never enforced
     * on the server: the seller order list and the order view returned every customer's details whatever the switch said.
     */
    public static function sellerMaySeeCustomerDetails(): bool
    {
        $user = auth()->user();
        if (!$user || (int) $user->role_id !== \App\Models\Role::$roleSeller) {
            return true;
        }
        return (int) (optional($user->seller)->customer_privacy ?? 0) === 1;
    }

    /** Array version of maskCustomerDetails() (rows already turned into arrays). */
    public static function maskCustomerArray(array $row): array
    {
        $object = (object) $row;
        self::maskCustomerDetails($object);
        return (array) $object;
    }

    /** Search columns for an order list: a seller who may not see the customer cannot find orders by name or mobile either. */
    public static function searchableOrderColumns(array $columns): array
    {
        if (self::sellerMaySeeCustomerDetails()) {
            return $columns;
        }
        return array_values(array_filter($columns, fn ($c) => !in_array($c, ['orders.mobile', 'users.name', 'users.mobile', 'users.email', 'orders.address'], true)));
    }

    /** Mask the customer on a getOrderDetails() result ({order, order_items}). */
    public static function maskOrderData(array &$data): void
    {
        if (!empty($data['order'])) {
            self::maskCustomerDetails($data['order']);
        }
        foreach (($data['order_items'] ?? []) as $item) {
            self::maskCustomerDetails($item);
        }
    }

    /** Replace the customer's personal fields on an order row (or order item row) with masked values. */
    public static function maskCustomerDetails($row): void
    {
        if (!is_object($row)) {
            return;
        }
        $mask = function ($value, int $keep = 0) {
            $value = (string) $value;
            if ($value === '') {
                return $value;
            }
            return $keep > 0 && mb_strlen($value) > $keep ? str_repeat('*', 6) . mb_substr($value, -$keep) : '******';
        };
        foreach (['user_name', 'name', 'customer_name'] as $f) {
            if (isset($row->{$f}) && $f !== 'seller_name') { $row->{$f} = $mask($row->{$f}); }
        }
        foreach (['mobile', 'user_mobile', 'order_mobile', 'customer_mobile', 'phone', 'alternate_mobile'] as $f) {
            if (isset($row->{$f})) { $row->{$f} = $mask($row->{$f}, 2); }
        }
        foreach (['user_email', 'email'] as $f) {
            if (isset($row->{$f})) { $row->{$f} = $mask($row->{$f}); }
        }
        foreach (['address', 'order_address', 'customer_address', 'customer_landmark', 'customer_area', 'customer_pincode',
            'landmark', 'area', 'pincode', 'customer_city', 'city', 'customer_state', 'state', 'customer_country', 'country'] as $f) {
            if (isset($row->{$f})) { $row->{$f} = $mask($row->{$f}); }
        }
        foreach (['latitude', 'longitude', 'customer_latitude', 'customer_longitude'] as $f) {
            if (isset($row->{$f})) { $row->{$f} = null; }
        }
        $row->customer_details_hidden = 1;
    }

    /** Locked add to a customer's wallet (see PaymentGuard::creditWallet). The caller writes the ledger row. */
    public static function creditUserWallet($userId, $amount): bool
    {
        return \App\Services\PaymentGuard::creditWallet((int) $userId, (float) $amount);
    }

    public static function addWalletTransaction($order_id, $order_item_id, $user_id, $type, $wallet_balance, $mesage, $status = 1, $payment_type = '')
    {
        $transaction = new WalletTransaction();
        $transaction->order_id = $order_id;
        $transaction->order_item_id     = $order_item_id;
        $transaction->user_id = $user_id;
        $transaction->type = $type;
        $transaction->amount = $wallet_balance;
        $transaction->message = $mesage;
        $transaction->status = $status;
        if (!empty($payment_type)) {
            $transaction->payment_type = $payment_type;
        }
        $transaction->save();

        if ($transaction->id) {
            return $transaction;
        } else {
            return false;
        }
    }

    /** MySQL DATE_FORMAT pattern of a PHP date format (the store's date format, e.g. d-m-Y => %d-%m-%Y). */
    public static function mysqlDateFormat(?string $phpFormat = null): string
    {
        $map = ['d' => '%d', 'j' => '%e', 'm' => '%m', 'n' => '%c', 'M' => '%b', 'F' => '%M', 'Y' => '%Y', 'y' => '%y', 'D' => '%a', 'l' => '%W'];
        $out = '';
        foreach (str_split($phpFormat ?: self::getDateFormat()) as $ch) {
            $out .= $map[$ch] ?? ($ch === '%' ? '%%' : $ch);
        }
        return $out;
    }

    /**
     * Search a date / datetime column by the text the tables show, not only by the stored value: "08 Dec 2026, 10:30 AM" (the
     * panel's date and time), the store's date format (e.g. 08-12-2026) and 2026-12-08. Add inside a where(function ($q) { ... }).
     * $column is code, never user input.
     */
    public static function orWhereDateLike($q, string $column, string $like): void
    {
        $q->orWhere($column, 'like', $like)
            ->orWhereRaw("DATE_FORMAT($column, '%d %b %Y, %h:%i %p') LIKE ?", [$like])
            ->orWhereRaw("DATE_FORMAT($column, ?) LIKE ?", [self::mysqlDateFormat(), $like]);
    }

    /**
     * Stored message keys (e.g. "wallet_recharge") whose translated text, as the table shows it, contains $term. The stored value
     * is a language key, so a plain LIKE on the column cannot find the text the user sees.
     */
    public static function translatedMessageKeys(string $table, string $column, string $term): array
    {
        $term = mb_strtolower($term);
        return DB::table($table)->whereNotNull($column)->where($column, '!=', '')->distinct()->pluck($column)
            ->filter(fn ($m) => preg_match('/^[a-z0-9_]+$/', (string) $m) && mb_strpos(mb_strtolower((string) self::translateTransactionMessage($m)), $term) !== false)
            ->values()->all();
    }

    public static function translateTransactionMessage($message)
    {
        if ($message === null || $message === '') {
            return $message;
        }
        $msg = (string) $message;
        if (!preg_match('/^[a-z0-9_]+$/', $msg)) {
            return $msg;
        }
        $previousLocale = App::getLocale();
        $defaultLocale = config('app.fallback_locale', 'en');
        $useLocale = $previousLocale;
        if (app()->has('request') && request()) {
            $header = request()->header('Content-Language');
            $code = $header ? trim(strtolower($header)) : '';
            if ($code !== '' && preg_match('/^[a-z]{2,3}([_-][a-z0-9]{2,8})?$/', $code)) {
                $langJson = resource_path('lang/' . $code . '.json');
                $langDir  = resource_path('lang/' . $code);
                if (File::exists($langJson) || File::isDirectory($langDir)) {
                    $useLocale = $code;
                }
            }
        }
        App::setLocale($useLocale);
        $text = __($msg);
        if ($text === $msg && $useLocale !== $defaultLocale) {
            App::setLocale($defaultLocale);
            $text = __($msg);
        }
        App::setLocale($previousLocale);
        return $text;
    }

    public static function isInPolygon($points_polygon, $vertices_x, $vertices_y, $longitude_x, $latitude_y)
    {

        $i = $j = $c = 0;
        for ($i = 0, $j = $points_polygon - 1; $i < $points_polygon; $j = $i++) {
            if ((($vertices_y[$i] > $latitude_y != ($vertices_y[$j] > $latitude_y)) &&
                ($longitude_x < ($vertices_x[$j] - $vertices_x[$i]) * ($latitude_y - $vertices_y[$i]) / ($vertices_y[$j] - $vertices_y[$i]) + $vertices_x[$i])))
                $c = !$c;
        }
        return $c;
    }

    public static function isDeliverable($city_id, $latitudeTo, $longitudeTo, $unit = 'K')
    {
        $point = ['lat' => $latitudeTo, 'lng' => $longitudeTo];

        // Retrieve cities with boundary points
        $checkcityIds = explode(',', $city_id);
        $cities = City::whereIn('id', $checkcityIds)->get();
        $cityIds = [];

        foreach ($cities as $city) {
            $boundaryPoints = json_decode($city->boundary_points, true);
            if (!is_array($boundaryPoints) || empty($boundaryPoints)) {
                continue;
            }

            if ($city->geolocation_type == 'circle') {
                // Circle zones store the centre as the first point and the radius in meters.
                if (self::isPointInCircle($point, $boundaryPoints[0], $city->radius)) {
                    $cityIds[] = $city->id;
                }
            } elseif (self::isPointInPolygon($point, $boundaryPoints)) {
                $cityIds[] = $city->id;
            }
        }
        // Return whether the point is deliverable in any of the specified cities
        return $isDeliverable = !empty($cityIds);
    }

    public static function isDeliverableOrder($address_id, $latitude, $longitude, $seller_id)
    {
        if (!empty($seller_id) || $seller_id != "") {

            // get seller points
            $seller = Seller::select("latitude", "longitude")->where("id", "=", $seller_id)->first();

            $address =  UserAddress::select("latitude", "longitude", DB::raw("6371 * acos(cos(radians(" . (float) $seller->latitude . "))
                                * cos(radians(latitude)) * cos(radians(longitude) - radians(" . (float) $seller->longitude . "))
                                + sin(radians(" . (float) $seller->latitude . ")) * sin(radians(latitude))) AS distance"))
                ->where("id", "=", $address_id)->first();

            $city = self::getDeliverableCity($latitude, $longitude);

            if (!empty($city)) {
                return true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public static function isOrderItemCancelled($order_item_id)
    {
        // Prefer the policy snapshotted on the order item at order-place time; older rows
        // placed before that snapshot existed fall back to the live products join.
        $order_item = OrderItem::select(
            'order_items.active_status',
            'order_items.cancelable_status as snapshot_cancelable_status',
            'products.cancelable_status as live_cancelable_status'
        )
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->where("order_items.id", $order_item_id)
            ->first();

        // An item that is already cancelled or returned can not change status again (it used to
        // compare the 0/1 cancelable flag with the Cancelled status id, so it never matched and a
        // returned item could be cancelled and refunded a second time).
        if ($order_item && in_array((int) $order_item->active_status, [OrderStatusList::$cancelled, OrderStatusList::$returned], true)) {
            return true;
        }

        $cancelable_status = $order_item->snapshot_cancelable_status ?? $order_item->live_cancelable_status;

        if ($cancelable_status == OrderStatusList::$cancelled) {
            return true;
        } else {
            return false;
        }
    }
    public static function isOrderItemReturned($active_status, $postStatus)
    {
        if ($active_status != OrderStatusList::$delivered && $postStatus == OrderStatusList::$returned) {
            return true;
        } else {
            return false;
        }
    }
    public static function getPlaceholderImageUrl()
    {
        $placeholder = Setting::get_value('placeholder_image');
        if ($placeholder) {
            return \App\Helpers\MediaStorage::url($placeholder);
        }
        return asset('images/placeholder.png');
    }

    public static function getImage($image)
    {
        if ($image) {
            return \App\Helpers\MediaStorage::url($image);
        } else {
            return self::getPlaceholderImageUrl();
        }
    }
    public static function getImages($product_id, $variant_id = 0)
    {
        $productImages = ProductImages::where('product_id', $product_id)
            ->where('product_variant_id', $variant_id)
            ->get()->pluck('image_url')->toArray();
        return $productImages;
    }
    /**
     * Customer product cards for an ordered list of product ids - the exact card shape the home
     * page has always shipped (variants with taxed prices, cart_count, few_quantity_left, ratings).
     * Visibility: approved, active product/category/seller, deliverable seller, current module.
     * Order follows $productIds; at most $limit cards.
     */
    public static function getProductCards(array $productIds, $seller_ids, $user_id = 0, $moduleId = 0, $limit = 12)
    {
        $offset = 0;
        $product_ids_array = array_values(array_unique(array_filter(array_map('intval', $productIds), fn($id) => $id > 0)));
        $seller_ids = !empty($seller_ids) ? $seller_ids : [0];

        $productRatingSetting = (int) (Setting::get_value('product_rating') ?? 0);
        $isProductRatingEnabled = $productRatingSetting === 1;
        $fewQuantityAlertThreshold = (int) (Setting::get_value('few_quantity_left_alert') ?? 0);

        if (!empty($product_ids_array)) {
            $products = Product::select(
                'p.*',
                'p.type as d_type',
                's.store_name as seller_name',
                's.slug as seller_slug',
                's.status as seller_status'
            )
                ->from('products as p')
                ->leftJoin('sellers as s', 'p.seller_id', '=', 's.id')
                ->leftJoin('categories as c', 'p.category_id', '=', 'c.id')
                ->where('p.is_approved', 1)
                ->where('p.status', 1)
                ->where('c.status', 1)
                ->where('s.status', 1)
                ->whereIn('p.seller_id', $seller_ids)
                ->whereIn('p.id', $product_ids_array)
                ->when($moduleId > 0, function($q) use ($moduleId) {
                    $q->where('p.module_id', $moduleId);
                })
                ->with('ratings')
                ->groupBy('p.id')
                ->orderByRaw("FIELD(p.id, " . implode(',', $product_ids_array) . ")")
                ->skip($offset)
                ->take($limit)
                ->get();
            $products = $products->makeHidden([
                'seller_id',
                'return_status',
                'cancelable_status',
                'till_status',
                'description',
                'status',
                'is_approved',
                'return_days',
                'pincodes',
                'cod_allowed',
                'pickup_location',
                'tags',
                'd_type',
                'seller_name',
                'seller_slug',
                'seller_status',
                'created_at',
                'updated_at',
                'deleted_at',
                'image',
                'other_images'
            ]);
        } else {
            $products = collect(); // Return an empty collection if no product IDs
        }

        // Batch-load variants/carts/tax for every product in this section instead of
        // running them one product (and one variant) at a time below.
        $sectionProductIds = $products->pluck('id')->toArray();
        // One query each for the list's translations and fallback images, instead of one per product (RequestMemo).
        Product::primeTranslations($sectionProductIds);
        Product::primeFirstImages($sectionProductIds);

        $sectionVariants = ProductVariant::select(
            '*',
            DB::raw("(SELECT short_code FROM attribute_values av WHERE av.id=attribute_value_id) as short_code")
        )
            ->with(['attributeValues.attribute', 'product.tax', 'images'])
            ->whereIn('product_id', $sectionProductIds)
            ->orderBy('status', 'ASC')
            ->get()
            ->groupBy('product_id');

        $sectionVariantIds = $sectionVariants->flatten(1)->pluck('id')->toArray();

        $sectionCartsByVariantId = $user_id
            ? \App\Models\Cart::where('user_id', $user_id)->whereIn('product_variant_id', $sectionVariantIds)->get()->keyBy('product_variant_id')
            : collect();

        $sectionTaxableAmountsByVariantId = \App\Helpers\ProductHelper::getTaxableAmountsBatch($sectionVariantIds);
        $sectionRatingsByProductId = self::productAverageRatingsBatch($sectionProductIds);
        $sectionProductDetailsById = self::getProductDetailsBatch($sectionProductIds, $user_id);
        // Same "Trending now" flag as customer/products, for home, page and reel product cards.
        $trendingIds = self::trendingProductIds($moduleId ?: request()->header('X-Module-Id'));

        $i = 0;
        foreach ($products as $row) {

            $variants = $sectionVariants->get($row['id'], ProductVariant::hydrate([]))->values();
            $variants = $variants->makeHidden(['product_id', 'measurement_unit_id', 'stock_unit_id', 'deleted_at', 'description']);
            if (empty($variants)) {
                continue;
            }

            $products[$i] = $sectionProductDetailsById->get($row['id']);

            // Get product type and unlimited stock status for few quantity calculation
            $productType = strtolower((string) ($row->type ?? ''));
            $isPacketType = $productType === 'packet';
            $productUnlimitedStock = (int) ($row->is_unlimited_stock ?? 0);
            $isFewQuantityLeft = false;
            $variantFewQuantityMap = [];

            // Calculate few_quantity_left for each variant if threshold is set
            if ($fewQuantityAlertThreshold > 0) {
                foreach ($variants as $variant) {
                    $variantId = $variant->id ?? null;
                    $variantStock = (int) ($variant->stock ?? 0);
                    // For packet type, check variant's unlimited stock; otherwise use product's unlimited stock
                    $variantUnlimitedStock = $isPacketType
                        ? (int) ($variant->is_unlimited_stock ?? 0)
                        : $productUnlimitedStock;

                    $variantHasFewQuantity = false;
                    // Check if variant has few quantity (stock > 0, not unlimited, and <= threshold)
                    if ($variantUnlimitedStock === 0 && $variantStock > 0 && $variantStock <= $fewQuantityAlertThreshold) {
                        $variantHasFewQuantity = true;
                        // For non-packet type, if any variant has few quantity, mark product as having few quantity
                        if (!$isPacketType) {
                            $isFewQuantityLeft = true;
                        }
                    }

                    if ($variantId !== null) {
                        $variantFewQuantityMap[$variantId] = $variantHasFewQuantity;
                    }
                }

                // For packet type, check if any variant has few quantity
                if ($isPacketType && in_array(true, $variantFewQuantityMap, true)) {
                    $isFewQuantityLeft = true;
                }
            }

            $variantArray = array();
            for ($k = 0; $k < count($variants); $k++) {
                $currentVariantId = $variants[$k]->id ?? null;
                $currentVariantFewQuantity = $currentVariantId !== null
                    ? ($variantFewQuantityMap[$currentVariantId] ?? false)
                    : false;

                $variant = $variants[$k];

                // Add cart count
                $variant->cart_count = 0;
                $cart = $sectionCartsByVariantId->get($variant->id);
                if ($cart) {
                    $variant->cart_count = $cart->qty;
                }

                // Get taxable amounts
                $taxed = $sectionTaxableAmountsByVariantId->get($variant->id);
                $variant->discounted_price = self::doubleNumber($taxed->taxable_discounted_price ?? $variant->discounted_price);
                $variant->price = self::doubleNumber($taxed->taxable_price ?? $variant->price);
                $variant->taxable_amount = self::doubleNumber($taxed->taxable_amount);
                $variant->tax_percentage = (string) ($taxed->percentage ?? 0);
                $variant->tax_title = $taxed->tax_title ?? '';
                $variant->tax_breakdown = $taxed->tax_breakdown ?? [];

                // Calculate discount percentage
                if (isset($variant->discounted_price) && $variant->discounted_price > 0 && !empty($taxed->taxable_price) && $taxed->taxable_price > 0) {
                    $discount = ($taxed->taxable_price - $taxed->taxable_discounted_price);
                    $variant->calc_discount_percentage = round(($discount / $taxed->taxable_price) * 100, 2);
                } elseif (isset($variant->discounted_price) && $variant->discounted_price > 0) {
                    $discount = ($variant->price - $variant->discounted_price);
                    $variant->calc_discount_percentage = $variant->price > 0 ? round(($discount / $variant->price) * 100, 2) : 0;
                } else {
                    $variant->calc_discount_percentage = 0;
                }

                // Add few_quantity_left
                $variant->few_quantity_left = $isPacketType ? $currentVariantFewQuantity : $isFewQuantityLeft;

                array_push($variantArray, $variant);
            }

            $products[$i]['variants'] = $variantArray;

            // Add product rating information
            $ratingData = $sectionRatingsByProductId->get($row['id']);
            $products[$i]->rating_count = $ratingData['rating_count'];
            $products[$i]->average_rating = $ratingData['average_rating'];
            $products[$i]->product_rating = $isProductRatingEnabled;
            $products[$i]->is_trending = in_array((int) $row['id'], $trendingIds, true);

            $i++;
        }
        return array_values(array_filter($products->toArray()));
    }

    public static function getBrandsHavingProducts()
    {
        $brands = Brand::orderBy('id', 'ASC')->where('status', 1)->whereExists(function ($query) {
            $query->select(DB::raw(1))
                ->from('products')
                ->whereColumn('products.brand_id', 'brands.id');
        })->get();
        $brands = $brands->makeHidden(['created_at', 'updated_at', 'image', 'image_url', 'status']);
        return $brands;
    }

    public static function doubleNumber($number)
    {
        $formattedNumber = number_format($number, 2);
        $floatNumber = (float) str_replace(',', '', $formattedNumber);
        return $floatNumber;
    }

    // Batched equivalent of getProductDetails($id, $user_id, false) for many products at once,
    // used to avoid running the join query + favorite lookup once per product in a loop.
    public static function getProductDetailsBatch(array $productIds, $user_id = null)
    {
        if (empty($productIds)) {
            return collect();
        }

        $products = Product::select(
            'products.*',
            'sellers.longitude',
            'sellers.latitude',
            'cities.max_deliverable_distance',
            'cities.boundary_points',
            'co.name as country_made_in'
        )
            ->leftJoin("countries as co", "products.made_in", "=", "co.id")
            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
            ->leftJoin('cities', 'sellers.city_id', '=', 'cities.id')
            ->whereIn('products.id', $productIds)
            ->get()
            ->keyBy('id');

        $favoritedProductIds = $user_id
            ? Favorite::where('user_id', $user_id)->whereIn('product_id', $productIds)->pluck('product_id')->flip()
            : collect();

        return $products->map(function ($product) use ($favoritedProductIds, $user_id) {
            $product = $product->makeHidden([
                'row_order',
                'return_status',
                'cancelable_status',
                'till_status',
                'description',
                'is_approved',
                'return_days',
                'pincodes',
                'cod_allowed',
                'pickup_location',
                'tags',
                'd_type',
                'seller_name',
                'seller_slug',
                'seller_status',
                'created_at',
                'updated_at',
                'deleted_at',
                'image',
                'other_images',
                'cal_discount_percentage',
                'min_price',
                'max_price',
                'type',
                'boundary_points',
                'country_made_in'
            ]);

            $product['made_in'] = $product['country_made_in'] ?? "";
            $product['is_unlimited_stock'] = intval($product['is_unlimited_stock']) ?? 0;
            $product['tax_included_in_price'] = intval($product['tax_included_in_price']) ?? 0;
            $product['status'] = intval($product['status']) ?? 0;

            // Mirrors getProductDetails() behavior when called without a $request (max_deliverable_distance
            // set => deliverable, otherwise not) — this call site never had a $request to check against either.
            $product['is_deliverable'] = ($product->max_deliverable_distance ?? 0) != 0 && $product->max_deliverable_distance !== "";

            $product['is_favorite'] = $user_id ? $favoritedProductIds->has($product['id']) : false;

            return $product;
        });
    }

    public static function getProductDetails($product_id, $user_id = null, $is_variants = true, $request = null)
    {
        $product = Product::select(
            'products.*',
            'sellers.longitude',
            'sellers.latitude',
            'cities.max_deliverable_distance',
            'cities.boundary_points',
            'co.name as country_made_in'
        )
            ->leftJoin("countries as co", "products.made_in", "=", "co.id")
            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
            ->leftJoin('cities', 'sellers.city_id', '=', 'cities.id')
            ->where('products.id', $product_id)->first();
        if ($product) {
            $product = $product->makeHidden([
                'row_order',
                'return_status',
                'cancelable_status',
                'till_status',
                'description',
                'is_approved',
                'return_days',
                'pincodes',
                'cod_allowed',
                'pickup_location',
                'tags',
                'd_type',
                'seller_name',
                'seller_slug',
                'seller_status',
                'created_at',
                'updated_at',
                'deleted_at',
                'image',
                'other_images',
                'cal_discount_percentage',
                'min_price',
                'max_price',
                'type',
                'boundary_points',
                'country_made_in'
            ]);

            $product['is_deliverable'] = true;
            $product['made_in'] = $product['country_made_in'] ?? "";
            $product['is_unlimited_stock'] = intval($product['is_unlimited_stock']) ?? 0;
            $product['tax_included_in_price'] = intval($product['tax_included_in_price']) ?? 0;
            $product['status'] = intval($product['status']) ?? 0;

            if (isset($product->max_deliverable_distance) && $product->max_deliverable_distance != 0 && $product->max_deliverable_distance != "") {
                if (isset($request->longitude) && CommonHelper::isDeliverable($product->max_deliverable_distance, $product->longitude, $product->latitude, $request->longitude, $request->latitude)) {
                    $product['is_deliverable'] = true;
                } else {
                    $product['is_deliverable'] = false;
                }

                $product['is_deliverable'] = true;
            } else {
                $product['is_deliverable'] = false;
            }

            if ($user_id) {
                $fav = Favorite::where('product_id', $product['id'])->where('user_id', $user_id)->first();
                $product['is_favorite'] = !is_null($fav) ? true : false;
            } else {
                $product['is_favorite'] = false;
            }

            if ($is_variants) {
                $variants = ProductVariant::where('product_id', $product->id)->get();
                $variantsArray = array();
                foreach ($variants as $variant) {
                    $product_variant = CommonHelper::getProductVariant($variant->id, $user_id);
                    array_push($variantsArray, $product_variant);
                }
                $product->variants = $variantsArray;
            }
            return $product;
        }
    }

    public static function getProductVariant($variant_id, $user_id = null)
    {
        $variant = ProductVariant::select(
            '*',
            DB::raw("(SELECT short_code FROM attribute_values as av WHERE av.id = pv.attribute_value_id) as short_code"),
            DB::raw("(SELECT is_unlimited_stock FROM products as p WHERE p.id = pv.product_id) as is_unlimited_stock")
        )
            ->from('product_variants as pv')
            ->where('id', $variant_id)
            ->first();

        if ($variant) {
            $variant['images'] = CommonHelper::getImages($variant['product_id'], $variant['id']);

            $variant = $variant->makeHidden([
                'product_id',
                'measurement_unit_id',
                'stock_unit_id',
                'deleted_at',
                'order_counter'
            ]);

            $variant['status'] = ($variant['stock'] <= 0 && $variant['is_unlimited_stock'] == 0) ? 0 : intval($variant['status']) ?? 0;

            $variant['cart_count'] = 0;
            if ($user_id) {
                $cart = Cart::where('product_variant_id', $variant['id'])->where('user_id', $user_id)->first();
                if ($cart) {
                    $variant['cart_count'] = $cart['qty'];
                }
            }

            $taxed = ProductHelper::getTaxableAmount($variant['id']);

            $variant['discounted_price'] = CommonHelper::doubleNumber($taxed->taxable_discounted_price ?? $variant['discounted_price']);
            $variant['price'] = CommonHelper::doubleNumber($taxed->taxable_price ?? $variant['price']);
            $variant['taxable_amount'] = CommonHelper::doubleNumber($taxed->taxable_amount);
            $variant['tax_percentage'] = (string) ($taxed->percentage ?? 0);
            $variant['tax_title'] = $taxed->tax_title ?? '';
            $variant['tax_breakdown'] = $taxed->tax_breakdown ?? [];

            $variant['short_code'] = $variant['short_code'] ?? '';

            // Safely calculate calc_discount_percentage
            if (isset($variant['discounted_price']) && $variant['discounted_price'] > 0 && !empty($taxed->taxable_price) && $taxed->taxable_price > 0) {
                $discount = ($taxed->taxable_price - $taxed->taxable_discounted_price);
                $variant['calc_discount_percentage'] = round(($discount / $taxed->taxable_price) * 100, 2);
            } elseif (isset($variant['discounted_price']) && $variant['discounted_price'] > 0) {
                $discount = ($variant['price'] -  $variant['discounted_price']);
                $variant['calc_discount_percentage'] = $variant['price'] > 0 ? round(($discount / $variant['price']) * 100, 2) : 0;
            } else {
                $variant['calc_discount_percentage'] = 0;
            }

            return $variant;
        }

        return null;
    }


    public static function setOrderStatus($order_status)
    {
        $exists = OrderStatus::where('order_id', $order_status['order_id'])
            ->where('order_item_id', $order_status['order_item_id'] ?? 0)
            ->where('status', $order_status['status'])
            ->exists();

        if (!$exists) {
            $order_status['created_at'] = Carbon::now()->format('Y-m-d H:i:s');
            OrderStatus::create($order_status);
        }
    }

    public static function getCartCount($user_id)
    {
        // Only orderable items count: sold-out / out-of-stock variants stay visible in the cart
        // list but are excluded from the count, quantities and totals.
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $total = Cart::select(DB::raw('COUNT(carts.id) AS cart_items_count'), DB::raw('sum(carts.qty) AS cart_total_qty'))
            ->Join('products', 'carts.product_id', '=', 'products.id')
            ->Join('product_variants', 'carts.product_variant_id', '=', 'product_variants.id')
            ->where('carts.save_for_later', '=', 0)
            ->where('products.module_id', $moduleId)
            ->where('product_variants.status', ProductVariant::$statusAvailable)
            ->where(function ($q) {
                $q->where('products.is_unlimited_stock', 1)->orWhere('product_variants.stock', '>', 0);
            })
            ->where('user_id', $user_id)->first();
        $total->cart_items_count = intval($total->cart_items_count);
        $total->cart_total_qty = intval($total->cart_total_qty);

        $carts = Cart::select('carts.qty', 'carts.product_variant_id', 'carts.addon_price')
            ->Join('products', 'carts.product_id', '=', 'products.id')
            ->Join('product_variants', 'carts.product_variant_id', '=', 'product_variants.id')
            ->where('carts.save_for_later', '=', 0)
            ->where('products.module_id', $moduleId)
            ->where('product_variants.status', ProductVariant::$statusAvailable)
            ->where(function ($q) {
                $q->where('products.is_unlimited_stock', 1)->orWhere('product_variants.stock', '>', 0);
            })
            ->where('user_id', '=', $user_id)
            ->get();

        $variant_ids = array_column($carts->toArray(), 'product_variant_id');
        $quantityArray = array_column($carts->toArray(), 'qty');
        $addonAmounts = array_column($carts->toArray(), 'addon_price');

        $totalAmt = CommonHelper::calculateTotalAmount($variant_ids, $quantityArray, $addonAmounts);

        $total->save_price = $totalAmt['save_price'];
        $total->total_amount = $totalAmt['total_amount'];

        $total->product_variant_id = implode(',', $variant_ids);
        $total->quantity = implode(',', $quantityArray);

        return $total;
    }

    public static function generateOrderId()
    {
        return intval(round(microtime(true) * random_int(1000, 9999)));
    }

    public static function calculateTotalAmount($variant_ids, $quantityArray, $addonAmounts = [])
    {
        $save_price = 0;
        $total_amount = 0;
        if (count($variant_ids) === count($quantityArray)) {
            foreach ($variant_ids as $key => $variant_id) {

                $taxed_amount = ProductHelper::getTaxableAmount($variant_id);

                $variant = ProductVariant::select('price', 'discounted_price')->where('id', $variant_id)->first();

                if (!$variant) {
                    continue;
                }

                if ($variant->discounted_price != 0 && $variant->discounted_price != "") {
                    $mainPrice = $variant->discounted_price;
                } else {
                    $mainPrice = $variant->price;
                }

                $price = floatval($taxed_amount->taxable_amount ?? $mainPrice) * intval($quantityArray[$key]);

                // Addon price is per-unit (set once at add-to-cart time), so it scales with qty
                // the same way the base variant price does. Empty/absent for every caller that
                // doesn't pass it (order recalculation, guest cart) - behaves exactly as before.
                $addonAmount = floatval($addonAmounts[$key] ?? 0) * intval($quantityArray[$key]);
                $price += $addonAmount;

                $total_amount += floatval($price);

                $save_price += floatval($taxed_amount->price) * intval($quantityArray[$key]);
            }
        }
        return array('save_price' => $save_price, 'total_amount' => $total_amount);
    }

    public static function calculateOrderTotalTax($item_details, $quantityArray)
    {
        $order_total_tax_amt = 0;
        $order_total_tax_per = 0;
        foreach ($item_details as $key => $item) {
            $price = $item->price;
            $discounted_price = (empty($item->discounted_price) || $item->discounted_price == "") ? 0 : $item->discounted_price;
            $quantity = $quantityArray[$key];
            $tax_percentage = (empty($item->tax_percentage) || ($item->tax_percentage == "")) ? 0 : $item->tax_percentage;
            $final_price = ($discounted_price != 0) ? ($discounted_price * $quantity) : ($price * $quantity);
            $tax_count = ($tax_percentage / 100) * $final_price;
            $order_total_tax_amt += $tax_count;
            $order_total_tax_per += $tax_percentage;
        }
        return array('order_total_tax_amt' => $order_total_tax_amt, 'order_total_tax_per' => $order_total_tax_per);
    }


    public static function addSellerWiseOrder($order_id)
    {
        $orders_id = CommonHelper::generateOrderId();
        $order = Order::with('items')->where("id", $order_id)->first();
        $items = $order->items;
        $seller_ids = array_values(array_unique(array_column($items->toArray(), 'seller_id')));

        if (count($seller_ids) > 1) {
            $i = 1;



            foreach ($seller_ids as $key => $seller_id) {
                $items = OrderItem::where('order_id', $order_id)->where('seller_id', $seller_id)->get();
                $item_arr = array_column($items->toArray(), 'product_variant_id');

                $item_details = CommonHelper::getProductByVariantId($item_arr);
                $quantity_arr = array_column($items->toArray(), 'quantity');


                $totalAmt = CommonHelper::calculateTotalAmount($item_arr, $quantity_arr);
                $total = $totalAmt["total_amount"]; // sub_total of cart

                $sellerPromoPer = (floatval($total) / floatval($order->total)) * 100;
                $promo_discount = (floatval($order->promo_discount) * $sellerPromoPer) / 100;

                $delivery_charge = floatval($order->delivery_charge) / count($seller_ids);
                $final_total = ($totalAmt["total_amount"] - $promo_discount) + $delivery_charge;


                $totalTax = CommonHelper::calculateOrderTotalTax($item_details, $quantity_arr);
                $order_total_tax_amt = $totalTax['order_total_tax_amt'];
                $order_total_tax_per = $totalTax['order_total_tax_per'];

                $generate_otp = Setting::get_value("generate_otp");

                if ($generate_otp == 1) {
                    $otp_number = random_int(100000, 999999);
                } else {
                    $otp_number = 0;
                }


                if ($i === 1) {
                    $newOrder = Order::where('id', $order_id)->first();
                } else {
                    $newOrder = new Order();
                }
                $newOrder->user_id = $order->user_id;
                $order->delivery_boy_id = 0;
                $newOrder->orders_id = $orders_id;

                $newOrder->otp = $otp_number;

                $newOrder->mobile = $order->mobile;
                $newOrder->order_note = $order->order_note;

                $newOrder->total = $total;

                $newOrder->delivery_charge = $delivery_charge;

                $newOrder->tax_amount = $order_total_tax_amt;
                $newOrder->tax_percentage = $order_total_tax_per;

                $newOrder->wallet_balance = $order->walletvalue ?? 0;

                $newOrder->promo_code = $order->promo_code;
                $newOrder->promo_discount = $promo_discount;

                $newOrder->final_total = $final_total;

                $newOrder->payment_method = $order->payment_method;
                $newOrder->address = $order->address;
                $newOrder->latitude = $order->latitude;
                $newOrder->longitude = $order->longitude;
                $newOrder->delivery_time = $order->delivery_time;
                $newOrder->status = $order->order_status ?? 0;
                $newOrder->active_status = $order->active_status;
                $newOrder->order_from = $order->order_from;
                $newOrder->pincode_id = $order->pincode_id;
                $newOrder->area_id = $order->area_id ?? 0;
                $newOrder->address_id = $order->address_id;
                $newOrder->save();

                OrderItem::where('order_id', $order_id)->where('seller_id', $seller_id)
                    ->update(['order_id' =>  $newOrder->id, 'orders_id' =>  $orders_id]);

                $order_status = array();
                $order_status['order_id'] = $newOrder->id;
                $order_status['order_item_id'] = 0;
                $order_status['status'] = OrderStatusList::$received;
                $order_status['created_by'] =  $order->user_id;
                $order_status['user_type'] = OrderStatus::$userTypeUser;
                CommonHelper::setOrderStatus($order_status);

                $newOrder = Order::with('items')->where("id", $newOrder->id)->first();

                if (!empty($newOrder)) {

                    try {
                        dispatch(new SendEmailJob($newOrder));
                    } catch (\Exception $e) {
                        Log::error("Place order Send mail error :", [$e->getMessage()]);
                    }
                }

                $i++;
            }
            //sleep(1);
            return "Updated";
        } else {

            $order_status = array();
            $order_status['order_id'] = $order->id;
            $order_status['order_item_id'] = 0;
            $order_status['status'] = OrderStatusList::$received;
            $order_status['created_by'] =  $order->user_id;
            $order_status['user_type'] = OrderStatus::$userTypeUser;
            CommonHelper::setOrderStatus($order_status);
            if (!empty($order)) {
                try {
                    dispatch(new SendEmailJob($order));
                } catch (\Exception $e) {
                    Log::error("Place order Send mail error : ", [$e->getMessage()]);
                }
            }
            return "notUpdated";
        }
    }

    public static function findGoogleMapDistance($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo)
    {
        if (Setting::get_value('map_provider') === 'osm') {
            return self::findOsmDistance($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo);
        }
        // Google: the Routes API only (Distance Matrix is Legacy and can't be enabled on new projects;
        // existing installs enable the Routes API instead).
        $routes = self::googleComputeRoute($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo, false);
        if ($routes) {
            $meters = (float) $routes['meters'];
            $seconds = (float) $routes['seconds'];
            return [
                'http_code' => '200',
                'body' => [
                    'status' => 'OK',
                    'rows' => [[
                        'elements' => [[
                            'status' => 'OK',
                            'distance' => ['text' => round($meters / 1000, 1) . ' km', 'value' => (int) round($meters)],
                            'duration' => ['text' => max(1, (int) round($seconds / 60)) . ' mins', 'value' => (int) round($seconds)],
                        ]],
                    ]],
                ],
            ];
        }

        // Same error shape the delivery-charge code already handles (http_code + body.error_message).
        return [
            'http_code' => '403',
            'body' => [
                'status' => 'REQUEST_DENIED',
                'error_message' => self::$googleRouteError ?: 'Google Routes API is not available. Enable the Routes API for the Google key saved in settings.',
            ],
        ];
    }

    /** Last error text from googleComputeRoute(), so callers can show the real reason. */
    public static $googleRouteError = '';

    /**
     * One driving route from Google's Routes API (computeRoutes). Returns
     * ['meters' => int, 'seconds' => int, 'polyline' => encoded string|null], or null when Google
     * gives no route (no key, API not enabled, key restricted, timeout). In that case the reason is
     * kept in self::$googleRouteError.
     */
    public static function googleComputeRoute($fromLat, $fromLng, $toLat, $toLng, bool $withPolyline = false): ?array
    {
        $key = Setting::get_value('apiKey');
        self::$googleRouteError = '';
        if (empty($key)) {
            self::$googleRouteError = 'Google API key is not configured.';
            return null;
        }

        $body = [
            'origin' => ['location' => ['latLng' => ['latitude' => (float) $fromLat, 'longitude' => (float) $fromLng]]],
            'destination' => ['location' => ['latLng' => ['latitude' => (float) $toLat, 'longitude' => (float) $toLng]]],
            'travelMode' => 'DRIVE',
        ];
        $fields = 'routes.distanceMeters,routes.duration' . ($withPolyline ? ',routes.polyline.encodedPolyline' : '');

        try {
            $ch = curl_init('https://routes.googleapis.com/directions/v2:computeRoutes');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($body),
                CURLOPT_TIMEOUT => 5,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-Goog-Api-Key: ' . $key,
                    'X-Goog-FieldMask: ' . $fields,
                ],
            ]);
            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

            $data = $response ? json_decode($response, true) : null;
            $route = $data['routes'][0] ?? null;
            // Google omits distanceMeters (proto3 zero) when origin and destination are the same point.
            if ($httpCode === 200 && is_array($route) && !isset($route['distanceMeters'])) {
                $route['distanceMeters'] = 0;
            }
            if ($httpCode !== 200 || !$route || !isset($route['distanceMeters'])) {
                self::$googleRouteError = $data['error']['message'] ?? 'Google Routes API returned no route.';
                return null;
            }

            return [
                'meters' => (int) $route['distanceMeters'],
                'seconds' => (int) rtrim((string) ($route['duration'] ?? '0'), 's'), // "123s"
                'polyline' => $route['polyline']['encodedPolyline'] ?? null,
            ];
        } catch (\Throwable $e) {
            self::$googleRouteError = $e->getMessage();
            Log::error('googleComputeRoute failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Distance for the OpenStreetMap provider (no Google key). Uses the public OSRM
     * router for road distance and falls back to straight-line distance. The result
     * mimics the Google Distance Matrix shape so getDeliveryCharge() stays unchanged.
     */
    public static function findOsmDistance($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo)
    {
        $meters = null;
        $seconds = null;

        try {
            $url = "https://router.project-osrm.org/route/v1/driving/{$longitudeFrom},{$latitudeFrom};{$longitudeTo},{$latitudeTo}?overview=false";
            $json = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
            $route = $json ? (json_decode($json, true)['routes'][0] ?? null) : null;
            if ($route) {
                $meters = (float) $route['distance'];
                $seconds = (float) $route['duration'];
            }
        } catch (\Throwable $e) {
            // fall through to straight-line distance
        }

        if ($meters === null) {
            $earth = 6371000;
            $dLat = deg2rad($latitudeTo - $latitudeFrom);
            $dLng = deg2rad($longitudeTo - $longitudeFrom);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($latitudeFrom)) * cos(deg2rad($latitudeTo)) * sin($dLng / 2) ** 2;
            $meters = $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
            $seconds = $meters / (30 * 1000 / 3600); // assume 30 km/h
        }

        return [
            'http_code' => '200',
            'body' => [
                'status' => 'OK',
                'rows' => [[
                    'elements' => [[
                        'status' => 'OK',
                        'distance' => ['text' => round($meters / 1000, 1) . ' km', 'value' => (int) round($meters)],
                        'duration' => ['text' => max(1, (int) round($seconds / 60)) . ' mins', 'value' => (int) round($seconds)],
                    ]],
                ]],
            ],
        ];
    }

    /**
     * Road route between two points for live-tracking maps. Uses the public OSRM router
     * for the OSM provider and the Google Routes API otherwise. Result is cached ~10s keyed on
     * rounded coordinates so polling clients don't hammer the router. On any failure it
     * falls back to a two-point straight line with is_road_path = false.
     *
     * @return array{is_road_path: bool, distance: int, duration: int, coordinates: array}
     */
    public static function getRoutePath($fromLat, $fromLng, $toLat, $toLng)
    {
        $provider = Setting::get_value('map_provider') === 'osm' ? 'osm' : 'google';
        $key = 'route_path_' . $provider . '_' . implode('_', array_map(fn($v) => round((float) $v, 4), [$fromLat, $fromLng, $toLat, $toLng]));

        return \Illuminate\Support\Facades\Cache::remember($key, 10, function () use ($provider, $fromLat, $fromLng, $toLat, $toLng) {
            $coordinates = null;
            $meters = null;
            $seconds = null;
            $context = stream_context_create(['http' => ['timeout' => 5, 'header' => "User-Agent: eGrocer/1.0\r\n"]]);

            try {
                if ($provider === 'osm') {
                    $url = "https://router.project-osrm.org/route/v1/driving/{$fromLng},{$fromLat};{$toLng},{$toLat}?overview=full&geometries=geojson";
                    $json = @file_get_contents($url, false, $context);
                    $route = $json ? (json_decode($json, true)['routes'][0] ?? null) : null;
                    if ($route) {
                        // GeoJSON is [lng, lat]; clients expect [lat, lng]
                        $coordinates = array_map(fn($c) => [$c[1], $c[0]], $route['geometry']['coordinates']);
                        $meters = (float) $route['distance'];
                        $seconds = (float) $route['duration'];
                    }
                } else {
                    // Google: the Routes API only (Directions is Legacy and can't be enabled on new projects).
                    $routes = self::googleComputeRoute($fromLat, $fromLng, $toLat, $toLng, true);
                    if ($routes && !empty($routes['polyline'])) {
                        $coordinates = self::decodePolyline($routes['polyline']);
                        $meters = (float) $routes['meters'];
                        $seconds = (float) $routes['seconds'];
                    } else {
                        Log::warning('Google Routes API gave no route: ' . self::$googleRouteError);
                    }
                }
            } catch (\Throwable $e) {
                Log::error('getRoutePath failed: ' . $e->getMessage());
            }

            if (empty($coordinates)) {
                return [
                    'is_road_path' => false,
                    'distance' => 0,
                    'duration' => 0,
                    'coordinates' => [[(float) $fromLat, (float) $fromLng], [(float) $toLat, (float) $toLng]],
                ];
            }

            return [
                'is_road_path' => true,
                'distance' => (int) round($meters),
                'duration' => (int) round($seconds),
                'coordinates' => $coordinates,
            ];
        });
    }

    /** Decode a Google encoded polyline into [[lat, lng], ...]. */
    public static function decodePolyline($encoded)
    {
        $points = [];
        $index = 0;
        $lat = 0;
        $lng = 0;
        $length = strlen($encoded);
        while ($index < $length) {
            foreach (['lat', 'lng'] as $axis) {
                $shift = 0;
                $result = 0;
                do {
                    $b = ord($encoded[$index++]) - 63;
                    $result |= ($b & 0x1f) << $shift;
                    $shift += 5;
                } while ($b >= 0x20);
                $delta = ($result & 1) ? ~($result >> 1) : ($result >> 1);
                $$axis += $delta;
            }
            $points[] = [$lat / 1e5, $lng / 1e5];
        }
        return $points;
    }

    public static function findGoogleMapDistanceLocal($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo)
    {
        $url = "http://egrocer.netsofters.net/customer/distance_test?latitudeFrom=" . $latitudeFrom . "&longitudeFrom=" . $longitudeFrom . "&latitudeTo=" . $latitudeTo . "&longitudeTo=" . $longitudeTo;

        $context = stream_context_create([
            'http' => [
                'timeout' => 10, // Increase the timeout value (in seconds) as needed
            ],
        ]);

        $result = file_get_contents($url, false, $context);
        $data = json_decode($result, true);

        $data["body"] = json_decode($data["body"], true);
        return $data;
    }

    /**
     * $courier (only used by the "Courier charges" city method): ['seller_id' => int, 'pincode' => customer pincode,
     * 'units' => items of that seller, 'skip' => true to skip the Shiprocket call (free delivery already decided)].
     */
    public static function getDeliveryCharge($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo, $cityIdsString, $sub_total, array $courier = [])
    {
        // Convert the string to an array
        $cityIds = explode(',', $cityIdsString);

        // Retrieve cities with specified IDs
        $cities = City::whereIn('id', $cityIds)->get();
        $point = ['lat' => $latitudeFrom, 'lng' => $longitudeFrom];

        $cityId = '';

        foreach ($cities as $city) {
            if ($city->geolocation_type == 'polygon') {
                $polygon = json_decode($city->boundary_points, true);

                if (is_array($polygon) && !empty($polygon) && self::isPointInPolygon($point, $polygon)) {
                    $cityId = $city->id;
                }
            } elseif ($city->geolocation_type == 'circle') {
                $boundaryPoints  = json_decode($city->boundary_points, true);
                $radius = $city->radius; // Assuming radius is stored in meters

                if (is_array($boundaryPoints) && !empty($boundaryPoints)) {
                    $center = $boundaryPoints[0]; // Assuming the first element is the center point
                    if (self::isPointInCircle($point, $center, $radius)) {
                        $cityId = $city->id;
                    }
                }
            }
        }
        $city = City::where('id', $cityId)->first();
        if ($city) {
            $charge = 0;
            $charge_method = $city['delivery_charge_method'];
            $min_amount_for_free_delivery = $city['min_amount_for_free_delivery'];

            // Uber Direct on: its quote is the delivery charge. No quote: the city's own method below.
            if (empty($courier['skip']) && !empty($courier['seller_id']) && \App\Services\Uber\UberDirectService::chargesAtCheckout()) {
                $uberRate = app(\App\Services\Uber\UberDirectService::class)->checkoutRate((int) $courier['seller_id'], (float) $latitudeFrom, (float) $longitudeFrom);
                if ($uberRate !== null) {
                    if ($min_amount_for_free_delivery <= $sub_total && $min_amount_for_free_delivery != 0) {
                        $uberRate = 0;
                    }
                    return ['error' => false, 'message' => 'Data fetched successfully.', 'charge' => $uberRate, 'distance' => '0', 'duration' => '0'];
                }
            }

            if ($charge_method == 'courier_charges') {
                // Only the courier's rate (the city's own charges are not added). No rate, add-on off or uninstalled,
                // Shiprocket disabled, seller off: the city's Fixed charge applies, by itself.
                $rate = (empty($courier['skip']) && !empty($courier['seller_id']))
                    ? app(\App\Services\Shipping\CourierShipping::class)->checkoutRate((int) $courier['seller_id'], (string) ($courier['pincode'] ?? ''), (int) ($courier['units'] ?? 1))
                    : null;
                if ($rate !== null) {
                    $charge = $rate;
                    if ($min_amount_for_free_delivery <= $sub_total && $min_amount_for_free_delivery != 0) {
                        $charge = 0;
                    }
                    return ['error' => false, 'message' => 'Data fetched successfully.', 'charge' => $charge, 'distance' => '0', 'duration' => '0'];
                }
                $charge_method = 'fixed_charge';
            }

            $result = CommonHelper::findGoogleMapDistance($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo);

            if (isset($result['http_code']) && $result['http_code'] != "200") {
                $response['error'] = true;
                $response['message'] = $result['body']['error_message'] ?? "";
                $response['charge'] = "0";
                $response['distance'] = "0";
                $response['duration'] = "0";
                return $response;
            }

            if (isset($result['body']) && !empty($result['body'])) {

                if (is_string($result["body"])) {
                    $result["body"] =  json_decode($result["body"], true);
                }

                if (isset($result['body']['status']) && $result['body']['status'] == "REQUEST_DENIED") {
                    $response['error'] = true;

                    $response['message'] = $result['body']['error_message'];

                    $response['charge'] = "0";
                    $response['distance'] = "0";
                    $response['duration'] = "0";
                    return $response;
                } else if (isset($result['body']['status']) && $result['body']['status'] == "OK") {
                    if (isset($result['body']['rows'][0]['elements'][0]['status']) && $result['body']['rows'][0]['elements'][0]['status'] == "OK") {

                        $distance_text = $result['body']['rows'][0]['elements'][0]['distance']['text'];
                        $distance_in_meter = $result['body']['rows'][0]['elements'][0]['distance']['value'];
                        $distance = round(($distance_in_meter / 1000), 1);
                        $time = $result['body']['rows'][0]['elements'][0]['duration']['text'];

                        if ($charge_method == "fixed_charge") {
                            $charge = $city['fixed_charge'];
                        }
                        if ($charge_method == "per_km_charge") {
                            $charge = ($city['per_km_charge'] * intval($distance));
                        }
                        if ($charge_method == "range_wise_charges") {
                            $ranges = json_decode($city['range_wise_charges'], true);
                            $distance = round($distance);
                            foreach ($ranges as $range) {
                                if ($distance >= $range['from_range'] && $distance <= $range['to_range']) {
                                    $charge = ($range['price']);
                                }
                            }
                        }
                        if ($min_amount_for_free_delivery <= $sub_total && $min_amount_for_free_delivery != 0) {
                            $charge = 0;
                        }

                        $response['error'] = false;
                        $response['message'] = 'Data fetched successfully.';
                        $response['charge'] = $charge;
                        $response['distance'] = $distance_text;
                        $response['duration'] = $time;
                        return $response;
                    } else if (isset($result['body']['rows'][0]['elements'][0]['status']) && $result['body']['rows'][0]['elements'][0]['status'] == "ZERO_RESULTS") {
                        $response['error'] = false;
                        $response['message'] = 'Data not found or invalid.Please check!';
                        $response['charge'] = "0";
                        $response['distance'] = "0";
                        $response['duration'] = "0";
                        return $response;
                    } else {
                        $response['error'] = true;
                        $response['message'] = 'Something went wrong...';
                        $response['charge'] = "0";
                        $response['distance'] = "0";
                        $response['duration'] = "0";
                        return $response;
                    }
                } else if (isset($result['body']['status']) && $result['body']['status'] == "OVER_QUERY_LIMIT") {
                    // You have exceeded the QPS limits. Billing has not been enabled on your account
                    $response['error'] = true;
                    $response['message'] = 'You have exceeded the QPS limits or billing not enabled may be.';
                    $response['charge'] = "0";
                    $response['distance'] = "0";
                    $response['duration'] = "0";
                    return $response;
                } else if (isset($result['body']['status']) && $result['body']['status'] == "INVALID_REQUEST") {
                    // indicating the API request was malformed, generally due to the missing input parameter
                    $response['error'] = true;
                    $response['message'] = 'Indicating the API request was malformed.';
                    $response['charge'] = "0";
                    $response['distance'] = "0";
                    $response['duration'] = "0";
                    return $response;
                } else if (isset($result['body']['status']) && $result['body']['status'] == "UNKNOWN_ERROR") {
                    // indicating an unknown error
                    $response['error'] = true;
                    $response['message'] = 'An unknown error occure.';
                    $response['charge'] = "0";
                    $response['distance'] = "0";
                    $response['duration'] = "0";
                    return $response;
                } else if (isset($result['body']['status']) && $result['body']['status'] == "ZERO_RESULTS") {
                    // indicating that the search was successful but returned no results. This may occur if the search was passed a bounds in a remote location.
                    $response['error'] = true;
                    $response['message'] = 'Data not found or invalid.Please check!';
                    $response['charge'] = "0";
                    $response['distance'] = "0";
                    $response['duration'] = "0";
                    return $response;
                } else {
                    $response['error'] = true;
                    $response['message'] = 'Something went wrong.';
                    $response['charge'] = "0";
                    $response['distance'] = "0";
                    $response['duration'] = "0";
                    return $response;
                }
            }
        } else {
            $response['error'] = true;
            $response['message'] = 'Sorry, We are not delivering on selected address';
            return $response;
        }
    }

    /** $courier: ['pincode' => customer pincode, 'units' => [seller_id => items], 'skip' => bool] for the "Courier charges" city method. */
    public static function getAllDeliveryCharge($latitudeFrom, $longitudeFrom, $seller_ids, $sub_total, array $courier = [])
    {
        // Interpolated into the distance SQL below: numbers only.
        $latitudeFrom = (float) $latitudeFrom;
        $longitudeFrom = (float) $longitudeFrom;
        $sellers = Seller::select('sellers.id', 'sellers.name', 'sellers.latitude', 'sellers.longitude', 'sellers.city_id', DB::raw("6371 * acos(cos(radians(" . $latitudeFrom . "))
                                * cos(radians(sellers.latitude)) * cos(radians(sellers.longitude) - radians(" . $longitudeFrom . "))
                                + sin(radians(" . $latitudeFrom . ")) * sin(radians(sellers.latitude))) AS distance"))
            ->leftJoin("cities", "sellers.city_id", "cities.id")->whereIn('sellers.id', $seller_ids)
            ->get();

        if ($sellers->isNotEmpty()) {

            $total_delivery_charge = 0;
            $data = array();
            foreach ($sellers as $seller) {
                $subData = array();


                $delivery = self::getDeliveryCharge($latitudeFrom, $longitudeFrom, $seller->latitude, $seller->longitude, $seller->city_id, $sub_total, [
                    'seller_id' => $seller->id,
                    'pincode' => (string) ($courier['pincode'] ?? ''),
                    'units' => (int) ($courier['units'][$seller->id] ?? 1),
                    'skip' => !empty($courier['skip']),
                ]);

                if (!is_array($delivery) || $delivery["error"] == true) {
                    $response['status'] = 0;
                    $message = is_array($delivery) ? (string) ($delivery["message"] ?? '') : '';
                    // Out of the delivery area is the customer's to fix. Anything else is the map service failing
                    // (wrong key, API not enabled, billing, quota): the customer gets a plain message, never Google's
                    // text, and the cause goes to the log (once in 5 minutes, as every cart view would repeat it).
                    if (stripos($message, 'not delivering') === false) {
                        $response['service_error'] = true;
                        if (\Illuminate\Support\Facades\Cache::add('delivery_charge_service_failed_logged', 1, now()->addMinutes(5))) {
                            Log::error('Delivery charge could not be calculated (map provider): ' . ($message ?: 'no answer'));
                        }
                        $message = __('delivery_charge_not_available_try_again');
                    }
                    $response['message'] = $message;
                    return $response;
                }

                $subData['seller_name'] = $seller->name;
                $subData['delivery_charge'] = $delivery["charge"];
                $subData['distance'] = $delivery["distance"];
                $subData['duration'] = $delivery["duration"];
                $total_delivery_charge += $delivery["charge"];
                array_push($data, $subData);
                $result['total_delivery_charge'] = $total_delivery_charge;
                $isRefundable = intval(Setting::get_value('is_delivery_charge_refundable') ?? 0);
                $result['is_delivery_charge_refundable'] = $isRefundable;
                $result['is_delivery_charges_refundable'] = $isRefundable;
                $result['sellers_info'] = $data;

                $response['status'] = 1;
                $response['message'] = 'Data fetched successfully.';
                $response['data'] = $result;
                return $response;
            }
        } else {
            $response['status'] = 0;
            $response['message'] =  __('sorry_we_are_not_delivering_on_selected_address');
            return $response;
        }
    }

    public static function getSellerCategories($seller_id)
    {
        $categories =  Category::whereIn('id', Seller::allowedCategoryIdsFor($seller_id))->orderBy('name', 'ASC')->get()->makeHidden(['has_child', 'has_active_child', 'translations']);
        return $categories;
    }

    public static function getSellerCategoriesTreeArray($seller_id)
    {
        if (!$seller_id) {
            return [];
        }
        // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = the list + sub-categories.
        $sellerCategoryIds = Seller::allowedCategoryIdsFor($seller_id);
        if (empty($sellerCategoryIds)) {
            return [];
        }
        // Load all categories once, then build a tree in memory to avoid N+1 queries.
        // `name` is translatable, so `translations` must be eager loaded too - otherwise
        // every `$category->name` access below fires its own lazy translation query.
        $allCategories = Category::query()
            ->select('id', 'parent_id', 'name', 'row_order')
            ->with('translations')
            ->get();

        $byParent = [];
        foreach ($allCategories as $category) {
            $byParent[$category->parent_id][] = $category;
        }

        foreach ($byParent as &$children) {
            usort($children, function ($a, $b) {
                $rowA = $a->row_order ?? 0;
                $rowB = $b->row_order ?? 0;
                if ($rowA === $rowB) {
                    return strcmp((string) $a->name, (string) $b->name);
                }
                return $rowA <=> $rowB;
            });
        }
        unset($children);

        // Expand to include all descendants using the in-memory tree.
        $allowed = array_fill_keys($sellerCategoryIds, true);
        $queue = $sellerCategoryIds;
        while (!empty($queue)) {
            $parentId = array_pop($queue);
            if (!isset($byParent[$parentId])) {
                continue;
            }
            foreach ($byParent[$parentId] as $child) {
                if (!isset($allowed[$child->id])) {
                    $allowed[$child->id] = true;
                    $queue[] = $child->id;
                }
            }
        }

        $result = [];
        self::collectSellerCategoriesTreeFromMap($byParent, $allowed, 0, 0, $result);
        return $result;
    }

    protected static function collectSellerCategoriesTreeFromMap(array $byParent, array $allowed, $parentId, $depth, array &$result)
    {
        if (!isset($byParent[$parentId])) {
            return;
        }

        foreach ($byParent[$parentId] as $category) {
            if (!isset($allowed[$category->id])) {
                continue;
            }
            $name = trim(strip_tags($category->name));
            $result[] = ['id' => $category->id, 'name' => $name, 'depth' => $depth, 'has_child' => isset($byParent[$category->id])];
            self::collectSellerCategoriesTreeFromMap($byParent, $allowed, $category->id, $depth + 1, $result);
        }
    }

    public static function getSellerCategoriesOptionsHtml($seller_id, $only_last_selecatble = false)
    {
        $list = self::getSellerCategoriesTreeArray($seller_id);
        $html = '';
        foreach ($list as $item) {
            $indent = str_repeat('&nbsp;&nbsp;', (int) $item['depth']);
            $name = htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8');
            $disabled = ($only_last_selecatble && !empty($item['has_child'])) ? ' disabled' : '';
            $html .= '<option value="' . (int) $item['id'] . '"' . $disabled . '>' . $indent . $name . '</option>';
        }
        return $html;
    }

    public static function getStatusOrderCount($seller_id = null, $order_type = null)
    {
        $moduleId = request()->header('X-Module-Id') ?: 1;
        $period = request('orderStatusPeriod', 'yearly');

        $dateFilter = '';
        if ($period === 'monthly') {
            $dateFilter = ' AND orders.created_at >= "' . Carbon::now()->subDays(30)->toDateTimeString() . '"';
        } elseif ($period === 'weekly') {
            $dateFilter = ' AND orders.created_at >= "' . Carbon::now()->subDays(7)->toDateTimeString() . '"';
        } elseif ($period === 'yearly') {
            $dateFilter = ' AND orders.created_at >= "' . Carbon::now()->subDays(365)->toDateTimeString() . '"';
        }

        $query = '(select count(orders.id) from orders where orders.active_status = order_status_lists.id AND orders.deleted_at IS NULL AND orders.module_id = ' . intval($moduleId) . $dateFilter . ') AS order_count';

        if (isset($seller_id) && $seller_id != "" && $seller_id != 0) {
            $orderIds = OrderItem::where('seller_id', $seller_id)->get()->pluck('order_id')->toArray();
            if (count($orderIds) > 0) {
                $query = '(select count(orders.id) from orders where orders.active_status = order_status_lists.id AND orders.module_id = ' . intval($moduleId) . $dateFilter . ' and orders.id IN (' . implode(",", array_unique($orderIds)) . ')) AS order_count';
            }
        }

        if ($order_type == 'doorstep') {
            $query = str_replace('orders.active_status = order_status_lists.id', 'orders.active_status = order_status_lists.id AND orders.order_type = "doorstep"', $query);
        } elseif ($order_type == 'selfpickup') {
            $query = str_replace('orders.active_status = order_status_lists.id', 'orders.active_status = order_status_lists.id AND orders.order_type = "selfpickup"', $query);
        }

        $statusQuery = OrderStatusList::select('order_status_lists.id', 'order_status_lists.status', DB::raw($query));

        if ($order_type == 'doorstep') {
            $statusQuery = $statusQuery->whereBetween('order_status_lists.id', [1, 8]);
        } elseif ($order_type == 'selfpickup') {
            $statusQuery = $statusQuery->whereBetween('order_status_lists.id', [7, 11]);
        }

        if ($order_type == 'selfpickup') {
            return $statusQuery->orderByRaw('CASE 
                WHEN order_status_lists.id IN (9,10,11) THEN order_status_lists.id 
                WHEN order_status_lists.id = 7 THEN 12 
                WHEN order_status_lists.id = 8 THEN 13 
                ELSE order_status_lists.id 
            END ASC')->get();
        }

        return $statusQuery->orderBy('order_status_lists.id', 'asc')->get();
    }

    public static function calculateRefundAmountForOrderItem($order, $orderItem)
    {
        if (!$order || !$orderItem) {
            return 0;
        }
        $itemSubTotal = floatval($orderItem->sub_total ?? 0);

        // Get total sub_total of all non-cancelled order items (for proportional share)
        $totalSubTotal = OrderItem::where('order_id', $order->id)
            ->where('status', '!=', OrderStatusList::$cancelled)
            ->sum('sub_total');

        if ($totalSubTotal <= 0) {
            return $itemSubTotal;
        }

        $itemShare = $itemSubTotal / $totalSubTotal;
        $amount = $itemSubTotal;

        // Proportional: deduct item's share of promo discount
        if (floatval($order->promo_discount ?? 0) > 0) {
            $promoDiscountForItem = floatval($order->promo_discount) * $itemShare;
            $amount -= $promoDiscountForItem;
        }

        // Proportional: add item's share of refundable additional charges
        $additional_charges = json_decode($order->additional_charges, true) ?? [];
        $refundable_charges_total = 0;
        foreach ($additional_charges as $charge) {
            if (isset($charge['is_refundable']) && $charge['is_refundable'] == 1) {
                $refundable_charges_total += floatval($charge['amount']);
            }
        }
        if ($refundable_charges_total > 0) {
            $amount += $refundable_charges_total * $itemShare;
        }

        return max(0, round($amount, 2));
    }

    public static function getOrderDetails($order_id, $exclude_cancelled_returned = false)
    {
        $order = Order::select(
            'orders.*',
            'orders.additional_charges',
            'orders.pickup_address',
            'orders.address as order_address',
            'orders.mobile as order_mobile',
            'orders.id as order_id',
            'orders.created_at as orders_created_at',
            'users.*',
            'users.name as user_name',
            'users.email as user_email',
            'users.mobile as user_mobile',
            'users.created_at as user_created_at',
            'users.country_code as user_country_code',
            'address.*',
            'address.address as customer_address',
            'address.landmark as customer_landmark',
            'address.area as customer_area',
            'address.pincode as customer_pincode',
            'address.city as customer_city',
            'address.state as customer_state',
            'address.country as customer_country',
            'address.latitude as customer_latitude',
            'address.longitude as customer_longitude',
            'sellers.id as seller_id',
            'sellers.name as seller_name',
            'sellers.mobile as seller_mobile',
            'sellers.email as seller_email',
            'sellers.store_name',
            'sellers.formatted_address as seller_formatted_address',
            'sellers.place_name as seller_place_name',
            'sellers.latitude as seller_latitude',
            'sellers.longitude as seller_longitude',
            'sellers.pickup_store_timings',
            'delivery_boys.name as delivery_boy_name',
            'delivery_boys.mobile as delivery_boy_mobile',
            'order_items.id as order_item_id',
            'os.id as active_status',
            'os.status as status_name',
            'orders.id'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('user_addresses as address', 'orders.address_id', '=', 'address.id')
            ->leftJoin('cities', 'address.city_id', '=', 'cities.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('delivery_boys', 'orders.delivery_boy_id', '=', 'delivery_boys.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->leftJoin('order_status_lists as os', 'orders.active_status', '=', 'os.id')
            ->where('orders.id', $order_id)
            ->groupBy('orders.id')
            ->first();
        if ($order) {
            $is_refundable = intval(Setting::get_value('is_delivery_charge_refundable') ?? 0);
            // `users.*` is selected above: never let the customer's credentials leave through the order JSON.
            $order->makeHidden(['password', 'remember_token', 'email_verification_code', 'fcm_id', 'api_token']);
            $order->is_delivery_charge_refundable = $is_refundable;
            $order->is_delivery_charges_refundable = $is_refundable;
            $order->additional_charges = json_decode($order->additional_charges ?? "[]");

            if ($order->order_type == 'selfpickup') {
                $pickupAddress = $order->pickup_address ?? [];
                if (is_string($pickupAddress)) {
                    $decoded = json_decode($pickupAddress, true);
                    $pickupAddress = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : ['pickup_store_address' => $pickupAddress, 'opening_time' => '', 'closing_time' => ''];
                }
                if (!is_array($pickupAddress)) {
                    $pickupAddress = [];
                }
                if ((empty($pickupAddress['opening_time']) || empty($pickupAddress['closing_time'])) && !empty($order->pickup_store_timings)) {
                    $sellerTimings = is_string($order->pickup_store_timings)
                        ? json_decode($order->pickup_store_timings, true) ?? []
                        : $order->pickup_store_timings;

                    if (is_array($sellerTimings)) {
                        $pickupAddress['opening_time'] = $pickupAddress['opening_time'] ?: ($sellerTimings['opening_time'] ?? '');
                        $pickupAddress['closing_time'] = $pickupAddress['closing_time'] ?: ($sellerTimings['closing_time'] ?? '');
                    }
                }

                $order->pickup_address = $pickupAddress;
            } else {
                $order->pickup_address = [];
            }
        }

        $order_items_query = Order::select(
            'order_items.*',
            'orders.mobile',
            'orders.total',
            'orders.delivery_charge',
            'orders.discount',
            'orders.promo_code',
            'orders.promo_discount',
            'orders.wallet_balance',
            'orders.final_total',
            'orders.payment_method',
            'orders.address',
            'orders.delivery_time',
            'users.name as user_name',
            'order_items.status as order_status',
            'sellers.name as seller_name',
            'products.id as product_id',
            'products.return_status',
            'products.return_days',
            DB::raw('CONCAT("' . \App\Helpers\MediaStorage::baseUrl() . '", "/", COALESCE(
                NULLIF(order_items.image, \'\'),
                NULLIF(products.image, \'\'),
                (SELECT pi.image FROM product_images pi WHERE pi.product_variant_id = order_items.product_variant_id ORDER BY pi.id ASC LIMIT 1),
                (SELECT pi.image FROM product_images pi WHERE pi.product_id = products.id AND pi.product_variant_id = 0 ORDER BY pi.id ASC LIMIT 1),
                "' . addslashes(Setting::get_value('placeholder_image') ?? '') . '"
            )) as image'),
            'os.id as active_status',
            'os.status as status_name'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->leftJoin('order_status_lists as os', 'order_items.active_status', '=', 'os.id')
            ->where('orders.id', $order_id);

        if ($exclude_cancelled_returned) {
            $order_items_query->whereNotIn('order_items.active_status', [7, 8]);
        }

        $order_items = $order_items_query->orderBy('order_items.id', 'DESC')->get();
        if (auth()->user()->role_id == 3) {
            $seller_id =  auth()->user()->seller->id;

            $seller_order_items_query = Order::select(
                'order_items.*',
                'orders.mobile',
                'orders.total',
                'orders.delivery_charge',
                'orders.discount',
                'orders.promo_code',
                'orders.promo_discount',
                'orders.wallet_balance',
                'orders.final_total',
                'orders.payment_method',
                'orders.address',
                'orders.delivery_time',
                'users.name as user_name',
                'order_items.status as order_status',
                'sellers.name as seller_name',
                'products.id as product_id',
                'products.return_status',
                'products.return_days',
                DB::raw('CONCAT("' . \App\Helpers\MediaStorage::baseUrl() . '", "/", COALESCE(
                NULLIF(order_items.image, \'\'),
                NULLIF(products.image, \'\'),
                (SELECT pi.image FROM product_images pi WHERE pi.product_variant_id = order_items.product_variant_id ORDER BY pi.id ASC LIMIT 1),
                (SELECT pi.image FROM product_images pi WHERE pi.product_id = products.id AND pi.product_variant_id = 0 ORDER BY pi.id ASC LIMIT 1),
                "' . addslashes(Setting::get_value('placeholder_image') ?? '') . '"
            )) as image'),
                'os.id as active_status',
                'os.status as status_name'
            )
                ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
                ->leftJoin('users', 'orders.user_id', '=', 'users.id')
                ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
                ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
                ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
                ->leftJoin('order_status_lists as os', 'order_items.active_status', '=', 'os.id')
                ->where('orders.id', $order_id)
                ->where('sellers.id', '=',  $seller_id);

            if ($exclude_cancelled_returned) {
                $seller_order_items_query->whereNotIn('order_items.active_status', [7, 8]);
            }

            $order_items = $seller_order_items_query->orderBy('order_items.id', 'DESC')->get();
        }

        // Add is_product_returned flag to each order item if product is requested for return
        $order_item_ids = $order_items->pluck('id')->toArray();
        if (!empty($order_item_ids)) {
            $returnRequests = ReturnRequest::where('order_id', $order_id)
                ->whereIn('order_item_id', $order_item_ids)
                ->where('status', '!=', ReturnStatusList::$rCancelled)
                ->pluck('order_item_id')
                ->toArray();

            foreach ($order_items as $order_item) {
                $order_item->is_product_returned = in_array($order_item->id, $returnRequests) ? 1 : 0;
            }
        } else {
            foreach ($order_items as $order_item) {
                $order_item->is_product_returned = 0;
            }
        }

        // Add seller, delivery boy, status translations per order item and order.
        // If Content-Language header is passed: single-language format { lang, name }.
        // If not passed: all-language format { en: "...", hi: "..." } for admin panel.
        if ($order_items->isNotEmpty()) {
            $contentLanguage = request() ? request()->header('Content-Language') : null;
            $useContentLanguage = $contentLanguage !== null && trim((string) $contentLanguage) !== '';

            $languageService = app(LanguageService::class);
            $activeLangCodes = collect($languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();
            $defaultLang = $languageService->getDefaultLanguage();
            $defaultCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';

            if ($useContentLanguage) {
                // Single language: Content-Language passed
                $langCode = LanguageService::getCurrentCode() ?? 'en';
                $sellerIds = array_unique(array_merge(
                    $order_items->pluck('seller_id')->filter()->unique()->values()->toArray(),
                    $order && isset($order->seller_id) ? [$order->seller_id] : []
                ));
                $sellerNameMap = [];
                $storeNameMap = [];
                if (!empty($sellerIds)) {
                    foreach (Seller::whereIn('id', $sellerIds)->with('translations')->get(['id', 'name', 'store_name']) as $s) {
                        $sellerNameMap[$s->id] = ['lang' => $langCode, 'name' => $s->name ?? ''];
                        $storeNameMap[$s->id] = ['lang' => $langCode, 'name' => $s->store_name ?? ''];
                    }
                }
                $deliveryBoyIds = $order && ($order->delivery_boy_id ?? 0) ? [$order->delivery_boy_id] : [];
                $deliveryBoyNameMap = [];
                if (!empty($deliveryBoyIds)) {
                    foreach (DeliveryBoy::whereIn('id', $deliveryBoyIds)->with('translations')->get(['id', 'name']) as $db) {
                        $deliveryBoyNameMap[$db->id] = ['lang' => $langCode, 'name' => $db->name ?? ''];
                    }
                }
                $statusIds = array_unique(array_merge(
                    $order_items->pluck('active_status')->filter()->unique()->values()->toArray(),
                    $order && ($order->active_status ?? 0) ? [$order->active_status] : []
                ));
                $statusNameMap = [];
                $previousLocale = app()->getLocale();
                app()->setLocale($langCode);
                foreach ($statusIds as $sid) {
                    $sid = (int) $sid;
                    $translated = OrderStatusList::getTranslatedName($sid);
                    $fallback = ($order && ($order->active_status ?? 0) == $sid) ? ($order->status_name ?? '') : ($order_items->firstWhere('active_status', $sid)->status_name ?? '');
                    $statusNameMap[$sid] = ['lang' => $langCode, 'name' => $translated !== '' ? $translated : $fallback];
                }
                app()->setLocale($previousLocale);
                foreach ($order_items as $item) {
                    $item->seller_name_translation = $sellerNameMap[$item->seller_id ?? 0] ?? ['lang' => $langCode, 'name' => $item->seller_name ?? ''];
                    $statusEntry = $statusNameMap[$item->active_status ?? 0] ?? ['name' => $item->status_name ?? ''];
                    $item->order_status_name = $statusEntry['name'] ?? $item->status_name ?? '';
                }
                if ($order) {
                    $order->seller_name_translation = $sellerNameMap[$order->seller_id ?? 0] ?? ['lang' => $langCode, 'name' => $order->seller_name ?? ''];
                    $order->store_name_translation = $storeNameMap[$order->seller_id ?? 0] ?? ['lang' => $langCode, 'name' => $order->store_name ?? ''];
                    $order->delivery_boy_name_translation = $deliveryBoyNameMap[$order->delivery_boy_id ?? 0] ?? ['lang' => $langCode, 'name' => $order->delivery_boy_name ?? ''];
                    $statusEntry = $statusNameMap[$order->active_status ?? 0] ?? ['name' => $order->status_name ?? ''];
                    $order->order_status_name = $statusEntry['name'] ?? $order->status_name ?? '';
                }
            } else {
                // All languages: Content-Language not passed (admin panel)
                $sellerIds = array_unique(array_merge(
                    $order_items->pluck('seller_id')->filter()->unique()->values()->toArray(),
                    $order && isset($order->seller_id) ? [$order->seller_id] : []
                ));
                $sellerNameMap = [];
                $storeNameMap = [];
                if (!empty($sellerIds)) {
                    foreach (Seller::whereIn('id', $sellerIds)->with('translations')->get(['id', 'name', 'store_name']) as $s) {
                        $nameByCode = [];
                        $storeByCode = [];
                        foreach ($s->getAllActiveLanguageTranslations() as $t) {
                            $code = $t['language_code'] ?? '';
                            if ($code !== '') {
                                $nameByCode[$code] = trim((string) ($t['name'] ?? ''));
                                $storeByCode[$code] = trim((string) ($t['store_name'] ?? ''));
                            }
                        }
                        $defaultName = $nameByCode[$defaultCode] ?? $s->getAttributeValue('name') ?? '';
                        $defaultStore = $storeByCode[$defaultCode] ?? $s->getAttributeValue('store_name') ?? '';
                        $nameObj = (object) [];
                        $storeObj = (object) [];
                        foreach ($activeLangCodes as $code) {
                            $nameObj->{$code} = ($nameByCode[$code] ?? '') !== '' ? $nameByCode[$code] : $defaultName;
                            $storeObj->{$code} = ($storeByCode[$code] ?? '') !== '' ? $storeByCode[$code] : $defaultStore;
                        }
                        $sellerNameMap[$s->id] = (array) $nameObj === [] ? (object) ['en' => $s->getAttributeValue('name') ?? ''] : $nameObj;
                        $storeNameMap[$s->id] = (array) $storeObj === [] ? (object) ['en' => $s->getAttributeValue('store_name') ?? ''] : $storeObj;
                    }
                }
                $deliveryBoyIds = $order && ($order->delivery_boy_id ?? 0) ? [$order->delivery_boy_id] : [];
                $deliveryBoyNameMap = [];
                if (!empty($deliveryBoyIds)) {
                    foreach (DeliveryBoy::whereIn('id', $deliveryBoyIds)->with('translations')->get(['id', 'name']) as $db) {
                        $nameByCode = [];
                        foreach ($db->getAllActiveLanguageTranslations() as $t) {
                            $code = $t['language_code'] ?? '';
                            if ($code !== '') {
                                $nameByCode[$code] = trim((string) ($t['name'] ?? ''));
                            }
                        }
                        $defaultName = $nameByCode[$defaultCode] ?? $db->getAttributeValue('name') ?? '';
                        $nameObj = (object) [];
                        foreach ($activeLangCodes as $code) {
                            $nameObj->{$code} = ($nameByCode[$code] ?? '') !== '' ? $nameByCode[$code] : $defaultName;
                        }
                        $deliveryBoyNameMap[$db->id] = (array) $nameObj === [] ? (object) ['en' => $db->getAttributeValue('name') ?? ''] : $nameObj;
                    }
                }
                $statusIds = array_unique(array_merge(
                    $order_items->pluck('active_status')->filter()->unique()->values()->toArray(),
                    $order && ($order->active_status ?? 0) ? [$order->active_status] : []
                ));
                $statusNameMap = [];
                $previousLocale = app()->getLocale();
                $previousLangCode = app()->has('lang_code') ? app('lang_code') : null;
                foreach ($statusIds as $sid) {
                    $sid = (int) $sid;
                    $key = OrderStatusList::getTranslationKey($sid);
                    $nameObj = (object) [];
                    if ($key !== '') {
                        foreach ($activeLangCodes as $code) {
                            app()->setLocale($code);
                            app()->instance('lang_code', $code);
                            $nameObj->{$code} = __($key);
                        }
                    }
                    $fallback = ($order && ($order->active_status ?? 0) == $sid) ? ($order->status_name ?? '') : ($order_items->firstWhere('active_status', $sid)->status_name ?? '');
                    $statusNameMap[$sid] = (array) $nameObj === [] ? (object) ['en' => $fallback] : $nameObj;
                }
                app()->setLocale($previousLocale);
                if ($previousLangCode !== null) {
                    app()->instance('lang_code', $previousLangCode);
                }
                foreach ($order_items as $item) {
                    $item->seller_name_translation = $sellerNameMap[$item->seller_id ?? 0] ?? (object) ['en' => $item->seller_name ?? ''];
                    $item->status_name_translation = $statusNameMap[$item->active_status ?? 0] ?? (object) ['en' => $item->status_name ?? ''];
                    $sid = (int) ($item->active_status ?? 0);
                    $item->order_status_name = OrderStatusList::getTranslatedName($sid) ?: ($item->status_name ?? '');
                }
                if ($order) {
                    $order->seller_name_translation = $sellerNameMap[$order->seller_id ?? 0] ?? (object) ['en' => $order->seller_name ?? ''];
                    $order->store_name_translation = $storeNameMap[$order->seller_id ?? 0] ?? (object) ['en' => $order->store_name ?? ''];
                    $order->delivery_boy_name_translation = $deliveryBoyNameMap[$order->delivery_boy_id ?? 0] ?? (object) ['en' => $order->delivery_boy_name ?? ''];
                    $order->status_name_translation = $statusNameMap[$order->active_status ?? 0] ?? (object) ['en' => $order->status_name ?? ''];
                    $order->order_status_name = OrderStatusList::getTranslatedName((int) ($order->active_status ?? 0)) ?: ($order->status_name ?? '');
                }
            }
        }

        // Prices with tax for each order item. tax_amount is stored per unit and is the tax on the price actually charged
        // (the discounted price when there is one), so the original price gets its own tax at the same rate: adding the
        // discounted price's tax to it showed a price that never existed (120 + 5.4 = 125.4 instead of 126).
        foreach ($order_items as $item) {
            // Joined query rows are not cast by OrderItem: decode the JSON snapshot to an array.
            if (is_string($item->tax_breakdown ?? null)) {
                $item->tax_breakdown = json_decode($item->tax_breakdown, true);
            }
            $tax_amount = (float) ($item->tax_amount ?? 0);
            $basePrice = (float) ($item->price ?? 0);
            $baseDiscounted = (float) ($item->discounted_price ?? 0);
            $charged = $baseDiscounted > 0 ? $baseDiscounted : $basePrice;
            $taxRate = $charged > 0 ? $tax_amount / $charged : ((float) ($item->tax_percentage ?? 0)) / 100;
            $item->price = (float) self::doubleNumber($basePrice * (1 + $taxRate));
            $item->discounted_price = (float) self::doubleNumber($baseDiscounted > 0 ? $baseDiscounted + $tax_amount : 0);
            // What one unit really cost, with tax and add-ons: always unit x quantity = sub_total.
            $quantity = (int) ($item->quantity ?? 0);
            $item->charged_unit_price = (float) self::doubleNumber($quantity > 0 ? ((float) $item->sub_total) / $quantity : $charged + $tax_amount);

            // Fetch prescriptions for this order item
            $itemPrescriptions = DB::table('order_prescription_items as opi')
                ->join('order_prescriptions as op', 'opi.order_prescription_id', '=', 'op.id')
                ->where('opi.order_item_id', $item->id)
                ->select('op.image')
                ->get();
            
            $prescriptionUrls = [];
            foreach ($itemPrescriptions as $ip) {
                $prescriptionUrls[] = \App\Helpers\MediaStorage::url($ip->image);
            }
            $item->prescriptions = $prescriptionUrls;
        }

        // Display order placed time using admin date/time format (store settings)
        if ($order && !empty($order->orders_created_at)) {
            $order->orders_created_at = self::formatDateTime($order->orders_created_at);
        }

        // Resolve each item's selected_addon_ids (raw JSON here since this is a raw select, not
        // the OrderItem model's array-cast attribute) into selected_addons [{id,name,price}] for
        // the admin/seller order detail view and invoice - same batching pattern the customer
        // app's cart/order responses already use, so admin/seller can see what add-ons a
        // delivered order actually included.
        if ($order_items->isNotEmpty()) {
            foreach ($order_items as $item) {
                $ids = $item->selected_addon_ids;
                if (is_string($ids)) {
                    $ids = json_decode($ids, true);
                }
                $item->selected_addon_ids = is_array($ids) ? $ids : [];
            }

            $addonOptionIds = $order_items->flatMap(fn($item) => $item->selected_addon_ids)->unique()->filter()->values();
            $addonOptionsById = $addonOptionIds->isEmpty()
                ? collect()
                : \App\Models\AddonOption::whereIn('id', $addonOptionIds)->select('id', 'name', 'price')->get()->keyBy('id');

            foreach ($order_items as $item) {
                $item->selected_addons = collect($item->selected_addon_ids)
                    ->map(fn($id) => $addonOptionsById->get($id))
                    ->filter()
                    ->values();
                unset($item->selected_addon_ids);
            }
        }

        return array("order" => $order, "order_items" => $order_items);
    }

    public static function generateOrderInvoice($data)
    {
        // Screen invoice (panel page and the customer app's `invoice` API): title, logo and notes follow the
        // invoice settings - the seller's own for a seller, else the admin's.
        if (!isset($data['invoice_cfg'])) {
            $user = auth()->user();
            $sellerId = (int) ($user->role_id ?? 0) === \App\Models\Role::$roleSeller ? (int) optional($user->seller)->id : 0;
            $data['invoice_cfg'] = $sellerId
                ? \App\Services\InvoiceSettingsService::forSeller($sellerId)['invoice']
                : \App\Services\InvoiceSettingsService::forAdmin()['invoice'];
        }
        self::documentLocale();
        // Seller-wise invoices: one page per seller (a seller sees only their own), "<invoice no>-1, -2...".
        $sets = empty($data['is_sample']) ? \App\Services\SellerInvoiceSplit::invoiceDataSets($data, self::invoiceViewerSellerId()) : null;
        $pages = [];
        foreach ($sets ?? [$data] as $set) {
            $set['invoice_number'] = self::invoiceNumberFor($set, $set['invoice_cfg']);
            $pages[] = view('invoice', $set)->render();
        }
        return implode('<div class="invoice-seller-break" style="page-break-after:always;break-after:page;height:24px"></div>', $pages);
    }

    /** Seller id of the logged-in seller (their invoices show only their own part), null for admins and customers. */
    public static function invoiceViewerSellerId(): ?int
    {
        $user = auth()->user();
        if (!$user || (int) ($user->role_id ?? 0) !== \App\Models\Role::$roleSeller) {
            return null;
        }
        $id = (int) optional($user->seller)->id;
        return $id ?: null;
    }

    /** orderInvoiceNumber() plus the seller suffix of a seller-wise invoice ("INV-12-2", or "<order id>-2" when numbering is off). */
    public static function invoiceNumberFor(array $data, array $cfg): ?string
    {
        $number = self::orderInvoiceNumber($data, $cfg);
        if (!empty($data['invoice_suffix'])) {
            $number = ($number ?? (string) ($data['order']->order_id ?? $data['order']->id ?? '')) . $data['invoice_suffix'];
        }
        return $number;
    }

    /**
     * The invoice number of an order (Invoice settings > Invoice numbering), given on first print and stored; null when
     * numbering is off. The settings preview (sample data) only shows the next number, it stores nothing.
     */
    public static function orderInvoiceNumber(array $data, array $cfg): ?string
    {
        $numbering = $cfg['numbering'] ?? [];
        $order = $data['order'] ?? null;
        if (empty($numbering['enabled']) || !$order) {
            return null;
        }
        if (!empty($data['is_sample'])) {
            return \App\Services\InvoiceNumbering::preview('invoice', $numbering, $numbering['seller_id'] ?? null);
        }
        $orderId = (int) ($order->order_id ?? $order->id ?? 0);
        $date = \Carbon\Carbon::parse($order->orders_created_at ?? $order->created_at ?? now());
        return \App\Services\InvoiceNumbering::assign('invoice', $orderId, $numbering, $date, $numbering['seller_id'] ?? null);
    }

    /**
     * Invoice PDF of an order. The response is unchanged for every caller (admin, seller, customer app): mPDF sends
     * it inline as "Invoice-No:#<id>.pdf". Only the content follows the invoice settings: $cfg (a seller's settings
     * for the seller panel), else the admin settings.
     */
    public static function downloadOrderInvoice($order_id, ?array $cfg = null, bool $maskCustomer = false)
    {
        $data = CommonHelper::getOrderDetails($order_id, true);
        if (!$data["order"]) {
            return CommonHelper::responseError('order_not_found_4');
        }
        if ($maskCustomer) {
            self::maskOrderData($data); // a seller whose "customer details" switch is off
        }
        $cfg = $cfg ?? \App\Services\InvoiceSettingsService::forAdmin()['invoice'];
        $mpdf = self::invoiceMpdf($data, $cfg);
        return $mpdf->Output("Invoice-No:#" . $order_id . '.pdf', Destination::INLINE);
    }

    /** True when the invoice paper is a narrow roll (single-column template). */
    public static function isNarrowInvoice(array $cfg): bool
    {
        return in_array($cfg['size'], \App\Services\InvoiceSettingsService::NARROW_SIZES, true)
            || ($cfg['size'] === 'custom' && (float) $cfg['custom_width'] < 100);
    }

    /** The invoice HTML for $cfg (also used by the settings preview). */
    public static function invoiceDocumentHtml(array $data, array $cfg): string
    {
        self::documentLocale();
        self::AdditionalChargesArray($data['order']);
        $data['invoice_cfg'] = $cfg;
        $data['size'] = $cfg['size'];
        $data['invoice_number'] = self::invoiceNumberFor($data, $cfg);
        return view(self::isNarrowInvoice($cfg) ? 'invoice_thermal' : 'invoiceMpdf', $data)->render();
    }

    /**
     * mPDF with the invoice written to it, on the paper the settings ask for. $into: append this order's pages to a
     * document already started (one PDF of several orders, see OrderDocumentsApiController), each order on a new page.
     */
    public static function invoiceMpdf(array $data, array $cfg, ?Mpdf $into = null): Mpdf
    {
        // Seller-wise invoices: one page (or roll) per seller; a seller gets only their own.
        $sets = empty($data['is_sample']) ? \App\Services\SellerInvoiceSplit::invoiceDataSets($data, self::invoiceViewerSellerId()) : null;
        $pages = array_map(fn ($set) => self::invoiceDocumentHtml($set, $cfg), $sets ?? [$data]);
        $sizes = \App\Services\InvoiceSettingsService::INVOICE_SIZES;
        $paper = self::pdfPaper($sizes, $cfg['size'], $cfg);
        $roll = in_array($cfg['size'], \App\Services\InvoiceSettingsService::NARROW_SIZES, true);
        return self::writeDocumentPages($pages, $paper, $roll, $into);
    }

    /**
     * Writes the pages of one order document (invoice / delivery receipt): the first page on the document's paper,
     * each next one on a new page (a roll gets a sheet as long as its content). $into = a document already holding
     * other orders: this order starts on a new page of its own paper.
     */
    private static function writeDocumentPages(array $pages, array $paper, bool $roll, ?Mpdf $into = null): Mpdf
    {
        if (!$pages) {
            return $into ?? new Mpdf($paper + self::documentMpdfOptions()); // nothing of this order to print
        }
        if ($roll) {
            $paper['format'] = [(float) $paper['format'][0], self::rollHeightFor($pages[0], $paper)];
        }
        $mpdf = $into ?? new Mpdf($paper + self::documentMpdfOptions());
        foreach ($pages as $i => $html) {
            if ($i > 0) {
                if ($roll) {
                    $mpdf->AddPageByArray(['sheet-size' => [(float) $paper['format'][0], self::rollHeightFor($html, $paper)]]);
                } else {
                    $mpdf->AddPage();
                }
            } elseif ($into !== null) {
                $mpdf->AddPageByArray([
                    'sheet-size' => $paper['format'],
                    'margin-left' => $paper['margin_left'], 'margin-right' => $paper['margin_right'],
                    'margin-top' => $paper['margin_top'], 'margin-bottom' => $paper['margin_bottom'],
                ]);
            }
            $mpdf->WriteHTML($html);
        }
        return $mpdf;
    }

    /**
     * Delivery receipt PDF of an order, sent like the invoice (mPDF inline, "Delivery-Receipt-<id>.pdf").
     * Settings: see InvoiceSettingsService::receiptConfigFor (admin delivery boy → admin, seller fleet → that seller).
     * A seller gets a receipt of their own items only (getOrderDetails scopes to the logged-in seller).
     */
    public static function downloadDeliveryReceipt($order_id, ?int $viewerSellerId = null, ?string $size = null, bool $maskCustomer = false)
    {
        $data = self::deliveryReceiptData((int) $order_id, $viewerSellerId);
        if ($data && $maskCustomer) {
            self::maskOrderData($data);
        }
        if (!$data) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $mpdf = self::deliveryReceiptMpdf($data, $data['receipt_cfg'], $size);
        return $mpdf->Output('Delivery-Receipt-' . $order_id . '.pdf', Destination::INLINE);
    }

    /** {order, order_items, receipt_cfg, receipt_meta} for a receipt, or null when the order is not found. */
    public static function deliveryReceiptData(int $orderId, ?int $viewerSellerId = null): ?array
    {
        $data = self::getOrderDetails($orderId, true);
        if (empty($data['order'])) {
            return null;
        }
        self::AdditionalChargesArray($data['order']);
        $itemIds = collect($data['order_items'])->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        $resolved = \App\Services\InvoiceSettingsService::receiptConfigFor($orderId, $itemIds, $viewerSellerId);

        // The whole order in this receipt → the order's amount due; one seller's parcel → that parcel's value.
        $allActive = OrderItem::where('order_id', $orderId)->whereNotIn('active_status', [7, 8])->count();
        $partial = $allActive > count($itemIds);
        $order = $data['order'];
        $data['receipt_cfg'] = $resolved['cfg'];
        $data['receipt_meta'] = [
            'partial' => $partial,
            'collect' => $partial ? (float) collect($data['order_items'])->sum('sub_total') : (float) ($order->remaining_final ?: $order->final_total),
            'owner' => $resolved['owner'],
            'seller_id' => $resolved['seller_id'],
        ];
        return $data;
    }

    public static function deliveryReceiptDocumentHtml(array $data, array $cfg, ?string $size = null): string
    {
        $sizes = \App\Services\InvoiceSettingsService::RECEIPT_SIZES;
        self::documentLocale();
        $data['size'] = ($size !== null && isset($sizes[$size])) ? $size : $cfg['size'];
        $data['receipt_cfg'] = $cfg;
        return view('delivery_receipt', $data)->render();
    }

    /** $into: append this order's slips to a document already started (see invoiceMpdf). */
    public static function deliveryReceiptMpdf(array $data, array $cfg, ?string $size = null, ?Mpdf $into = null): Mpdf
    {
        $sizes = \App\Services\InvoiceSettingsService::RECEIPT_SIZES;
        $size = ($size !== null && isset($sizes[$size])) ? $size : $cfg['size'];
        // Seller-wise invoices: one separate delivery slip per seller ("#<order>-2"), with that seller's store, items and
        // own amount to collect (their share of the order), never the whole order's total. A seller only has their own
        // items here (getOrderDetails), so they get only their own slip.
        $sets = empty($data['is_sample']) ? \App\Services\SellerInvoiceSplit::invoiceDataSets($data) : null;
        if ($sets) {
            foreach ($sets as &$set) {
                $set['receipt_meta'] = array_merge($data['receipt_meta'] ?? [], ['partial' => false, 'collect' => (float) $set['order']->final_total]);
                $set['receipt_suffix'] = $set['invoice_suffix'];
            }
            unset($set);
        }
        $pages = array_map(fn ($set) => self::deliveryReceiptDocumentHtml($set, $cfg, $size), $sets ?? [$data]);
        $paper = self::pdfPaper($sizes, $size);
        $roll = in_array($size, \App\Services\InvoiceSettingsService::NARROW_SIZES, true);
        return self::writeDocumentPages($pages, $paper, $roll, $into);
    }

    /**
     * Language of a generated document (invoice, delivery receipt, POS invoice): the request's Content-Language when
     * it names an installed language (customer / delivery apps), else the app locale (panel language).
     */
    public static function documentLocale(): string
    {
        self::resolveResponseLanguage();
        return App::getLocale();
    }

    /** True when a language is written right to left: supported_languages.type, else a list of RTL language codes. */
    public static function isRtlLocale(?string $locale = null): bool
    {
        static $cache = [];
        $code = strtolower(trim((string) ($locale ?? App::getLocale())));
        if (!array_key_exists($code, $cache)) {
            $base = explode('-', str_replace('_', '-', $code))[0];
            $type = null;
            try {
                $type = \App\Models\SupportedLanguage::whereIn('code', array_unique([$code, $base]))->value('type');
            } catch (\Throwable $e) {
                // No database (install) - use the list below.
            }
            $cache[$code] = $type !== null && $type !== ''
                ? strtoupper((string) $type) === 'RTL'
                : in_array($base, ['ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ug', 'yi', 'ku', 'dv'], true);
        }
        return $cache[$code];
    }

    /** mPDF options of the order documents: a font per script (Arabic, Hebrew, Devanagari, CJK...) and the text direction. */
    public static function documentMpdfOptions(): array
    {
        $rtl = self::isRtlLocale();
        // RTL: a sign the Arabic / Hebrew font lacks (e.g. the rupee sign next to an Arabic label) comes from another font.
        return ['autoScriptToLang' => true, 'autoLangToFont' => true, 'directionality' => $rtl ? 'rtl' : 'ltr', 'useSubstitutions' => $rtl];
    }

    /** mPDF page config for one paper size; 'custom' takes the saved width / height (mm). */
    public static function pdfPaper(array $sizes, string $size, array $cfg = []): array
    {
        $paper = $sizes[$size] ?? $sizes['a4'];
        if ($size === 'custom') {
            $paper['format'] = [(float) ($cfg['custom_width'] ?? 80), (float) ($cfg['custom_height'] ?? 297)];
        }
        return [
            'format' => $paper['format'],
            'margin_left' => $paper['margin'],
            'margin_right' => $paper['margin'],
            'margin_top' => $paper['margin'],
            'margin_bottom' => $paper['margin'],
        ];
    }

    /** Height (mm) a roll needs for this content: rendered once on a very long page and measured. */
    private static function rollHeightFor(string $html, array $paper): float
    {
        $probe = new Mpdf(['format' => [(float) $paper['format'][0], 5000.0]] + $paper + self::documentMpdfOptions());
        $probe->WriteHTML($html);
        $used = (float) $probe->y + (float) $paper['margin_bottom'] + 2;
        unset($probe);
        return max((float) $paper['format'][0], min(5000.0, round($used, 1)));
    }

    public static function getFirebaseKeys()
    {
        $firebase_array = array(
            "firebase_apiKey" => "",
            "authDomain" => "",
            "databaseURL" => "",
            "projectId" => "",
            "storageBucket" => "",
            "messagingSenderId" => "",
            "appId" => "",
            "measurementId" => "",
            "jsonFile" => ""
        );
        // jsonFile is the service account (it holds a private key): it lives only in config/firebase.json, and this
        // list also feeds the public settings endpoint, so it is never read back from the settings table.
        $variables = array_values(array_diff(array_keys($firebase_array), ['jsonFile']));
        return Setting::whereIn('variable', $variables)->get();
    }

    public static function getMailSetting($user_type, $user_id)
    {
        return MailSetting::where(['user_type' => $user_type, 'user_id' => $user_id])->get();
    }

    public static function saveMailSetting($user_id, $user_type, $status_ids, $mail_statuses, $mobile_statuses, $sms_statuses)
    {

        foreach ($status_ids as $key => $status_id) {
            $setting = MailSetting::where(['user_type' => $user_type, 'user_id' => $user_id, 'order_status_id' => $status_id])->first() ?? new MailSetting();
            $setting->user_type = $user_type;
            $setting->user_id = $user_id;
            $setting->order_status_id = $status_id;
            $setting->mail_status = $mail_statuses[$key];
            $setting->mobile_status = $mobile_statuses[$key];
            $setting->sms_status = $sms_statuses[$key];
            $setting->save();
        }
    }
    public static function setDefaultMailSetting($user_id, $user_type)
    {
        $status_ids = OrderStatusList::get()->pluck('id')->toArray();
        $mail_statuses = array_fill(0, count($status_ids), 1);
        $mobile_statuses = $mail_statuses;
        $sms_statuses = array_fill(0, count($status_ids), 1);
        self::saveMailSetting($user_id, $user_type, $status_ids, $mail_statuses, $mobile_statuses, $sms_statuses);
    }

    /**
     * Sends an email in the background (SendMailJob on the "mail" queue, or after the response when no worker runs).
     * Use sendMail() instead when the caller must know the result (codes, password reset, test mail).
     * $data is serialised into the job: pass arrays and strings, not request objects or closures.
     */
    public static function queueMail($to, $subject, $data = []): void
    {
        $to = trim((string) $to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $data = is_array($data) ? $data : [];
        // Settings > Notification Settings: callers tag the mail with 'notify_event' / 'notify_audience'.
        if (isset($data['notify_event'])) {
            $allowed = \App\Support\NotificationChannels::enabled((string) $data['notify_event'], (string) ($data['notify_audience'] ?? 'customer'), 'mail');
            unset($data['notify_event'], $data['notify_audience']);
            if (!$allowed) {
                return;
            }
        }
        \App\Support\Background::job(new \App\Jobs\SendMailJob($to, (string) $subject, $data), \App\Support\Background::MAIL);
    }

    /** Point Laravel's mailer at the store's SMTP settings (Store Settings > Mail). */
    public static function applyMailConfig(): void
    {
        $mailer = Setting::get_value('mailer') ?: 'smtp';
        // Same settings as the last mail in this process: keep the open SMTP connection. Purging it for every mail
        // made each one log in to the server again (about 1.5 s on Gmail), and an order status change sends ~6 mails.
        static $appliedSignature = null;
        $signature = md5(json_encode([$mailer, Setting::get_value('smtp_host'), Setting::get_value('smtp_port'),
            Setting::get_value('smtp_from_mail'), Setting::get_value('smtp_email_password'), Setting::get_value('smtp_encryption_type'),
            Setting::get_value('app_name')]));
        if ($appliedSignature === $signature) {
            return;
        }
        $appliedSignature = $signature;
        Config::set('mail', [
            'driver' => $mailer,
            'host' => Setting::get_value('smtp_host'),
            'username' => Setting::get_value('smtp_from_mail'),
            'password' => Setting::get_value('smtp_email_password'),
            'port' => ($port = Setting::get_value('smtp_port')) !== null && $port !== '' ? (int) $port : null,
            'encryption' => Setting::get_value('smtp_encryption_type'),
            // Seconds to wait for the mail server (none before: a stalled server held the request until PHP's limit).
            'timeout' => 15,
            'from' => [
                'address' => Setting::get_value('smtp_from_mail'),
                'name' => Setting::get_value('app_name'),
            ],
        ]);
        Mail::purge($mailer);
    }

    public static function sendMail($to, $subject, $data)
    {
        // An email must never break the request that triggered it (order cancel, status change, …).
        // Skip quietly when mail is not set up yet or the address is unusable, and log why.
        $from = trim((string) Setting::get_value('smtp_from_mail'));
        $host = trim((string) Setting::get_value('smtp_host'));
        if ($host === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            \Log::warning('Mail not sent: SMTP is not configured (Store Settings > Mail).', ['subject' => $subject]);
            return false;
        }
        if (!filter_var(trim((string) $to), FILTER_VALIDATE_EMAIL)) {
            \Log::warning('Mail not sent: invalid recipient address.', ['to' => $to, 'subject' => $subject]);
            return false;
        }

        self::applyMailConfig();

        $app_name = Setting::get_value('app_name');
        $mailData = array(
            'to' => $to,
            'subject' => $subject,
            'name' => $data['name'] ?? "",
            'app_name' => $app_name,
            'support_email' => Setting::get_value('smtp_from_mail'),
        );
        if (!is_array($data)) {
            $data = [];
        }

        $data['app_name'] = $app_name;
        $data['subject'] = $data['subject'] ?? $subject; // some templates show their own subject line
        // 'without_layout' => true sends only the message, without the store's header and footer (Send Mail option).
        $view = !empty($data['without_layout']) ? 'mail_plain' : 'mail';

        try {
            Mail::send($view, $data, function ($message) use ($mailData) {
                $message->to($mailData['to'], $mailData['name'])->subject($mailData['subject'])->from($mailData['support_email'], $mailData["app_name"]);
            });
        } catch (\Throwable $e) {
            \Log::error('Mail not sent: ' . $e->getMessage(), ['to' => $to, 'subject' => $subject]);
            return false;
        }
        return true;
    }
    public static function sendMailAdminStatus($adminType, $admin, $status, $email)
    {
        $app_name = Setting::get_value('app_name');
        $subject = "";
        $data = array();
        if ($adminType == "seller") {
            if (isset($status) && $status == Seller::$statusRegistered) {
                $status_name = Seller::$Registered;
                $subject = __('mail_subject_account_status_successfully', ['status' => $status_name]);
            } else if (isset($status) && $status == Seller::$statusActive) {
                $status_name = Seller::$Active;
                $subject = __('mail_subject_account_activated');
            } else if (isset($status) && $status == Seller::$statusDeactivated) {
                $status_name = Seller::$Deactivated;
                $subject = __('mail_subject_account_status_by_admin', ['status' => $status_name, 'app_name' => $app_name]);
            } else if (isset($status) && $status == Seller::$statusRejected) {
                $status_name = Seller::$Rejected;
                $subject = __('mail_subject_account_status_by_admin', ['status' => $status_name, 'app_name' => $app_name]);
            } else if (isset($status) && $status == Seller::$statusBlocked) {
                // Blocked = rejected permanently (or an account blocked by the admin).
                $status_name = Seller::$Blocked;
                $subject = __('mail_subject_account_status_by_admin', ['status' => $status_name, 'app_name' => $app_name]);
            }
            $data['seller'] = $admin;
            $data['type'] = "seller_status";
        } else {
            if (isset($status) && $status == DeliveryBoy::$statusRegistered) {
                $status_name = DeliveryBoy::$Registered;
                $subject = __('mail_subject_account_status_successfully', ['status' => $status_name]);
            } else if (isset($status) && $status == DeliveryBoy::$statusActive) {
                $status_name = DeliveryBoy::$Active;
                $subject = __('mail_subject_account_activated');
            } else if (isset($status) && $status == DeliveryBoy::$statusDeactivated) {
                $status_name = DeliveryBoy::$Deactivated;
                $subject = __('mail_subject_account_status_by_admin', ['status' => $status_name, 'app_name' => $app_name]);
            } else if (isset($status) && $status == DeliveryBoy::$statusRejected) {
                $status_name = DeliveryBoy::$Rejected;
                $subject = __('mail_subject_account_status_by_admin', ['status' => $status_name, 'app_name' => $app_name]);
            } else if (isset($status) && $status == DeliveryBoy::$statusBlocked) {
                // Blocked = rejected permanently (or an account blocked by the admin).
                $status_name = DeliveryBoy::$Blocked;
                $subject = __('mail_subject_account_status_by_admin', ['status' => $status_name, 'app_name' => $app_name]);
            }
            $admin['email'] = $email;
            $data['delivery_boy'] = $admin;
            $data['type'] = "delivery_boy_status";
        }

        $data['status_name'] = $status_name ?? "";
        $data['subject'] = $subject ?? "";
        $data['status'] = $status;
        $data['notify_event'] = 'account_status';
        $data['notify_audience'] = $adminType == 'seller' ? 'seller' : 'delivery_boy';

        self::queueMail($email, $subject, $data);
    }

    public static function sendReturnRequestNotification($returnRequest)
    {
        $app_name = Setting::get_value('app_name');
        $currency = Setting::get_value('currency') ?? '$';

        $status_name = ReturnStatusList::getStatusName($returnRequest->status);
        // Order's HasModuleContext global scope filters by the CURRENTLY active module context
        // (request header/session, defaulting to module 1 when there isn't one - e.g. a webhook
        // or background job) - looking up this specific order's own module_id needs to bypass
        // that, or a return request on any order outside that context silently resolves to null.
        $returnOrderModuleId = Order::withoutGlobalScope('module')->where('id', $returnRequest->order_id)->value('module_id');

        $placeholdersCustomer = [
            'return_request_id' => $returnRequest->id,
            'order_id'         => $returnRequest->order_id,
            'status_name'      => $status_name,
            'app_name'         => $app_name,
        ];
        $placeholdersSeller = [
            'return_request_id' => $returnRequest->id,
            'order_id'         => $returnRequest->order_id,
            'status_name'      => $status_name,
        ];

        // Send notification to customer (returnStatusId for language-wise status_name)
        if (isset($returnRequest->user_id) && $returnRequest->user_id != "") {
            $userTokens = UserToken::where('user_id', $returnRequest->user_id)->where('type', 'customer')->get();
            if ($userTokens->isNotEmpty()) {
                self::sendNotificationByTemplate($userTokens, 'return_request_customer', $placeholdersCustomer, '', 0, '', null, $returnRequest->status, 'return_request', $returnRequest->id, null, $returnRequest->order_id, $returnOrderModuleId);
            }
        }

        // Send notification to seller
        $orderItem = OrderItem::find($returnRequest->order_item_id);
        if ($orderItem && isset($orderItem->seller_id) && $orderItem->seller_id != 0) {
            $seller = Seller::where('id', $orderItem->seller_id)->first();
            if ($seller && isset($seller->admin_id) && $seller->admin_id != 0) {
                $sellerTokens = AdminToken::where('user_id', $seller->admin_id)->where('type', 'Seller')->get();
                if ($sellerTokens->isNotEmpty()) {
                    self::sendNotificationByTemplate($sellerTokens, 'return_request_seller', $placeholdersSeller, '', 0, '', null, $returnRequest->status, 'return_request', $returnRequest->id, null, $returnRequest->order_id, $returnOrderModuleId);
                }
            }
        }
        // Send notification to delivery boy when assigned or status changes
        if (isset($returnRequest->delivery_boy_id) && $returnRequest->delivery_boy_id != 0) {
            $deliveryBoy = DeliveryBoy::where('id', $returnRequest->delivery_boy_id)->first();
            if ($deliveryBoy && isset($deliveryBoy->admin_id) && $deliveryBoy->admin_id != 0) {
                $deliveryBoyTokens = AdminToken::where('user_id', $deliveryBoy->admin_id)->where('type', 'Delivery Boy')->get();
                if ($deliveryBoyTokens->isNotEmpty()) {
                    self::sendNotificationByTemplate($deliveryBoyTokens, 'return_request_delivery_boy', $placeholdersSeller, '', 0, '', null, $returnRequest->status, 'return_request', $returnRequest->id, null, $returnRequest->order_id, $returnOrderModuleId);
                }
            }
        }

        self::sendReturnRequestSms($returnRequest);
        self::sendReturnRequestMail($returnRequest);
    }

    /**
     * Store panel notifications for seller and admins when a customer submits a return request.
     */
    public static function sendReturnRequestPanelNotifications($returnRequest)
    {
        $orderItem = OrderItem::find($returnRequest->order_item_id);
        if (!$orderItem) {
            return;
        }

        $admin_ids_to_notify = [];

        // Seller: get admin_id from order item's seller_id
        if (isset($orderItem->seller_id) && $orderItem->seller_id != 0 && $orderItem->seller_id != "") {
            $seller = Seller::where('id', $orderItem->seller_id)->first();
            if ($seller && isset($seller->admin_id) && $seller->admin_id != 0) {
                $admin_ids_to_notify[] = $seller->admin_id;
            }
        }

        // Super admins (role_id = 1)
        $super_admin_ids = Admin::where('role_id', 1)->pluck('id')->toArray();
        $admin_ids_to_notify = array_unique(array_merge($admin_ids_to_notify, $super_admin_ids));

        foreach ($admin_ids_to_notify as $admin_id) {
            try {
                $admin = Admin::find($admin_id);
                if ($admin) {
                    $admin->notify(new \App\Notifications\OrderNotification($orderItem->id, 'return_request_new'));
                }
            } catch (\Exception $e) {
                Log::error("Error sending return request panel notification to admin {$admin_id}: " . $e->getMessage());
            }
        }
    }

    public static function sendReturnRequestSms($returnRequest)
    {
        try {
            $app_name = Setting::get_value('app_name');
            $status_name = ReturnStatusList::getStatusName($returnRequest->status);

            $phone = User::where('id', $returnRequest->user_id)
                ->selectRaw("CONCAT(country_code, mobile) as phone")
                ->value('phone');

            if ($phone) {
                $phone = '+' . $phone;

                $message = self::getReturnRequestSmsMessage($returnRequest, $status_name);

                \App\Helpers\SmsHelper::queue($phone, $message, ['type' => 'return_request']);
            }
        } catch (\Exception $e) {
            Log::error("Error sending return request SMS: " . $e->getMessage());
        }
    }

    public static function getReturnRequestSmsMessage($returnRequest, $status_name)
    {
        $app_name = Setting::get_value('app_name');
        $customer_name = User::where('id', $returnRequest->user_id)->value('name');
        $support_number = Setting::where('variable', 'support_number')->value('value');

        $message = "Dear {$customer_name}, your return request #{$returnRequest->id} for order #{$returnRequest->order_id} has been {$status_name}. ";

        switch ($returnRequest->status) {
            case ReturnStatusList::$rApproved:
                $message .= "Your return request is accepted and refund is credited to your wallet. Thank you for using {$app_name}.";
                break;
            case ReturnStatusList::$rRejected:
                $message .= "Please contact support at {$support_number} for more details.";
                break;
            case ReturnStatusList::$rDeliveryBoyAssigned:
                $message .= "A delivery boy has been assigned to collect your return. You will be contacted soon.";
                break;
            case ReturnStatusList::$rOutForPickup:
                $message .= "Our delivery boy is on the way to collect your return.";
                break;
            case ReturnStatusList::$rReceivedFromCustomer:
                $message .= "Your return has been received. Processing refund to your wallet.";
                break;
            case ReturnStatusList::$rCancelled:
                $message .= "Your return request has been cancelled.";
                break;
            default:
                $message .= "Thank you for using {$app_name}.";
                break;
        }

        return $message;
    }

    public static function sendReturnRequestMail($returnRequest)
    {
        try {
            $app_name = Setting::get_value('app_name');
            $status_name = ReturnStatusList::getStatusName($returnRequest->status);

            $customer = User::find($returnRequest->user_id);
            if (!$customer || !$customer->email) {
                Log::error("Customer email not found for return request #{$returnRequest->id}");
                return;
            }

            $subject = __('mail_subject_return_request_status', ['id' => $returnRequest->id, 'status' => $status_name]);

            $data = [
                'customer' => $customer,
                'returnRequest' => $returnRequest,
                'status_name' => $status_name,
                'app_name' => $app_name,
                'type' => 'return_request_status',
                'name' => $customer->name,
                'notify_event' => 'return_request',
                'notify_audience' => 'customer',
            ];

            self::queueMail($customer->email, $subject, $data);
        } catch (\Exception $e) {
            Log::error("Error sending return request mail: " . $e->getMessage());
        }
    }

    public static function sendLowStockNotification($productVariants)
    {
        try {

            $low_stock_limit = Setting::get_value('low_stock_limit') ?? 10;

            if (!$low_stock_limit || $low_stock_limit <= 0) {
                Log::channel('low_stock_mail')->info("Low stock limit not configured or disabled");
                return;
            }

            $lowStockProducts = [];
            $sellerNotifications = [];

            foreach ($productVariants as $variant) {

                if (!$variant) {
                    continue;
                }

                $product = Product::where('id', $variant->product_id)->first();

                if ($product && $product->is_unlimited_stock == 1) {
                    continue;
                }

                if ($variant->stock <= $low_stock_limit) {

                    $sellerId = $variant->seller_id
                        ?? optional(Product::find($variant->product_id))->seller_id;

                    if (empty($sellerId)) {
                        Log::channel('low_stock_mail')->warning(
                            "Low stock skipped: seller_id missing for variant ID {$variant->id}"
                        );
                        continue;
                    }

                    if (!isset($sellerNotifications[$sellerId])) {
                        $sellerNotifications[$sellerId] = [];
                    }

                    $sellerNotifications[$sellerId][] = [
                        'product_name'     => $product->name ?? 'N/A',
                        'variant_name'     => optional($variant->attributeValue)->value ?? ($variant->measurement . ' ' . ($variant->short_code ?? '')),
                        'current_stock'    => $variant->stock,
                        'low_stock_limit'  => $low_stock_limit,
                        'variant_id'       => $variant->id,
                    ];
                } else {
                    Log::info("Product variant stock is above limit - Stock: {$variant->stock}, Limit: {$low_stock_limit}");
                }
            }

            foreach ($sellerNotifications as $sellerId => $products) {

                try {

                    $seller = Seller::where('id', $sellerId)->first();
                    if (!$seller) {
                        Log::warning("Seller not found for ID: {$sellerId}");
                        continue;
                    }

                    $adminId = $seller->admin_id;

                    $sellerTokens = AdminToken::where('user_id', $adminId)
                        ->where('type', 'Seller')
                        ->get();

                    if (!$sellerTokens->isEmpty()) {
                        $productCount = count($products);
                        $templateType = $productCount === 1 ? 'low_stock_single_product' : 'low_stock_multiple_products';
                        $placeholders = $productCount === 1
                            ? [
                                'product_name'     => $products[0]['product_name'],
                                'current_stock'    => $products[0]['current_stock'],
                                'low_stock_limit'  => $products[0]['low_stock_limit'],
                            ]
                            : ['product_count' => $productCount];
                        // Single variant: id is product_variant id. Multiple products in one push: id is 0 — confirm desired id with your app team.
                        $lowStockPayloadId = $productCount === 1 ? ($products[0]['variant_id'] ?? 0) : 0;
                        self::sendNotificationByTemplate($sellerTokens, $templateType, $placeholders, '', 0, '', null, null, $productCount === 1 ? 'product_variant' : 'low_stock', $lowStockPayloadId, null, '', $seller->module_id);
                    } else {
                        Log::warning("No FCM tokens found for seller {$sellerId}");
                    }

                    if (
                        !empty($seller->email) &&
                        filter_var(trim($seller->email), FILTER_VALIDATE_EMAIL)
                    ) {

                        $subject = __('low_stock_alert');

                        $emailMessage = "Dear {$seller->name},\n\n";
                        $emailMessage .= "The following product(s) are running low on stock:\n\n";

                        foreach ($products as $item) {
                            $emailMessage .= "- {$item['product_name']} ({$item['variant_name']}) "
                                . "Current Stock: {$item['current_stock']} | Limit: {$item['low_stock_limit']}\n";
                        }

                        $emailMessage .= "\nPlease restock your inventory as soon as possible.\n\n";
                        $emailMessage .= "Regards,\n";
                        $emailMessage .= Setting::get_value('app_name');

                        // Reuse existing mail helper (none when Settings > Notification Settings turned this mail off)
                        foreach (\App\Support\NotificationChannels::enabled('low_stock', 'seller', 'mail') ? $products : [] as $product) {
                            // Background, with the store's SMTP settings (it used to send inline with the .env mailer).
                            $line = (array) $product; // product_name, variant_name, current_stock, low_stock_limit, variant_id
                            $sellerKey = (int) $seller->id;
                            \App\Support\Background::call(function () use ($line, $sellerKey) {
                                $seller = Seller::find($sellerKey);
                                if (!$seller || !filter_var(trim((string) $seller->email), FILTER_VALIDATE_EMAIL)) {
                                    return;
                                }
                                CommonHelper::applyMailConfig();
                                Mail::to(trim((string) $seller->email))->send(new LowStockMail($line, $seller));
                            }, \App\Support\Background::MAIL);
                        }
                    } else {
                        Log::channel('low_stock_mail')->info(
                            "Low stock email skipped. Invalid or missing email for Seller ID {$sellerId}. Email: " . ($seller->email ?? 'NULL')
                        );
                    }
                } catch (\Exception $e) {
                    Log::channel('low_stock_mail')->info("Error sending low stock notification to seller {$sellerId}: " . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            Log::channel('low_stock_mail')->info("Error in sendLowStockNotification: " . $e->getMessage());
        }
    }

    public static function sendMailOrderStatus($order, $assign = false, $type = "")
    {
        if ($assign == true) {
            if (isset($order->delivery_boy_id) && $order->delivery_boy_id != 0 && $order->delivery_boy_id != "") {


                $deliveryBoy = DeliveryBoy::select("delivery_boys.*", "admins.email", "admins.role_id")->Join('admins', 'delivery_boys.admin_id', 'admins.id')->where('delivery_boys.id', $order->delivery_boy_id)->first();

                $subject = __('mail_you_have_been_assigned_new_order', ['order_id' => $order->id]);
                $redirect_url = (isset($order->id)) ? url('/seller/orders/view/' . $order->id) : url('/seller/orders');
                $data['redirect_url'] = $redirect_url;
                $data['subject'] = $subject;
                $data['deliveryBoy'] = $deliveryBoy;
                $data['assign'] = $assign;
                $data['order'] = $order;
                $data['type'] = "order_status";
                self::queueMail($deliveryBoy->email, $subject, $data + ['notify_event' => 'order_assigned', 'notify_audience' => 'delivery_boy']);

                if ($type == 'order_item_status_update') {
                    $seller_id = $order->seller_id;
                } else {
                    $seller_id = $order->items[0]->seller_id;
                }
                if (isset($seller_id) && $seller_id != 0 && $seller_id != "") {
                    $seller = Seller::select("sellers.*", "admins.email", "admins.role_id")->Join('admins', 'sellers.admin_id', 'admins.id')->where('sellers.id', $seller_id)->first();

                    $subject = __('mail_subject_order_assigned_delivery_boy', ['order_id' => $order->id]);
                    $redirect_url = (isset($order->id)) ? url('/delivery_boy/orders/view/' . $order->id) : url('/delivery_boy/orders');
                    $data['redirect_url'] = $redirect_url;
                    $data['subject'] = $subject;
                    $data['seller'] = $seller;
                    // Seller not found (e.g. outside the current module / zone scope): skip only this mail, so the
                    // admin notifications after it still go out.
                    if (empty($seller?->email)) {
                        Log::warning('Order assigned mail: seller not found, seller mail skipped', ['order_id' => $order->id, 'seller_id' => $seller_id]);
                    } else {
                        self::queueMail($seller->email, $subject, $data + ['notify_event' => 'order_assigned', 'notify_audience' => 'seller']);
                    }
                }
            }
        } else {
            // When type is order_item_status_update, $order is OrderItem - resolve parent Order for template
            $order_item = null;
            $mail_order = $order;
            if ($type == 'order_item_status_update' && isset($order->order_id)) {
                $order_item = $order;
                $mail_order = Order::with('items')->find($order->order_id);
                if (!$mail_order) {
                    return;
                }
                // Use item's status for template branching - so cancelled/returned item shows correct content
                $mail_order->active_status = $order_item->active_status;
            }

            $orderStatusList = OrderStatusList::where('id', $order->active_status)->first();
            $status_name = $orderStatusList->status;

            // Order ID for subjects: use order_id when it's order item
            $order_id = $order_item ? $order_item->order_id : $order->id;
            $item_subject = $order_item ? __('mail_subject_order_item_status', ['product' => $order_item->product_name ?? '', 'variant' => $order_item->variant_name ?? '', 'order_id' => $order_id, 'status' => $status_name]) : null;

            if (isset($order->user_id) && $order->user_id != "") {
                if (self::checkOrderMailSendable($order->user_id, $order->active_status, 0)) {
                    $subject = $item_subject ?? __('mail_subject_your_order_status', ['order_id' => $order_id, 'status' => $status_name]);
                    $customer = User::where('id', $order->user_id)->first();
                    $data['status_name'] = $status_name;
                    $data['subject'] = $subject;
                    $data['user_type'] = 0;
                    $data['user'] = $customer;
                    $data['order'] = $mail_order;
                    $data['type'] = "order_status";
                    if ($order_item) {
                        $data['order_item'] = $order_item;
                    }
                    self::queueMail($customer->email, $subject, $data + ['notify_event' => 'order_status', 'notify_audience' => 'customer']);
                }
            }

            if ($type == 'order_item_status_update') {
                $seller_id = $order->seller_id;
            } else {
                $seller_id = $order->items[0]->seller_id ?? null;
            }
            $sellerInfo = "";
            if (isset($seller_id) && $seller_id != 0 && $seller_id != "") {
                $seller = Seller::select("sellers.*", "admins.email", "admins.role_id")->Join('admins', 'sellers.admin_id', 'admins.id')
                    ->where('sellers.id', $seller_id)->first();
                $sellerInfo = $seller ? $seller->store_name . " (" . $seller->name . ")" : "";
                if ($seller && self::checkOrderMailSendable($seller->admin_id, $order->active_status, 1)) {

                    if ($order->active_status == OrderStatusList::$received) {
                        $subject = __('mail_subject_you_have_status_new_order', ['status' => $status_name, 'order_id' => $order_id]);
                    } else {
                        $subject = $item_subject ?? __('mail_subject_order_status', ['order_id' => $order_id, 'status' => $status_name]);
                    }

                    $data['status_name'] = $status_name;
                    $data['subject'] = $subject;
                    $data['user_type'] = 1;
                    $data['role'] = $seller->role_id;
                    $data['seller'] = $seller;
                    $data['order'] = $mail_order;
                    $data['type'] = "order_status";
                    if ($order_item) {
                        $data['order_item'] = $order_item;
                    }
                    self::queueMail($seller->email, $subject, $data + ['notify_event' => 'order_status', 'notify_audience' => 'seller']);
                }
            }

            $delivery_boy_id = $order_item ? $mail_order->delivery_boy_id ?? 0 : $order->delivery_boy_id ?? 0;
            if (isset($delivery_boy_id) && $delivery_boy_id != 0 && $delivery_boy_id != "") {

                $deliveryBoy = DeliveryBoy::select("delivery_boys.*", "admins.email", "admins.role_id")->Join('admins', 'delivery_boys.admin_id', 'admins.id')
                    ->where('delivery_boys.id', $delivery_boy_id)->first();
                if ($deliveryBoy && self::checkOrderMailSendable($deliveryBoy->admin_id, $order->active_status, 1)) {
                    $subject = $item_subject ?? __('mail_subject_order_status', ['order_id' => $order_id, 'status' => $status_name]);

                    $data['status_name'] = $status_name;
                    $data['subject'] = $subject;
                    $data['user_type'] = 1;
                    $data['role'] = $deliveryBoy->role_id;
                    $data['deliveryBoy'] = $deliveryBoy;
                    $data['order'] = $mail_order;
                    $data['type'] = "order_status";
                    if ($order_item) {
                        $data['order_item'] = $order_item;
                    }
                    self::queueMail($deliveryBoy->email, $subject, $data + ['notify_event' => 'order_status', 'notify_audience' => 'delivery_boy']);
                }
            }

            $admins = Admin::whereIn('role_id', array(1, 2))->get();
            if (!empty($admins)) {
                foreach ($admins as $key => $admin) {
                    // The seeded demo login (admin@gmail.com) is not a real mailbox: mailing it only
                    // produces a "Address not found" bounce in the SMTP sender's inbox.
                    if (strcasecmp(trim((string) $admin->email), 'admin@gmail.com') === 0) {
                        continue;
                    }
                    if (self::checkOrderMailSendable($admin->id, $order->active_status, 1)) {
                        if ($order->active_status == OrderStatusList::$received) {
                            $subject = __('mail_subject_you_have_status_new_order', ['status' => $status_name, 'order_id' => $order_id]);
                        } else {
                            $subject = $item_subject ?? __('mail_subject_order_product_status', ['product' => $order->product_name ?? '', 'variant' => $order->variant_name ?? '', 'status' => $status_name]);
                            if ($sellerInfo != "" && !$item_subject) {
                                $subject .= ' ' . __('mail_subject_from_seller', ['seller' => $sellerInfo]);
                            }
                        }
                        $data['status_name'] = $status_name;
                        $data['subject'] = $subject;
                        $data['user_type'] = 1;
                        $data['role'] = $admin->role_id;
                        $data['admin'] = $admin;
                        $data['order'] = $mail_order;
                        $data['type'] = "order_status";
                        if ($order_item) {
                            $data['order_item'] = $order_item;
                        }
                        self::queueMail($admin->email, $subject, $data + ['notify_event' => 'order_status', 'notify_audience' => 'admin']);
                    }
                }
            }
        }
    }

    public static function checkOrderMailSendable($user_id, $status_id, $use_type, $type = "mail")
    {
        $mail_settings = MailSetting::where(['user_type' => $use_type, 'user_id' => $user_id, 'order_status_id' => $status_id])->first();
        if ($mail_settings) {
            if ($type == 'mail') {
                if ($mail_settings->mail_status == 1) {
                    return true;
                }
                return false;
            } else {
                if ($mail_settings->mobile_status == 1) {
                    return true;
                }
                return false;
            }
        }
        return false;
    }

    public static function sendNotificationOrderStatus($order, $type = '')
    {
        $app_name = Setting::get_value('app_name');
        $currency = Setting::get_value('currency') ?? '$';

        // When this is an order-item status update (e.g. item cancelled), first param is OrderItem.
        // Resolve parent order so we have correct order_id, user_id, delivery_boy_id for notifications.
        $orderItem = null;
        if ($type == 'order_item_status_update' && isset($order->order_id)) {
            $orderItem = $order;
            // Bypass the module global scope - this looks up the order by its own ID, not a
            // module-filtered list, and the caller's execution context (webhook, background job)
            // may have no active module set, silently dropping this whole notification otherwise.
            $order = Order::withoutGlobalScope('module')->find($order->order_id);
            if (!$order) {

                return;
            }
        }

        $status_id = $orderItem ? $orderItem->active_status : $order->active_status;
        $orderStatusList = OrderStatusList::where('id', $status_id)->first();
        $status_name = $orderStatusList ? $orderStatusList->status : '';
        $order_id = $order->id;

        // Notify customer (order_status_customer)
        $user_id = $order->user_id;
        if (isset($user_id) && $user_id != "") {
            if (self::checkOrderMailSendable($user_id, $status_id, 0, "Notification")) {
                $userTokens = UserToken::where('user_id', $user_id)->where('type', 'customer')->get();
                $placeholders = [
                    'order_id'     => $order_id,
                    'status_name'  => $status_name,
                    'created_at'   => $order->created_at,
                    'app_name'     => $app_name,
                    'currency'     => $currency,
                    'final_total'  => $order->final_total,
                ];
                self::sendNotificationByTemplate($userTokens, 'order_status_customer', $placeholders, '', 0, '', $status_id, null, 'order', $order_id, null, '', $order->module_id);
            }
        }

        // Seller(s): for order-item update use that item's seller_id; for order update use all item sellers
        $seller_ids = [];
        if ($orderItem) {
            if (isset($orderItem->seller_id) && $orderItem->seller_id != 0 && $orderItem->seller_id != "") {
                $seller_ids[] = (int) $orderItem->seller_id;
            }
        } else {
            if (!isset($order->items) || $order->items === null) {
                $order->load('items');
            }
            if (isset($order->items) && $order->items->isNotEmpty()) {
                $seller_ids = $order->items->pluck('seller_id')->unique()->filter(function ($id) {
                    return $id !== null && $id != 0 && $id !== '';
                })->values()->toArray();
            }
            if (empty($seller_ids)) {
                $seller_ids = OrderItem::where('order_id', $order_id)
                    ->distinct()
                    ->pluck('seller_id')
                    ->filter(function ($id) {
                        return $id !== null && $id != 0 && $id !== '';
                    })
                    ->values()
                    ->toArray();
            }
        }

        foreach ($seller_ids as $seller_id) {
            try {
                $seller = Seller::select("sellers.*", "admins.email", "admins.role_id")
                    ->Join('admins', 'sellers.admin_id', 'admins.id')
                    ->where('sellers.id', $seller_id)
                    ->first();
                if (!$seller) {
                    Log::warning("Seller not found for ID: {$seller_id} in order #{$order_id}");
                    continue;
                }
                // if (!self::checkOrderMailSendable($seller->admin_id, $status_id, 1, "Notification")) {
                //     continue;
                // }

                // Seller order-status push: always send (do not use checkOrderMailSendable here so panel mail_settings are unchanged).
                $userTokens = AdminToken::where('user_id', $seller->admin_id)
                    ->where('type', 'Seller')
                    ->get();
                if ($userTokens->isEmpty()) {
                    Log::info("No FCM tokens found for seller {$seller_id} (admin_id: {$seller->admin_id})");
                    continue;
                }

                $templateType = ($status_id == OrderStatusList::$received) ? 'order_status_seller_new' : 'order_status_seller';
                $placeholders = ['order_id' => $order_id, 'status_name' => $status_name];
                $notification_type = ($status_id == OrderStatusList::$received) ? 'new_order' : '';
                self::sendNotificationByTemplate($userTokens, $templateType, $placeholders, $notification_type, 0, '', $status_id, null, 'order', $order_id, null, '', $order->module_id);
            } catch (\Exception $e) {
                Log::error("Error sending notification to seller {$seller_id} for order #{$order_id}: " . $e->getMessage());
            }
        }

        // Notify delivery boy using order's delivery_boy_id (from orders table)
        if (isset($order->delivery_boy_id) && $order->delivery_boy_id != 0 && $order->delivery_boy_id != "") {
            $deliveryBoy = DeliveryBoy::select("delivery_boys.*", "admins.email", "admins.role_id")
                ->Join('admins', 'delivery_boys.admin_id', 'admins.id')
                ->where('delivery_boys.id', $order->delivery_boy_id)
                ->first();
            if ($deliveryBoy) {
                $userTokens = AdminToken::where('user_id', $deliveryBoy->admin_id)->where('type', 'Delivery Boy')->get();
                if ($userTokens->isNotEmpty()) {
                    $placeholders = ['order_id' => $order_id, 'status_name' => $status_name];
                    self::sendNotificationByTemplate($userTokens, 'order_status_delivery_boy', $placeholders, '', 0, '', $status_id, null, 'order', $order_id, null, '', $order->module_id);
                }
            }
        }
    }

    /** Push to the customer when the seller/admin adds or changes external parcel (courier) tracking details. */
    public static function sendParcelTrackingNotification($order): void
    {
        if (empty($order->user_id) || !\App\Support\NotificationChannels::enabled('parcel_tracking', 'customer', 'push')) {
            return;
        }
        $tokens = UserToken::where('user_id', $order->user_id)->where('type', 'customer')->get();
        if ($tokens->isEmpty()) {
            return;
        }
        $defaultLangId = self::getDefaultLanguageId();
        $languageService = app(LanguageService::class);
        // Translation with a plain English fallback: a missing key must not show the key itself.
        $tr = function (string $key, string $fallback, array $replace) {
            $text = __($key);
            return strtr($text === $key ? $fallback : $text, $replace);
        };
        $courier = trim((string) $order->courier_name);
        $number = trim((string) $order->tracking_number);

        foreach ($tokens->groupBy(fn($t) => $t->language_id ?? $defaultLangId) as $langId => $langTokens) {
            $previousLocale = App::getLocale();
            $langCode = $languageService->getLanguageCode((int) $langId);
            if ($langCode) {
                App::setLocale($langCode);
            }
            $replace = [':order_id' => $order->id, ':courier' => $courier, ':number' => $number];
            $title = $tr('parcel_notification_title', 'Your order is on its way', $replace);
            $message = $tr('parcel_notification_message', 'Order #:order_id: tracking details were added.', $replace);
            if ($courier !== '' || $number !== '') {
                $message = trim($message . ' ' . trim($courier . ($number !== '' ? ' ' . $number : '')));
            }
            App::setLocale($previousLocale);

            $seen = [];
            foreach ($langTokens as $t) {
                $token = trim($t->fcm_token ?? '');
                if ($token === '' || in_array(strtolower($token), ['undefined', 'null'], true) || in_array($token, $seen, true)) {
                    continue;
                }
                $seen[] = $token;
                self::sendNotification([$t->platform => $token], $title, $message, '', 0, '', 'order', $order->id, null, $order->id, $order->module_id);
            }
        }
    }

    public static function sendNotificationOrderAssignDeliveryBoy($order)
    {
        if (isset($order->delivery_boy_id) && $order->delivery_boy_id != 0 && $order->delivery_boy_id != "") {
            $deliveryBoy = DeliveryBoy::find($order->delivery_boy_id);
            if (!$deliveryBoy) {
                return;
            }
            $deliveryBoyUserId = $deliveryBoy->admin_id;
            if ($deliveryBoyUserId) {
                // Notify delivery boy: order assigned to him
                $deliveryBoyTokens = AdminToken::where('user_id', $deliveryBoyUserId)->where('type', 'Delivery Boy')->get();
                if ($deliveryBoyTokens->isNotEmpty()) {
                    $placeholders = ['order_id' => $order->id];
                    self::sendNotificationByTemplate($deliveryBoyTokens, 'assign_order_delivery_boy', $placeholders, 'assign_order', 0, '', null, null, 'order', $order->id, null, '', $order->module_id);
                }
            }
            // Notify customer: order has been assigned to a delivery boy (with name and order id)
            if (!empty($order->user_id)) {
                $customerTokens = UserToken::where('user_id', $order->user_id)->where('type', 'customer')->get();
                if ($customerTokens->isNotEmpty()) {
                    $placeholdersCustomer = [
                        'order_id'          => $order->id,
                        'delivery_boy_name' => $deliveryBoy->name ?? 'Delivery Partner',
                    ];
                    self::sendNotificationByTemplate($customerTokens, 'assign_order_customer', $placeholdersCustomer, 'assign_order', 0, '', null, null, 'order', $order->id, null, '', $order->module_id);
                }
            }
        }
    }

    public static function getPushObject($request, $image = "")
    {

        if ($request->hasFile('image') && $image != "") {
            $image_url = \App\Helpers\MediaStorage::url($image);
            $push = new PushHelpers(
                $request->title,
                $request->message,
                $image_url,
                $request->type,
                $request->type_id,
                $request->type_link ?? ""
            );
        } else {
            $push = new PushHelpers(
                $request->title,
                $request->message,
                null,
                $request->type,
                $request->type_id,
                $request->type_link ?? ""
            );
        }

        //getting the push from push object
        $pushNotification = $push->getPush();

        return $pushNotification;
    }

    public static function sendNotification($userTokens, $title, $message, $type = '', $type_id = 0, $image = '', ?string $payloadType = null, $payloadId = null, $payloadSlug = null, $order_id = '', $module_id = null)
    {
        $data = array();

        $logo = Setting::get_value('logo');
        if ($logo) {
            $logo = \App\Helpers\MediaStorage::url($logo);
        } else {
            $logo = asset('images/favicon.png');
        }

        if ($payloadType !== null && $payloadType !== '') {
            $routingType = (string) $payloadType;
            $routingId = $payloadId !== null ? (string) $payloadId : '';
        } else {
            $routingType = (string) $type;
            $routingId = (string) ($type_id ?? '');
        }
        $soundType = in_array((string) $type, ['new_order', 'assign_order'], true) ? (string) $type : '';
        $useOrderSound = $soundType === 'new_order' || $soundType === 'assign_order';

        // FCM data payload requires ALL values to be strings
        $data = array();
        $data['data']['title'] = (string) $title;
        $data['data']['message'] = (string) $message;
        $data['data']['body'] = (string) $message;
        $data['data']['image'] = (string) $image;
        $data['data']['type'] = $routingType;
        $data['data']['id'] = $routingId;
        $data['data']['slug'] = $payloadSlug !== null ? (string) $payloadSlug : '';
        $data['data']['sound_type'] = $soundType;
        $data['data']['icon'] = (string) $logo;
        $data['data']['module_id'] = $module_id !== null ? (string) $module_id : '';
        // All FCM data values must be strings
        if ($data['data']['type'] == 'category') {
            $category = Category::with('catActiveChilds')->find((int) $type_id);
            if ($category) {
                $data['data']['type_slug'] = (string) ($category->slug ?? '');
                $data['data']['type_name'] = (string) ($category->name ?? '');
                $data['data']['has_child'] = (string) ($category->has_child ?? '0');
                $data['data']['has_active_child'] = (string) ($category->has_active_child ?? '0');
            } else {
                $data['data']['type_slug'] = "";
                $data['data']['type_name'] = "";
                $data['data']['has_child'] = "0";
                $data['data']['has_active_child'] = "0";
            }
        }
        if ($data['data']['type'] == 'product') {
            $data['data']['type_slug'] = (string) (Product::where('id', (int) $type_id)->value('slug') ?? "");
        }
        // FCM data payload requires ALL values to be strings
        $fcmMsg = [
            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
            'title' =>  (string) $title,
            'message' =>  (string) $message,
            'body' => (string) $message,
            'type' =>  $routingType,
            'id' => $routingId,
            'sound_type' => $soundType,
            'icon' => (string) $logo,
            'sound' => $useOrderSound ? 'order_sound.wav' : 'default',
            'type_slug' => $payloadSlug,
            'module_id' => $module_id !== null ? (string) $module_id : '',
        ];

        if ($routingType == 'return_request' && $order_id != '') {
            $fcmMsg['order_id'] = (string) $order_id;
        }

        $notification = [
            'title' => $title,
            'body' =>  $message,
            // 'mutable_content' => true,
            //'sound' =>  $type == "new_order" || $type == "assign_order" ?  "order_sound.aiff" : "default"
        ];

        if (isset($userTokens) && count($userTokens) > 0) {
            $targets = [];
            foreach (array_unique($userTokens) as $platform => $deviceToken) {
                $targets[] = [(string) $platform, (string) $deviceToken];
            }
            // Firebase calls run in the background (SendPushJob on the "notifications" queue); the message is built here.
            \App\Support\Background::job(new \App\Jobs\SendPushJob($targets, $fcmMsg, $notification), \App\Support\Background::NOTIFICATIONS);
        } else {
            Log::warning('[sendNotification] No tokens to send to');
        }
    }

    public static function getDefaultLanguageId(): int
    {
        $id = (int) Language::where('system_type', 4)->where('is_default', 1)->value('id');
        return $id ?: 1;
    }

    /**
     * Get title and message for a notification template type and language.
     * Uses notification_template_translations; fallback to default language then to base notification_templates.
     */
    public static function getNotificationTemplateContent(string $type, int $languageId): array
    {

        $template = NotificationTemplate::where('type', $type)->first();
        if (!$template) {
            return ['title' => '', 'message' => ''];
        }

        // Try to get translation for requested language
        $trans = NotificationTemplateTranslation::where('notification_template_id', $template->id)
            ->where('language_id', $languageId)
            ->first();
        if ($trans) {
            return ['title' => $trans->title ?? '', 'message' => $trans->message ?? ''];
        }

        // Fallback to default language
        $defaultLangId = self::getDefaultLanguageId();
        if ($defaultLangId !== $languageId) {
            $trans = NotificationTemplateTranslation::where('notification_template_id', $template->id)
                ->where('language_id', $defaultLangId)
                ->first();
            if ($trans) {
                Log::info('[getNotificationTemplateContent] Translation found for default language_id=' . $defaultLangId);
                return ['title' => $trans->title ?? '', 'message' => $trans->message ?? ''];
            }
        }

        // Fallback to base template
        return ['title' => $template->title ?? '', 'message' => $template->message ?? ''];
    }

    public static function replacePlaceholders(string $str, array $placeholders): string
    {
        foreach ($placeholders as $key => $value) {
            $str = str_replace('{{' . $key . '}}', (string) $value, $str);
        }
        return $str;
    }

    /**
     * Send FCM to a collection of tokens (UserToken or AdminToken) by language.
     * Groups tokens by language_id (null => current default language), resolves template per language, sends to every token.
     * Sends to all devices for each user/admin, not just one per platform.
     * When $orderStatusId or $returnStatusId is set, status_name placeholder is translated per language.
     */
    public static function sendNotificationByTemplate($tokens, string $templateType, array $placeholders, string $type = '', $type_id = 0, string $image = '', ?int $orderStatusId = null, ?int $returnStatusId = null, ?string $payloadType = null, $payloadId = null, $payloadSlug = null, $order_id = '', $module_id = null)
    {
        if ($tokens->isEmpty()) {
            return;
        }
        // Settings > Notification Settings: push turned off for this event / audience (by template type).
        if (!\App\Support\NotificationChannels::pushTemplateEnabled($templateType)) {
            return;
        }

        $defaultLangId = self::getDefaultLanguageId();
        $languageService = app(LanguageService::class);

        // Null language_id: use current default so notification is always in a valid language
        $grouped = $tokens->groupBy(function ($t) use ($defaultLangId) {
            return $t->language_id ?? $defaultLangId;
        });

        foreach ($grouped as $langId => $langTokens) {
            $langPlaceholders = $placeholders;

            // Translate status_name per language when order/return status ID is provided
            if (isset($langPlaceholders['status_name']) && ($orderStatusId !== null || $returnStatusId !== null)) {
                $langCode = $languageService->getLanguageCode((int) $langId);
                if ($langCode) {
                    $previousLocale = App::getLocale();
                    App::setLocale($langCode);
                    if ($orderStatusId !== null) {
                        $langPlaceholders['status_name'] = OrderStatusList::getTranslatedName($orderStatusId);
                    } else {
                        $langPlaceholders['status_name'] = ReturnStatusList::getTranslatedName($returnStatusId);
                    }
                    App::setLocale($previousLocale);
                }
            }

            $content = self::getNotificationTemplateContent($templateType, (int) $langId);
            $title = self::replacePlaceholders($content['title'], $langPlaceholders);
            $message = self::replacePlaceholders($content['message'], $langPlaceholders);

            // Send to every token (all devices), not one per platform
            $seenTokens = [];
            foreach ($langTokens as $t) {
                $token = trim($t->fcm_token ?? '');
                if (empty($token) || strtolower($token) === 'undefined' || strtolower($token) === 'null') {
                    continue;
                }
                if (in_array($token, $seenTokens)) {
                    continue;
                }
                $seenTokens[] = $token;

                $arr = [$t->platform => $token];
                self::sendNotification($arr, $title, $message, $type, $type_id, $image, $payloadType, $payloadId, $payloadSlug, $order_id, $module_id);
            }
        }
    }

    public static function sendOrderNotificationsToAdmins($order, $notification_type = 'new_order', $delivery_boy_id = null)
    {
        try {
            // Refresh order from database to ensure we have latest data, especially for order status updates
            $order = Order::with('items')->where('id', $order->id)->first();

            if (!$order) {
                Log::warning("Order not found in sendOrderNotificationsToAdmins", ['order_id' => $order->id ?? 'N/A']);
                return;
            }

            // A new order is announced once. The same order can reach here from more than one
            // place (the payment gateway callback and the app's own confirm call, for example),
            // sometimes within the same second. Cache::add is an atomic "first one wins" claim.
            $newOrderClaimKey = null;
            if ($notification_type === 'new_order') {
                $newOrderClaimKey = 'new_order_panel_notified_' . $order->id;
                if (!\Illuminate\Support\Facades\Cache::add($newOrderClaimKey, 1, now()->addMinutes(10))) {
                    return;
                }
            }

            $admin_ids_to_notify = [];

            // 1. Always notify super admins (role_id = 1)
            $super_admin_ids = Admin::where('role_id', 1)
                ->pluck('id')
                ->toArray();
            $admin_ids_to_notify = array_merge($admin_ids_to_notify, $super_admin_ids);

            // 2. Notify sellers (role_id = 3) whose items are in this order
            $seller_ids = [];
            if (isset($order->items) && !empty($order->items)) {
                $seller_ids = $order->items
                    ->pluck('seller_id')
                    ->unique()
                    ->filter(function ($id) {
                        return isset($id) && $id != 0 && $id != "";
                    })
                    ->values()
                    ->toArray();
            }

            if (!empty($seller_ids)) {
                $seller_admin_ids = Seller::whereIn('id', $seller_ids)
                    ->pluck('admin_id')
                    ->filter(function ($id) {
                        return isset($id) && $id != 0;
                    })
                    ->unique()
                    ->values()
                    ->toArray();

                // Only include sellers (role_id = 3)
                $seller_admin_ids = Admin::whereIn('id', $seller_admin_ids)
                    ->where('role_id', 3)
                    ->pluck('id')
                    ->toArray();

                $admin_ids_to_notify = array_merge($admin_ids_to_notify, $seller_admin_ids);
            }

            // 3. Notify delivery boy (role_id = 4) if delivery_boy_id is provided or if order has one assigned
            $delivery_boy_id_to_use = $delivery_boy_id ?? ($order->delivery_boy_id ?? null);
            if ($delivery_boy_id_to_use && $delivery_boy_id_to_use != 0) {
                $delivery_boy = DeliveryBoy::where('id', $delivery_boy_id_to_use)->first();
                if ($delivery_boy && $delivery_boy->admin_id) {
                    $delivery_boy_admin = Admin::where('id', $delivery_boy->admin_id)
                        ->where('role_id', 4)
                        ->first();
                    if ($delivery_boy_admin) {
                        $admin_ids_to_notify[] = $delivery_boy_admin->id;
                    }
                }
            }

            // Remove duplicates and send notifications
            $admin_ids_to_notify = array_unique($admin_ids_to_notify);

            if (!empty($admin_ids_to_notify)) {
                $admins = Admin::whereIn('id', $admin_ids_to_notify)->get();

                foreach ($admins as $admin) {
                    try {
                        $admin->notify(new OrderNotification($order->id, $notification_type));
                    } catch (\Exception $e) {
                        Log::error("Error sending notification to admin {$admin->id} for order #{$order->id}: " . $e->getMessage());
                    }
                }
            }
        } catch (\Exception $e) {
            // Let a later attempt for this order try again instead of staying claimed.
            if (!empty($newOrderClaimKey)) {
                \Illuminate\Support\Facades\Cache::forget($newOrderClaimKey);
            }
            Log::error("Error in sendOrderNotificationsToAdmins for order #{$order->id}: " . $e->getMessage());
        }
    }

    public static function addFundTransfers($delivery_boy_id, $amount, $type, $message = "")
    {
        // No bonus / nothing to move (e.g. a fixed-salary rider's delivery bonus is empty): record nothing. An empty
        // amount used to reach the NOT NULL column, the insert failed and the error was only logged.
        $amount = round((float) ($amount ?? 0), 2);
        if ($amount <= 0) {
            return;
        }

        // A transfer that takes the balance to exactly 0 (e.g. withdrawing the full balance) must still be
        // recorded, so only skip an unknown type or a missing delivery boy.
        if (!in_array($type, [FundTransfer::$typeDebit, FundTransfer::$typeCredit], true)) {
            return;
        }

        DB::beginTransaction();
        try {
            // The rider row is locked while the balance is read and written, so two transfers at once (a bonus and a
            // withdrawal, two deliveries) cannot overwrite each other's result. The lock is held to the end of any
            // outer transaction the caller has open.
            $deliveryBoy = DeliveryBoy::where('id', $delivery_boy_id)->lockForUpdate()->first();
            if (!$deliveryBoy) {
                DB::rollBack();
                return;
            }
            $closing_balance = $type == FundTransfer::$typeDebit
                ? ($deliveryBoy->balance - $amount)
                : ($deliveryBoy->balance + $amount);

            $fundTransfer = new FundTransfer();
            $fundTransfer->delivery_boy_id     = $delivery_boy_id;
            $fundTransfer->type     = $type;
            $fundTransfer->opening_balance     = $deliveryBoy->balance;
            $fundTransfer->closing_balance     = $closing_balance;
            $fundTransfer->amount   = $amount;
            $fundTransfer->status   = 1;
            $fundTransfer->message  = $message ?? ''; // column is NOT NULL; an empty message arrives as null
            $fundTransfer->save();

            $deliveryBoy->balance = $closing_balance;
            $deliveryBoy->save();

            DB::commit();
        } catch (\Exception $e) {
            Log::info("Error : " . $e->getMessage());
            DB::rollBack();
            return CommonHelper::responseError('something_went_wrong_2');
        }
    }

    public static function updateOrderPromoCode($order_id, $order_promo_discount)
    {
        $order = Order::where("id", $order_id)->first();
        $order->promo_code = "";
        $order->promo_discount = 0;
        $order->final_total += $order_promo_discount;
        $order->remaining_final += $order_promo_discount;

        $order->save();
    }
    public static function validateFSSAINumber($fssaiNumber)
    {
        $pattern = '/^[0-9]{14}$/';
        // Check if the FSSAI number matches the pattern
        if (preg_match($pattern, $fssaiNumber)) {
        } else {
            return Response::json(array('status' => 0, 'message' => __('please_enter_valid_fssai_no_2')));
        }
    }

    public static function updateSellerWalletBalance($new_balance, $id)
    {

        $seller = Seller::withoutGlobalScopes()->where("id", $id)->first();
        if ($seller) {
            $seller->balance = $new_balance;
            $seller->save();
        }
    }

    public static function getSellerWalletBalance($id)
    {
        $seller = Seller::withoutGlobalScopes()->find($id);
        $balance = 0;
        if ($seller) {
            $balance = $seller->balance;
        }
        return $balance;
    }

    /**
     * Additional charges of an order as a plain array. The Order model casts the column to an array,
     * while query-builder rows give the raw JSON text - json_decode() on the cast array throws a
     * TypeError, so callers use this instead.
     */
    public static function orderChargesArray($charges): array
    {
        if (is_array($charges)) {
            return $charges;
        }
        if (is_string($charges) && $charges !== '') {
            $decoded = json_decode($charges, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * Titles of an order's additional charges in the language of the request. An order keeps the title it was placed with
     * (one language), so the live charge is looked up (by the saved charge_id, else by the saved title) and its
     * translation for the current language is shown. A charge that was deleted or has no translation keeps its saved title.
     */
    public static function localizeOrderCharges($charges): array
    {
        $charges = self::orderChargesArray($charges);
        if (!$charges) {
            return [];
        }
        $live = \App\Models\AdditionalCharge::withTranslation()->get();
        foreach ($charges as $i => $charge) {
            $title = (string) ($charge['title'] ?? '');
            $match = !empty($charge['charge_id'])
                ? $live->firstWhere('id', (int) $charge['charge_id'])
                : $live->first(fn ($c) => (string) $c->getAttributes()['title'] === $title || (string) $c->translated('title') === $title);
            if ($match) {
                $translated = (string) $match->translated('title');
                if ($translated !== '') {
                    $charges[$i]['title'] = $translated;
                }
            }
        }
        return $charges;
    }

    /** The Map Provider chosen in Store Settings, always 'google' or 'osm' (Google when unset). */
    public static function activeMapProvider(): string
    {
        return Setting::get_value('map_provider') === 'osm' ? 'osm' : 'google';
    }

    public static function addSellerWalletTransaction($order_id, $order_item_id, $seller_id, $type, $wallet_balance, $message, $status = 1)
    {

        // order_item_id is null for non-order entries (e.g. an approved withdrawal debit); those must be
        // recorded too, so only order items are checked for duplicates.
        $validator = Validator::make(['order_item_id' => $order_item_id], [
            'order_item_id' => [
                'nullable',
                Rule::unique('seller_wallet_transactions', 'order_item_id'),
            ],
        ]);

        if ($validator->fails()) {
        } else {
            // Validation passed, create and save the new SellerWalletTransaction
            $transaction = new SellerWalletTransaction();
            $transaction->order_id = $order_id;
            $transaction->order_item_id = $order_item_id;
            $transaction->seller_id = $seller_id;
            $transaction->type = $type;
            $transaction->amount = $wallet_balance;
            $transaction->message = $message;
            $transaction->status = $status;
            $transaction->save();
        }
    }

    /** Push a message to every device the seller's login is registered on. */
    public static function pushToSeller($adminId, string $title, string $message, string $type): void
    {
        // Settings > Notification Settings (reel pushes are checked by ReelService, which knows disabled / removed).
        $event = ['commission_changed' => 'commission_update', 'earning_reversed' => 'earning_reversed'][$type] ?? null;
        if ($event && !\App\Support\NotificationChannels::enabled($event, 'seller', 'push')) {
            return;
        }
        $seen = [];
        foreach (AdminToken::where('user_id', $adminId)->where('type', 'Seller')->get() as $t) {
            $token = trim($t->fcm_token ?? '');
            if ($token === '' || in_array($token, $seen)) {
                continue;
            }
            $seen[] = $token;
            self::sendNotification([$t->platform => $token], $title, $message, $type);
        }
    }

    /** Tell a seller how their commission is worked out now: one rate for everything, or per category. */
    public static function notifySellerCommissionType($seller): void
    {
        try {
            $admin = $seller->admin_id ? Admin::find($seller->admin_id) : null;
            if (!$admin) {
                return;
            }
            $message = $seller->commission_type === 'category'
                ? __('commission_type_category_message')
                : __('commission_type_seller_message', ['rate' => rtrim(rtrim(number_format((float) $seller->commission, 2, '.', ''), '0'), '.')]);
            $admin->notify(new \App\Notifications\CommissionNotification($message));
            self::pushToSeller($admin->id, __('commission_changed_title'), $message, 'commission_changed');
        } catch (\Throwable $e) {
            Log::error('Commission type notification failed: ' . $e->getMessage());
        }
    }

    /** Tell a seller their commission rates per category were set or changed. $rates = [category name => %]. */
    public static function notifySellerCategoryRates($seller, array $rates): void
    {
        try {
            $admin = $seller->admin_id ? Admin::find($seller->admin_id) : null;
            if (!$admin || !$rates) {
                return;
            }
            $list = collect($rates)->map(fn ($rate, $name) => $name . ' ' . rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.') . '%')->implode(', ');
            $message = __('commission_rates_updated_message', ['rates' => $list]);
            $admin->notify(new \App\Notifications\CommissionNotification($message));
            self::pushToSeller($admin->id, __('commission_changed_title'), $message, 'commission_changed');
        } catch (\Throwable $e) {
            Log::error('Commission rates notification failed: ' . $e->getMessage());
        }
    }

    /**
     * A return was completed (approved) on an item whose earning was already paid out: take the seller's share back
     * and reverse the commission. Adds a debit row to the seller wallet and a negative 'reversal' row to the
     * commission ledger; existing rows are never edited. Safe to call twice. The wallet can go negative; withdrawals
     * already check the available balance.
     */
    public static function reverseSellerEarning($orderItem): void
    {
        try {
            DB::transaction(function () use ($orderItem) {
                $credit = SellerWalletTransaction::where('order_item_id', $orderItem->id)
                    ->where('type', 'credit')->where('message', 'seller_wallet_order_item_commission')->lockForUpdate()->first();
                if (!$credit) {
                    return; // never paid out, so nothing to take back
                }
                if (SellerWalletTransaction::where('order_item_id', $orderItem->id)->where('message', 'seller_wallet_order_item_return_reversal')->exists()) {
                    return;
                }
                $sellerId = $credit->seller_id;
                Seller::withoutGlobalScopes()->where('id', $sellerId)->lockForUpdate()->first(['id']);
                $amount = round((float) $credit->amount, 2);

                self::updateSellerWalletBalance(round(self::getSellerWalletBalance($sellerId) - $amount, 2), $sellerId);

                $debit = new SellerWalletTransaction();
                $debit->order_id = $orderItem->order_id;
                $debit->order_item_id = $orderItem->id;
                $debit->seller_id = $sellerId;
                $debit->type = 'debit';
                $debit->amount = $amount;
                $debit->message = 'seller_wallet_order_item_return_reversal';
                $debit->status = 1;
                $debit->save();

                $commission = AdminCommissionTransaction::where('order_item_id', $orderItem->id)->where('type', 'commission')->first();
                if ($commission && !AdminCommissionTransaction::where('order_item_id', $orderItem->id)->where('type', 'reversal')->exists()) {
                    $rev = new AdminCommissionTransaction();
                    $rev->order_id = $commission->order_id;
                    $rev->order_item_id = $commission->order_item_id;
                    $rev->seller_id = $commission->seller_id;
                    $rev->seller_commission_percentage = $commission->seller_commission_percentage;
                    $rev->amount = -1 * (float) $commission->amount;
                    $rev->order_item_amount = -1 * (float) $commission->order_item_amount;
                    $rev->category_id = $commission->category_id;
                    $rev->commission_source = $commission->commission_source;
                    $rev->type = 'reversal';
                    $rev->message = 'admin_commission_order_item_return_reversal';
                    $rev->status = 1;
                    $rev->save();
                }

                $seller = Seller::withoutGlobalScopes()->find($sellerId);
                $admin = $seller && $seller->admin_id ? Admin::find($seller->admin_id) : null;
                if ($admin) {
                    $message = __('seller_earning_reversed_message', ['order' => $orderItem->order_id, 'amount' => number_format($amount, 2, '.', '')]);
                    $admin->notify(new \App\Notifications\CommissionNotification($message, 'earning_reversed'));
                    self::pushToSeller($admin->id, __('seller_earning_reversed_title'), $message, 'earning_reversed');
                }
            });
        } catch (\Throwable $e) {
            Log::error('Seller earning reversal failed for order item ' . $orderItem->id . ': ' . $e->getMessage());
        }
    }

    public static function addAdminCommissionTransaction($order_id, $order_item_id, $seller_id, $commission_percentage, $commission_amount, $order_item_amount, $status = 1, $category_id = null, $commission_source = null)
    {
        // One 'commission' row per item (a later 'reversal' row for the same item is allowed). Throw instead of
        // skipping: the caller runs inside a DB transaction, so the seller credit rolls back too and the item is
        // retried (or noticed) instead of being paid without a commission row.
        if (!$order_item_id) {
            throw new \InvalidArgumentException('Commission row needs an order item.');
        }
        if (AdminCommissionTransaction::where('order_item_id', $order_item_id)->where('type', 'commission')->exists()) {
            throw new \RuntimeException("Commission row already exists for order item {$order_item_id}.");
        }

        $transaction = new AdminCommissionTransaction();
        $transaction->type = 'commission';
        $transaction->category_id = $category_id;
        $transaction->commission_source = $commission_source;
        $transaction->order_id = $order_id;
        $transaction->order_item_id = $order_item_id;
        $transaction->seller_id = $seller_id;
        $transaction->seller_commission_percentage = $commission_percentage;
        $transaction->amount = $commission_amount;
        $transaction->order_item_amount = $order_item_amount;
        $transaction->message = 'admin_commission_order_item';
        $transaction->status = $status;
        $transaction->save();
    }

    /**
     * A password change ends the account's other sessions: a stolen / old token must not keep working after the
     * password is changed or reset. $keepCurrent keeps the token making this request (the person changing their own password).
     */
    public static function revokeTokensAfterPasswordChange($account, bool $keepCurrent = false): void
    {
        if (!$account || !method_exists($account, 'tokens')) {
            return;
        }
        try {
            $query = $account->tokens();
            if ($keepCurrent && method_exists($account, 'token') && ($current = $account->token()) && !empty($current->id)) {
                $query->where('id', '!=', $current->id);
            }
            $query->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Could not revoke tokens after a password change: ' . $e->getMessage());
        }
    }

    public static function uploadRatingImages($images, $product_rating_id)
    {
        foreach ($images as $file) {
            // The extension comes from the file's real content, never from the client's file name: a GIF with HTML
            // appended and named "x.html" must not be stored (and served) as .html. Anything that is not a raster image is skipped.
            $extension = strtolower((string) $file->guessExtension());
            if ($extension === 'jpe') {
                $extension = 'jpg';
            }
            if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                continue;
            }
            $fileName = time() . '_' . random_int(1111, 99999) . '.' . $extension;
            $image = \App\Helpers\MediaStorage::disk()->putFileAs('product_ratings', $file, $fileName);
            $RatingImages = new RatingImages();
            $RatingImages->product_rating_id = $product_rating_id;
            $RatingImages->image = $image;
            $RatingImages->save();
        }
    }

    public static function productAverageRating($product_id)
    {
        $product_ratings = Product::with('ratings')->find($product_id);

        // Calculate the average rating
        $averageRating = (isset($product_ratings) && $product_ratings->ratings->count() > 0) ? $product_ratings->ratings->avg('rate') : 0;

        // Count the number of ratings
        $data['rating_count'] = isset($product_ratings) ? $product_ratings->ratings->count() : 0;
        $data['average_rating'] = $averageRating;
        $data['one_star_rating'] = ProductRating::where('product_id', $product_id)->where('rate', 1)->count() ?? 0;
        $data['two_star_rating'] = ProductRating::where('product_id', $product_id)->where('rate', 2)->count() ?? 0;
        $data['three_star_rating'] = ProductRating::where('product_id', $product_id)->where('rate', 3)->count() ?? 0;
        $data['four_star_rating'] = ProductRating::where('product_id', $product_id)->where('rate', 4)->count() ?? 0;
        $data['five_star_rating'] = ProductRating::where('product_id', $product_id)->where('rate', 5)->count() ?? 0;
        return $data;
    }

    /**
     * Batched rating_count/average_rating for N product ids in one query, instead of
     * productAverageRating()'s ~6 queries per product. Only covers the two fields the
     * product listing endpoints actually use - star-breakdown callers keep using the
     * original productAverageRating() untouched.
     */
    /**
     * "Trending now": ids of the module's best-selling products of the last 30 days (top 20, at least 3 pieces sold;
     * cancelled and returned items do not count). Cached for 30 minutes per module.
     */
    public static function trendingProductIds($moduleId = 1): array
    {
        $moduleId = (int) ($moduleId ?: 1);

        return \Illuminate\Support\Facades\Cache::remember('trending_product_ids_' . $moduleId, 1800, function () use ($moduleId) {
            return DB::table('order_items as oi')
                ->join('product_variants as pv', 'pv.id', '=', 'oi.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->where('p.module_id', $moduleId)
                ->where('p.status', 1)
                ->where('oi.created_at', '>=', now()->subDays(30))
                ->whereNotIn('oi.active_status', [(string) OrderStatusList::$cancelled, (string) OrderStatusList::$returned])
                ->groupBy('pv.product_id')
                ->havingRaw('SUM(oi.quantity) >= 3')
                ->orderByRaw('SUM(oi.quantity) DESC')
                ->limit(20)
                ->pluck('pv.product_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        });
    }

    public static function productAverageRatingsBatch(array $productIds): \Illuminate\Support\Collection
    {
        if (empty($productIds)) {
            return collect();
        }

        $rows = ProductRating::select('product_id')
            ->selectRaw('COUNT(*) as rating_count')
            ->selectRaw('AVG(rate) as average_rating')
            ->whereIn('product_id', $productIds)
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        return collect($productIds)->mapWithKeys(function ($productId) use ($rows) {
            $row = $rows->get($productId);

            return [$productId => [
                'rating_count' => $row ? (int) $row->rating_count : 0,
                'average_rating' => $row ? (float) $row->average_rating : 0,
            ]];
        });
    }

    public static function productRatingOfUser($product_id, $user_id)
    {
        $product_ratings = ProductRating::with('user', 'images')->where('product_id', $product_id)->where('user_id', $user_id)->get();
        return $product_ratings;
    }

    // Batched equivalent of productRatingOfUser() for many products at once, keyed by product_id.
    public static function productRatingOfUserBatch(array $productIds, $user_id)
    {
        if (empty($productIds)) {
            return collect();
        }

        return ProductRating::with('user', 'images')
            ->whereIn('product_id', $productIds)
            ->where('user_id', $user_id)
            ->get()
            ->groupBy('product_id');
    }

    public static function getCategoryChildIds($categories)
    {
        $ids = [];

        foreach ($categories as $category) {
            $ids[] = $category['id'];
            if (!empty($category['cat_active_childs'])) {
                $ids = array_merge($ids, self::getCategoryChildIds($category['cat_active_childs']));
            }
        }

        return $ids;
    }

    public static function getGuestCartCount($variant_id, $quantity)
    {
        // Only orderable items count: sold-out / out-of-stock variants stay in the cart list
        // but are excluded from the count, quantities and totals (same rule as getCartCount).
        $orderableIds = ProductVariant::select('product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->whereIn('product_variants.id', $variant_id)
            ->where('product_variants.status', ProductVariant::$statusAvailable)
            ->where(function ($q) {
                $q->where('products.is_unlimited_stock', 1)->orWhere('product_variants.stock', '>', 0);
            })
            ->pluck('id')
            ->map(fn($id) => (string) $id)
            ->all();

        $orderableVariants = [];
        $orderableQuantities = [];
        foreach ($variant_id as $key => $id) {
            if (in_array((string) $id, $orderableIds, true)) {
                $orderableVariants[] = $id;
                $orderableQuantities[] = $quantity[$key] ?? 0;
            }
        }
        $variant_id = $orderableVariants;
        $quantity = $orderableQuantities;

        $total['cart_items_count'] = count($variant_id);
        $total['cart_total_qty '] = count($quantity);

        $totalAmt = CommonHelper::calculateTotalAmount($variant_id, $quantity);

        $total['save_price'] = $totalAmt['save_price'];
        $total['total_amount'] = $totalAmt['total_amount'];

        $total['product_variant_id'] = implode(',', $variant_id);
        $total['quantity'] = implode(',', $quantity);

        return $total;
    }
    public static function sendOrderItemStatusMailNotification($order_item, $type)
    {
        try {
            \App\Support\Background::job(new SendEmailJob($order_item, $type), \App\Support\Background::MAIL);
        } catch (\Exception $e) {
            Log::error("Order Status order Send mail error :", [$e->getMessage()]);
        }
        try {
            \App\Support\Background::call(function () use ($order_item) {
                CommonHelper::sendNotificationOrderStatus($order_item, 'order_item_status_update');
                // Not seller users: they read their seller's notifications (PanelNotificationAccess).
                $admins = Admin::query()
                    ->when(\App\Support\SellerUserAccess::ready(), fn ($q) => $q->whereNull('seller_id'))
                    ->get();
                foreach ($admins as $admin) {
                    $admin->notify(new OrderNotification($order_item->id, 'order_item_status_update'));
                }
            }, \App\Support\Background::NOTIFICATIONS);
        } catch (\Exception $e) {
            Log::error("Order Status orderNotification error :", [$e->getMessage()]);
        }
    }
    /**
     * Automatic cart reminder for one cart item: the same `cart_reminder` template as "Send reminder" on the Abandoned
     * Carts pages (one template for the first reminder and the later ones), about this item at its store.
     */
    private static function pushCartReminder($item): void
    {
        try {
            $cart = \App\Services\CartReminderService::cart((int) $item->user_id, $item->products->seller_id ?? null, $item->products->module_id ?? null);
            if (!$cart) {
                return;
            }
            $cart['product_name'] = (string) ($item->products->name ?? $cart['product_name']);
            $cart['measurement'] = (string) ($item->variants->measurement ?? '');
            \App\Services\CartReminderService::push($cart);
        } catch (\Throwable $e) {
            Log::error('[CartReminder] automatic reminder for cart ' . $item->id . ' failed: ' . $e->getMessage());
        }
    }

    public static function SendCartNotification()
    {
        $cart_notification = Setting::where('variable', 'cart_notification')->first();

        if (($cart_notification->value ?? 0) == 1) {
            $notification_delay_after_cart_addition = Setting::where('variable', 'notification_delay_after_cart_addition')->first();
            $notification_interval = Setting::where('variable', 'notification_interval')->first();
            $notification_stop_time = Setting::where('variable', 'notification_stop_time')->first();

            // Carts of every module: cron sends no X-Module-Id, and the module scope would then show Grocery (1) only.
            // Lifted just for these reads; the sends below keep the usual scope.
            app()->instance('module_context_all', true);

            // Fetch cart items with their related variants where 'save_for_later' is 0
            // Only items the customer still sees in the app cart: product (not deleted) and variant exist, customer exists.
            $cartItems = Cart::with(['variants', 'products'])->where('save_for_later', 0)
                ->whereHas('products', fn ($q) => $q->where('status', 1))
                ->whereHas('variants', fn ($q) => $q->where('status', ProductVariant::$statusAvailable)
                    ->where(fn ($w) => $w->where('stock', '>', 0)->orWhereHas('product', fn ($p) => $p->where('is_unlimited_stock', 1))))
                ->whereIn('user_id', User::select('id'))
                ->orderBy('created_at', 'desc')->get();
            $stopMinutes = (int) ($notification_stop_time->value ?? 0);

            app()->forgetInstance('module_context_all');

            // Group by user, then keep only the latest item from each 10-minute window
            $groupedByUser = $cartItems->groupBy('user_id');
            $filteredItems = collect();

            foreach ($groupedByUser as $userId => $userItems) {
                $processed = [];
                foreach ($userItems as $item) {
                    $dominated = false;
                    foreach ($processed as $kept) {
                        // If this item was added within 10 minutes of an already-kept (newer) item, skip it
                        if (abs(Carbon::parse($item->created_at)->diffInMinutes(Carbon::parse($kept->created_at))) <= 10) {
                            $dominated = true;
                            break;
                        }
                    }
                    if (!$dominated) {
                        $processed[] = $item;
                    }
                }
                foreach ($processed as $p) {
                    $filteredItems->push($p);
                }
            }

            foreach ($filteredItems as $item) {
                $cartNotifications = CartNotification::where('cart_id', $item->id)->orderBy('id', 'desc')->first();

                // Past the stop time: no more reminders. The sent record stays, so the cart is not treated as new again.
                if ($stopMinutes > 0 && Carbon::now()->greaterThanOrEqualTo(Carbon::parse($item->created_at)->addMinutes($stopMinutes))) {
                    continue;
                }

                if ($cartNotifications) {
                    if (Carbon::now()->greaterThanOrEqualTo(Carbon::parse($cartNotifications->sent_at)->addMinutes((int) $notification_interval->value))) {
                        self::pushCartReminder($item);
                        CartNotification::create([
                            'user_id' => $item->user_id,
                            'cart_id' => $item->id,
                            'title' => 'Title for product ' . ($item->products->name ?? ''),
                            'message' => 'Message based on some condition for ' . ($item->variants->measurement ?? ''),
                            'sent_at' => Carbon::now(),
                        ]);
                    }
                } else {
                    $twoMinutesLater = Carbon::parse($item->created_at)->addMinutes((int) $notification_delay_after_cart_addition->value);

                    if (Carbon::now()->greaterThanOrEqualTo($twoMinutesLater)) {
                        self::pushCartReminder($item);
                        CartNotification::create([
                            'user_id' => $item->user_id,
                            'cart_id' => $item->id,
                            'title' => 'Hi, your cart with ' . ($item->products->name ?? '') . ' is waiting for you!',
                            'message' => "Don't forget to complete your purchase and place your order today!",
                            'sent_at' => Carbon::now(),
                        ]);
                    }
                }
            }
        }
    }
    public static function sendSmsOrderStatus($order, $order_item_status)
    {
        try {

            $isenable_orderitemstatus = $order_item_status;
            // Self pickup orders reuse status ids 9 / 10 / 11 (Pending / Ready for Pickup / Picked Up). Return results
            // also send 9 / 10, but with an order ITEM, so a self pickup ORDER with 9-11 is a pickup status update.
            $selfPickup = !($order instanceof OrderItem) && ($order->order_type ?? null) === 'selfpickup'
                && in_array((int) $order_item_status, [9, 10, 11], true);
            if ($selfPickup) {
                $smsStatus = self::isSmsStatus((int) $order_item_status);
                if ($smsStatus) {
                    $sms = self::orderSmsParts($order, (int) $order_item_status, true);
                    $phone = User::where('id', $order->user_id)->selectRaw("CONCAT(country_code, mobile) as phone")->value('phone');
                    if ($phone) {
                        \App\Helpers\SmsHelper::queue($phone, $sms['message'], ['type' => $sms['type'], 'values' => $sms['values']]);
                    } else {
                        Log::warning("SMS not sent for order #{$order->id}: User phone number is missing.");
                    }
                }
                return;
            }
            if ($isenable_orderitemstatus != null) {
                if ($order_item_status == 9 || $order_item_status == 10) {  // If return request is approved or rejected
                    $isenable_orderitemstatus = OrderStatusList::$returned;  // Assign the returned status
                }

                $smsStatus = self::isSmsStatus($isenable_orderitemstatus);  // Set SMS status based on order item status
            } else {
                $smsStatus = self::isSmsStatus($isenable_orderitemstatus);  // Handle null case
            }

            // Step 2: If SMS is enabled, proceed to send the SMS
            if ($smsStatus) {

                // Prepare the SMS content
                $sms = self::orderSmsParts($order, $order_item_status);
                $phone =  User::where('id', $order->user_id)->selectRaw("CONCAT(country_code, mobile) as phone")->value('phone');

                if ($phone) {
                    \App\Helpers\SmsHelper::queue($phone, $sms['message'], ['type' => $sms['type'], 'values' => $sms['values']]);
                } else {
                    Log::warning("SMS not sent for order #{$order->id}: User phone number is missing.");
                }
            } else {
                Log::info("SMS not sent for order #{$order->id}: SMS status is disabled.");
            }
        } catch (\Exception $e) {
            // Log the error for debugging purposes
            Log::error("Error sending SMS for order #{$order->id}: " . $e->getMessage());
        }
    }
    public static function isSmsStatus($active_status)
    {
        $smsStatus = MailSetting::where('order_status_id', $active_status)->where('user_type', 1)->where('user_id', 1)->value('sms_status');
        return  $smsStatus;
    }
    public static function getSmsTemplateMessage($order, $status, $selfPickup = false)
    {
        return self::orderSmsParts($order, $status, $selfPickup)['message'];
    }

    /**
     * The order / status SMS: rendered message plus its template type and [Placeholder] values, which DLT gateways
     * (MSG91, Fast2SMS, 2Factor) send as variables instead of text (App\Helpers\SmsHelper).
     */
    public static function orderSmsParts($order, $status, $selfPickup = false): array
    {
        $customer_name = User::where('id', $order->user_id)->value('name');
        $product_name = $order->product_name ?? '';
        $supportNumber = Setting::where('variable', 'support_number')->value('value');
        $appName = Setting::where('variable', 'app_name')->value('value');
        $reason = '';
        // Determine the message type based on the order's active status
        $messageType = '';
        // Self pickup statuses (9 Pending, 10 Ready for Pickup, 11 Picked Up) have their own messages.
        $selfPickupTypes = [9 => 'customer_order_self_pickup_pending', 10 => 'customer_order_ready_for_pickup', 11 => 'customer_order_picked_up'];
        if ($selfPickup && isset($selfPickupTypes[(int) $status])) {
            $messageType = $selfPickupTypes[(int) $status];
        } else switch ($status) {
            case 1:
                $messageType = 'customer_order_payment_pending';
                break;
            case 2:
                $messageType = 'customer_order_received';
                break;
            case 3:
                $messageType = 'customer_order_processed';
                break;
            case 4:
                $messageType = 'customer_order_shipped';
                break;
            case 5:
                $messageType = 'customer_order_out_for_delivery';
                break;
            case 6:
                $messageType = 'customer_order_delivered';
                break;
            case 7:
                $messageType = 'customer_order_cancelled';
                break;
            case 8:
                $messageType = 'customer_order_return_request';
                break;
            case 9:
                $messageType = 'customer_order_confirm_return_request';
                break;
            case 10:
                $messageType = 'customer_order_reject_return_request';
                $product_name = optional(OrderItem::where('id', $order->order_item_id ?? 0)->first())->product_name ?? $product_name;
                $reason = $order->reason ?? '';
                break;

            default:
                // Handle other statuses or use a default message type
                $messageType = 'default_message';
                break;
        }

        // Retrieve the message template from the sms_template table
        $messageTemplate = SmsTemplate::where('type', $messageType)->value('message');
        $values = ['[Customer Name]' => (string) $customer_name, '[Product Name]' => (string) $product_name, '[Order ID]' => (string) $order->id,
            '[Support Contact]' => (string) $supportNumber, '[Store Name]' => (string) $appName, '[Reason]' => (string) $reason];
        if ($messageTemplate) {
            $message = strtr($messageTemplate, $values);
        } else {
            // Fallback when no template exists: the status name from order_status_lists (the order's `status` column is
            // a JSON history string, so `$order->status->name` used to crash and no SMS was sent).
            $statusName = OrderStatusList::where('id', (int) $status)->value('status') ?: (string) $status;
            $message = "Your order #{$order->id} is now {$statusName}.";
            $messageType = '';
        }

        return ['message' => $message, 'type' => $messageType, 'values' => $values];
    }

    public static function getChildCategoryIds($categoryIds)
    {
        $childIds = Category::whereIn('parent_id', $categoryIds)
            ->pluck('id')
            ->toArray();

        if (!empty($childIds)) {
            return array_merge($childIds, self::getChildCategoryIds($childIds));
        }

        return [];
    }

    public static function AdditionalChargesArray($order)
    {
        if (isset($order->additional_charges)) {
            if (is_string($order->additional_charges)) {
                $decoded = json_decode($order->additional_charges, true);
                $order->additional_charges = (is_array($decoded)) ? $decoded : [];
            } elseif (!is_array($order->additional_charges)) {
                $order->additional_charges = [];
            }
        } else {
            $order->additional_charges = [];
        }
    }

    public static function logCurlRequest()
    {
        $request = request();

        $method  = strtoupper($request->method());
        $url     = $request->fullUrl();
        $headers = [];

        foreach ($request->headers->all() as $key => $values) {
            foreach ($values as $value) {
                $headers[] = "-H '" . $key . ": " . $value . "'";
            }
        }

        $data = '';

        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            // Multipart (e.g., file upload)
            $parts = [];
            foreach ($request->all() as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $k => $v) {
                        $parts[] = "-F '{$key}[{$k}]={$v}'";
                    }
                } else {
                    $parts[] = "-F '{$key}={$value}'";
                }
            }

            // Handle uploaded files
            foreach ($request->files->all() as $key => $file) {
                if (is_array($file)) {
                    foreach ($file as $f) {
                        $parts[] = "-F '{$key}=@{$f->getRealPath()};filename={$f->getClientOriginalName()}'";
                    }
                } else {
                    $parts[] = "-F '{$key}=@{$file->getRealPath()};filename={$file->getClientOriginalName()}'";
                }
            }

            $data = " " . implode(" \\\n  ", $parts);
        }

        $curl = "curl -X {$method} '" . $url . "' \\\n  " . implode(" \\\n  ", $headers) . $data;

        Log::error("CURL Request:\n" . $curl);
    }

    // transallte in multipal language in one request
    public static function translate(array $text): array
    {

        if (empty($text)) {
            return [];
        }

        // The active AI provider (Settings > AI Settings) translates.
        if (!\App\Services\Ai\AiSettings::enabled()) {
            // Used to return [] and the panel reported "translation completed" while nothing changed.
            return [['error' => ['code' => 400, 'message' => __('ai_api_key_not_configured') !== 'ai_api_key_not_configured' ? __('ai_api_key_not_configured') : 'No AI provider is set up. Add one in Settings > AI Settings.']]];
        }
        $apiKey = ''; // kept in the signatures below; the provider's key comes from AiSettings

        try {
            $languages = DB::table('languages as l')
                ->join('supported_languages as sl', 'sl.id', '=', 'l.supported_language_id')
                ->where('l.status', 1)
                ->where('l.system_type', 4)
                ->whereNotNull('sl.code')
                ->get([
                    'sl.code',
                    'sl.name'
                ]);
        } catch (\Exception $e) {
            Log::error('Language fetch failed', [
                'error' => $e->getMessage()
            ]);
            return [];
        }

        if ($languages->isEmpty()) {
            Log::warning('No active supported languages found');
            return [];
        }

        // For long text (e.g. privacy policy, terms), translate one field at a time to avoid output token limit
        $totalChars = 0;
        foreach ($text as $value) {
            $totalChars += strlen((string) $value);
        }
        $longTextThreshold = 4000;

        if ($totalChars < $longTextThreshold) {
            return self::translateSingleRequest($text, $languages, $apiKey, $totalChars);
        }

        $mergedResult = [];
        foreach ($text as $fieldName => $fieldValue) {
            $singleField = [$fieldName => $fieldValue];
            $chunkResult = self::translateSingleRequest($singleField, $languages, $apiKey, strlen((string) $fieldValue));
            if (!empty($chunkResult)) {
                if (isset($chunkResult[0]['error'])) {
                    return $chunkResult;
                }
                foreach ($chunkResult as $langCode => $translated) {
                    if (!isset($mergedResult[$langCode])) {
                        $mergedResult[$langCode] = [];
                    }
                    $mergedResult[$langCode] = array_merge($mergedResult[$langCode], $translated);
                }
            }
        }

        return $mergedResult;
    }

    /**
     * Single Gemini API request for translation. Used for chunking long content.
     */
    private static function translateSingleRequest(array $text, $languages, string $apiKey, int $totalChars = 0): array
    {
        $languageList = [];
        foreach ($languages as $lang) {
            $languageList[] = [
                'code' => strtolower(trim($lang->code)),
                'name' => trim($lang->name),
            ];
        }

        $prompt = "
You are a professional translation engine.

STRICT RULES:
1. Translate ALL values into EACH language listed.
2. Use EXACT language codes as provided.
3. DO NOT change, shorten, or guess language codes.
4. JSON keys MUST remain unchanged.
5. Translate ONLY values, NEVER keys.
6. Output ONLY valid JSON.
7. No markdown, no explanation, no extra text.

Output format:
{
  \"lang_code\": {
    \"field\": \"translated value\"
  }
}

Languages:
" . json_encode($languageList, JSON_UNESCAPED_UNICODE) . "

JSON:
" . json_encode($text, JSON_UNESCAPED_UNICODE);

        $timeout = $totalChars > 6000 ? 180 : 120;
        try {
            $jsonText = app(\App\Services\Ai\AiManager::class)->text($prompt, 'translate', ['json' => true, 'max_tokens' => 65536, 'timeout' => $timeout]);
        } catch (\App\Services\Ai\AiException $e) {
            // The provider's own words (e.g. "API key not valid"), so a bad or expired key is obvious.
            return [['error' => ['code' => 502, 'message' => $e->getMessage()]]];
        }
        $jsonText = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($jsonText)));

        $decoded = json_decode($jsonText, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            Log::warning('Translate: Gemini answer is not valid JSON', ['error' => json_last_error_msg()]);
            return [['error' => ['code' => 502, 'message' => 'The translation service returned an answer that could not be read. Try again.']]];
        }

        return $decoded;
    }

    private const TRANSLATED_SETTING_KEYS = [
        'app_name',
        'site_title',
        'store_address',
        'copyright_details',
        'app_title',
        'app_short_description',
        'app_mode_customer_remark',
        'app_mode_seller_remark',
        'app_mode_delivery_boy_remark',
        'contact_us',
        'about_us',
        'privacy_policy',
        'returns_and_exchanges_policy',
        'shipping_policy',
        'cancellation_policy',
        'terms_conditions',
        'privacy_policy_seller',
        'terms_conditions_seller',
        'common_meta_title',
        'common_meta_description',
        'website_mode_remark',
        'terms_conditions_delivery_boy',
        'privacy_policy_delivery_boy'
    ];

    /** Variable admins can put in the copyright text; every output shows the current year instead. */
    public const COPYRIGHT_YEAR_VARIABLE = '{{current_year}}';

    /**
     * Replace {{current_year}} (also "{{ current_year }}", any case) with the current year.
     * Works on a plain string, a JSON string of translations, or an array of translations.
     */
    public static function resolveCopyrightYear($value)
    {
        if (is_array($value)) {
            return array_map(fn ($v) => self::resolveCopyrightYear($v), $value);
        }
        if (!is_string($value) || $value === '') {
            return $value;
        }
        return preg_replace('/\{\{\s*current_year\s*\}\}/i', date('Y'), $value);
    }

    public static function resolveTranslatedSettings(array $data): array
    {
        $lang = app()->has('lang_code') ? app('lang_code') : 'en';
        $languageService = app(\App\Services\LanguageService::class);
        $defaultLang = $languageService->getDefaultLanguage();
        $defaultLangCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';
        if (!$defaultLangCode) {
            $defaultLangCode = 'en';
        }

        foreach (self::TRANSLATED_SETTING_KEYS as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if (is_string($value)) {
                if ($value === '') {
                    continue;
                }
                $decoded = json_decode($value, true);
            } elseif (is_array($value)) {
                $decoded = $value;
            } else {
                continue;
            }

            if (!is_array($decoded)) {
                continue;
            }
            
            if (empty($decoded)) {
                $data[$key] = '';
                continue;
            }
            $keys = array_keys($decoded);
            $isNumericList = $keys === range(0, count($decoded) - 1);
            if ($isNumericList) {
                continue;
            }
            // Resolve to single language: current lang, or default lang if current is empty/missing
            $resolved = $decoded[$lang] ?? null;
            if ($resolved === null || $resolved === '') {
                $resolved = $decoded[$defaultLangCode] ?? $decoded['en'] ?? reset($decoded) ?: '';
            }
            $data[$key] = $resolved === null ? '' : (string) $resolved;
        }
        if (array_key_exists('copyright_details', $data)) {
            $data['copyright_details'] = self::resolveCopyrightYear($data['copyright_details']);
        }
        return $data;
    }

    public static function calculateDeliveryBoyBonus($deliveryBoy, $totalAmount)
    {
        $bonus_type = $deliveryBoy->bonus_type;
        $bonus_details = [
            'final_total' => $totalAmount,
            'bonus_type' => $bonus_type,
            'bonus_amount' => 0
        ];

        $bonus_amount = 0;
        if ($bonus_type == \App\Models\DeliveryBoy::$bonusCommission) {
            $bonus_percentage = floatval($deliveryBoy->bonus_percentage);
            $bonus_min_amount = floatval($deliveryBoy->bonus_min_amount);
            $bonus_max_amount = floatval($deliveryBoy->bonus_max_amount);

            $bonus_amount = floatval(($totalAmount * $bonus_percentage) / 100);

            if ($bonus_amount < $bonus_min_amount && $bonus_min_amount != 0) {
                $bonus_amount = $bonus_min_amount;
            }

            if ($bonus_amount > $bonus_max_amount && $bonus_max_amount != 0) {
                $bonus_amount = $bonus_max_amount;
            }

            $bonus_details['bonus_type_name'] = \App\Models\DeliveryBoy::$commission;
            $bonus_details['bonus_percentage'] = $bonus_percentage;
            $bonus_details['bonus_min_amount'] = $bonus_min_amount;
            $bonus_details['bonus_max_amount'] = $bonus_max_amount;
        } else {
            $bonus_details['bonus_type_name'] = \App\Models\DeliveryBoy::$fixed;
        }
        $bonus_details['bonus_amount'] = $bonus_amount;

        return [
            'bonus_amount' => $bonus_amount,
            'bonus_details' => $bonus_details
        ];
    }
}