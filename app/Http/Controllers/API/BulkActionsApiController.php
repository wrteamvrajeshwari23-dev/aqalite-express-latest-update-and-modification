<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Role;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Bulk actions for the admin lists. Every selected item goes through the same method as the
 * single action (same validation, transition rules, notifications), one at a time, each in its own
 * DB transaction that is committed only when that action succeeds. Items the single action refuses
 * are counted as skipped with the reason. Admins only; at most 200 items per request.
 *
 * Response data: { done, skipped, errors: [{ id, message }] }
 */
class BulkActionsApiController extends Controller
{
    private const MAX = 200;

    /** POST bulk/orders/status { ids: [..], status_id } */
    public function orderStatus(Request $request)
    {
        if ($denied = $this->guard($request, ['status_id' => 'required|integer|exists:order_status_lists,id'])) {
            return $denied;
        }
        return $this->run($request->input('ids'), fn ($id) => app(OrdersApiController::class)
            ->updateStatus($this->subRequest($request, ['order_id' => $id, 'status_id' => (int) $request->input('status_id')])));
    }

    /** POST bulk/sellers/status { ids: [..], status: 1 (approve / activate) | 3 (deactivate), remark? } */
    public function sellerStatus(Request $request)
    {
        if ($denied = $this->guard($request, ['status' => 'required|in:1,3', 'remark' => 'nullable|string|max:500'])) {
            return $denied;
        }
        return $this->run($request->input('ids'), fn ($id) => app(SellerApiController::class)
            ->updateStatus($this->subRequest($request, ['id' => $id, 'status' => (int) $request->input('status'), 'remark' => (string) $request->input('remark', '')])));
    }

    /**
     * POST bulk/sellers/category_access { ids: [..], category_access: all | selected }
     * 'all' = every category of the seller's module (new ones included); 'selected' = back to each seller's own list,
     * which is kept while on 'all' (a seller without a list cannot switch to 'selected').
     */
    public function sellerCategoryAccess(Request $request)
    {
        if ($denied = $this->guard($request, ['category_access' => 'required|in:all,selected'])) {
            return $denied;
        }
        $target = (string) $request->input('category_access');
        return $this->run($request->input('ids'), function ($id) use ($target) {
            $seller = Seller::find($id); // current module scope applies
            if (!$seller) {
                return CommonHelper::responseError('seller_not_found');
            }
            if ($target === Seller::CATEGORY_ACCESS_SELECTED && !$seller->selectedCategoryIds()) {
                return CommonHelper::responseError(__('seller_has_no_selected_categories'));
            }
            if ($seller->category_access !== $target) {
                $seller->category_access = $target;
                $seller->save();
            }
            return CommonHelper::responseSuccess('seller_category_access_updated');
        });
    }

    /** POST bulk/products/status { ids: [..], status: 1 (active) | 0 (inactive) } */
    public function productStatus(Request $request)
    {
        if ($denied = $this->guard($request, ['status' => 'required|in:0,1'])) {
            return $denied;
        }
        $target = (int) $request->input('status');
        return $this->run($request->input('ids'), function ($id) use ($request, $target) {
            $product = Product::find($id); // current module scope applies
            if (!$product) {
                return CommonHelper::responseError('product_not_found_2');
            }
            if ((int) $product->status === $target) {
                return CommonHelper::responseError($target ? 'Already active' : 'Already inactive');
            }
            // The single action toggles, so it is only called for products not in the target state yet.
            return app(ProductApisController::class)->changeStatus($this->subRequest($request, ['id' => $id]));
        });
    }

    // ---------------------------------------------------------------------------------------------

    private function guard(Request $request, array $rules): ?JsonResponse
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $validator = Validator::make($request->all(), $rules + [
            'ids' => 'required|array|min:1|max:' . self::MAX,
            'ids.*' => 'integer|min:1',
        ]);
        return $validator->fails() ? CommonHelper::responseError($validator->errors()->first()) : null;
    }

    /** Run $action for each id; commit only when it reports success. */
    private function run(array $ids, callable $action): JsonResponse
    {
        $done = 0;
        $errors = [];
        $originalRequest = app('request');
        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            DB::beginTransaction();
            try {
                $response = $action($id);
                $data = $response instanceof JsonResponse ? $response->getData(true) : [];
                if ((int) ($data['status'] ?? 0) === 1 && !in_array($data['message'] ?? '', ['products_record_not_found'], true)) {
                    DB::commit();
                    $done++;
                } else {
                    DB::rollBack();
                    $errors[] = ['id' => $id, 'message' => (string) ($data['message'] ?? 'Not changed')];
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                \Log::error('Bulk action failed for #' . $id . ': ' . $e->getMessage());
                $errors[] = ['id' => $id, 'message' => __('could_not_be_changed')];
            }
        }
        app()->instance('request', $originalRequest);
        $skipped = count($errors);
        $message = $done . ' updated' . ($skipped ? ', ' . $skipped . ' skipped' : '');
        return response()->json(['status' => $done > 0 || $skipped === 0 ? 1 : 0, 'message' => $message,
            'data' => ['done' => $done, 'skipped' => $skipped, 'errors' => $errors]]);
    }

    /** A request for the single action, carrying the caller's headers (module, auth). */
    private function subRequest(Request $original, array $input): Request
    {
        $sub = Request::create('/' . ltrim($original->path(), '/'), 'POST', $input);
        $sub->headers->replace($original->headers->all());
        $sub->headers->remove('Content-Type');
        app()->instance('request', $sub);
        return $sub;
    }
}
