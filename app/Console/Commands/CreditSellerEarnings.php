<?php

namespace App\Console\Commands;

use App\Http\Controllers\Controller;
use Illuminate\Console\Command;

/**
 * Credits delivered order items to seller wallets once the return window has passed, and
 * expires ended user subscriptions. Scheduled every 15 minutes (app/Console/Kernel.php); this
 * used to run only when an admin opened the dashboard.
 */
class CreditSellerEarnings extends Command
{
    protected $signature = 'sellers:credit-earnings';

    protected $description = 'Credit delivered order items to seller wallets and expire ended subscriptions';

    public function handle(): int
    {
        $response = app(Controller::class)->setSellerWalletTransaction();
        $data = method_exists($response, 'getData') ? $response->getData(true) : [];
        $this->info($data['message'] ?? 'Done.');
        return self::SUCCESS;
    }
}
