<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Panel notification (database only) for a seller: the admin rejected one of its products (products/approval with a
 * remark). `url` opens the product's edit page in the seller panel, `remark` is the admin's reason.
 */
class ProductApprovalNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $text,
        private int $productId,
        private string $remark = '',
        private string $kind = 'product_rejected'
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
            'product_id' => $this->productId,
            'remark' => $this->remark,
            'url' => '/seller/manage_products/edit/' . $this->productId,
        ];
    }
}
