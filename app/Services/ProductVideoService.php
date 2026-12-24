<?php

namespace App\Services;

use App\Helpers\MediaStorage;
use App\Models\ProductVideo;
use App\Models\Setting;

/**
 * Videos in the product media slider (Settings > Videos and Reels > Product videos): on / off, largest file, longest
 * video, videos per product and formats. Stored like product images (local disk or the external bucket).
 */
class ProductVideoService
{
    public const DEFAULTS = ['enabled' => 0, 'max_size_mb' => 20, 'max_duration' => 60, 'max_videos' => 2, 'formats' => ['mp4', 'webm', 'mov']];

    public static function settings(): array
    {
        $raw = json_decode((string) Setting::get_value('product_video'), true);
        return self::normalize(is_array($raw) ? $raw : []);
    }

    public static function normalize(array $in): array
    {
        $formats = array_values(array_intersect(['mp4', 'webm', 'mov'], (array) ($in['formats'] ?? self::DEFAULTS['formats'])));
        return [
            'enabled' => filter_var($in['enabled'] ?? 0, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
            'max_size_mb' => max(1, min(500, (int) ($in['max_size_mb'] ?? 20))),
            'max_duration' => max(5, min(600, (int) ($in['max_duration'] ?? 60))),
            'max_videos' => max(1, min(10, (int) ($in['max_videos'] ?? 2))),
            'formats' => $formats ?: ['mp4'],
        ];
    }

    /** What the server can take in one request (PHP upload limits), in MB, so the form can say it. */
    public static function serverLimitMb(): int
    {
        $toMb = function ($v) {
            $v = trim((string) $v);
            if ($v === '' || $v === '-1' || $v === '0') {
                return PHP_INT_MAX;
            }
            $n = (float) $v;
            return (int) floor(match (strtolower(substr($v, -1))) { 'g' => $n * 1024, 'm' => $n, 'k' => $n / 1024, default => $n / 1048576 });
        };
        return max(1, min($toMb(ini_get('upload_max_filesize')), $toMb(ini_get('post_max_size'))));
    }

    public static function payload(ProductVideo $v): array
    {
        return [
            'id' => $v->id,
            'product_variant_id' => (int) $v->product_variant_id,
            'url' => MediaStorage::url($v->video),
            'thumbnail' => $v->thumbnail ? MediaStorage::url($v->thumbnail) : '',
            'duration' => (int) $v->duration,
            'size' => (int) $v->size,
            'mime' => $v->mime,
            'sort' => (int) $v->sort,
        ];
    }

    /** The customer slider list (empty when product videos are off). */
    public static function forProduct(int $productId): array
    {
        if (!self::settings()['enabled']) {
            return [];
        }
        return ProductVideo::where('product_id', $productId)->orderBy('sort')->orderBy('id')->get()->map(fn ($v) => self::payload($v))->all();
    }

    public static function deleteFiles(ProductVideo $v): void
    {
        try {
            MediaStorage::delete(array_filter([$v->video, $v->thumbnail]));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[ProductVideo] delete files: ' . $e->getMessage());
        }
    }
}
