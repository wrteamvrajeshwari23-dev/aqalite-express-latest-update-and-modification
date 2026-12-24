<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Panel notification for a seller about commission: a rate set or changed for a category they sell in,
 * or an earning taken back because a return was completed after payout.
 */
class CommissionNotification extends Notification
{
    use Queueable;

    public function __construct(private string $text, private string $kind = 'commission_changed')
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return ['type' => $this->kind, 'text' => $this->text];
    }
}
