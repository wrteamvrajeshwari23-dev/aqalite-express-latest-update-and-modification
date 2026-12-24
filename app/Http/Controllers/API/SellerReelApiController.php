<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\MediaStorage;
use App\Helpers\VideoUpload;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Reel;
use App\Services\ReelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Seller panel > Reels: upload short videos with their products attached (the seller's module settings apply). */
class SellerReelApiController extends Controller
{
    private function seller()
    {
        $user = auth()->user();
        return $user && method_exists($user, 'seller') ? $user->seller : null;
    }

    private function row(Reel $r): array
    {
        $products = DB::table('reel_products as rp')->join('products as p', 'p.id', '=', 'rp.product_id')->where('rp.reel_id', $r->id)
            ->orderBy('rp.sort')->get(['p.id', 'p.name', 'p.image']);
        return [
            'id' => $r->id, 'title' => (string) $r->title, 'description' => (string) $r->description,
            'video' => MediaStorage::url($r->video), 'thumbnail' => $r->thumbnail ? MediaStorage::url($r->thumbnail) : '',
            'duration' => (int) $r->duration, 'size' => (int) $r->size, 'aspect_ratio' => $r->aspect_ratio, 'status' => $r->status,
            'disabled_reason' => $r->disabled_reason, 'views_count' => (int) $r->views_count, 'likes_count' => (int) $r->likes_count,
            'reports_count' => (int) $r->reports_count, 'created_at' => $r->created_at?->toIso8601String(),
            'products' => $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'image' => $p->image ? MediaStorage::url($p->image) : ''])->values(),
        ];
    }

    public function list(Request $request)
    {
        if (!$seller = $this->seller()) {
            return CommonHelper::responseError('not_authorized');
        }
        $settings = ReelService::forModule((int) $seller->module_id);
        $q = Reel::where('seller_id', $seller->id);
        if (in_array($request->input('status'), ['active', 'hidden', 'disabled'], true)) {
            $q->where('status', $request->input('status'));
        }
        if ($s = trim((string) $request->input('search'))) {
            $q->where('title', 'like', '%' . addcslashes($s, '%_\\') . '%');
        }
        $total = (clone $q)->count();
        $limit = max(1, min(100, (int) $request->input('limit', 24)));
        $rows = $q->orderByDesc('id')->offset(max(0, (int) $request->input('offset', 0)))->limit($limit)->get();
        return CommonHelper::responseWithData(['settings' => $settings + ['server_limit_mb' => \App\Services\ProductVideoService::serverLimitMb()],
            'reels' => $rows->map(fn ($r) => $this->row($r))->values()], $total);
    }

    /** The seller's own approved products, for the picker. */
    public function products(Request $request)
    {
        if (!$seller = $this->seller()) {
            return CommonHelper::responseError('not_authorized');
        }
        $q = Product::withoutGlobalScopes()->where('seller_id', $seller->id)->where('is_approved', 1)->select('id', 'name', 'image', 'status');
        if ($s = trim((string) $request->input('search'))) {
            $q->where('name', 'like', '%' . addcslashes($s, '%_\\') . '%');
        }
        return CommonHelper::responseWithData($q->orderBy('name')->limit(30)->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'status' => (int) $p->status, 'image' => $p->image ? MediaStorage::url($p->image) : ''])->values());
    }

    /** Create (video required) or update (video optional) a reel. */
    public function save(Request $request)
    {
        if (!$seller = $this->seller()) {
            return CommonHelper::responseError('not_authorized');
        }
        $settings = ReelService::forModule((int) $seller->module_id);
        if (!$settings['enabled']) {
            return CommonHelper::responseError('reels_disabled_for_module');
        }
        $v = Validator::make($request->all(), [
            'id' => 'nullable|integer',
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'product_ids' => 'required|array|min:1|max:' . $settings['max_products'],
            'product_ids.*' => 'integer',
        ], ['product_ids.required' => __('reel_needs_products'), 'product_ids.min' => __('reel_needs_products'),
            'product_ids.max' => __('reel_too_many_products', ['max' => $settings['max_products']])]);
        if ($v->fails()) {
            return CommonHelper::responseError($v->errors()->first());
        }
        $reel = $request->filled('id') ? Reel::where('id', (int) $request->input('id'))->where('seller_id', $seller->id)->first() : new Reel();
        if (!$reel) {
            return CommonHelper::responseError('reel_not_found');
        }
        $ids = array_values(array_unique(array_map('intval', $request->input('product_ids'))));
        $own = Product::withoutGlobalScopes()->where('seller_id', $seller->id)->whereIn('id', $ids)->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (count($own) !== count($ids)) {
            return CommonHelper::responseError('reel_products_not_yours');
        }
        $file = $request->file('video');
        if (!$reel->exists && !$file) {
            return CommonHelper::responseError('reel_video_required');
        }
        $check = null;
        if ($file) {
            $check = VideoUpload::check($file, $settings + ['formats' => ['mp4', 'webm', 'mov']], $request->input('duration'), $request->input('width'), $request->input('height'));
            if (is_string($check)) {
                return CommonHelper::responseError($check);
            }
            if ($settings['strict_ratio'] && !VideoUpload::matchesRatio($check['width'], $check['height'], $settings['aspect_ratio'])) {
                return CommonHelper::responseError(__('reel_wrong_aspect_ratio', ['ratio' => $settings['aspect_ratio']]));
            }
        }
        $thumb = $request->file('thumbnail');
        if ($thumb && !in_array(strtolower((string) $thumb->guessExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return CommonHelper::responseError('invalid_file_type');
        }
        $oldFiles = [];
        if ($file) {
            [$path, $thumbPath] = VideoUpload::store($file, $check['format'], 'reels', $thumb);
            $oldFiles = array_filter([$reel->video, $reel->thumbnail]);
            $reel->forceFill(['video' => $path, 'thumbnail' => $thumbPath, 'duration' => $check['duration'], 'size' => $check['size'],
                'aspect_ratio' => $settings['aspect_ratio']]);
        } elseif ($thumb) {
            $oldFiles = array_filter([$reel->thumbnail]);
            $reel->thumbnail = MediaStorage::disk()->putFileAs('reels/thumbs', $thumb, \App\Helpers\SafeUpload::imageName($thumb, false));
        } elseif ($request->boolean('remove_thumbnail')) {
            $oldFiles = array_filter([$reel->thumbnail]);
            $reel->thumbnail = null;
        }
        $reel->title = trim(strip_tags((string) $request->input('title')));
        $reel->description = $request->filled('description') ? trim(strip_tags((string) $request->input('description'))) : null;
        if (!$reel->exists) {
            $reel->seller_id = $seller->id;
            $reel->module_id = (int) $seller->module_id;
            $reel->status = 'active';
        }
        DB::transaction(function () use ($reel, $ids) {
            $reel->save();
            DB::table('reel_products')->where('reel_id', $reel->id)->delete();
            DB::table('reel_products')->insert(array_map(fn ($id, $i) => ['reel_id' => $reel->id, 'product_id' => $id, 'sort' => $i], $ids, array_keys($ids)));
        });
        if ($oldFiles) {
            MediaStorage::delete(array_values($oldFiles));
        }
        return CommonHelper::responseSuccessWithData($request->filled('id') ? 'reel_updated_successfully' : 'reel_added_successfully', $this->row($reel->fresh()));
    }

    /** Show / hide in the feed. A reel the admin disabled stays disabled. */
    public function toggle(Request $request)
    {
        $seller = $this->seller();
        $reel = $seller ? Reel::where('id', (int) $request->input('id'))->where('seller_id', $seller->id)->first() : null;
        if (!$reel) {
            return CommonHelper::responseError('reel_not_found');
        }
        if ($reel->status === 'disabled') {
            return CommonHelper::responseError('reel_disabled_by_admin');
        }
        $reel->status = $reel->status === 'active' ? 'hidden' : 'active';
        $reel->save();
        return CommonHelper::responseSuccessWithData('updated_successfully', $this->row($reel));
    }

    public function delete(Request $request)
    {
        $seller = $this->seller();
        $reel = $seller ? Reel::where('id', (int) $request->input('id'))->where('seller_id', $seller->id)->first() : null;
        if (!$reel) {
            return CommonHelper::responseError('reel_not_found');
        }
        ReelService::destroy($reel);
        return CommonHelper::responseSuccess('deleted_successfully');
    }
}
