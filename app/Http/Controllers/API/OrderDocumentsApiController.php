<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use Illuminate\Http\Request;
use Mpdf\Output\Destination;

/**
 * Invoices / delivery receipts of several orders as ONE PDF (panel bulk bar: "Download PDF" and "Print").
 * Panel-only routes (routes/panel/order_bulk.php):
 *
 *   POST orders/bulk_invoices                 admin   { ids: [order ids], disposition: download | inline }
 *   POST orders/bulk_delivery_receipts        admin
 *   POST seller/orders/bulk_invoices          seller (owner or seller user): only orders holding the seller's items,
 *   POST seller/orders/bulk_delivery_receipts and only the seller's part (the same scoping as the single downloads)
 *   POST delivery_boy/orders/bulk_invoices    delivery boy: only orders assigned to the rider
 *   POST delivery_boy/orders/bulk_delivery_receipts
 *
 * Each order is rendered exactly like the single download (CommonHelper::invoiceMpdf / deliveryReceiptMpdf, same data,
 * invoice settings, seller-wise split and masking) and starts on a new page. Orders the user may not open are skipped
 * and listed in the X-Skipped-Orders header. At most MAX_ORDERS per request.
 */
class OrderDocumentsApiController extends Controller
{
    public const MAX_ORDERS = 100;

    public function invoices(Request $request)
    {
        return $this->build($request, 'invoice', false);
    }

    public function deliveryReceipts(Request $request)
    {
        return $this->build($request, 'receipt', false);
    }

    public function sellerInvoices(Request $request)
    {
        return $this->build($request, 'invoice', true);
    }

    public function sellerDeliveryReceipts(Request $request)
    {
        return $this->build($request, 'receipt', true);
    }

    public function riderInvoices(Request $request)
    {
        return $this->build($request, 'invoice', false, true);
    }

    public function riderDeliveryReceipts(Request $request)
    {
        return $this->build($request, 'receipt', false, true);
    }

    private function build(Request $request, string $kind, bool $sellerRoute, bool $riderRoute = false)
    {
        $user = auth()->user();
        $isRider = (int) ($user->role_id ?? 0) === Role::$roleDeliveryBoy;
        $riderId = $isRider ? (int) optional($user->deliveryBoy)->id : 0;
        if ($riderRoute !== $isRider || ($isRider && !$riderId)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $isSeller = (int) ($user->role_id ?? 0) === Role::$roleSeller;
        $sellerId = $isSeller ? (int) optional($user->seller)->id : 0;
        // The seller routes are the seller panel's; the admin ones the admin panel's (EnsurePanelAccess keeps sellers out).
        if ($sellerRoute !== $isSeller || ($isSeller && !$sellerId)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $ids = collect((array) $request->input('ids', []))
            ->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values();
        if ($ids->isEmpty()) {
            return $this->fail('select_at_least_one_order', 'Select at least one order.');
        }
        if ($ids->count() > self::MAX_ORDERS) {
            return $this->fail('bulk_documents_limit', 'You can print at most :max orders at a time. Select fewer orders.', ['max' => self::MAX_ORDERS]);
        }

        @set_time_limit(300);
        $mask = !CommonHelper::sellerMaySeeCustomerDetails();
        $cfg = $kind === 'invoice'
            ? ($sellerId ? \App\Services\InvoiceSettingsService::forSeller($sellerId)['invoice'] : \App\Services\InvoiceSettingsService::forAdmin()['invoice'])
            : null;

        $mpdf = null;
        $skipped = [];
        foreach ($ids as $orderId) {
            if ($this->denied($orderId, $sellerId, $riderId)) {
                $skipped[] = $orderId;
                continue;
            }
            $pagesBefore = $mpdf ? (int) $mpdf->page : 0;
            try {
                if ($kind === 'invoice') {
                    $data = CommonHelper::getOrderDetails($orderId, true);
                    if (empty($data['order'])) {
                        $skipped[] = $orderId;
                        continue;
                    }
                    if ($mask) {
                        CommonHelper::maskOrderData($data);
                    }
                    $mpdf = CommonHelper::invoiceMpdf($data, $cfg, $mpdf);
                } else {
                    $data = CommonHelper::deliveryReceiptData($orderId, $sellerId ?: null);
                    if (!$data) {
                        $skipped[] = $orderId;
                        continue;
                    }
                    if ($mask) {
                        CommonHelper::maskOrderData($data);
                    }
                    $mpdf = CommonHelper::deliveryReceiptMpdf($data, $data['receipt_cfg'], null, $mpdf);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Bulk order document failed', ['order_id' => $orderId, 'kind' => $kind, 'error' => $e->getMessage()]);
                $skipped[] = $orderId;
                continue;
            }
            if ((int) $mpdf->page === $pagesBefore) {
                $skipped[] = $orderId; // nothing printable left (e.g. every item cancelled / returned)
            }
        }

        if ($mpdf === null || (int) $mpdf->page === 0) {
            return CommonHelper::responseError('order_not_found_4');
        }

        $name = ($kind === 'invoice' ? 'invoices-' : 'delivery-receipts-') . now()->format('Y-m-d') . '.pdf';
        $inline = $request->input('disposition') === 'inline';
        $pdf = $mpdf->Output('', Destination::STRING_RETURN);
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"',
            'X-Skipped-Orders' => implode(',', $skipped),
            'Access-Control-Expose-Headers' => 'X-Skipped-Orders, Content-Disposition',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Same rule as the single downloads: a seller only reaches orders holding its own items; admins every order. */
    private function denied(int $orderId, int $sellerId, int $riderId = 0): bool
    {
        if ($riderId) {
            return !Order::where('id', $orderId)->where('delivery_boy_id', $riderId)->exists()
                && !OrderItem::where('order_id', $orderId)->where('delivery_boy_id', $riderId)->exists();
        }
        if ($sellerId) {
            return !OrderItem::where('order_id', $orderId)->where('seller_id', $sellerId)->exists();
        }
        return !Order::where('id', $orderId)->exists();
    }

    private function fail(string $key, string $fallback, array $replace = [])
    {
        CommonHelper::resolveResponseLanguage();
        $text = __($key);
        if ($text === $key) {
            $text = $fallback;
        }
        foreach ($replace as $k => $v) {
            $text = str_replace(':' . $k, (string) $v, $text);
        }
        return response()->json(['status' => 0, 'message' => $text]);
    }
}
