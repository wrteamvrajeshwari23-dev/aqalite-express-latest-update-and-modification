<?php

namespace App\Console\Commands;

use App\Services\RewardService;
use Illuminate\Console\Command;

/** Spin the wheel / scratch cards: expire old ones, unlock those of delivered orders, void those of cancelled orders. */
class SyncRewards extends Command
{
    protected $signature = 'rewards:sync {--limit=500}';
    protected $description = 'Expire, unlock and void spin-the-wheel spins and scratch cards to match their orders';

    public function handle(RewardService $rewards): int
    {
        $r = $rewards->syncAll(max(1, (int) $this->option('limit')));
        $this->info("Expired {$r['expired']}, checked {$r['orders_checked']} orders.");
        return self::SUCCESS;
    }
}
