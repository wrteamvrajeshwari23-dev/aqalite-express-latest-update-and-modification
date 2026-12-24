<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Services\RewardService;
use App\Services\SpinWheelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Customer: spin the wheel (home-page game) and scratch cards. Every result is decided on the server. */
class RewardsApiController extends Controller
{
    public function __construct(private RewardService $rewards) {}

    private function moduleId(Request $request): ?int
    {
        $m = (int) ($request->header('X-Module-Id') ?: $request->input('module_id'));
        return $m > 0 ? $m : null;
    }

    /** The home-page wheel of the module (guests too: the token is read when sent). */
    public function wheel(Request $request, SpinWheelService $wheel)
    {
        $userId = (int) optional($request->user('api-customers'))->id;
        return CommonHelper::responseWithData($wheel->wheel($userId ?: null, $this->moduleId($request) ?? 1));
    }

    /**
     * Spins of the module being browsed (X-Module-Id), newest first. page (1...) and per_page (1-100, default 50);
     * `total` is the number of spins, so the app can load more.
     */
    public function spinHistory(Request $request, SpinWheelService $wheel)
    {
        $userId = (int) auth()->id();
        $perPage = max(1, min(100, (int) $request->input('per_page', 50)));
        $page = max(1, (int) $request->input('page', 1));
        $moduleId = $this->moduleId($request) ?? 1;
        return CommonHelper::responseWithData($wheel->history($userId, $perPage, $moduleId, ($page - 1) * $perPage), $wheel->historyCount($userId, $moduleId));
    }

    /** One answer for "too many spins": HTTP 429 with error_code too_many_attempts_try_again_later and retry_after (seconds). */
    private function tooManySpins(int $seconds)
    {
        $seconds = max(1, $seconds);
        return CommonHelper::responseErrorWithData('too_many_attempts_try_again_later', ['retry_after' => $seconds])
            ->setStatusCode(429)->header('Retry-After', $seconds);
    }

    /**
     * request_token (required): a random string per tap (8-64 letters, digits, - or _); a retry with the same token
     * returns the same result instead of a new spin. Guests get login_to_spin.
     */
    public function spin(Request $request, SpinWheelService $wheel)
    {
        $user = $request->user('api-customers');
        if (!$user) {
            return CommonHelper::responseError('login_to_spin');
        }
        $token = $request->input('request_token');
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $token)) {
            return CommonHelper::responseError('spin_request_token_required');
        }
        $userId = (int) $user->id;
        $limiter = 'spin_wheel:' . $userId;
        if (RateLimiter::tooManyAttempts($limiter, 10)) {   // 10 spins a minute
            return $this->tooManySpins(RateLimiter::availableIn($limiter));
        }
        RateLimiter::hit($limiter, 60);
        $lock = Cache::lock('reward_spin:' . $userId, 10);
        if (!$lock->get()) {
            return $this->tooManySpins(2);
        }
        try {
            return CommonHelper::responseSuccessWithData('spin_wheel_result', $wheel->spin($userId, $this->moduleId($request) ?? 1, $token));
        } catch (\RuntimeException $e) {
            return CommonHelper::responseError($e->getMessage());
        } finally {
            $lock->release();
        }
    }

    /** Cards earned in the module being browsed (X-Module-Id), with that module's settings. */
    public function cards(Request $request)
    {
        return CommonHelper::responseWithData($this->rewards->cards((int) auth()->id(), $this->moduleId($request) ?? 1));
    }

    public function scratch(Request $request)
    {
        $id = (int) $request->input('card_id');
        if ($id <= 0) {
            return CommonHelper::responseError('scratch_card_not_found');
        }
        $userId = (int) auth()->id();
        $lock = Cache::lock('reward_card:' . $userId, 10);
        if (!$lock->get()) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        try {
            return CommonHelper::responseSuccessWithData('scratch_card_result', $this->rewards->scratch($userId, $id, $this->moduleId($request) ?? 1));
        } catch (\RuntimeException $e) {
            return CommonHelper::responseError($e->getMessage());
        } finally {
            $lock->release();
        }
    }
}
