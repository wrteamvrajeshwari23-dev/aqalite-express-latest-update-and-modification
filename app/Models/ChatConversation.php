<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One chat thread (App\Services\ChatService). relation: admin_customer, admin_seller, admin_delivery_boy (support,
 * one per person) or customer_seller, customer_delivery_boy, seller_delivery_boy (order, one per order and party).
 */
class ChatConversation extends Model
{
    protected $table = 'chat_conversations';
    protected $guarded = ['id'];
    protected $casts = ['last_message_at' => 'datetime'];

    public function messages()
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }
}
