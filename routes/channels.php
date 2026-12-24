<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    // Customers only: an admin account with the same numeric id must not match.
    return $user instanceof \App\Models\User && (int) $user->id === (int) $id;
});

// Order-offer push channel for the auto-assign delivery boy feature (plan §7). $user is
// the authenticated Admin account (auth:api, same as every delivery_boy/* route) - only
// the delivery boy this channel is named after may subscribe to it.
Broadcast::channel('delivery-boy.{id}', function ($user, $id) {
    return $user->deliveryBoy && (int) $user->deliveryBoy->id === (int) $id;
});

// Live driver location for one order. The customer who placed the order (auth:api-customers,
// App\Models\User) and the delivery boy assigned to it (auth:api, App\Models\Admin) may
// subscribe; anyone else is rejected.
Broadcast::channel('order-tracking.{orderId}', function ($user, $orderId) {
    // withoutGlobalScopes: the module scope follows the X-Module-Id header, so an order from another
    // module than the one the app currently sends would look "not found" and be refused.
    $order = \App\Models\Order::withoutGlobalScopes()->find($orderId);
    if (!$order) {
        return false;
    }
    if ($user instanceof \App\Models\User) {
        return (int) $order->user_id === (int) $user->id;
    }
    return $user->deliveryBoy && (int) $order->delivery_boy_id === (int) $user->deliveryBoy->id;
}, ['guards' => ['api', 'api-customers']]);

// Chat (App\Services\ChatService): an open conversation, and each participant's inbox. Customers authorise through
// customer/broadcasting/auth (api-customers), panel logins through broadcasting/auth (api).
Broadcast::channel('chat.conversation.{id}', function ($user, $id) {
    $conversation = \App\Models\ChatConversation::find((int) $id);
    $party = $user instanceof \App\Models\User ? \App\Services\ChatService::partyFromCustomer($user)
        : ($user instanceof \App\Models\Admin ? \App\Services\ChatService::partyFromAdmin($user) : null);
    return $conversation && $party && app(\App\Services\ChatService::class)->isParticipant($conversation, $party);
}, ['guards' => ['api', 'api-customers']]);

Broadcast::channel('chat.inbox.{type}.{id}', function ($user, $type, $id) {
    $party = $user instanceof \App\Models\User ? \App\Services\ChatService::partyFromCustomer($user)
        : ($user instanceof \App\Models\Admin ? \App\Services\ChatService::partyFromAdmin($user) : null);
    return $party && $party['type'] === $type && (int) $party['id'] === (int) $id;
}, ['guards' => ['api', 'api-customers']]);

Broadcast::channel('chat.inbox.admin', function ($user) {
    $party = $user instanceof \App\Models\Admin ? \App\Services\ChatService::partyFromAdmin($user) : null;
    return $party && $party['type'] === 'admin';
}, ['guards' => ['api']]);

