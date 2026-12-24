<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Panel notification (database only) about a seller / delivery boy registration request, e.g.
 * "Seller X resubmitted their request". Stored in panel_notifications like OrderNotification.
 */
class RegistrationNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $text,
        private string $subjectType,
        private int $subjectId,
        private string $kind = 'registration_resubmitted'
    ) {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return [
            'type' => $this->kind,
            'text' => $this->text,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
        ];
    }
}
