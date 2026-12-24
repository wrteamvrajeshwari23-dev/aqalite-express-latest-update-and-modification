<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\DeliveryBoy;
use App\Models\Seller;
use App\Services\RegistrationReviewService;
use Illuminate\Http\Request;

/**
 * Admin panel: rejection history of a seller / delivery boy registration request, and Block / Unblock.
 *  - Block = reject permanently (status 4): reason required, history row, every open login ended.
 *  - Unblock: Blocked -> Rejected (2), so the person can correct and resubmit again.
 *  - resubmit_permission {can_resubmit}: older alias (0 = block with the current reason, 1 = unblock).
 */
class RegistrationReviewApiController extends Controller
{
    /** GET sellers/rejection_history?id= */
    public function sellerHistory(Request $request)
    {
        return $this->history($this->seller($request));
    }

    /** GET delivery_boys/rejection_history?id= */
    public function deliveryBoyHistory(Request $request)
    {
        return $this->history(DeliveryBoy::find((int) $request->id));
    }

    /** POST sellers/block {id, remark} */
    public function sellerBlock(Request $request)
    {
        return $this->block($request, $this->seller($request));
    }

    /** POST delivery_boys/block {id, remark} */
    public function deliveryBoyBlock(Request $request)
    {
        return $this->block($request, DeliveryBoy::find((int) $request->id));
    }

    /** POST sellers/unblock {id} */
    public function sellerUnblock(Request $request)
    {
        return $this->unblock($this->seller($request));
    }

    /** POST delivery_boys/unblock {id} */
    public function deliveryBoyUnblock(Request $request)
    {
        return $this->unblock(DeliveryBoy::find((int) $request->id));
    }

    /** POST sellers/resubmit_permission {id, can_resubmit} (alias: 0 = block, 1 = unblock) */
    public function sellerPermission(Request $request)
    {
        return $this->permission($request, $this->seller($request));
    }

    /** POST delivery_boys/resubmit_permission {id, can_resubmit} */
    public function deliveryBoyPermission(Request $request)
    {
        return $this->permission($request, DeliveryBoy::find((int) $request->id));
    }

    private function seller(Request $request)
    {
        return Seller::withoutGlobalScopes()->whereNull('deleted_at')->find((int) $request->id);
    }

    private function history($subject)
    {
        if (!$subject) {
            return CommonHelper::responseError('record_not_found');
        }
        $data = RegistrationReviewService::summary($subject);
        $data['history'] = RegistrationReviewService::history(RegistrationReviewService::typeOf($subject), (int) $subject->id);
        return CommonHelper::responseWithData($data);
    }

    private function block(Request $request, $subject, bool $reasonRequired = true)
    {
        if (!$subject) {
            return CommonHelper::responseError('record_not_found');
        }
        $reason = trim((string) $request->input('remark', ''));
        if ($reasonRequired && $reason === '') {
            return CommonHelper::responseError('reason_for_rejection_is_required');
        }
        if (mb_strlen($reason) > 500) {
            return CommonHelper::responseError('reason_may_not_be_longer_than_500');
        }
        RegistrationReviewService::changeStatus($subject, RegistrationReviewService::BLOCKED, $reason !== '' ? $reason : null, (int) auth()->id());
        return CommonHelper::responseSuccessWithData('request_blocked_successfully', RegistrationReviewService::summary($subject->fresh()));
    }

    private function unblock($subject)
    {
        if (!$subject) {
            return CommonHelper::responseError('record_not_found');
        }
        if ((int) $subject->status !== RegistrationReviewService::BLOCKED) {
            return CommonHelper::responseError('request_is_not_blocked');
        }
        RegistrationReviewService::changeStatus($subject, RegistrationReviewService::REJECTED, null, (int) auth()->id());
        return CommonHelper::responseSuccessWithData('request_unblocked_successfully', RegistrationReviewService::summary($subject->fresh()));
    }

    private function permission(Request $request, $subject)
    {
        if (!$request->has('can_resubmit')) {
            return CommonHelper::responseError('can_resubmit_is_required');
        }
        return $request->boolean('can_resubmit') ? $this->unblock($subject) : $this->block($request, $subject, false);
    }
}
