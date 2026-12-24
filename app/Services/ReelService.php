<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Helpers\MediaStorage;
use App\Helpers\SmsHelper;
use App\Models\Module;
use App\Models\Reel;
use App\Models\ReelReport;
use App\Models\Seller;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reels: short seller videos with products attached, shown in a customer feed per module (Settings > Videos and Reels).
 * Customers like (toggle) and are counted as a view once a day; no comments. A report goes to the admin, who rejects it
 * or disables / deletes the reel, and the seller is told by push, e-mail and SMS (templates reel_disabled / reel_deleted).
 */
class ReelService
{
    public const MODULE_DEFAULTS = ['enabled' => 0, 'max_size_mb' => 50, 'max_duration' => 60, 'aspect_ratio' => '9:16',
        'strict_ratio' => 1, 'max_products' => 10, 'auto_hide_reports' => 0];
    public const RATIOS = ['9:16', '4:5', '1:1', '16:9'];
    public const REASONS = ['spam', 'inappropriate', 'misleading', 'wrong_product', 'offensive', 'copyright', 'other'];
    public const PREVIEW_PRODUCTS = 3;

    // ---------------------------------------------------------------- settings (per module)

    public static function allSettings(): array
    {
        $raw = json_decode((string) Setting::get_value('reels'), true);
        $modules = is_array($raw['modules'] ?? null) ? $raw['modules'] : [];
        $out = [];
        foreach ($modules as $id => $s) {
            if ((int) $id > 0 && is_array($s)) {
                $out[(int) $id] = self::normalize($s);
            }
        }
        return $out;
    }

    public static function forModule(?int $moduleId): array
    {
        return self::allSettings()[(int) $moduleId] ?? self::MODULE_DEFAULTS;
    }

