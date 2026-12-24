<?php

namespace App\Console\Commands;

use App\Models\OrderItem;
use App\Services\Shipping\CourierShipping;
use App\Services\Shipping\CourierStatusService;
use App\Services\Shipping\ShippingInterface;
use Illuminate\Console\Command;

/**
 * Asks Shiprocket for the status of open shipments (scheduled every 30 minutes) so orders move even without the
 * tracking webhook. Skips shipments a webhook or a sync updated in the last 25 minutes, and shipments older than 30 days.
 */
class SyncCourierTrackingCommand extends Command
{
    protected $signature = 'shipping:sync-tracking {--limit=100} {--awb=}';
    protected $description = 'Refresh Shiprocket tracking of open shipments and move their orders along';

    public function handle(CourierShipping $shipping, CourierStatusService $statuses): int
    {
        if (!$shipping->addonReady()) {
            return self::SUCCESS;
        }
        $done = [ShippingInterface::DELIVERED, ShippingInterface::CANCELLED, ShippingInterface::RTO_COMPLETED];
        $query = OrderItem::where('courier_provider', CourierShipping::PROVIDER)->whereNotNull('courier_awb')->whereNotNull('courier_config_id');
        if ($awb = $this->option('awb')) {
            $query->where('courier_awb', $awb);
        } else {
            $query->where(fn ($q) => $q->whereNull('courier_status')->orWhereNotIn('courier_status', $done))
                ->whereNotIn('active_status', [6, 7, 8])
                ->where('updated_at', '>=', now()->subDays(30))
                ->where(fn ($q) => $q->whereNull('courier_synced_at')->orWhere('courier_synced_at', '<', now()->subMinutes(25)));
        }
        $items = $query->orderBy('courier_synced_at')->limit(max(1, (int) $this->option('limit')) * 5)->get()->unique('courier_awb')->take(max(1, (int) $this->option('limit')));

        $moved = 0;
        foreach ($items as $item) {
            $provider = $shipping->providerForItem($item);
            if (!$provider) {
                continue;
            }
            try {
                $update = $provider->track((string) $item->courier_awb);
            } catch (\Throwable $e) {
                $update = [];
            }
            if ($update) {
                $moved += $statuses->applyUpdate($update) > 0 ? 1 : 0;
            } else {
                OrderItem::where('courier_awb', $item->courier_awb)->update(['courier_synced_at' => now()]);
            }
        }
        $this->info('Shipments checked: ' . $items->count() . ', updated: ' . $moved);
        return self::SUCCESS;
    }
}
