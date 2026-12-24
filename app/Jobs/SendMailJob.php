<?php

namespace App\Jobs;

use App\Helpers\CommonHelper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One email through CommonHelper::sendMail(), which loads the SMTP settings itself, so it works the same in a worker.
 * Subject and data are rendered before dispatch (CommonHelper::queueMail), in the language of the request.
 */
class SendMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public string $to, public string $subject, public array $data = [])
    {
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        CommonHelper::sendMail($this->to, $this->subject, $this->data);
    }
}
