<?php

namespace App\Http\Middleware;

use App\Support\DatabaseErrorMessage;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * One server-side guard for every write the admin / seller / delivery boy panels make (panel API group, alias
 * panel.guard). It runs before the controller, so bad data is refused even if the form's own checks are bypassed.
 *
 * 1. Rules by field NAME, the same for every form (no per-input code):
 *    *email*            a full address with a domain (a@b is refused)
 *    *mobile* / *phone* digits only, 7-15 long (an optional leading +, spaces and dashes are ignored)
 *    dial_code          + and 1-4 digits
 *    *url* / *link*     http(s) address or a path starting with "/" (javascript: and data: are refused)
 *    slug               lowercase letters, numbers and single hyphens
 *    *color* / *colour* #rgb, #rrggbb, #rrggbbaa, rgb()/rgba() or "transparent"
 *    money / quantity   (price, amount, charge, salary, stock, discount, commission, bonus, limit, interval ...)
 *                       a number from 0 up to 99,999,999.99; stock up to 100,000; price / salary / amount above 0
 *    *percent*          0-100, also "discount" when the sibling discount type is a percentage
 *    min_x / max_x, minimum_x / maximum_x, from_x / to_x, start_x / end_x, discounted_price / price:
 *                       the pair must be in order (per row for repeated rows)
 *    date of birth      at least 18 years ago
 *    password           at least 8 characters with a letter and a number (smtp / current / confirmation excluded)
 *    options            "a, b, c": no empty items
 *    repeated rows      no duplicate value / name / title / short code inside one request (a text attribute's
 *                       short codes may repeat: REPEATED_FIELDS_ALLOWED)
 *    uploaded images    a file named or typed as an image must really be one
 * 2. Per form, from config/panel_validation.php: required fields, unique fields (scoped to the module when the
 *    table has module_id) and extra Laravel rules.
 * 3. The controller runs inside a database transaction: an error answer (status 0 or HTTP 4xx/5xx) or an exception
 *    rolls everything back, so a failed save never leaves a half-written record.
 * 4. Any SQL / stack trace text left in a JSON message is replaced by a readable message.
 */
class PanelWriteGuard
{
    private const MAX_AMOUNT = 99999999.99;
    private const MAX_STOCK = 100000;

    private const MONEY = '/(price|amount|charge|charges|salary|stock|discount|commission|bonus|minimum|maximum|limit|fee|cost|balance|interval|timeout|quantity|qty|distance|radius|travel|credit|point|rounds|wait|order_amount|usage|no_of_|count|sort_order|row_order|position|min_|max_|_min|_max)/';
    /**
     * Routes whose lists may repeat a value or name on purpose, so only the repeated-row check is skipped there
     * (range-overlap and every other check still run): POS bills (the same product on two lines, two sizes or two
     * add-on sets) and spin-wheel segments (two "Try again" slices or two prizes of the same amount are normal).
     */
    private const REPEATED_NAMES_ALLOWED = ['seller/pos/place_order', 'seller/pos/update_order', 'rewards/spin_wheel/campaigns/save'];

    /**
     * Fields that may repeat between rows on one route. A text attribute's short code is the unit written after the
     * value ("5 pack", "54 pack"), so many values share one. The values themselves must still differ.
     */
    private const REPEATED_FIELDS_ALLOWED = [
        'products/attributes/save' => ['short_code'],
        'products/attributes/update' => ['short_code'],
    ];

    /** Fields of this request that may repeat (see REPEATED_FIELDS_ALLOWED). */
    private array $repeatedFieldsAllowed = [];

    /** Set per request in handle(): this request may repeat names in its lists (see REPEATED_NAMES_ALLOWED). */
    private bool $repeatedNamesAllowed = false;

    private const NOT_MONEY = '/(lat|lng|long|latitude|longitude|offset|_id$|^id$|type|status|code|name|title|message|description|text|label|key|url|link|unit|date|time$|_at$)/';

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $path = strtolower(trim($request->path(), '/'));
        $path = str_starts_with($path, 'api/') ? substr($path, 4) : $path;
        $this->repeatedNamesAllowed = in_array($path, self::REPEATED_NAMES_ALLOWED, true);
        $this->repeatedFieldsAllowed = self::REPEATED_FIELDS_ALLOWED[$path] ?? [];

