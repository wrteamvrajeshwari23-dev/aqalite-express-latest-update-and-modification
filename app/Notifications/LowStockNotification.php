<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Panel notification (database only): a digest of product variants that reached their low stock limit
 * (panel:notify-low-stock). `url` opens the Stock Management list filtered to low stock.
 */
class LowStockNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $text,
        private int $count,
        private string $url
    ) {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return [
            'type' => 'low_stock',
            'text' => $this->text,
            'count' => $this->count,
            'url' => $this->url,
        ];
    }
}
