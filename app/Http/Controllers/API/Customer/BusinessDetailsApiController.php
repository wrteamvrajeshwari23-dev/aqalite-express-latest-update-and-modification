<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BusinessDetailsService as Biz;
use Illuminate\Http\Request;

/**
 * Customer business details (legal company name + tax ID) for invoices: one saved set per customer, edited from the
 * profile and at checkout. Orders keep their own copy; an order's copy can be corrected until its invoice is issued.
 */
class BusinessDetailsApiController extends Controller
{
    private function userId(Request $request): int
    {
        $user = $request->user('api-customers');
        return $user ? (int) $user->id : 0;
    }

    /** GET customer/business_details */
    public function show(Request $request)
    {
        return CommonHelper::responseWithData([
            'enabled' => Biz::enabled() ? 1 : 0,
            'tax_id_label' => Biz::taxIdLabel(),
            'business_details' => Biz::forUser($this->userId($request)),
        ]);
    }

    /** POST customer/business_details (legal_name, tax_id, use_by_default; all optional, both values empty = delete) */
    public function save(Request $request)
    {
        if (!Biz::enabled()) {
            return CommonHelper::responseError('business_invoices_not_available');
        }
        $name = Biz::cleanName($request->input('legal_name'));
        $taxId = Biz::cleanTaxId($request->input('tax_id'));
        if ($name === '' && $taxId === '') {
            Biz::delete($this->userId($request));
            return CommonHelper::responseSuccessWithData('business_details_removed', ['business_details' => null]);
        }
        $use = $request->has('use_by_default') ? filter_var($request->input('use_by_default'), FILTER_VALIDATE_BOOLEAN) : null;
        $row = \Illuminate\Support\Facades\DB::transaction(fn () => Biz::store($this->userId($request), $name, $taxId, $use));
        return CommonHelper::responseSuccessWithData('business_details_saved', ['business_details' => Biz::present($row)]);
    }

    /** POST customer/business_details/delete. Orders already placed keep their copy. */
    public function delete(Request $request)
    {
        Biz::delete($this->userId($request));
        return CommonHelper::responseSuccessWithData('business_details_removed', ['business_details' => null]);
    }

    /**
     * POST customer/business_details/order (order_id, legal_name, tax_id; both empty = remove from the order).
     * Allowed until the order's invoice is issued; the values are also saved as the customer's details.
     */
    public function updateOrder(Request $request)
    {
        if (!Biz::enabled()) {
            return CommonHelper::responseError('business_invoices_not_available');
        }
        $order = Order::where('id', (int) $request->input('order_id'))->where('user_id', $this->userId($request))->first();
        if (!$order) {
            return CommonHelper::responseError('order_not_found');
        }
        if ($error = Biz::updateOrder($order, $request->input('legal_name'), $request->input('tax_id'), true)) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccessWithData('business_details_saved', [
            'order_id' => $order->id,
            'business_details' => Biz::ofOrder($order),
            'business_details_locked' => Biz::locked($order) ? 1 : 0,
        ]);
    }
}
