<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\VideoUpload;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVideo;
use App\Services\ProductVideoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Product add / edit: videos shown in the product's media slider (admin and seller panels). */
class ProductVideoApiController extends Controller
{
    private function sellerId(): ?int
    {
        $user = auth()->user();
        $seller = $user && method_exists($user, 'seller') ? $user->seller : null;
        return $seller ? (int) $seller->id : null;
    }

    /** The product, when this panel user may change it (a seller only their own). */
    private function product($id): ?Product
    {
        $product = Product::withoutGlobalScopes()->find((int) $id);
        if (!$product) {
            return null;
        }
        $sellerId = $this->sellerId();
        return $sellerId && (int) $product->seller_id !== $sellerId ? null : $product;
    }

    public function list(Request $request)
    {
        $settings = ProductVideoService::settings();
        $list = [];
        if ($request->filled('product_id')) {
            if (!$product = $this->product($request->input('product_id'))) {
                return CommonHelper::responseError('product_not_found');
            }
            $list = ProductVideo::where('product_id', $product->id)
                ->where('product_variant_id', (int) $request->input('product_variant_id'))->orderBy('sort')->orderBy('id')->get()->map(fn ($v) => ProductVideoService::payload($v));
        }
        return CommonHelper::responseWithData(['settings' => $settings + ['server_limit_mb' => ProductVideoService::serverLimitMb()], 'videos' => $list]);
    }

    public function upload(Request $request)
    {
        $settings = ProductVideoService::settings();
        if (!$settings['enabled']) {
            return CommonHelper::responseError('product_videos_disabled');
        }
        if (!$product = $this->product($request->input('product_id'))) {
            return CommonHelper::responseError('product_not_found');
        }
        $variantId = (int) $request->input('product_variant_id');
        if ($variantId && !ProductVariant::where('product_id', $product->id)->whereKey($variantId)->exists()) {
            return CommonHelper::responseError('data_not_found');
        }
        // The limit counts per variant, and separately for the whole product.
        if (ProductVideo::where('product_id', $product->id)->where('product_variant_id', $variantId)->count() >= $settings['max_videos']) {
            return CommonHelper::responseError('product_video_limit_reached');
        }
        $check = VideoUpload::check($request->file('video'), $settings, $request->input('duration'), $request->input('width'), $request->input('height'));
        if (is_string($check)) {
            return CommonHelper::responseError($check);
        }
        $thumb = $request->file('thumbnail');
        if ($thumb && !in_array(strtolower((string) $thumb->guessExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $thumb = null;
        }
        [$path, $thumbPath] = VideoUpload::store($request->file('video'), $check['format'], 'product_videos', $thumb);
        $video = ProductVideo::create([
            'product_id' => $product->id, 'product_variant_id' => $variantId, 'video' => $path, 'thumbnail' => $thumbPath, 'duration' => $check['duration'],
            'size' => $check['size'], 'mime' => $check['mime'], 'sort' => (int) ProductVideo::where('product_id', $product->id)->max('sort') + 1,
        ]);
        return CommonHelper::responseSuccessWithData('video_uploaded_successfully', ProductVideoService::payload($video));
    }

    public function delete(Request $request)
    {
        $video = ProductVideo::find((int) $request->input('id'));
        if (!$video || !$this->product($video->product_id)) {
            return CommonHelper::responseError('data_not_found');
        }
        $video->delete();
        ProductVideoService::deleteFiles($video);
        return CommonHelper::responseSuccess('deleted_successfully');
    }

    /** New order: ids[] in slider order. */
    public function sort(Request $request)
    {
        if (!$product = $this->product($request->input('product_id'))) {
            return CommonHelper::responseError('product_not_found');
        }
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));
        DB::transaction(function () use ($ids, $product) {
            foreach ($ids as $i => $id) {
                ProductVideo::where('id', $id)->where('product_id', $product->id)->update(['sort' => $i]);
            }
        });
        return CommonHelper::responseSuccess('updated_successfully');
    }
}
