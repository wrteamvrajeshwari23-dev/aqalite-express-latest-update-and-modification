<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CSV export of the admin lists (Orders, Self-pickup orders, Customers, Sellers, Delivery Boys, Transactions, Products).
 *
 * Each export calls the same list method the page uses, page by page, with the page's current
 * filters / search, so the file holds exactly the rows the list shows (all pages, not only the
 * visible one). Streamed with a UTF-8 BOM so Excel opens it correctly. Admins only. In demo mode
 * customers' names, emails and phone numbers are masked like in the panel.
 */
class ListExportApiController extends Controller
{
    private const PAGE_SIZE = 500;
    private const MAX_ROWS = 50000;

    public function orders(Request $request)
    {
        return $this->export($request, 'orders', [
            'controller' => OrdersApiController::class, 'method' => 'getOrders', 'rows' => 'orders',
            'paging' => ['per_page', 'page'],
            'params' => ['startDate', 'endDate', 'startDeliveryDate', 'endDeliveryDate', 'seller', 'status', 'stage', 'search',
                'delivery_boy_id', 'payment_method', 'zone_id', 'sort_by', 'sort_dir'],
            'columns' => [
                'Order ID' => 'id', 'Status' => 'order_status_name', 'Customer' => 'user_name', 'Mobile' => 'mobile',
                'Delivery boy' => 'delivery_boy_name',
                // Total + Delivery charge - Promo discount - Wallet used = Final total (as placed); Payable total follows
                // later cancels / returns and is the amount on the list and the order page.
                'Seller' => 'seller_name', 'Items' => 'total_items', 'Total' => 'total', 'Delivery charge' => 'delivery_charge',
                'Promo code' => 'promo_code', 'Promo discount' => 'promo_discount',
                'Wallet used' => 'wallet_balance', 'Final total' => 'final_total', 'Payable total' => 'payable_total',
                'Payment method' => 'payment_method',
                'Delivery time' => 'delivery_time', 'Order date' => 'created_at',
                'Legal company name' => 'business_legal_name', 'Customer tax ID' => 'business_tax_id',
            ],
            'mask' => ['user_name' => 'name', 'mobile' => 'phone', 'business_legal_name' => 'name'],
        ]);
    }

    /** Self-pickup orders (admin list): same filters as the page. GET exports/orders/self_pickup */
    public function selfPickupOrders(Request $request)
    {
        return $this->export($request, 'self_pickup_orders', [
            'controller' => OrdersApiController::class, 'method' => 'getSelfPickupOrders', 'rows' => 'orders',
            'paging' => ['per_page', 'page'],
            'params' => ['startDate', 'endDate', 'seller', 'status', 'stage', 'search'],
            'columns' => [
                'Order ID' => 'id', 'Status' => 'order_status_name', 'Customer' => 'user_name', 'Mobile' => 'mobile',
                'Email' => 'email', 'Seller' => 'seller_name', 'Items' => 'total_items', 'Total' => 'total',
                'Promo code' => 'promo_code', 'Promo discount' => 'promo_discount', 'Wallet used' => 'wallet_balance',
                'Final total' => 'final_total', 'Payable total' => 'payable_total', 'Payment method' => 'payment_method',
                'Pickup time' => 'delivery_time', 'Order date' => 'created_at',
            ],
            'mask' => ['user_name' => 'name', 'mobile' => 'phone', 'email' => 'email'],
        ]);
    }

    public function customers(Request $request)
    {
        return $this->export($request, 'customers', [
            'controller' => CustomersApiController::class, 'method' => 'getCustomers', 'rows' => null,
            'paging' => ['limit', 'page'],
            'params' => ['search', 'sort_by', 'sort_dir', 'status', 'start_date', 'end_date'],
            'columns' => [
                'ID' => 'id', 'Name' => 'name', 'Email' => 'email', 'Country code' => 'country_code', 'Mobile' => 'mobile',
                'Wallet balance' => 'balance', 'Referral code' => 'referral_code', 'Status' => 'status', 'Registered' => 'created_at',
            ],
            'mask' => ['name' => 'name', 'email' => 'email', 'mobile' => 'phone'],
            'format' => ['status' => fn ($v) => (string) $v === '1' ? 'Active' : 'Inactive'],
        ]);
    }

