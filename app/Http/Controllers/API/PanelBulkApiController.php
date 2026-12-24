<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Category;
use App\Models\ReturnStatusList;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Support\PanelUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Bulk actions for admin lists (customers, categories, return requests, withdrawal requests, blogs).
 *
 * Every selected id goes through the same code as the single action: the same controller method where one exists
 * (return request status, withdrawal reject, category delete, blog delete), else the exact same field change the single
 * action makes (customer status, category status, blog status). The single methods keep their own locks and
 * transactions, so money side effects (return refunds, rider bonus) happen exactly as for one request.
 *
 * Admin panel only (sellers and delivery boys refused), the list's own permission is checked, at most 100 ids a call.
 * Response data: { done, skipped, errors: [{ id, message }] }.
 *
 * Not offered: bulk APPROVE of withdrawal requests. The single approval needs a payment receipt image for each request
 * and debits the seller / rider / customer balance, so it stays a one-at-a-time action.
 */
class PanelBulkApiController extends Controller
{
    private const MAX = 100;

    /** POST customers/bulk_status { ids, status: 1 active | 0 inactive } (single action: customers/change) */
    public function customerStatus(Request $request)
    {
        if ($denied = $this->guard($request, 'customer_update', ['status' => 'required|in:0,1'])) {
            return $denied;
        }
        $target = (int) $request->input('status');
        return $this->run($request->input('ids'), function ($id) use ($target) {
            $customer = User::find($id);
            if (!$customer) {
                return CommonHelper::responseError('customer_record_not_found');
            }
            if ((int) $customer->status === $target) {
                return CommonHelper::responseError($target ? 'Already active' : 'Already inactive');
            }
            $customer->status = $target;
            $customer->save();
            // Same as the single toggle: a deactivated customer loses the tokens already issued.
            if ($target === 0) {
                CommonHelper::revokeUserTokens($customer);
            }
            return CommonHelper::responseSuccess('customers_status_updated_successfully');
        });
    }

    /** POST categories/bulk_status { ids, status: 1 | 0 } (the status field the category form saves) */
    public function categoryStatus(Request $request)
    {
        if ($denied = $this->guard($request, 'category_update', ['status' => 'required|in:0,1'])) {
            return $denied;
        }
        $target = (int) $request->input('status');
        return $this->run($request->input('ids'), function ($id) use ($target) {
            $category = Category::find($id);
            if (!$category) {
                return CommonHelper::responseError('category_not_found');
            }
            if ((int) $category->status === $target) {
                return CommonHelper::responseError($target ? 'Already active' : 'Already inactive');
            }
            $category->status = $target;
            $category->save(); // model event flushes the sellers' allowed-category cache, as the form save does
            return CommonHelper::responseSuccess('category_updated_successfully');
        });
    }

    /**
     * POST categories/bulk_delete { ids } — each through CategoryApiController::delete with confirm=1: the category, all its
     * sub-categories and every product in them, with images (the page asks for confirmation first).
     */
    public function categoryDelete(Request $request)
    {
        if ($denied = $this->guard($request, 'category_delete')) {
            return $denied;
        }
        $controller = app(CategoryApiController::class);
        return $this->run($request->input('ids'), function ($id) use ($request, $controller) {
            if (!Category::whereKey($id)->exists()) {
                return CommonHelper::responseError('category_already_deleted'); // e.g. went with a parent deleted earlier
            }
            return $controller->delete($this->subRequest($request, ['id' => $id, 'confirm' => 1]));
        });
    }

    /**
     * POST return_requests/bulk_status { ids, status: 2 approved | 3 rejected, remark? } — each through
     * ReturnRequestsApiController::update (same transition rules, rider check, refund to the wallet, rider bonus, locks).
     */
    public function returnRequestStatus(Request $request)
    {
        $statuses = [(int) ReturnStatusList::$rApproved, (int) ReturnStatusList::$rRejected];
        if ($denied = $this->guard($request, 'return_request_update', [
            'status' => 'required|integer|in:' . implode(',', $statuses),
            'remark' => 'nullable|string|max:500',
        ])) {
            return $denied;
        }
        $controller = app(ReturnRequestsApiController::class);
        $status = (int) $request->input('status');
        $remark = (string) $request->input('remark', '');
        return $this->run($request->input('ids'), fn ($id) => $controller->update(
            $this->subRequest($request, ['id' => $id, 'status' => $status, 'remark' => $remark])
        ));
    }

