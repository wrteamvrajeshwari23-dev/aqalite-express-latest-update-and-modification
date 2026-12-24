<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Reel;
use App\Services\ReelService;
use Illuminate\Http\Request;

/** Customer reels feed (per module): watch, like, save, view count, report. No comments. */
class ReelsApiController extends Controller
{
    private function moduleId(Request $request): int
    {
        return max(1, (int) ($request->header('X-Module-Id') ?: $request->input('module_id', 1)));
    }

    private function userId(Request $request): int
    {
        return (int) optional($request->user('api-customers'))->id;
    }

    /** The reel when it can be seen (active, module on). */
    private function visible(Request $request, $id): ?Reel
    {
        $moduleId = $this->moduleId($request);
        if (!ReelService::forModule($moduleId)['enabled']) {
            return null;
        }
        return ReelService::visibleQuery($moduleId)->where('reels.id', (int) $id)->first();
    }

    public function feed(Request $request)
    {
        $moduleId = $this->moduleId($request);
        $settings = ReelService::forModule($moduleId);
        if (!$settings['enabled']) {
            return CommonHelper::responseWithData(['enabled' => false, 'aspect_ratio' => $settings['aspect_ratio'], 'reels' => []], 0);
        }
        $limit = max(1, min(30, (int) $request->input('limit', 10)));
        $offset = max(0, (int) $request->input('offset', 0));
        $userId = $this->userId($request);
        $q = ReelService::visibleQuery($moduleId);
        if ($request->filled('seller_id')) {
            $q->where('reels.seller_id', (int) $request->input('seller_id'));
        }
        if ($request->filled('product_id')) {
            $q->whereExists(fn ($w) => $w->from('reel_products')->whereColumn('reel_products.reel_id', 'reels.id')->where('reel_products.product_id', (int) $request->input('product_id')));
        }
        if ($request->boolean('liked')) {
            // "Liked" has no meaning without a user: a guest gets an empty list.
            $q->whereExists(fn ($w) => $w->from('reel_likes')->whereColumn('reel_likes.reel_id', 'reels.id')->where('reel_likes.user_id', $userId > 0 ? $userId : -1));
        }
        if ($request->boolean('saved')) {
            $q->whereExists(fn ($w) => $w->from('reel_saves')->whereColumn('reel_saves.reel_id', 'reels.id')->where('reel_saves.user_id', $userId > 0 ? $userId : -1));
        }
        $total = (clone $q)->count();
        // A shared link opens that reel first, then the rest of the feed.
        $first = $request->filled('reel_id') ? (clone $q)->where('reels.id', (int) $request->input('reel_id'))->first() : null;
        if ($request->filled('reel_id') && $offset === 0 && !$first) {
            return CommonHelper::responseError('reel_not_found');   // dead share link or push
        }
        // That reel is position 0 of the whole feed: later pages leave it out and count it, so it never comes twice.
        $skip = $offset;
        $take = $limit;
        if ($first) {
            $q->where('reels.id', '!=', $first->id);
            $skip = max(0, $offset - 1);
            $take = $offset === 0 ? $limit - 1 : $limit;
        }
        $rows = $q->orderByDesc('reels.id')->offset($skip)->limit($take)->get();
        if ($first && $offset === 0) {
            $rows->prepend($first);
        }
        return CommonHelper::responseWithData([
            'enabled' => true,
            'aspect_ratio' => $settings['aspect_ratio'],
            'reels' => $rows->map(fn ($r) => ReelService::payload($r, $userId))->values(),
        ], $total);
    }

    public function reasons()
    {
        return CommonHelper::responseWithData(array_map(fn ($r) => ['key' => $r, 'label' => ReelService::reasonText($r)], ReelService::REASONS));
    }

    /** Counted once per viewer a day (guests by device / IP hash). */
    public function view(Request $request)
    {
        if (!$reel = $this->visible($request, $request->input('reel_id'))) {
            return CommonHelper::responseError('reel_not_found');
        }
        $userId = $this->userId($request);
        // Guests: at most 5 counted views per IP per reel a day, so a made-up device id per call cannot inflate it.
        $capKey = 'reel_guest_views:' . $reel->id . ':' . sha1((string) $request->ip()) . ':' . today()->format('Ymd');
        if (!$userId && (int) \Illuminate\Support\Facades\Cache::get($capKey, 0) >= 5) {
            return CommonHelper::responseWithData(['views_count' => (int) $reel->views_count]);
        }
        $viewer = ReelService::viewerKey($userId, mb_substr((string) $request->input('device_id', $request->userAgent()), 0, 200), (string) $request->ip());
        $before = (int) $reel->views_count;
        $count = ReelService::view($reel, $viewer);
        if (!$userId && $count > $before) {
            \Illuminate\Support\Facades\Cache::add($capKey, 0, now()->endOfDay());
            \Illuminate\Support\Facades\Cache::increment($capKey);
        }
        return CommonHelper::responseWithData(['views_count' => $count]);
    }

    public function like(Request $request)
    {
        if (!$reel = $this->visible($request, $request->input('reel_id'))) {
            return CommonHelper::responseError('reel_not_found');
        }
        $want = $request->has('like') ? $request->boolean('like') : null;
        [$liked, $count] = ReelService::like($reel, (int) auth()->id(), $want);
        return CommonHelper::responseWithData(['is_liked' => $liked, 'likes_count' => $count]);
    }

    public function save(Request $request)
    {
        if (!$reel = $this->visible($request, $request->input('reel_id'))) {
            return CommonHelper::responseError('reel_not_found');
        }
        $want = $request->has('save') ? $request->boolean('save') : null;
        [$saved, $count] = ReelService::save($reel, (int) auth()->id(), $want);
        return CommonHelper::responseWithData(['is_saved' => $saved, 'saves_count' => $count]);
    }

    public function report(Request $request)
    {
        if (!$reel = $this->visible($request, $request->input('reel_id'))) {
            return CommonHelper::responseError('reel_not_found');
        }
        $details = $request->input('details');
        if ($details !== null && mb_strlen((string) $details) > 500) {
            return CommonHelper::responseError('report_details_too_long');
        }
        if ($err = ReelService::report($reel, (int) auth()->id(), (string) $request->input('reason'), $details !== null ? (string) $details : null)) {
            return CommonHelper::responseError($err);
        }
        return CommonHelper::responseSuccess('reel_reported_successfully');
    }
}