    public function sellers(Request $request)
    {
        return $this->export($request, 'sellers', [
            'controller' => SellerApiController::class, 'method' => 'getSellers', 'rows' => null,
            'paging' => ['limit', 'page'],
            'params' => ['filterStatus', 'search', 'tab', 'deleted'],
            'columns' => [
                'ID' => 'id', 'Seller' => 'name', 'Store' => 'store_name', 'Email' => 'email', 'Mobile' => 'mobile',
                'City' => 'city.name', 'Commission %' => 'commission', 'Balance' => 'balance', 'Status' => 'status',
                'Created' => 'created_at',
            ],
            'format' => ['status' => fn ($v) => $this->statusLabel($v)],
        ]);
    }

    public function deliveryBoys(Request $request)
    {
        return $this->export($request, 'delivery_boys', [
            'controller' => DeliveryBoysApiController::class, 'method' => 'getDeliveryBoy', 'rows' => null,
            'paging' => ['limit', 'page'],
            'params' => ['filterStatus', 'search', 'city_id', 'exclude_status', 'tab', 'deleted'],
            'columns' => [
                'ID' => 'id', 'Name' => 'name', 'Mobile' => 'mobile', 'Email' => 'email', 'City' => 'city.name',
                'Owner' => 'owner_type', 'Seller' => 'seller_name', 'Bonus type' => 'bonus_type', 'Balance' => 'balance',
                'Cash received' => 'cash_received', 'Pending orders' => 'pending_order_count', 'Status' => 'status',
                'Created' => 'created_at',
            ],
            'format' => [
                'status' => fn ($v) => $this->statusLabel($v),
                'bonus_type' => fn ($v) => (string) $v === '1' ? 'Commission' : 'Fixed/Salaried',
            ],
        ]);
    }

    public function transactions(Request $request)
    {
        return $this->export($request, 'transactions', [
            'controller' => TransactionsApiController::class, 'method' => 'index', 'rows' => null,
            'paging' => ['limit', 'page'],
            'params' => [],
            'search_rows' => true, // the list searches in the browser, so the export filters the rows itself
            'columns' => [
                'ID' => 'id', 'Customer' => 'name', 'Order ID' => 'order_id', 'Type' => 'type', 'Transaction ID' => 'txn_id',
                'Amount' => 'amount', 'Status' => 'status', 'Message' => 'message', 'Date' => 'transaction_date',
            ],
            'mask' => ['name' => 'name'],
        ]);
    }

    public function products(Request $request)
    {
        return $this->export($request, 'products', [
            'controller' => ProductApisController::class, 'method' => 'getProducts', 'rows' => 'products',
            'paging' => ['per_page', 'page'],
            'params' => ['category', 'seller', 'is_approved', 'filter', 'type'],
            'columns' => [
                'Product ID' => 'product_id', 'Name' => 'name', 'Variant' => 'variant', 'Seller' => 'seller_name',
                'Price' => 'price', 'Discounted price' => 'discounted_price', 'Stock' => 'stock', 'Status' => 'status',
                'Approved' => 'is_approved', 'Manufacturer' => 'manufacturer', 'Made in' => 'made_in',
            ],
            'format' => [
                'status' => fn ($v) => (string) $v === '1' ? 'Active' : 'Inactive',
                'is_approved' => fn ($v) => (string) $v === '1' ? 'Approved' : ((string) $v === '2' ? 'Rejected' : 'Pending'),
                'variant' => fn ($v, $row) => trim(($row['value'] ?? '') . ' ' . ($row['short_code'] ?? '')),
            ],
        ]);
    }

    // ---------------------------------------------------------------------------------------------

