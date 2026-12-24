<?php

namespace App\Jobs;

use App\Services\CartReminderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * "Send reminder" on the Abandoned Carts pages: reminds up to 200 customers per job ("notifications" queue).
 * Runs once: a retry would remind the customers who already got it a second time.
 */
class SendCartRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 1800;

    /**
     * @param array<int, array{0:int,1:int|null}> $targets [user_id, seller_id or null for the whole cart]
     * @param string[] $channels push / sms / email
     */
    public function __construct(public array $targets, public array $channels, public ?int $moduleId = null)
    {
    }

    public function handle(): void
    {
        $count = ['push' => 0, 'sms' => 0, 'email' => 0];
        foreach ($this->targets as [$userId, $sellerId]) {
            try {
                foreach (CartReminderService::send((int) $userId, $sellerId ? (int) $sellerId : null, $this->channels, $this->moduleId) as $channel) {
                    $count[$channel]++;
                }
            } catch (\Throwable $e) {
                Log::error('[CartReminder] user ' . $userId . ': ' . $e->getMessage());
            }
        }
        Log::info('[CartReminder] ' . count($this->targets) . ' customer(s): push ' . $count['push'] . ', sms ' . $count['sms'] . ', email ' . $count['email']);
    }
}
