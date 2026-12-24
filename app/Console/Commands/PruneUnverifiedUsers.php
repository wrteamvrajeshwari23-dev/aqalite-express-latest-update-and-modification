<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\User;
use Illuminate\Console\Command;

class PruneUnverifiedUsers extends Command
{
    protected $signature = 'users:prune-unverified {--days=7}';
    protected $description = 'Remove email accounts that were never verified (and have no orders) so they stop holding the address';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $removed = 0;
        User::where('type', 'email')->where('is_verified', 0)
            ->where('created_at', '<', now()->subDays($days))
            ->orderBy('id')->chunkById(200, function ($users) use (&$removed) {
                foreach ($users as $user) {
                    if (!Order::withoutGlobalScopes()->where('user_id', $user->id)->exists()) {
                        $user->delete();
                        $removed++;
                    }
                }
            });
        $this->info("Removed {$removed} unverified email account(s).");
        return self::SUCCESS;
    }
}
