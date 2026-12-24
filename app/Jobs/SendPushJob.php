<?php

namespace App\Jobs;

use App\Helpers\FirebaseHelper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/** One rendered push message to a few devices (CommonHelper::sendNotification). Plain values only. */
class SendPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;
    public int $timeout = 120;

    /** @param array<int,array{0:string,1:string}> $targets [[platform, token], ...] */
    public function __construct(public array $targets, public array $fcmMsg, public array $notification)
    {
    }

    public function backoff(): array
    {
        return [60];
    }

    public function handle(): void
    {
        // All devices at once, in parallel batches of FirebaseHelper::BULK_CHUNK_SIZE (one access token for all).
        // Before, each device was sent on its own: a customer with 313 device tokens kept an order status
        // change busy for over 30 seconds.
        $rows = array_map(fn ($t) => (object) ['platform' => (string) $t[0], 'fcm_token' => (string) $t[1]], $this->targets);
        try {
            FirebaseHelper::sendBulk($rows, $this->fcmMsg, $this->notification);
        } catch (\Throwable $e) {
            Log::error('[Push] not sent to ' . count($rows) . ' device(s): ' . $e->getMessage());
        }
    }
}
