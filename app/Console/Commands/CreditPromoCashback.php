<?php

namespace App\Console\Commands;

use App\Services\PromoCashbackService;
use Illuminate\Console\Command;

/** promo:credit-cashback: credits pending promo cashback to the wallet once every kept item's return period is over. */
class CreditPromoCashback extends Command
{
    protected $signature = 'promo:credit-cashback {--limit=200 : orders read per batch}';
    protected $description = 'Credit promo code cashback to customer wallets after the return period';

    public function handle(PromoCashbackService $cashback): int
    {
        $done = $cashback->releaseDue(max(1, (int) $this->option('limit')));
        $this->info("Credited {$done['credited']}, cancelled {$done['cancelled']}, still waiting {$done['waiting']}.");
        return self::SUCCESS;
    }
}
