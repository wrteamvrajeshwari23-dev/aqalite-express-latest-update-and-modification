<?php

namespace App\Jobs;

use App\Services\StockAlertService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends up to 200 claimed back-in-stock / price-drop alerts ("notifications" queue). Runs once: the alerts are already
 * marked notified, and a retry would message the customers who got it a second time.
 */
class SendStockAlertsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public array $alertIds)
    {
    }

    public function handle(): void
    {
        $count = StockAlertService::send($this->alertIds);
        Log::info('[StockAlert] ' . count($this->alertIds) . ' alert(s): push ' . $count['push'] . ', sms ' . $count['sms'] . ', email ' . $count['email']);
    }
}
