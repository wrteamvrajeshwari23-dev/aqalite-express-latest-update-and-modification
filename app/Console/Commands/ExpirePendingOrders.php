<?php

namespace App\Console\Commands;

use App\Services\OrderStockService;
use Illuminate\Console\Command;

class ExpirePendingOrders extends Command
{
    protected $signature = 'orders:expire-pending';
    protected $description = 'Cancel payment-pending orders that were never paid and return their stock';

    public function handle(): int
    {
        $count = OrderStockService::expirePendingOrders();
        $this->info("Expired {$count} pending order(s).");
        return self::SUCCESS;
    }
}