    private function export(Request $request, string $name, array $cfg)
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $filters = [];
        foreach ($cfg['params'] as $p) {
            if ($request->has($p)) {
                $filters[$p] = $request->input($p);
            }
        }
        $search = trim((string) $request->input('search', ''));
        $original = $request;
        $demo = filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN);
        $filename = $name . '-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($cfg, $filters, $search, $original, $demo) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, array_keys($cfg['columns']));

            [$sizeKey, $pageKey] = $cfg['paging'];
            $written = 0;
            for ($page = 1; $written < self::MAX_ROWS; $page++) {
                $rows = $this->fetchPage($cfg, $filters + [$sizeKey => self::PAGE_SIZE, $pageKey => $page], $original);
                foreach ($rows as $row) {
                    if (!empty($cfg['search_rows']) && $search !== '' && stripos(json_encode($row, JSON_UNESCAPED_UNICODE), $search) === false) {
                        continue;
                    }
                    $line = [];
                    foreach ($cfg['columns'] as $field) {
                        $value = data_get($row, $field);
                        if (isset($cfg['format'][$field])) {
                            $value = ($cfg['format'][$field])($value, $row);
                        }
                        $value = $this->readableDate($value);
                        if ($demo && isset($cfg['mask'][$field]) && $value !== null && $value !== '') {
                            $value = $this->mask((string) $value, $cfg['mask'][$field]);
                        }
                        $line[] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $this->safeCell($value);
                    }
                    fputcsv($out, $line);
                    if (++$written >= self::MAX_ROWS) break;
                }
                if (count($rows) < self::PAGE_SIZE) break;
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Run the list method for one page with the given query, keeping the caller's headers (module, auth). */
    private function fetchPage(array $cfg, array $query, Request $original): array
    {
        $sub = Request::create('/' . ltrim($original->path(), '/'), 'GET', $query);
        $sub->headers->replace($original->headers->all());
        $previous = app('request');
        app()->instance('request', $sub);
        try {
            $controller = app($cfg['controller']);
            $method = $cfg['method'];
            $response = (new \ReflectionMethod($controller, $method))->getNumberOfParameters() > 0
                ? $controller->$method($sub) : $controller->$method();
        } finally {
            app()->instance('request', $previous);
        }
        if (!$response instanceof JsonResponse) {
            return [];
        }
        $data = $response->getData(true)['data'] ?? [];
        $rows = $cfg['rows'] ? ($data[$cfg['rows']] ?? []) : $data;
        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Timestamps as the lists show them: local time of the app, "16 Nov 2026 08:17 AM". Rows reach the export as JSON, so
     * dates arrive as UTC ISO text ("2026-11-16T02:47:44.000000Z"); database text ("2026-11-16 08:17:44") is already local.
     * Anything that is not a full timestamp (amounts, delivery windows, plain dates) is left as it is.
     */
    private function readableDate($value)
    {
        if (!is_string($value)) {
            return $value;
        }
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
                return \Carbon\Carbon::parse($value)->setTimezone(config('app.timezone'))->format('d M Y h:i A');
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
                return \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $value, config('app.timezone'))->format('d M Y h:i A');
            }
        } catch (\Throwable $e) {
            // Not a date after all: export the text unchanged.
        }
        return $value;
    }

    private function statusLabel($v): string
    {
        return [0 => 'Registered', 1 => 'Active', 2 => 'Rejected', 3 => 'Deactivated', 4 => 'Blocked', 7 => 'Removed'][(int) $v] ?? (string) $v;
    }

    /** Stop spreadsheet formula injection: cells starting with = + - @ tab or CR are prefixed with an apostrophe. */
    private function safeCell($value): string
    {
        $value = (string) ($value ?? '');
        // Excel also treats a leading tab or carriage return as the start of a formula.
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($value) ? "'" . $value : $value;
    }

    /** Same masking as App\Http\Middleware\MaskCustomerDataInDemo. */
    private function mask(string $value, string $type): string
    {
        if (str_contains($value, '**')) {
            return $value;
        }
        if ($type === 'email' && str_contains($value, '@')) {
            [$local, $domain] = explode('@', $value, 2);
            $len = mb_strlen($local);
            $local = $len <= 4 ? mb_substr($local, 0, 1) . str_repeat('*', max(3, $len - 1))
                : mb_substr($local, 0, 2) . str_repeat('*', $len - 4) . mb_substr($local, -2);
            return $local . '@' . $domain;
        }
        if ($type === 'phone') {
            $digits = preg_replace('/\D/', '', $value);
            $len = strlen($digits);
            if ($len === 0) return $value;
            $masked = $len <= 5 ? str_repeat('*', max(0, $len - 2)) . substr($digits, -2) : substr($digits, 0, 2) . str_repeat('*', $len - 5) . substr($digits, -3);
            return (str_starts_with(trim($value), '+') ? '+' : '') . $masked;
        }
        return implode(' ', array_map(fn ($w) => mb_strlen($w) <= 1 ? $w : mb_substr($w, 0, 1) . str_repeat('*', mb_strlen($w) - 1), preg_split('/\s+/', trim($value))));
    }
}