        $errors = [];
        $this->genericRules($request->all(), '', $errors);
        $this->uploadedFiles($request->allFiles(), '', $errors);
        $this->configuredRules($request, $errors);

        if ($errors) {
            $first = reset($errors);
            // HTTP 200 + status 0 like the app's own errors; the header lets the panel treat it as a refusal on every form.
            return response()->json([
                'status' => 0,
                'message' => $first,
                'errors' => array_map(fn ($m) => [$m], $errors),
            ])->header('X-Form-Refused', '1');
        }

        // Maintenance routes run DDL / TRUNCATE (database update, migrate): MySQL commits those on its own, so a
        // wrapping transaction cannot be rolled back and its commit would fail with "There is no active transaction".
        if ($request->is('*/migration', '*/migrate', 'migration', 'migrate')) {
            return $this->scrub($next($request));
        }

        DB::beginTransaction();
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }

        $failed = $response->getStatusCode() >= 400;
        if (!$failed && $response instanceof JsonResponse) {
            $data = $response->getData(true);
            $failed = is_array($data) && array_key_exists('status', $data) && ($data['status'] === 0 || $data['status'] === false || $data['status'] === '0');
        }
        // A controller that ran DDL (implicit commit) leaves no transaction to finish.
        if (DB::transactionLevel() > 0) {
            $failed ? DB::rollBack() : DB::commit();
        }

        return $this->scrub($response);
    }

    // ----- 1. rules by field name ---------------------------------------------------------------------------------

    private function genericRules(array $data, string $prefix, array &$errors): void
    {
        $isList = array_is_list($data);
        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            // A language file (json_data / json_data_<type>) is a dictionary of sentences: its KEYS are translation
            // names such as "otp_sent_to_email", not form fields, so the field-name rules must not run on them.
            if (is_string($key) && preg_match('/^json_data(_\d+)?$/', $key)) {
                continue;
            }
            if (is_string($value) && preg_match('/^\s*[\[{]/', $value)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $value = $decoded; // e.g. range_wise_charges, translations sent as a JSON string
                }
            }
            if (is_array($value)) {
                $this->genericRules($value, $path, $errors);
                continue;
            }
            if ($value instanceof UploadedFile || $value === null || $value === '' || is_bool($value)) {
                continue;
            }
            // In a plain list (values[0], values[1]) the field name is the parent's.
            $name = strtolower($isList ? (string) preg_replace('/\.\d+$/', '', $prefix) : (string) $key);
            $name = (string) preg_replace('/^.*\./', '', $name);
            $error = $this->checkValue($name, (string) $value, $data);
            if ($error) {
                $errors[$path] = $error;
            }
        }

        if (!$isList) {
            $this->pairs($data, $prefix, $errors);
        } else {
            $this->duplicateRows($data, $prefix, $errors);
        }
    }

    private function checkValue(string $name, string $value, array $siblings): ?string
    {
        $label = $this->label($name);
        $v = trim($value);

        if (preg_match('/email/', $name) && !preg_match('/(template|subject|body|content|message|type|verified|setting|status|enable|notification|password|token|secret|key|login|auth|show|hide|required|allow|visible|display)/', $name)) {
            if (!preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $v)) {
                return __('the_label_must_be_a_valid_email_address', ['label' => $label]);
            }
            return null;
        }
        if (preg_match('/((^|_)(mobile|phone|whatsapp)(_|$)|contact_number|support_number)/', $name) && !preg_match('/(code|country|verified|otp|status|enable|type|login|auth|show|hide|required|allow|visible|display)/', $name)) {
            // (names like phone_login are on / off switches, not phone numbers; "phonepe" is a payment gateway, not a phone: the word must stand alone)
            $digits = preg_replace('/[\s\-()]/', '', $v);
            if (!preg_match('/^\+?\d{7,15}$/', $digits)) {
                return __('the_label_must_be_a_valid_number_of_7_to_15_digits', ['label' => $label]);
            }
            return null;
        }
        if (preg_match('/^(dial_code|calling_code|phonecode)$/', $name) && !preg_match('/^\+?\d{1,4}$/', $v)) {
            return __('the_label_must_be_a_followed_by_1_to_4_digits', ['label' => $label]);
        }
        if (preg_match('/(^|_)(url|link)$/', $name) && !preg_match('/(image|logo|icon|file|video|youtube|media)/', $name)) {
            if (preg_match('/^\s*(javascript|data|vbscript):/i', $v)
                || (!str_starts_with($v, '/') && !filter_var($v, FILTER_VALIDATE_URL))
                || (!str_starts_with($v, '/') && !preg_match('#^https?://#i', $v))) {
                return __('the_label_must_be_a_valid_http_s_link', ['label' => $label]);
            }
            return null;
        }
        if (($name === 'slug' || str_ends_with($name, '_slug')) && !preg_match('/^[\p{Ll}\p{Lo}\p{N}]+(?:[-_][\p{Ll}\p{Lo}\p{N}]+)*$/u', $v)) {
            return __('the_label_may_only_contain_lowercase_letters_numbers_hyphens_and_under', ['label' => $label]);
        }
        if (preg_match('/(color|colour|seed_)/', $name) && !preg_match('/(type|mode|status|enable|scheme|palette)/', $name)) {
            if (!preg_match('/^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|transparent|rgba?\([\d\s.,%]+\))$/i', $v)) {
                return __('the_label_must_be_a_colour_like_1a2b3c', ['label' => $label]);
            }
            return null;
        }
        if (preg_match('/(birth|^dob$)/', $name)) {
            $ts = strtotime($v);
            if ($ts !== false && $ts > strtotime('-18 years')) {
                return __('the_label_must_be_at_least_18_years_ago', ['label' => $label]);
            }
            return null;
        }
        // phone_auth_password (and similar) is an on / off switch for "sign in with a password", not a password.
        if (($name === 'password' || (str_ends_with($name, '_password') && !preg_match('/(smtp|mail|current|old|confirm|phone_auth|_auth_|login)/', $name)))) {
            if (strlen($v) < 8 || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\d/', $v)) {
                return __('the_label_must_be_at_least_8_characters_and_contain_a_letter_and_a_num', ['label' => $label]);
            }
            return null;
        }
        if (preg_match('/(reason|remark|note|comment)/', $name) && mb_strlen($v) > 500) {
            return __('the_label_may_not_be_greater_than_500_characters', ['label' => $label]);
        }
        if (mb_strlen($v) > 65000) {
            return __('the_label_is_too_long', ['label' => $label]);
        }
        if ($name === 'options' && str_contains($v, ',')) {
            foreach (explode(',', $v) as $part) {
                if (trim($part) === '') {
                    return __('the_label_must_not_contain_empty_items', ['label' => $label]);
                }
            }
            return null;
        }

        if (is_numeric($v) && preg_match(self::MONEY, $name) && !preg_match(self::NOT_MONEY, $name)) {
            $n = (float) $v;
            if ($n < 0) {
                return __('the_label_must_be_0_or_more', ['label' => $label]);
            }
            // "count" means a number of things: not discount_* (money) nor counted_cash (POS register close).
            if (preg_match('/(stock|quantity|qty|count|usage|no_of_|rounds)/', $name) && !preg_match('/(discount|counted_)/', $name) && floor($n) != $n) {
                return __('the_label_must_be_a_whole_number', ['label' => $label]);
            }
            $max = str_contains($name, 'stock') ? self::MAX_STOCK : self::MAX_AMOUNT;
            if ($n > $max) {
                return __('the_label_may_not_be_greater_than_max', ['label' => $label, 'max' => number_format($max, $max == self::MAX_STOCK ? 0 : 2, '.', ',')]);
            }
            if ($n == 0 && (preg_match('/(^|_)(salary|amount)$/', $name) || preg_match('/^(packate|packet|variant)_price$/', $name)) && !preg_match('/(discount|special|min|max|compare|order|wallet_used|free)/', $name)) {
                return __('the_label_must_be_greater_than_0', ['label' => $label]);
            }
            if (preg_match('/percent/', $name) && $n > 100) {
                return __('the_label_may_not_be_greater_than_100', ['label' => $label]);
            }
            if ($name === 'discount' && $n > 100) {
                $type = strtolower((string) ($siblings['discount_type'] ?? $siblings['type'] ?? ''));
                if (str_contains($type, 'percent')) {
                    return __('the_label_may_not_be_greater_than_100_for_a_percentage_discount', ['label' => $label]);
                }
            }
            if (preg_match('/(interval|timeout)/', $name) && $n < 1) {
                return __('the_label_must_be_at_least_1', ['label' => $label]);
            }
        }
        return null;
    }

    /** min/max, from/to, start/end and discounted price/price pairs among the keys of one object (or parallel lists). */
    private function pairs(array $data, string $prefix, array &$errors): void
    {
        $keys = array_keys($data);
        foreach ($keys as $k) {
            $k = (string) $k;
            $partner = null;
            $kind = null;
            // Token swaps anywhere in the key: bonus_min_amount <-> bonus_max_amount, from_time <-> to_time ...
            foreach ([['min', 'max', 'minmax'], ['minimum', 'maximum', 'minmax'], ['from', 'to', 'range'], ['start', 'end', 'range']] as [$lo, $hi, $kd]) {
                if (!preg_match('/(^|_)' . $lo . '(_|$)/', $k)) {
                    continue;
                }
                $cand = preg_replace('/(^|_)' . $lo . '(_|$)/', '${1}' . $hi . '${2}', $k, 1);
                if ($cand !== $k && array_key_exists($cand, $data)) {
                    $partner = $cand;
                    $kind = $kd;
                    break;
                }
            }
            if (!$partner && preg_match('/^(.*)discounted_(.*)$/', $k, $m)) {
                $cand = $m[1] . $m[2];
                if (array_key_exists($cand, $data)) { $partner = $cand; $kind = 'discount'; }
            }
            if (!$partner) {
                continue;
            }

            $a = $data[$k];
            $b = $data[$partner];
            // Parallel lists (from_range[] / to_range[]): the rows must not overlap either.
            if ($kind === 'range' && is_array($a) && is_array($b)) {
                $rows = [];
                foreach ($a as $i => $from) {
                    $to = $b[$i] ?? null;
                    if (is_numeric($from) && is_numeric($to)) {
                        $rows[] = [(float) $from, (float) $to, $i];
                    }
                }
                usort($rows, fn ($x, $y) => $x[0] <=> $y[0]);
                for ($j = 1; $j < count($rows); $j++) {
                    if ($rows[$j][0] < $rows[$j - 1][1]) {
                        $errors[($prefix === '' ? '' : $prefix . '.') . $k . '.' . $rows[$j][2]] = __('the_range_overlaps_the_range', ['from' => $rows[$j][0], 'to' => $rows[$j][1], 'prev_from' => $rows[$j - 1][0], 'prev_to' => $rows[$j - 1][1]]);
                        break;
                    }
                }
            }
            $rows = (is_array($a) && is_array($b)) ? array_keys($a) : [null];
            foreach ($rows as $i) {
                $x = $i === null ? $a : ($a[$i] ?? null);
                $y = $i === null ? $b : ($b[$i] ?? null);
                if (!is_scalar($x) || !is_scalar($y) || trim((string) $x) === '' || trim((string) $y) === '') {
                    continue;
                }
                $xv = $this->comparable((string) $x);
                $yv = $this->comparable((string) $y);
                if ($xv === null || $yv === null) {
                    continue;
                }
                $row = $i === null ? '' : ' ' . __('row_number_in_brackets', ['row' => (int) $i + 1]);
                $path = ($prefix === '' ? '' : $prefix . '.') . $partner . ($i === null ? '' : '.' . $i);
                if ($kind === 'minmax' && $xv > $yv) {
                    $errors[$path] = __('the_field_must_be_greater_than_or_equal_to_the_other', ['field' => $this->label($partner), 'other' => $this->label($k), 'row' => $row]);
                } elseif ($kind === 'range' && $yv <= $xv) {
                    $errors[$path] = __('the_field_must_be_after_the_other', ['field' => $this->label($partner), 'other' => $this->label($k), 'row' => $row]);
                } elseif ($kind === 'discount' && $xv > $yv && $yv > 0) {
                    $errors[($prefix === '' ? '' : $prefix . '.') . $k . ($i === null ? '' : '.' . $i)] = __('the_field_must_be_less_than_or_equal_to_the_other', ['field' => $this->label($k), 'other' => $this->label($partner), 'row' => $row]);
                }
            }
        }
    }

    /** Rows of one list must not repeat their value / name / title / question / short code. */
    private function duplicateRows(array $list, string $prefix, array &$errors): void
    {
        // POS order routes: bill lines may repeat a product name on purpose (REPEATED_NAMES_ALLOWED).
        foreach ($this->repeatedNamesAllowed ? [] : array_diff(['value', 'name', 'title', 'question', 'short_code', 'code'], $this->repeatedFieldsAllowed) as $field) {
            $seen = [];
            foreach ($list as $i => $row) {
                $value = is_array($row) ? ($row[$field] ?? null) : null;
                if (!is_scalar($value) || trim((string) $value) === '') {
                    continue;
                }
                $norm = mb_strtolower(trim((string) $value));
                if (isset($seen[$norm])) {
                    $errors[$prefix . '.' . $i . '.' . $field] = __('the_field_value_is_repeated_row', ['field' => $this->label($field), 'value' => trim((string) $value), 'row' => $i + 1]);
                    break;
                }
                $seen[$norm] = true;
            }
        }
        // Rows with from/to (e.g. range-wise delivery charges) must not overlap.
        foreach ([['from_range', 'to_range'], ['from', 'to'], ['start', 'end']] as [$lo, $hi]) {
            $rows = [];
            foreach ($list as $i => $row) {
                if (is_array($row) && isset($row[$lo], $row[$hi]) && is_numeric($row[$lo]) && is_numeric($row[$hi])) {
                    $rows[] = [(float) $row[$lo], (float) $row[$hi], $i];
                }
            }
            usort($rows, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($j = 1; $j < count($rows); $j++) {
                if ($rows[$j][0] < $rows[$j - 1][1]) {
                    $errors[$prefix . '.' . $rows[$j][2] . '.' . $lo] = __('the_range_overlaps_the_range', ['from' => $rows[$j][0], 'to' => $rows[$j][1], 'prev_from' => $rows[$j - 1][0], 'prev_to' => $rows[$j - 1][1]]);
                    break;
                }
            }
        }
        // A plain list of numbers used as ranges is checked by pairs(); a plain list of strings must not repeat.
        if ($list && !array_filter($list, fn ($v) => !is_scalar($v))) {
            $leaf = strtolower((string) preg_replace('/^.*\./', '', $prefix));
            if (preg_match('/^(values|options|names|tags)$/', $leaf)) {
                $norm = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_filter($list, fn ($v) => trim((string) $v) !== ''));
                if (count($norm) !== count(array_unique($norm))) {
                    $errors[$prefix] = __('the_field_must_not_contain_the_same_entry_twice', ['field' => $this->label($leaf)]);
                }
            }
        }
    }

    private function comparable(string $v): ?float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?(\s?[AP]M)?$/i', trim($v)) || strtotime($v) !== false) {
            $ts = strtotime(preg_match('/^\d{1,2}:\d{2}/', trim($v)) ? '2000-01-01 ' . trim($v) : $v);
            return $ts === false ? null : (float) $ts;
        }
        return null;
    }

    private function uploadedFiles(array $files, string $prefix, array &$errors): void
    {
        foreach ($files as $key => $file) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($file)) {
                $this->uploadedFiles($file, $path, $errors);
                continue;
            }
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue;
            }
            $ext = strtolower((string) $file->getClientOriginalExtension());
            $claimsImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true) || str_starts_with((string) $file->getClientMimeType(), 'image/') && $ext !== 'svg';
            if ($claimsImage && @getimagesize($file->getRealPath()) === false) {
                $errors[$path] = __('the_file_is_not_a_valid_image', ['file' => $file->getClientOriginalName()]);
            }
        }
    }

    // ----- 2. per form: config/panel_validation.php ---------------------------------------------------------------

    private function configuredRules(Request $request, array &$errors): void
    {
        $uri = \App\Support\PanelPermissionMap::path($request);
        $conf = (config('panel_validation') ?? [])[$uri] ?? null;
        if (!$conf) {
            return;
        }
        if (!empty($conf['when']) && !$this->conditionHolds($request, $conf['when'])) {
            return;
        }

        foreach ($conf['required'] ?? [] as $field => $label) {
            $value = $request->file($field) ?? $request->input($field);
            // Forms that append an empty JS value send the text "null" / "undefined": that is no value either.
            if ($value === null || (is_string($value) && in_array(trim(strip_tags($value)), ['', 'null', 'undefined'], true)) || $value === []) {
                $errors[$field] = __('the_label_field_is_required', ['label' => $label]);
            }
        }
        foreach ($conf['required_if'] ?? [] as $field => [$label, $cond]) {
            if ($this->conditionHolds($request, $cond)) {
                $value = $request->input($field);
                if ($value === null || (is_string($value) && trim($value) === '') || $value === 'null') {
                    $errors[$field] = __('the_label_field_is_required', ['label' => $label]);
                }
            }
        }
        if (!empty($conf['rules'])) {
            $v = validator($request->all(), $conf['rules'], array_map(fn ($m) => __($m), $conf['messages'] ?? []), $conf['labels'] ?? []);
            foreach ($v->errors()->messages() as $field => $messages) {
                $errors[$field] = $messages[0];
            }
        }
        foreach ($conf['unique'] ?? [] as $u) {
            $value = $request->input($u['field']);
            if (is_string($value) && preg_match('/^\s*[\[{]/', $value)) {
                $value = json_decode($value, true) ?? $value;
            }
            if (is_array($value)) {
                $value = reset($value);
                if (is_array($value)) {
                    $value = $value[$u['sub'] ?? 'name'] ?? null;
                }
            }
            if (!is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $q = DB::table($u['table'])->whereRaw('LOWER(TRIM(`' . $u['column'] . '`)) = ?', [mb_strtolower(trim((string) $value))]);
            $columns = $this->columns($u['table']);
            if (in_array('deleted_at', $columns, true)) {
                $q->whereNull('deleted_at');
            }
            if (!empty($u['module']) && in_array('module_id', $columns, true)) {
                $q->where('module_id', (int) ($request->header('X-Module-Id') ?: 1));
            }
            foreach ($u['scope'] ?? [] as $col => $requestKey) {
                $q->where($col, $request->input($requestKey));
            }
            $ignore = $request->input($u['ignore'] ?? 'id');
            if (is_scalar($ignore) && (int) $ignore > 0) {
                $q->where($u['key'] ?? 'id', '!=', (int) $ignore);
            }
            if ($q->exists()) {
                $errors[$u['field']] = __('the_field_value_already_exists', ['field' => $u['label'], 'value' => trim((string) $value)]);
            }
        }
    }

    private function conditionHolds(Request $request, array $cond): bool
    {
        foreach ($cond as $field => $allowed) {
            if (!in_array((string) $request->input($field), array_map('strval', (array) $allowed), true)) {
                return false;
            }
        }
        return true;
    }

    private function columns(string $table): array
    {
        static $cache = [];
        return $cache[$table] ??= Schema::getColumnListing($table);
    }

    // ----- helpers -----------------------------------------------------------------------------------------------

    private function label(string $name): string
    {
        return DatabaseErrorMessage::human(preg_replace('/^(packate|packet)_/', '', $name));
    }

    private function scrub(Response $response): Response
    {
        if (!$response instanceof JsonResponse) {
            return $response;
        }
        $data = $response->getData(true);
        if (is_array($data) && isset($data['message']) && DatabaseErrorMessage::isInternal($data['message'])) {
            $data['message'] = DatabaseErrorMessage::friendly($data['message']);
            unset($data['exception'], $data['file'], $data['line'], $data['trace']);
            $response->setData($data);
            $response->headers->set('X-Form-Refused', '1');
        }
        return $response;
    }
}
