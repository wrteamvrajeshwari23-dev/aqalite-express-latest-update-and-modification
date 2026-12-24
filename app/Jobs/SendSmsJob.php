<?php

namespace App\Jobs;

use App\Helpers\SmsHelper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** One SMS through the active gateway (App\Helpers\SmsHelper::queue). Plain values only. */
class SendSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(public string $to, public string $message, public array $context = [])
    {
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        if (!SmsHelper::send($this->to, $this->message, $this->context)) {
            // Gateways log their own reason; a missing template id or credential will not fix itself, so do not retry.
            Log::warning('[SMS] not sent to ' . substr($this->to, 0, -4) . '****' . (isset($this->context['type']) ? ' (' . $this->context['type'] . ')' : ''));
        }
    }
}
