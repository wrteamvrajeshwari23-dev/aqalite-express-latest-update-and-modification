<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Models\Admin;
use App\Models\DeliveryBoy;
use App\Models\RegistrationRejection;
use App\Models\Role;
use App\Models\Seller;
use App\Notifications\RegistrationNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Seller / delivery boy registration requests that were turned down.
 *
 *  - Rejected (status 2): always "correct and resubmit". The person may sign in in "resubmission mode" (only their own
 *    registration form, see EnsurePanelAccess) and send the request again; status goes back to Registered (0).
 *  - Blocked (status 4) = rejected permanently: no login, re-registering with the email is refused (neutral message).
 *    The admin can Unblock (back to Rejected, resubmission allowed) or Approve.
 *  - can_resubmit (column and API key) mirrors this for older clients: 1 for Rejected, 0 for Blocked.
 *  - registration_rejections: one short row per rejection (number, date, reason, permanent flag).
 */
class RegistrationReviewService
{
    public const REGISTERED = 0;
    public const REJECTED = 2;
    public const BLOCKED = 4;

    /** Rejected account that may correct and resubmit (seller or delivery boy login)? */
    public static function inResubmissionMode(?Admin $user): bool
    {
        $subject = self::subjectFor($user);
        return $subject !== null && (int) $subject->status === self::REJECTED;
    }

    /** A rejected request can always be corrected and resubmitted; a blocked one cannot. */
    public static function canResubmit($subject): bool
    {
        return (int) $subject->status === self::REJECTED;
    }

    /** Status a reject action stores: "Ask to correct and resubmit" = Rejected, "Block (reject permanently)" = Blocked. */
    public static function rejectionStatus(?bool $canResubmit): int
    {
        return $canResubmit === false ? self::BLOCKED : self::REJECTED;
    }

    /** The seller / delivery boy row behind a panel login (null for admin roles). */
    public static function subjectFor(?Admin $user)
    {
        if (!$user) {
            return null;
        }
        $roleId = (int) $user->role_id;
        if ($roleId === Role::$roleSeller) {
            return Seller::withoutGlobalScopes()->where('admin_id', $user->id)->whereNull('deleted_at')->first();
        }
        if ($roleId === Role::$roleDeliveryBoy) {
            return DeliveryBoy::where('admin_id', $user->id)->first();
        }
        return null;
    }

    public static function typeOf($subject): string
    {
        return $subject instanceof Seller ? RegistrationRejection::TYPE_SELLER : RegistrationRejection::TYPE_DELIVERY_BOY;
    }

