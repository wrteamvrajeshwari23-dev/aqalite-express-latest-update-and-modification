<?php

namespace App\Console\Commands;

use App\Services\StockAlertService;
use Illuminate\Console\Command;

/** Back-in-stock and price-drop alerts: adds favourites' price alerts, then sends the alerts that are due. */
class ScanStockAlerts extends Command
{
    protected $signature = 'stock-alerts:scan';
    protected $description = 'Send back-in-stock and price-drop alerts that are due';

    public function handle(): int
    {
        $added = StockAlertService::syncFavorites();
        $sent = StockAlertService::scan();
        $this->info("Favourite price alerts added: {$added}; alerts queued: {$sent}");
        return self::SUCCESS;
    }
}
