<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SellerController;
use App\Models\Product;
use App\Support\PanelUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Seller panel list tools: CSV export of the seller's orders and products, and bulk product status.
 *
 * The admin versions (ListExportApiController, BulkActionsApiController) refuse seller logins. These run the seller
 * panel's own list / single-action methods, which already keep a seller to its own records:
 *   orders   -> SellerController::getOrders (order_items.seller_id = own store, customer details masked when the
 *               admin's per-seller switch is off)
 *   products -> ProductApisController::getProducts (forced to the own seller)
 *   status   -> ProductApisController::changeStatus (refuses another seller's product)
 * Same file layout as the admin exports: UTF-8 BOM, page by page, at most 50 000 rows, formula-safe cells.
 */
class SellerListToolsApiController extends Controller
{
    private const PAGE_SIZE = 500;
    private const MAX_ROWS = 50000;
    private const MAX_BULK = 200;

    /** GET seller/orders/export ?startDate&endDate&startDeliveryDate&endDeliveryDate&status&search */
    public function ordersExport(Request $request)
    {
        if (!PanelUser::sellerId() || !PanelUser::can('order_list')) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return $this->export($request, 'orders', [
            'controller' => SellerController::class, 'method' => 'getOrders', 'rows' => 'orders',
            // item_limit=1: the list also returns order lines; the export does not need them.
            'paging' => fn ($page) => ['limit' => self::PAGE_SIZE, 'offset' => ($page - 1) * self::PAGE_SIZE, 'item_limit' => 1, 'item_offset' => 0],
            'params' => ['startDate', 'endDate', 'startDeliveryDate', 'endDeliveryDate', 'status', 'search'],
            'columns' => [
                'Order ID' => 'id', 'Status' => 'order_status_name', 'Customer' => 'user_name', 'Mobile' => 'mobile',
                'Total' => 'total', 'Delivery charge' => 'delivery_charge', 'Wallet used' => 'wallet_balance',
                'Final total' => 'final_total', 'Payable total' => 'remaining_final', 'Payment method' => 'payment_method',
                'Delivery time' => 'delivery_time', 'Order date' => 'created_at',
            ],
        ]);
    }

    /** GET seller/products/export ?category&is_approved&filter&type */
    public function productsExport(Request $request)
    {
        if (!PanelUser::sellerId() || !PanelUser::can('product_list')) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return $this->export($request, 'products', [
            'controller' => ProductApisController::class, 'method' => 'getProducts', 'rows' => 'products',
            'paging' => fn ($page) => ['per_page' => self::PAGE_SIZE, 'page' => $page],
            'params' => ['category', 'is_approved', 'filter', 'type'],
            'columns' => [
                'Product ID' => 'product_id', 'Name' => 'name', 'Variant' => 'variant',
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

    /** POST seller/products/bulk_status { ids: [product ids], status: 0|1 } — own products only. */
    public function productStatus(Request $request)
    {
        $sellerId = PanelUser::sellerId();
        if (!$sellerId || !PanelUser::can('product_update')) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:' . self::MAX_BULK,
            'ids.*' => 'integer|min:1',
            'status' => 'required|in:0,1',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $target = (int) $request->input('status');
        $done = 0;
        $errors = [];
        $original = app('request');
        foreach (array_values(array_unique(array_map('intval', $request->input('ids')))) as $id) {
            $product = Product::find($id);
            if (!$product || (int) $product->seller_id !== $sellerId) {
                $errors[] = ['id' => $id, 'message' => __('product_not_found_2')];
                continue;
            }
            if ((int) $product->status === $target) {
                $errors[] = ['id' => $id, 'message' => $target ? 'Already active' : 'Already inactive'];
                continue;
            }
            DB::beginTransaction();
            try {
                // The single action (it toggles, and checks the owner again).
                $sub = Request::create('/' . ltrim($original->path(), '/'), 'POST', ['id' => $id]);
                $sub->headers->replace($original->headers->all());
                $sub->headers->remove('Content-Type');
                app()->instance('request', $sub);
                $data = app(ProductApisController::class)->changeStatus($sub)->getData(true);
                if ((int) ($data['status'] ?? 0) === 1 && ($data['message'] ?? '') !== 'products_record_not_found') {
                    DB::commit();
                    $done++;
                } else {
                    DB::rollBack();
                    $errors[] = ['id' => $id, 'message' => (string) ($data['message'] ?? 'Not changed')];
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                \Log::error('Seller bulk product status failed for #' . $id . ': ' . $e->getMessage());
                $errors[] = ['id' => $id, 'message' => __('could_not_be_changed')];
            } finally {
                app()->instance('request', $original);
            }
        }
        $skipped = count($errors);
        return response()->json(['status' => $done > 0 || $skipped === 0 ? 1 : 0,
            'message' => $done . ' updated' . ($skipped ? ', ' . $skipped . ' skipped' : ''),
            'data' => ['done' => $done, 'skipped' => $skipped, 'errors' => $errors]]);
    }

    // ---------------------------------------------------------------------------------------------

    private function export(Request $request, string $name, array $cfg)
    {
        $filters = [];
        foreach ($cfg['params'] as $p) {
            if ($request->has($p)) {
                $filters[$p] = $request->input($p);
            }
        }
        $original = $request;
        $demo = filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN);
        $filename = $name . '-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($cfg, $filters, $original, $demo) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, array_keys($cfg['columns']));
            $written = 0;
            for ($page = 1; $written < self::MAX_ROWS; $page++) {
                $rows = $this->fetchPage($cfg, $filters + ($cfg['paging'])($page), $original);
                foreach ($rows as $row) {
                    $line = [];
                    foreach ($cfg['columns'] as $field) {
                        $value = data_get($row, $field);
                        if (isset($cfg['format'][$field])) {
                            $value = ($cfg['format'][$field])($value, $row);
                        }
                        $value = $this->readableDate($value);
                        if ($demo && in_array($field, ['user_name', 'mobile'], true) && $value !== null && $value !== '') {
                            $value = $this->mask((string) $value);
                        }
                        $line[] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $this->safeCell($value);
                    }
                    fputcsv($out, $line);
                    if (++$written >= self::MAX_ROWS) {
                        break;
                    }
                }
                if (count($rows) < self::PAGE_SIZE) {
                    break;
                }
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
            $response = app($cfg['controller'])->{$cfg['method']}($sub);
        } finally {
            app()->instance('request', $previous);
        }
        if (!$response instanceof JsonResponse) {
            return [];
        }
        $rows = $response->getData(true)['data'][$cfg['rows']] ?? [];
        return is_array($rows) ? array_values($rows) : [];
    }

    /** Timestamps as the lists show them (local time, "16 Nov 2026 08:17 AM"); other values unchanged. */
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
        }
        return $value;
    }

    /** Spreadsheet formula injection guard (same rule as the admin exports). */
    private function safeCell($value): string
    {
        $value = (string) ($value ?? '');
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($value) ? "'" . $value : $value;
    }

    /** Demo mode: customer name / phone masked like the panel does. */
    private function mask(string $value): string
    {
        if (str_contains($value, '**')) {
            return $value;
        }
        $digits = preg_replace('/\D/', '', $value);
        if ($digits !== '' && strlen($digits) >= strlen(preg_replace('/\s/', '', $value)) - 1) {
            $len = strlen($digits);
            return $len <= 5 ? str_repeat('*', max(0, $len - 2)) . substr($digits, -2) : substr($digits, 0, 2) . str_repeat('*', $len - 5) . substr($digits, -3);
        }
        return mb_substr($value, 0, 1) . str_repeat('*', max(3, mb_strlen($value) - 1));
    }
}
