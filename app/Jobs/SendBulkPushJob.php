<?php

namespace App\Jobs;

use App\Helpers\FirebaseHelper;
use App\Models\AdminToken;
use App\Models\UserToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Admin "Send notification" to many devices: walks the matching device tokens 500 at a time and sends each chunk
 * with FirebaseHelper::sendBulk (50 parallel requests per round). Runs once; a failed chunk is logged, not retried,
 * so nobody gets the same notification twice.
 */
class SendBulkPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 3600;

    /**
     * @param string     $tokenModel UserToken::class (customers) or AdminToken::class (sellers / delivery boys)
     * @param string     $tokenType  user_tokens/admin_tokens.type value
     * @param array|null $userIds    only these user / admin ids; null = everyone of that type
     */
    public function __construct(public string $tokenModel, public string $tokenType, public ?array $userIds, public array $fcmMsg, public array $notification)
    {
    }

    public static function query(string $tokenModel, string $tokenType, ?array $userIds)
    {
        $model = in_array($tokenModel, [UserToken::class, AdminToken::class], true) ? $tokenModel : UserToken::class;
        return $model::query()->where('type', $tokenType)
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds ?: [0]))
            ->whereNotNull('fcm_token')->where('fcm_token', '!=', '');
    }

    public function handle(): void
    {
        $sent = 0;
        self::query($this->tokenModel, $this->tokenType, $this->userIds)->chunkById(500, function ($rows) use (&$sent) {
            try {
                FirebaseHelper::sendBulk($rows, $this->fcmMsg, $this->notification, $this->tokenModel);
                $sent += $rows->count();
            } catch (\Throwable $e) {
                Log::error('[Push] bulk chunk failed: ' . $e->getMessage());
            }
        });
        Log::info('[Push] bulk notification sent to ' . $sent . ' device(s).');
    }
}
