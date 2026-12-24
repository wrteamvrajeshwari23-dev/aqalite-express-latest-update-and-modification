<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\ShippingConfiguration;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use App\Services\Shipping\CourierShipping;
use App\Services\Shipping\CourierStatusService;
use App\Services\Shipping\VerifiesShippingWebhooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Add-on webhooks: /plugin/{slug or webhook_alias}/{action}. Shiprocket tracking: /plugin/parcel-updates/track.
 *
 * One URL serves every account (the admin's and each seller's own). The call is matched to the shipment by, in order:
 *   1. the waybill (awb);
 *   2. Shiprocket's order id (sr_order_id = order_items.courier_order_id), e.g. after Shiprocket re-assigned the waybill;
 *   3. our order reference, sent as Shiprocket's order_id when booking: "<order no>-<order id>-S<seller id>".
 * The ids in the call are not signed, so they only pick the account: the token of the account the shipment was booked
 * on (Shiprocket sends it as x-api-key) must match before anything changes. When 2 or 3 matched, the new waybill is
 * saved on the shipment's items. Each account remembers the last accepted and the last refused call (shown on the
 * Shiprocket settings form). Calls without a waybill (Shiprocket's "test" ping) are answered 200. A repeated delivery of
 * the same status is applied once.
 */
class PluginWebhookController extends Controller
{
    public function handle(Request $request, string $slug, string $action, PluginRegistry $registry, CourierShipping $shipping, CourierStatusService $statuses)
    {
        $plugin = null;
        foreach (PluginManifest::installedSlugs() as $installed) {
            $manifest = PluginManifest::read($installed);
            if ($manifest && ($installed === $slug || PluginManifest::webhookSegment($manifest) === $slug)) {
                $plugin = $installed;
                break;
            }
        }
        if (!$plugin || $plugin !== CourierShipping::PROVIDER || $action !== 'track') {
            return response()->json(['ok' => false, 'message' => 'not_found'], 404);
        }
        if (!$registry->runnable($plugin)) {
            return response()->json(['ok' => false, 'message' => 'addon_is_off'], 403);
        }

        $payload = $request->json()->all() ?: $request->all();
        $parser = $shipping->provider(new ShippingConfiguration(['provider' => $plugin]));
        $update = $parser ? $parser->parseWebhook((array) $payload) : [];
        if (!$update || empty($update['awb'])) {
            return response()->json(['ok' => true, 'message' => 'ignored']);
        }

        [$item, $matchedBy] = $this->findShipmentItem($plugin, $update, (array) $payload);
        if (!$item) {
            return response()->json(['ok' => true, 'message' => 'unknown_awb']);
        }
        $config = ShippingConfiguration::find($item->courier_config_id);
        $provider = $config ? $shipping->provider($config) : null;
        if (!$provider instanceof VerifiesShippingWebhooks) {
            return response()->json(['ok' => false, 'message' => 'cannot_verify'], 401);
        }
        try {
            $provider->verifyWebhook($request);
        } catch (\Throwable $e) {
            Log::notice('[Shiprocket] webhook refused for ' . $update['awb'] . ': ' . $e->getMessage());
            $this->noteWebhook($config, $e->getMessage());
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 401);
        }
        $this->noteWebhook($config, null);

        if ($matchedBy !== 'awb' && !$this->adoptWaybill($item, $update)) {
            return response()->json(['ok' => true, 'message' => 'awb_in_use']);
        }

        $key = 'plugin_webhook:' . hash('sha256', $plugin . '|' . $update['awb'] . '|' . ($update['status'] ?? '') . '|' . ($update['carrier_status'] ?? ''));
        if (!Cache::add($key, 1, now()->addDays(3))) {
            return response()->json(['ok' => true, 'message' => 'already_processed']);
        }
        try {
            $statuses->applyUpdate($update);
        } catch (\Throwable $e) {
            Cache::forget($key);
            Log::error('[Shiprocket] webhook not applied: ' . $e->getMessage());
            return response()->json(['ok' => false], 500);
        }
        return response()->json(['ok' => true]);
    }

    /**
     * [order item, how it was found] for a tracking call, or [null, null]. Only shipments booked through an account
     * (courier_config_id) are considered.
     */
    private function findShipmentItem(string $plugin, array $update, array $payload): array
    {
        $base = fn () => OrderItem::where('courier_provider', $plugin)->whereNotNull('courier_config_id');

        $item = $base()->where('courier_awb', (string) $update['awb'])->first();
        if ($item) {
            return [$item, 'awb'];
        }

        $providerOrderId = trim((string) ($update['provider_order_id'] ?? $payload['sr_order_id'] ?? ''));
        if ($providerOrderId !== '' && ctype_digit($providerOrderId)) {
            $item = $base()->where('courier_order_id', $providerOrderId)->first();
            if ($item) {
                return [$item, 'provider_order_id'];
            }
        }

        // Our booking reference: "<order no>-<order id>-S<seller id>" (CourierShipping::book).
        $reference = trim((string) ($update['reference'] ?? $payload['order_id'] ?? ''));
        if (preg_match('/-(\d+)-S(\d+)$/', $reference, $m)) {
            $item = $base()->where('order_id', (int) $m[1])->where('seller_id', (int) $m[2])->orderByDesc('courier_synced_at')->first();
            if ($item) {
                return [$item, 'reference'];
            }
        }

        return [null, null];
    }

    /**
     * The call was matched by Shiprocket's order id or our reference and verified: save its waybill on every item of
     * that shipment (same order, seller and account), so tracking and later calls use it. False when another shipment
     * already has that waybill (nothing is changed then).
     */
    private function adoptWaybill(OrderItem $item, array $update): bool
    {
        $awb = (string) $update['awb'];
        if ((string) $item->courier_awb === $awb) {
            return true;
        }
        $shipment = OrderItem::where('order_id', $item->order_id)->where('seller_id', $item->seller_id)
            ->where('courier_provider', $item->courier_provider)->where('courier_config_id', $item->courier_config_id);
        $taken = OrderItem::where('courier_awb', $awb)->where('courier_provider', $item->courier_provider)
            ->where(fn ($q) => $q->where('order_id', '!=', $item->order_id)->orWhere('seller_id', '!=', $item->seller_id))->exists();
        if ($taken) {
            Log::warning('[Shiprocket] webhook waybill ' . $awb . ' already belongs to another shipment (order ' . $item->order_id . ')');
            return false;
        }
        $values = ['courier_awb' => $awb];
        if (!empty($update['courier_name'])) {
            $values['courier_name'] = mb_substr((string) $update['courier_name'], 0, 191);
        }
        $shipment->update($values);
        Log::info('[Shiprocket] waybill of order ' . $item->order_id . ' (seller ' . $item->seller_id . ') changed from ' . ($item->courier_awb ?: '-') . ' to ' . $awb);
        return true;
    }

    /**
     * Remembers on the account when a tracking call was last accepted or refused (and why), for the settings form.
     * Written at most once a minute per account and outcome.
     */
    private function noteWebhook(ShippingConfiguration $config, ?string $error): void
    {
        if (!Cache::add('shiprocket_webhook_seen:' . $config->id . ':' . ($error === null ? 'ok' : 'error'), 1, 60)) {
            return;
        }
        try {
            $seen = (array) $config->policy('webhook', []);
            if ($error === null) {
                $seen['last_ok_at'] = now()->toIso8601String();
            } else {
                $seen['last_error'] = mb_substr($error, 0, 120);
                $seen['last_error_at'] = now()->toIso8601String();
            }
            $config->setPolicy('webhook', $seen);
            $config->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('[Shiprocket] could not save webhook status: ' . $e->getMessage());
        }
    }
}