    /**
     * POST withdrawal_requests/bulk_reject { ids, remark } — each through WithdrawalRequestsApiController::update with
     * status rejected (no balance change; approved requests and other sellers' riders are refused there).
     */
    public function withdrawalReject(Request $request)
    {
        if ($denied = $this->guard($request, 'withdrawal_request_update', ['remark' => 'required|string|max:500'])) {
            return $denied;
        }
        $controller = app(WithdrawalRequestsApiController::class);
        $remark = (string) $request->input('remark');
        return $this->run($request->input('ids'), fn ($id) => $controller->update(
            $this->subRequest($request, ['id' => $id, 'status' => (int) WithdrawalRequest::$statusRejected, 'remark' => $remark])
        ));
    }

    /** POST blogs/bulk_status { ids, status: 1 published | 0 draft } (the status field the blog form saves) */
    public function blogStatus(Request $request)
    {
        if ($denied = $this->guard($request, 'blog_update', ['status' => 'required|in:0,1'])) {
            return $denied;
        }
        $target = (int) $request->input('status');
        return $this->run($request->input('ids'), function ($id) use ($target) {
            $blog = Blog::find($id);
            if (!$blog) {
                return CommonHelper::responseError('blog_not_found');
            }
            if ((int) $blog->status === $target) {
                return CommonHelper::responseError($target ? 'Already active' : 'Already inactive');
            }
            $blog->status = $target;
            $blog->save();
            return CommonHelper::responseSuccess('blog_updated_successfully');
        });
    }

    /** POST blogs/bulk_delete { ids } — each through BlogsApiController::deleteBlog (images go unless used elsewhere). */
    public function blogDelete(Request $request)
    {
        if ($denied = $this->guard($request, 'blog_delete')) {
            return $denied;
        }
        $controller = app(BlogsApiController::class);
        return $this->run($request->input('ids'), fn ($id) => $controller->deleteBlog($id));
    }

    // ---------------------------------------------------------------------------------------------

    private function guard(Request $request, string $permission, array $rules = []): ?JsonResponse
    {
        if (!PanelUser::isAdminStaff() || !PanelUser::can($permission)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $validator = Validator::make($request->all(), $rules + [
            'ids' => 'required|array|min:1|max:' . self::MAX,
            'ids.*' => 'integer|min:1',
        ]);
        return $validator->fails() ? CommonHelper::responseError($validator->errors()->first()) : null;
    }

    /** Run $action for each id (one at a time, each committed by the single action itself); collect failures. */
    private function run(array $ids, callable $action): JsonResponse
    {
        $done = 0;
        $errors = [];
        $originalRequest = app('request');
        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            try {
                $response = $action($id);
                $data = $response instanceof JsonResponse ? $response->getData(true) : [];
                if ((int) ($data['status'] ?? 0) === 1) {
                    $done++;
                } else {
                    $errors[] = ['id' => $id, 'message' => $this->text($data['message'] ?? 'Not changed')];
                }
            } catch (\Throwable $e) {
                \Log::error('Panel bulk action failed for #' . $id . ': ' . $e->getMessage());
                $errors[] = ['id' => $id, 'message' => $this->text('something_went_wrong')];
            } finally {
                app()->instance('request', $originalRequest);
            }
        }
        $skipped = count($errors);
        $message = $done . ' updated' . ($skipped ? ', ' . $skipped . ' skipped' : '');
        return response()->json(['status' => $done > 0 || $skipped === 0 ? 1 : 0, 'message' => $message,
            'data' => ['done' => $done, 'skipped' => $skipped, 'errors' => $errors]]);
    }

    /** A translation key from the single action as readable text (keys already translated pass through). */
    private function text($message): string
    {
        $message = is_array($message) ? implode(' ', \Illuminate\Support\Arr::flatten($message)) : (string) $message;
        $translated = __($message);
        return is_string($translated) ? $translated : $message;
    }

    /** A request for the single action, carrying the caller's headers (module, auth). */
    private function subRequest(Request $original, array $input): Request
    {
        $sub = Request::create('/' . ltrim($original->path(), '/'), 'POST', $input);
        $sub->headers->replace($original->headers->all());
        $sub->headers->remove('Content-Type');
        $sub->setUserResolver($original->getUserResolver());
        app()->instance('request', $sub);
        return $sub;
    }
}
