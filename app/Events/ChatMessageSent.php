<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new chat message, broadcast on Pusher or Reverb (Settings > Realtime). Sent from the background
 * (ChatService::postMessage), so it broadcasts immediately instead of queueing a second job.
 *
 * Channels: private-chat.conversation.{id} (open thread) and each participant's inbox:
 * private-chat.inbox.customer.{users.id}, private-chat.inbox.seller.{sellers.id},
 * private-chat.inbox.delivery_boy.{delivery_boys.id}, private-chat.inbox.admin. Event name: chat.message.
 */
class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $conversationId, public array $inboxes, public array $payload)
    {
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('chat.conversation.' . $this->conversationId)];
        foreach ($this->inboxes as $inbox) {
            $channels[] = new PrivateChannel('chat.inbox.' . $inbox);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