    private static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Schema::hasTable('registration_rejections');
    }

    private static function latest($subject): ?RegistrationRejection
    {
        return RegistrationRejection::where('subject_type', self::typeOf($subject))->where('subject_id', $subject->id)
            ->orderByDesc('rejection_no')->first();
    }

    /**
     * Call after a status change has been saved.
     *  - into Rejected (from anything but Blocked): history row #n (permanent = no).
     *  - Blocked -> Rejected (Unblock): no new row.
     *  - into Blocked from Registered: history row #n (permanent = yes); from Rejected: the latest row becomes permanent
     *    (same rejection, now final). Blocking an approved / inactive account is not a registration rejection: no row.
     *  - saved again with the same status: the latest row takes the new reason.
     * Blocking ends every open login of the account.
     */
    public static function afterStatusChange($subject, $oldStatus, ?string $reason, ?int $by = null): void
    {
        $new = (int) $subject->status;
        $old = (int) $oldStatus;
        // can_resubmit mirrors the status for older clients: 0 only while Blocked.
        if (Schema::hasColumn($subject->getTable(), 'can_resubmit') && (int) ($subject->getAttributes()['can_resubmit'] ?? -1) !== ($new === self::BLOCKED ? 0 : 1)) {
            $subject->forceFill(['can_resubmit' => $new === self::BLOCKED ? 0 : 1])->saveQuietly();
        }
        if (!in_array($new, [self::REJECTED, self::BLOCKED], true)) {
            return;
        }
        if ($new === self::BLOCKED && $old !== self::BLOCKED) {
            self::endLogins($subject);
        }
        if (!self::ready()) {
            return;
        }
        $latest = self::latest($subject);
        $reason = ($reason !== null && trim($reason) !== '') ? $reason : null;

        if ($new === $old) {
            if ($latest && $reason !== null) {
                $latest->update(['reason' => $reason]);
            }
            if ($latest || $new !== self::REJECTED) {
                return;
            }
            // Already Rejected but no history row yet (rejected before history existed, or without a reason): add #1.
        }
        if ($new === self::REJECTED && $old === self::BLOCKED) {
            return; // Unblock
        }
        if ($new === self::BLOCKED && $old === self::REJECTED && $latest) {
            $latest->update(['permanent' => true, 'reason' => $reason ?? $latest->reason]);
            return;
        }
        if ($new === self::BLOCKED && $old !== self::REGISTERED && $old !== self::REJECTED) {
            return; // blocking an approved / inactive account
        }
        RegistrationRejection::create([
            'subject_type' => self::typeOf($subject),
            'subject_id' => $subject->id,
            'rejection_no' => ($latest->rejection_no ?? 0) + 1,
            'reason' => $reason,
            'permanent' => $new === self::BLOCKED,
            'rejected_by' => $by,
            'created_at' => now(),
        ]);
    }

    /** Ends every open login (app tokens and the panel cookie token) of a seller / delivery boy. */
    public static function endLogins($subject): void
    {
        if (!$subject->admin_id) {
            return;
        }
        $admin = Admin::find($subject->admin_id);
        if ($admin) {
            CommonHelper::revokeUserTokens($admin);
        }
    }

    /**
     * Admin Block / Unblock / reject from the review endpoints: saves status + reason, records history, sends the
     * existing status email. Returns the old status.
     */
    public static function changeStatus($subject, int $status, ?string $reason, ?int $by = null): int
    {
        $old = (int) $subject->status;
        $subject->status = $status;
        if ($reason !== null && trim($reason) !== '') {
            $subject->remark = $reason;
        }
        $subject->save();
        self::afterStatusChange($subject, $old, $reason, $by);
        try {
            $email = Admin::where('id', $subject->admin_id)->value('email');
            if ($email && $old !== $status) {
                CommonHelper::sendMailAdminStatus($subject instanceof Seller ? 'seller' : 'delivery_boy', $subject, $subject->status, $email);
            }
        } catch (\Throwable $e) {
            Log::error('Registration status mail error: ' . $e->getMessage());
        }
        return $old;
    }

    /** Sent again by the person: back to Registered, reason cleared, resubmitted_at set, admins told. */
    public static function markResubmitted($subject): void
    {
        $subject->status = 0;
        $subject->remark = null;
        $subject->resubmitted_at = now();
        $subject->save();
        self::notifyResubmitted($subject);
    }

    public static function count(string $type, int $id): int
    {
        return self::ready() ? RegistrationRejection::where('subject_type', $type)->where('subject_id', $id)->count() : 0;
    }

    /** [subject_id => count] for one page of a list. */
    public static function counts(string $type, array $ids): array
    {
        if (!self::ready() || !$ids) {
            return [];
        }
        return RegistrationRejection::where('subject_type', $type)->whereIn('subject_id', $ids)
            ->selectRaw('subject_id, COUNT(*) as c')->groupBy('subject_id')->pluck('c', 'subject_id')
            ->map(fn ($c) => (int) $c)->all();
    }

    public static function history(string $type, int $id): array
    {
        if (!self::ready()) {
            return [];
        }
        return RegistrationRejection::where('subject_type', $type)->where('subject_id', $id)
            ->orderBy('rejection_no')->get()
            ->map(fn (RegistrationRejection $r) => [
                'rejection_no' => $r->rejection_no,
                'reason' => (string) ($r->reason ?? ''),
                'permanent' => (bool) $r->permanent,
                'date' => $r->created_at ? CommonHelper::formatDate($r->created_at->toDateTimeString()) : '',
                'created_at' => $r->created_at ? $r->created_at->toIso8601String() : null,
            ])->all();
    }

    /** Short review info shared by the login response, the resubmission form and the admin lists. */
    public static function summary($subject): array
    {
        $type = self::typeOf($subject);
        return [
            'status' => (int) $subject->status,
            'remark' => (string) ($subject->remark ?? ''),
            'can_resubmit' => self::canResubmit($subject),
            'blocked' => (int) $subject->status === self::BLOCKED,
            'rejection_count' => self::count($type, (int) $subject->id),
            'resubmitted_at' => $subject->resubmitted_at ?? null,
        ];
    }

    /** Panel notification for the reviewers: Super Admin / Admin logins, plus the seller a rider registered to. */
    public static function notifyResubmitted($subject): void
    {
        try {
            $isSeller = $subject instanceof Seller;
            $name = $isSeller ? ($subject->getAttributeValue('store_name') ?: $subject->getAttributeValue('name')) : $subject->getAttributeValue('name');
            $text = $isSeller
                ? __('seller_resubmitted_their_request', ['name' => $name])
                : __('delivery_boy_resubmitted_their_request', ['name' => $name]);

            $ids = Admin::whereIn('role_id', [Role::$roleSuperAdmin, Role::$roleAdmin])->pluck('id')->all();
            if (!$isSeller && !empty($subject->seller_id)) {
                // A rider who registered to a seller is reviewed by that seller.
                $sellerAdminId = Seller::withoutGlobalScopes()->where('id', $subject->seller_id)->value('admin_id');
                $ids = $sellerAdminId ? [(int) $sellerAdminId] : $ids;
            }
            foreach (array_unique($ids) as $adminId) {
                $admin = Admin::find($adminId);
                if ($admin) {
                    $admin->notify(new RegistrationNotification($text, self::typeOf($subject), (int) $subject->id));
                }
            }
        } catch (\Throwable $e) {
            Log::error('Registration resubmitted notification failed: ' . $e->getMessage());
        }
    }
}
