<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Demo mode: customers' names, emails and phone numbers are masked in every panel API response
 * (admin, seller and delivery boy), wherever they appear: Eloquent user / customer relations,
 * address objects, raw joins (customer_name, user_mobile, …), order rows and the customer lists.
 * The customer app API (routes/customer.php) is not touched: customers see their own details.
 *
 * It also refuses saves that post a masked value (contains "***") back into a name, email or
 * phone field, so a masked value can never overwrite the real one.
 */
class MaskCustomerDataInDemo
{
    /** Keys whose value is always a customer's detail, wherever they appear. */
    private const FLAT_KEYS = [
        'customer_name' => 'name', 'customer_email' => 'email', 'customer_mobile' => 'phone', 'customer_phone' => 'phone',
        'customer_contact' => 'phone', 'user_name' => 'name', 'user_email' => 'email', 'user_mobile' => 'phone',
        'user_phone' => 'phone', 'buyer_name' => 'name', 'buyer_mobile' => 'phone',
        'order_mobile' => 'phone', 'order_email' => 'email', 'order_name' => 'name',
    ];

    /** Objects (or lists of objects) under these keys are customers or customer addresses. */
    private const CUSTOMER_PARENTS = [
        'user', 'users', 'customer', 'customers', 'user_details', 'customer_details', 'customer_info',
        'top_customers', 'recent_customers', 'address', 'addresses', 'user_address', 'user_addresses',
        'delivery_address', 'shipping_address', 'billing_address', 'pos_user', 'pos_users',
    ];

    /** Inside a customer object these fields are masked. */
    private const CUSTOMER_FIELDS = [
        'name' => 'name', 'email' => 'email', 'mobile' => 'phone', 'alternate_mobile' => 'phone', 'phone' => 'phone',
    ];

    /** API paths whose rows are customers themselves (customer lists / detail, POS customers). */
    private const CUSTOMER_ROUTES = ['api/customers', 'api/customers/*', 'api/seller/pos/users', 'api/seller/customers', 'api/seller/customers/*'];

    public function handle(Request $request, Closure $next)
    {
        if (!$this->active()) {
            return $next($request);
        }

        if (!$request->isMethod('GET') && $this->postsMaskedValue($request->all())) {
            return \App\Http\Middleware\BlockWritesInDemoMode::refusal();
        }

        $response = $next($request);

        // Only panel users (admins, sellers, delivery boys sign in against the admins table).
        $user = auth('api')->user();
        if (!$user || !($user instanceof \App\Models\Admin) || !($response instanceof JsonResponse)) {
            return $response;
        }

        $data = $response->getData(true);
        if (!is_array($data)) {
            return $response;
        }
        $rowsAreCustomers = $request->is(...self::CUSTOMER_ROUTES);
        $response->setData($this->walk($data, null, $rowsAreCustomers));
        return $response;
    }

    private function active(): bool
    {
        return filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN);
    }

    private function walk(array $node, ?string $parentKey, bool $rowsAreCustomers, bool $inCustomer = false): array
    {
        $isCustomer = $inCustomer || $this->looksLikeCustomer($node, $parentKey, $rowsAreCustomers);
        $isOrder = isset($node['orders_id']) || array_key_exists('order_id', $node) && array_key_exists('mobile', $node)
            || (array_key_exists('final_total', $node)
                && (array_key_exists('user_id', $node) || array_key_exists('mobile', $node) || array_key_exists('user_name', $node)));

        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $childKey = is_string($key) ? $key : $parentKey; // list items inherit the list's key
                $node[$key] = $this->walk($value, $childKey, $rowsAreCustomers, is_int($key) && $isCustomer && $this->isList($node));
                continue;
            }
            if (!is_string($key) || !is_scalar($value) || $value === '' || $value === null) {
                continue;
            }
            if (isset(self::FLAT_KEYS[$key])) {
                $node[$key] = $this->mask((string) $value, self::FLAT_KEYS[$key]);
            } elseif ($isCustomer && isset(self::CUSTOMER_FIELDS[$key])) {
                $node[$key] = $this->mask((string) $value, self::CUSTOMER_FIELDS[$key]);
            } elseif ($isOrder && in_array($key, ['mobile', 'email'], true)) {
                $node[$key] = $this->mask((string) $value, $key === 'email' ? 'email' : 'phone');
            }
        }
        return $node;
    }

    private function looksLikeCustomer(array $node, ?string $parentKey, bool $rowsAreCustomers): bool
    {
        if ($this->isList($node)) {
            return false;
        }
        // Panel accounts (admins, sellers, delivery boys) are never masked.
        foreach (['role_id', 'username', 'store_name', 'admin_id'] as $panelKey) {
            if (array_key_exists($panelKey, $node)) return false;
        }
        if ($parentKey !== null && in_array($parentKey, self::CUSTOMER_PARENTS, true)) {
            return true;
        }
        // Rows that belong to a customer and carry their contact (transactions, wallet entries, return requests,
        // addresses): a user_id plus a name / email / phone. Panel accounts were excluded above.
        if (array_key_exists('user_id', $node) && (array_key_exists('name', $node) || array_key_exists('email', $node) || array_key_exists('mobile', $node))) {
            return true;
        }
        // A serialized users row (only customers have referral codes).
        if (array_key_exists('referral_code', $node) || array_key_exists('friends_code', $node)) {
            return true;
        }
        // Customer list / detail endpoints: rows with contact fields are customers.
        if ($rowsAreCustomers && (array_key_exists('email', $node) || array_key_exists('mobile', $node) || array_key_exists('phone', $node))) {
            return true;
        }
        return false;
    }

    private function isList(array $a): bool
    {
        return $a === [] || array_keys($a) === range(0, count($a) - 1);
    }

    private function mask(string $value, string $type): string
    {
        if (str_contains($value, '**')) {
            return $value; // already masked
        }
        switch ($type) {
            case 'email':
                if (!str_contains($value, '@')) return $this->mask($value, 'name');
                [$local, $domain] = explode('@', $value, 2);
                $len = mb_strlen($local);
                $local = $len <= 4
                    ? mb_substr($local, 0, 1) . str_repeat('*', max(3, $len - 1))
                    : mb_substr($local, 0, 2) . str_repeat('*', $len - 4) . mb_substr($local, -2);
                return $local . '@' . $domain;
            case 'phone':
                $digits = preg_replace('/\D/', '', $value);
                $len = strlen($digits);
                if ($len === 0) return $value;
                $masked = $len <= 5 ? str_repeat('*', max(0, $len - 2)) . substr($digits, -2)
                    : substr($digits, 0, 2) . str_repeat('*', $len - 5) . substr($digits, -3);
                return (str_starts_with(trim($value), '+') ? '+' : '') . $masked;
            default: // name: keep the first letter of each word
                return implode(' ', array_map(function ($w) {
                    $n = mb_strlen($w);
                    return $n <= 1 ? $w : mb_substr($w, 0, 1) . str_repeat('*', $n - 1);
                }, preg_split('/\s+/', trim($value))));
        }
    }

    /** True when a name / email / phone field in the request carries a masked value. */
    private function postsMaskedValue(array $input): bool
    {
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                if ($this->postsMaskedValue($value)) return true;
                continue;
            }
            if (is_string($key) && is_string($value) && str_contains($value, '***')
                && preg_match('/(^|_)(name|email|mobile|phone|contact)$/', $key)) {
                return true;
            }
        }
        return false;
    }
}
