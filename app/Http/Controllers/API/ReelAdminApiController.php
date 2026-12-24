<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\MediaStorage;
use App\Http\Controllers\Controller;
use App\Models\Reel;
use App\Services\ProductVideoService;
use App\Services\ReelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Admin: Reels (all sellers, current module), Reel reports, and Settings > Videos and Reels. */
class ReelAdminApiController extends Controller
{
    private function moduleId(Request $request): int
    {
        return max(1, (int) ($request->header('X-Module-Id') ?: $request->input('module_id', 1)));
    }

    public function settings()
    {
        $modules = DB::table('modules')->orderBy('row_order')->orderBy('id')->get(['id', 'name', 'status']);
        $all = ReelService::allSettings();
        return CommonHelper::responseWithData([
            'product_video' => ProductVideoService::settings(),
            'server_limit_mb' => ProductVideoService::serverLimitMb(),
            'ratios' => ReelService::RATIOS,
            'modules' => $modules->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'status' => (int) $m->status,
                'settings' => $all[(int) $m->id] ?? ReelService::MODULE_DEFAULTS])->values(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $video = ProductVideoService::normalize((array) $request->input('product_video', []));
        \App\Models\Setting::set_value('product_video', json_encode($video));
        $modules = [];
        foreach ((array) $request->input('modules', []) as $m) {
            if (is_array($m) && isset($m['id'])) {
                $modules[(int) $m['id']] = (array) ($m['settings'] ?? []);
            }
        }
        ReelService::saveSettings($modules);
        return CommonHelper::responseSuccess('settings_updated_successfully');
    }

    public function list(Request $request)
    {
        $q = Reel::withTrashed()->from('reels')->leftJoin('sellers as s', 's.id', '=', 'reels.seller_id')
            ->where('reels.module_id', $this->moduleId($request))
            ->select('reels.*', 's.store_name');
        $status = $request->input('status');
        if ($status === 'deleted') {
            $q->whereNotNull('reels.deleted_at');
        } else {
            $q->whereNull('reels.deleted_at');
            if (in_array($status, ['active', 'hidden', 'disabled'], true)) {
                $q->where('reels.status', $status);
            }
        }
        if ($request->boolean('reported')) {
            $q->whereExists(fn ($w) => $w->from('reel_reports')->whereColumn('reel_reports.reel_id', 'reels.id')->where('reel_reports.status', 'pending'));
        }
        if ($request->filled('seller_id')) {
            $q->where('reels.seller_id', (int) $request->input('seller_id'));
        }
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('reels.title', 'like', $like)->orWhere('s.store_name', 'like', $like));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('reels.id')->offset(max(0, (int) $request->input('offset', 0)))->limit(max(1, min(100, (int) $request->input('limit', 20))))->get();
        $pending = DB::table('reel_reports')->whereIn('reel_id', $rows->pluck('id'))->where('status', 'pending')->groupBy('reel_id')
            ->selectRaw('reel_id, count(*) n')->pluck('n', 'reel_id');
        $products = DB::table('reel_products')->whereIn('reel_id', $rows->pluck('id'))->groupBy('reel_id')->selectRaw('reel_id, count(*) n')->pluck('n', 'reel_id');
        return CommonHelper::responseWithData($rows->map(fn ($r) => [
            'id' => $r->id, 'title' => (string) $r->title, 'store_name' => $r->store_name, 'seller_id' => $r->seller_id,
            'video' => MediaStorage::url($r->video), 'thumbnail' => $r->thumbnail ? MediaStorage::url($r->thumbnail) : '',
            'duration' => (int) $r->duration, 'status' => $r->deleted_at ? 'deleted' : $r->status, 'disabled_reason' => $r->disabled_reason,
            'views_count' => (int) $r->views_count, 'likes_count' => (int) $r->likes_count, 'reports_count' => (int) $r->reports_count,
            'pending_reports' => (int) ($pending[$r->id] ?? 0), 'products_count' => (int) ($products[$r->id] ?? 0),
            'created_at' => $r->created_at?->toIso8601String(),
        ])->values(), $total);
    }

    public function reports(Request $request)
    {
        $q = DB::table('reel_reports as rr')->join('reels as r', 'r.id', '=', 'rr.reel_id')->leftJoin('users as u', 'u.id', '=', 'rr.user_id')
            ->leftJoin('sellers as s', 's.id', '=', 'r.seller_id')
            ->where('r.module_id', $this->moduleId($request))
            ->select('rr.*', 'r.title as reel_title', 'r.video', 'r.thumbnail', 'r.status as reel_status', 'r.deleted_at as reel_deleted_at',
                'u.name as customer', 's.store_name');
        $status = $request->input('status', 'pending');
        if (in_array($status, ['pending', 'rejected', 'actioned'], true)) {
            $q->where('rr.status', $status);
        }
        if ($request->filled('reel_id')) {
            $q->where('rr.reel_id', (int) $request->input('reel_id'));
        }
        // Optional search: reel title, store, reporting customer or the report's own text.
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('r.title', 'like', $like)->orWhere('s.store_name', 'like', $like)
                ->orWhere('u.name', 'like', $like)->orWhere('rr.details', 'like', $like)->orWhere('rr.reason', 'like', $like));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('rr.id')->offset(max(0, (int) $request->input('offset', 0)))->limit(max(1, min(100, (int) $request->input('limit', 20))))->get();
        return CommonHelper::responseWithData($rows->map(fn ($r) => [
            'id' => $r->id, 'reel_id' => $r->reel_id, 'reel_title' => (string) $r->reel_title, 'store_name' => $r->store_name,
            'video' => MediaStorage::url($r->video), 'thumbnail' => $r->thumbnail ? MediaStorage::url($r->thumbnail) : '',
            'reel_status' => $r->reel_deleted_at ? 'deleted' : $r->reel_status, 'customer' => $r->customer, 'reason' => $r->reason,
            'reason_text' => ReelService::reasonText($r->reason), 'details' => $r->details, 'status' => $r->status, 'action' => $r->action,
            'admin_note' => $r->admin_note, 'created_at' => $r->created_at, 'handled_at' => $r->handled_at,
        ])->values(), $total);
    }

    /** action: reject (a report) | disable | enable | delete (the reel). */
    public function moderate(Request $request)
    {
        $action = (string) $request->input('action');
        if (!in_array($action, ['reject', 'disable', 'enable', 'delete'], true)) {
            return CommonHelper::responseError('invalid_value');
        }
        $reportId = $request->filled('report_id') ? (int) $request->input('report_id') : null;
        $reelId = (int) $request->input('reel_id');
        if ($reportId) {
            $reelId = (int) DB::table('reel_reports')->where('id', $reportId)->value('reel_id');
        }
        $reel = Reel::find($reelId);
        if (!$reel || $reel->module_id != $this->moduleId($request)) {
            return CommonHelper::responseError('reel_not_found');
        }
        $note = (string) $request->input('note', '');
        if (mb_strlen($note) > 255) {
            return CommonHelper::responseError('note_too_long');
        }
        ReelService::moderate($reel, $action, $reportId, $note, (int) auth()->id());
        return CommonHelper::responseSuccess([
            'reject' => 'report_rejected_successfully', 'disable' => 'reel_disabled_successfully',
            'enable' => 'reel_enabled_successfully', 'delete' => 'reel_deleted_successfully',
        ][$action]);
    }
}
