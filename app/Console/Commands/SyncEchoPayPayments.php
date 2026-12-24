<?php

namespace App\Console\Commands;

use App\Models\EchoPayPayment;
use App\Services\EchoPay\EchoPayService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncEchoPayPayments extends Command
{
    protected $signature = 'echopay:sync';
    protected $description = 'Confirm EchoPay payments the customer did not come back from';

    public function handle(EchoPayService $echoPay): int
    {
        $payments = EchoPayPayment::whereNull('settled_at')
            ->whereNotIn('status', ['FAILED'])
            ->where('expires_at', '>', now()->subDay())
            ->orderBy('updated_at')->limit(100)->get();

        foreach ($payments as $payment) {
            try {
                $echoPay->sync($payment);
                $payment->touch(); // rotate, so a long queue is worked through
            } catch (\Throwable $e) {
                Log::warning('EchoPay sync failed: ' . $e->getMessage(), ['link' => $payment->link_id]);
            }
        }
        $this->info("Checked {$payments->count()} EchoPay payment(s).");
        return self::SUCCESS;
    }
}
