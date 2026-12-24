<?php

namespace App\Http\Controllers;

use App\Models\UberDelivery;
use App\Services\Uber\UberDirectClient;
use App\Services\Uber\UberDirectService;
use Illuminate\Http\Request;

class UberWebhookController extends Controller
{
    public function handle(Request $request, UberDirectService $uber)
    {
        // Public URL: fails closed without a signing key or a matching HMAC of the raw body.
        $secret = UberDirectClient::setting('webhook_secret');
        $signature = (string) ($request->header('x-uber-signature') ?: $request->header('x-postmates-signature'));
        if ($secret === '' || !hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($signature))) {
            return response('invalid signature', 401);
        }

        $delivery = UberDelivery::where('delivery_id', (string) $request->input('delivery_id'))->first();
        if ($delivery) {
            $data = (array) $request->input('data', []);
            // courier_update events carry a location only; status comes from delivery_status events.
            if ($request->input('kind') !== 'event.delivery_status') {
                unset($data['status']);
            }
            $uber->apply($delivery, $data);
        }
        return response('ok');
    }
}
