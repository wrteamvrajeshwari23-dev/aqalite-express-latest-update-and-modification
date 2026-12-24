<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Role;
use App\Models\Seller;
use App\Models\Setting;
use App\Notifications\LowStockNotification;
use App\Support\PanelUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Low stock alerts for the staff (header bell):
 *  - variants of approved, limited-stock products whose stock is at or below their low stock limit
 *    (product_variants.low_stock_limit, empty = settings.low_stock_limit) and that were not reported yet
 *    (low_stock_notified_at IS NULL) are reported once: one digest notification per admin staff login that may manage
 *    stock, and one per seller (its owner login; its seller users read it from there) for its own products. Each opens
 *    the Stock Management list filtered to low stock. low_stock_notified_at is then set.
 *  - variants whose stock is back above the limit get low_stock_notified_at = NULL, so they alert again next time.
 */
class NotifyLowStock extends Command
{
    protected $signature = 'panel:notify-low-stock {--dry-run : Report what would be sent, change nothing}';
    protected $description = 'Notify admin staff and sellers about product variants that reached their low stock limit';

    private const CHUNK = 500;

    public function handle(): int
    {
        $default = (int) (Setting::where('variable', 'low_stock_limit')->value('value') ?? 0);
        $dry = (bool) $this->option('dry-run');

        // 1) Back above the limit: may alert again later.
        $reset = 0;
        if (!$dry) {
            DB::table('product_variants')->whereNotNull('low_stock_notified_at')
                ->whereRaw('stock > COALESCE(low_stock_limit, ?)', [$default])
                ->select('id')->orderBy('id')
                ->chunkById(self::CHUNK, function ($rows) use (&$reset) {
                    $reset += DB::table('product_variants')->whereIn('id', $rows->pluck('id'))->update(['low_stock_notified_at' => null]);
                });
        }

        // 2) Newly low variants, read in chunks: per seller a count and a few product names.
        $ids = [];
        $perSeller = []; // seller_id => ['count' => n, 'names' => [..]]
        $names = [];
        DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereNull('pv.low_stock_notified_at')
            ->whereNull('pv.deleted_at')
            ->whereNull('p.deleted_at')
            ->where('p.is_unlimited_stock', 0)
            ->where('p.is_approved', 1)
            ->whereRaw('pv.stock <= COALESCE(pv.low_stock_limit, ?)', [$default])
            ->select(['pv.id', 'p.seller_id', 'p.name'])
            ->orderBy('pv.id')
            ->chunkById(self::CHUNK, function ($rows) use (&$ids, &$perSeller, &$names) {
                foreach ($rows as $r) {
                    $ids[] = (int) $r->id;
                    $sid = (int) $r->seller_id;
                    $perSeller[$sid]['count'] = ($perSeller[$sid]['count'] ?? 0) + 1;
                    if (count($perSeller[$sid]['names'] ?? []) < 3 && !in_array($r->name, $perSeller[$sid]['names'] ?? [], true)) {
                        $perSeller[$sid]['names'][] = (string) $r->name;
                    }
                    if (count($names) < 3 && !in_array($r->name, $names, true)) {
                        $names[] = (string) $r->name;
                    }
                }
            }, 'pv.id', 'id');

        $total = count($ids);
        $this->info("Low stock variants to report: {$total}; reset (back in stock): {$reset}");
        if ($total === 0 || $dry) {
            return self::SUCCESS;
        }

        $sent = 0;
        try {
            // Admin staff that may manage stock (Super Admin always). Seller / delivery boy logins and seller users excluded.
            $staff = Admin::query()
                ->whereNotIn('role_id', [Role::$roleSeller, Role::$roleDeliveryBoy])
                ->where('status', 1)
                ->when(\App\Support\SellerUserAccess::ready(), fn ($q) => $q->whereNull('seller_id'))
                ->get();
            $adminText = self::text($total, $names);
            foreach ($staff as $admin) {
                if (PanelUser::can('stock_management', $admin) || PanelUser::can('product_update', $admin)) {
                    $admin->notify(new LowStockNotification($adminText, $total, '/manage_stock?stock_status=low'));
                    $sent++;
                }
            }

            // One per seller, to its owner login (one query for all of them).
            $owners = Seller::withoutGlobalScopes()->whereIn('id', array_keys($perSeller))
                ->whereNotNull('admin_id')->pluck('admin_id', 'id');
            $ownerLogins = Admin::whereIn('id', $owners->values()->unique())->where('status', 1)->get()->keyBy('id');
            // A login that owns several stores gets one digest for all of them.
            $perLogin = [];
            foreach ($owners as $sellerId => $adminId) {
                $info = $perSeller[$sellerId];
                $perLogin[$adminId]['count'] = ($perLogin[$adminId]['count'] ?? 0) + $info['count'];
                $perLogin[$adminId]['names'] = array_slice(array_values(array_unique(array_merge($perLogin[$adminId]['names'] ?? [], $info['names'] ?? []))), 0, 3);
            }
            foreach ($perLogin as $adminId => $info) {
                $login = $ownerLogins->get($adminId);
                if (!$login) {
                    continue;
                }
                $login->notify(new LowStockNotification(self::text($info['count'], $info['names']), $info['count'], '/seller/manage_stock?stock_status=low'));
                $sent++;
            }
        } catch (\Throwable $e) {
            Log::error('Low stock notification failed: ' . $e->getMessage());
            $this->error($e->getMessage());
            return self::FAILURE; // variants stay unreported, so the next run tries again
        }

        // 3) Mark as reported.
        $now = now();
        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('product_variants')->whereIn('id', $chunk)->update(['low_stock_notified_at' => $now]);
        }

        $this->info("Notifications sent: {$sent}");
        return self::SUCCESS;
    }

    /** "3 product variants reached their low stock limit: Rice, Sugar and more" */
    private static function text(int $count, array $names): string
    {
        $what = $count === 1 ? '1 product variant reached its low stock limit' : $count . ' product variants reached their low stock limit';
        if (!$names) {
            return $what . '.';
        }
        $list = implode(', ', array_map(fn ($n) => mb_strimwidth($n, 0, 40, '...'), $names));
        return $what . ': ' . $list . ($count > count($names) ? ' and more' : '');
    }
}