    public static function normalize(array $in): array
    {
        $ratio = (string) ($in['aspect_ratio'] ?? '9:16');
        return [
            'enabled' => filter_var($in['enabled'] ?? 0, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
            'max_size_mb' => max(1, min(500, (int) ($in['max_size_mb'] ?? 50))),
            'max_duration' => max(5, min(600, (int) ($in['max_duration'] ?? 60))),
            'aspect_ratio' => in_array($ratio, self::RATIOS, true) ? $ratio : '9:16',
            'strict_ratio' => filter_var($in['strict_ratio'] ?? 1, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
            'max_products' => max(1, min(50, (int) ($in['max_products'] ?? 10))),
            'auto_hide_reports' => max(0, min(1000, (int) ($in['auto_hide_reports'] ?? 0))),
        ];
    }

    public static function saveSettings(array $modules): array
    {
        $valid = DB::table('modules')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $out = [];
        foreach ($modules as $id => $s) {
            if (in_array((int) $id, $valid, true) && is_array($s)) {
                $out[(int) $id] = self::normalize($s);
            }
        }
        Setting::set_value('reels', json_encode(['modules' => (object) $out]));
        Setting::flushCache();
        return $out;
    }

    // ---------------------------------------------------------------- customer payload

    public static function payload(Reel $reel, int $userId = 0, bool $withProducts = true): array
    {
        $seller = Seller::withoutGlobalScopes()->select('id', 'store_name', 'slug', 'logo')->find($reel->seller_id);
        $productIds = DB::table('reel_products')->where('reel_id', $reel->id)->orderBy('sort')->pluck('product_id')->all();
        $products = [];
        if ($withProducts && $productIds) {
            try {
                $products = array_values(CommonHelper::getProductCards(array_slice($productIds, 0, self::PREVIEW_PRODUCTS * 2),
                    [(int) $reel->seller_id], $userId, (int) $reel->module_id, self::PREVIEW_PRODUCTS));
            } catch (\Throwable $e) {
                Log::warning('[Reels] product cards: ' . $e->getMessage());
            }
        }
        return [
            'id' => $reel->id,
            'seller_id' => (int) $reel->seller_id,
            'share_url' => self::shareUrl($reel),
            'title' => (string) $reel->title,
            'description' => (string) $reel->description,
            'video' => MediaStorage::url($reel->video),
            'thumbnail' => $reel->thumbnail ? MediaStorage::url($reel->thumbnail) : '',
            'duration' => (int) $reel->duration,
            'aspect_ratio' => $reel->aspect_ratio,
            'views_count' => (int) $reel->views_count,
            'likes_count' => (int) $reel->likes_count,
            'is_liked' => $userId ? DB::table('reel_likes')->where('reel_id', $reel->id)->where('user_id', $userId)->exists() : false,
            'saves_count' => DB::table('reel_saves')->where('reel_id', $reel->id)->count(),
            'is_saved' => $userId ? DB::table('reel_saves')->where('reel_id', $reel->id)->where('user_id', $userId)->exists() : false,
            'is_reported' => $userId ? DB::table('reel_reports')->where('reel_id', $reel->id)->where('user_id', $userId)->exists() : false,
            'seller' => $seller ? ['id' => $seller->id, 'store_name' => $seller->store_name, 'slug' => $seller->slug,
                'logo' => $seller->logo ? MediaStorage::url($seller->logo) : ''] : null,
            'products' => $products,
            'products_count' => count($productIds),
            // More products than the preview: the app shows "View all" -> product list with reel_id.
            'has_more_products' => count($productIds) > count($products),
            'created_at' => $reel->created_at?->toIso8601String(),
        ];
    }

    /** Web address of one reel, for the Share button: <website>/reel/<id>?module=<slug>. Apps open it as a deep link. */
    public static function shareUrl(Reel $reel): string
    {
        $website = rtrim((string) Setting::get_value('website_url') ?: url('/'), '/');
        $module = Module::whereKey($reel->module_id)->value('slug');

        return $website . '/reel/' . $reel->id . ($module ? '?module=' . $module : '');
    }

    /** Reels a customer may see: active, in an enabled module, from an active seller. */
    public static function visibleQuery(int $moduleId)
    {
        return Reel::query()->where('reels.module_id', $moduleId)->where('reels.status', 'active')
            ->join('sellers', 'sellers.id', '=', 'reels.seller_id')->where('sellers.status', 1)
            ->select('reels.*');
    }

    public static function viewerKey(int $userId, string $device, string $ip): string
    {
        return $userId ? 'user:' . $userId : 'guest:' . substr(hash('sha256', $device . '|' . $ip . '|' . config('app.key')), 0, 40);
    }

    /** Count a view once per viewer per reel, ever (watching it again, on any day, adds nothing). Returns the new count. */
    public static function view(Reel $reel, string $viewer): int
    {
        $added = 0;
        if (!DB::table('reel_views')->where('reel_id', $reel->id)->where('viewer', $viewer)->exists()) {
            // insertOrIgnore: two requests at once for the same viewer and day still count once (unique reel + viewer + day).
            $added = DB::table('reel_views')->insertOrIgnore(['reel_id' => $reel->id, 'viewer' => $viewer, 'day' => today()->toDateString()]);
        }
        if ($added) {
            Reel::where('id', $reel->id)->increment('views_count');
        }
        return (int) Reel::where('id', $reel->id)->value('views_count');
    }

    /** Like on / off. Returns [liked, likes_count]. */
    public static function like(Reel $reel, int $userId, ?bool $want = null): array
    {
        return DB::transaction(function () use ($reel, $userId, $want) {
            $has = DB::table('reel_likes')->where('reel_id', $reel->id)->where('user_id', $userId)->lockForUpdate()->exists();
            $like = $want ?? !$has;
            if ($like && !$has) {
                DB::table('reel_likes')->insertOrIgnore(['reel_id' => $reel->id, 'user_id' => $userId, 'created_at' => now()]);
            } elseif (!$like && $has) {
                DB::table('reel_likes')->where('reel_id', $reel->id)->where('user_id', $userId)->delete();
            }
            $count = DB::table('reel_likes')->where('reel_id', $reel->id)->count();
            Reel::where('id', $reel->id)->update(['likes_count' => $count]);
            return [$like, $count];
        });
    }

    /** Save on / off, like like(). Returns [saved, saves_count]. */
    public static function save(Reel $reel, int $userId, ?bool $want = null): array
    {
        return DB::transaction(function () use ($reel, $userId, $want) {
            $has = DB::table('reel_saves')->where('reel_id', $reel->id)->where('user_id', $userId)->lockForUpdate()->exists();
            $save = $want ?? !$has;
            if ($save && !$has) {
                DB::table('reel_saves')->insertOrIgnore(['reel_id' => $reel->id, 'user_id' => $userId, 'created_at' => now()]);
            } elseif (!$save && $has) {
                DB::table('reel_saves')->where('reel_id', $reel->id)->where('user_id', $userId)->delete();
            }
            return [$save, DB::table('reel_saves')->where('reel_id', $reel->id)->count()];
        });
    }

    // ---------------------------------------------------------------- reports and moderation

    /** One report per customer per reel. Hides the reel when it reaches the module's auto-hide count. */
    public static function report(Reel $reel, int $userId, string $reason, ?string $details): ?string
    {
        if (!in_array($reason, self::REASONS, true)) {
            return 'invalid_report_reason';
        }
        $added = DB::table('reel_reports')->insertOrIgnore([
            'reel_id' => $reel->id, 'user_id' => $userId, 'reason' => $reason,
            'details' => $details !== null ? mb_substr(trim(strip_tags($details)), 0, 500) : null,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (!$added) {
            return 'reel_already_reported';
        }
        $pending = DB::table('reel_reports')->where('reel_id', $reel->id)->where('status', 'pending')->count();
        Reel::where('id', $reel->id)->update(['reports_count' => DB::table('reel_reports')->where('reel_id', $reel->id)->count()]);
        $limit = self::forModule((int) $reel->module_id)['auto_hide_reports'];
        if ($limit > 0 && $pending >= $limit && $reel->status === 'active') {
            // Out of the feed until the admin decides; the seller is told only when the admin disables / deletes it.
            Reel::where('id', $reel->id)->update(['status' => 'disabled', 'disabled_reason' => 'auto_hidden_reports']);
        }
        return null;
    }

    /**
     * Admin decision on a reel (from a report or the reels list).
     * $action: reject (report only) | disable | enable | delete. $reportId may be null (acting on the reel directly).
     */
    public static function moderate(Reel $reel, string $action, ?int $reportId, string $note, int $adminId): void
    {
        $note = mb_substr(trim(strip_tags($note)), 0, 255);
        DB::transaction(function () use ($reel, $action, $reportId, $note, $adminId) {
            $reports = DB::table('reel_reports')->where('reel_id', $reel->id)->where('status', 'pending');
            if ($action === 'reject') {
                ($reportId ? (clone $reports)->where('id', $reportId) : $reports)->update(['status' => 'rejected', 'admin_note' => $note ?: null,
                    'handled_by' => $adminId, 'handled_at' => now(), 'updated_at' => now()]);
                // A reel hidden only by the auto-hide count comes back when no report is left pending.
                if ($reel->status === 'disabled' && $reel->disabled_reason === 'auto_hidden_reports'
                    && !DB::table('reel_reports')->where('reel_id', $reel->id)->where('status', 'pending')->exists()) {
                    $reel->forceFill(['status' => 'active', 'disabled_reason' => null])->save();
                }
                return;
            }
            if ($action === 'enable') {
                $reel->forceFill(['status' => 'active', 'disabled_reason' => null])->save();
                return;
            }
            $reports->update(['status' => 'actioned', 'action' => $action === 'delete' ? 'deleted' : 'disabled', 'admin_note' => $note ?: null,
                'handled_by' => $adminId, 'handled_at' => now(), 'updated_at' => now()]);
            if ($action === 'disable') {
                $reel->forceFill(['status' => 'disabled', 'disabled_reason' => $note ?: 'reported'])->save();
            } else {
                $reel->forceFill(['status' => 'disabled', 'disabled_reason' => $note ?: 'reported'])->save();
                $reel->delete();   // soft delete: kept for the report history; files go with forceDelete (seller delete) only
            }
        });
        if (in_array($action, ['disable', 'delete'], true)) {
            $reason = $note;
            if ($reason === '' && $reportId) {
                $reason = (string) DB::table('reel_reports')->where('id', $reportId)->value('reason');
            }
            self::notifySeller($reel, $action === 'delete' ? 'reel_deleted' : 'reel_disabled', $reason !== '' ? $reason : 'reported');
        }
    }

    public static function reasonText(string $reason): string
    {
        $key = 'reel_reason_' . $reason;
        $t = __($key);
        return $t !== $key ? $t : ucfirst(str_replace('_', ' ', $reason));
    }

    /** Push, e-mail and SMS to the seller (each skipped when not set up). */
    public static function notifySeller(Reel $reel, string $type, string $reason): void
    {
        try {
            $seller = Seller::withoutGlobalScopes()->find($reel->seller_id);
            if (!$seller) {
                return;
            }
            $app = (string) (Setting::get_value('app_name') ?: config('app.name'));
            $reasonText = in_array($reason, self::REASONS, true) || $reason === 'reported' ? self::reasonText($reason) : $reason;
            $title = (string) ($reel->title ?: ('#' . $reel->id));
            $values = ['seller_name' => (string) $seller->name, 'store_name' => (string) $seller->store_name, 'reel_title' => $title,
                'reason' => $reasonText, 'app_name' => $app];

            $content = CommonHelper::getNotificationTemplateContent($type, (int) CommonHelper::getDefaultLanguageId());
            $pushTitle = CommonHelper::replacePlaceholders((string) ($content['title'] ?? ''), $values);
            $pushBody = CommonHelper::replacePlaceholders((string) ($content['message'] ?? ''), $values);
            if ($seller->admin_id && trim($pushTitle . $pushBody) !== '' && \App\Support\NotificationChannels::enabled($type, 'seller', 'push')) {
                CommonHelper::pushToSeller($seller->admin_id, $pushTitle, $pushBody, 'reel');
            }
            if (trim((string) $seller->mobile) !== '') {
                $sms = ['[Seller Name]' => $values['seller_name'], '[Reel Title]' => $title, '[Store Name]' => $values['store_name'], '[Reason]' => $reasonText];
                $message = SmsHelper::render($type, $sms);
                if ($message !== '') {
                    SmsHelper::queue(trim((string) ($seller->country_code ?? '') . $seller->mobile), $message, ['type' => $type, 'values' => $sms]);
                }
            }
            if (filter_var((string) $seller->email, FILTER_VALIDATE_EMAIL)) {
                $tpl = DB::table('email_templates')->where('type', $type)->first();
                $escaped = array_map(fn ($v) => e((string) $v), $values);
                $subject = $tpl ? CommonHelper::replacePlaceholders((string) $tpl->title, $values) : $pushTitle;
                $body = $tpl ? CommonHelper::replacePlaceholders((string) $tpl->message, $escaped) : nl2br(e($pushBody));
                if (trim(strip_tags($subject . $body)) !== '') {
                    CommonHelper::queueMail($seller->email, $subject !== '' ? $subject : $app, ['name' => $seller->name, 'type' => 'promotional_mail', 'content' => $body, 'notify_event' => $type, 'notify_audience' => 'seller']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[Reels] notify seller: ' . $e->getMessage());
        }
    }

    /** Remove a reel for good (seller delete): rows and files. */
    public static function destroy(Reel $reel): void
    {
        $files = array_filter([$reel->video, $reel->thumbnail]);
        DB::transaction(function () use ($reel) {
            foreach (['reel_products', 'reel_likes', 'reel_saves', 'reel_views', 'reel_reports'] as $t) {
                DB::table($t)->where('reel_id', $reel->id)->delete();
            }
            $reel->forceDelete();
        });
        try {
            MediaStorage::delete($files);
        } catch (\Throwable $e) {
            Log::warning('[Reels] delete files: ' . $e->getMessage());
        }
    }
}
