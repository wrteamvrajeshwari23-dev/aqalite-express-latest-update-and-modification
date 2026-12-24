<?php

namespace App\Jobs;

use App\Helpers\CommonHelper;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Admin "Send Email": mails every chosen customer, 200 at a time, from a worker instead of the admin's request.
 * Runs once: a retry would mail the customers who already got it a second time.
 */
class SendBulkEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 3600;

    /** @param array|null $userIds selected customers, null = every customer with an e-mail login */
    public function __construct(public ?array $userIds, public string $subject, public string $messageHtml, public string $image, public bool $withLayout)
    {
    }

    public static function query(?array $userIds)
    {
        return User::query()
            ->when($userIds !== null, fn ($q) => $q->whereIn('id', $userIds ?: [0]), fn ($q) => $q->whereIn('type', ['email', 'gmail', 'apple']))
            ->whereNotNull('email')->where('email', '!=', '');
    }

    public function handle(): void
    {
        $sent = 0;
        self::query($this->userIds)->select(['id', 'name', 'email'])->chunkById(200, function ($users) use (&$sent) {
            foreach ($users as $user) {
                // The body is HTML written by the admin; the customer's name is data and must not add markup.
                $message = str_replace(['[Customer Name]'], [e($user->name)], $this->messageHtml);
                $data = ['name' => $user->name, 'content' => $message, 'type' => 'promotional_mail',
                    'attachment' => $this->image ? storage_path("app/public/{$this->image}") : null, 'without_layout' => !$this->withLayout];
                try {
                    if (CommonHelper::sendMail($user->email, $this->subject, $data)) {
                        $sent++;
                    }
                } catch (\Throwable $e) {
                    Log::error('[Mail] bulk mail to ' . $user->email . ' failed: ' . $e->getMessage());
                }
            }
        });
        Log::info('[Mail] bulk mail "' . $this->subject . '" sent to ' . $sent . ' customer(s).');
    }
}
