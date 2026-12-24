<?php
namespace App\Jobs;

use App\Models\Order;
use App\Models\Admin;
use App\Notifications\OrderNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendOrderNotificationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $order;

    /**
     * Create a new job instance.
     *
     * @param  Order  $order
     * @return void
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // Every login except seller users: they read their seller's notifications (PanelNotificationAccess), so a copy
        // of their own would only duplicate them.
        $admins = Admin::query()
            ->when(\App\Support\SellerUserAccess::ready(), fn ($q) => $q->whereNull('seller_id'))
            ->get();

        // Send notifications to each admin
        foreach ($admins as $admin) {
            $admin->notify(new OrderNotification($this->order->id, 'new'));
        }
    }
}