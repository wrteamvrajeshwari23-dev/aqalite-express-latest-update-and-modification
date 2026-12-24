<?php

namespace App\Services\Uber;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Uber Direct (DaaS) REST API. */
class UberDirectClient
{
    private const AUTH_URL = 'https://auth.uber.com/oauth/v2/token';
    private const API_URL = 'https://api.uber.com/v1/customers/';

    public static function setting(string $name): string
    {
        return (string) (Setting::get_value('uber_' . $name) ?: config('services.uber.' . $name));
    }

    /** disabled (default) | admin (the admin's Uber account). */
    public static function mode(): string
    {
        return Setting::get_value('uber_mode') === 'admin' ? 'admin' : 'disabled';
    }

    /** New quotes and bookings are allowed. Existing deliveries are followed and cancelled either way. */
    public function enabled(): bool
    {
        return self::mode() !== 'disabled' && $this->configured();
    }

    public function configured(): bool
    {
        return self::setting('client_id') !== '' && self::setting('client_secret') !== '' && self::setting('customer_id') !== '';
    }

    /** Tokens live 30 days and the token endpoint is limited to 100 calls an hour: always cached. */
    private function token(bool $fresh = false): string
    {
        $cacheKey = 'uber_direct_token:' . hash('sha256', self::setting('client_id') . '|' . self::setting('client_secret'));
        if ($fresh) {
            Cache::forget($cacheKey);
        }
        if ($token = Cache::get($cacheKey)) {
            return $token;
        }
        $response = Http::asForm()->timeout(30)->post(self::AUTH_URL, [
            'client_id' => self::setting('client_id'),
            'client_secret' => self::setting('client_secret'),
            'grant_type' => 'client_credentials',
            'scope' => 'eats.deliveries',
        ]);
        $token = (string) $response->json('access_token');
        if (!$response->successful() || $token === '') {
            throw new RuntimeException('Uber sign-in failed: ' . ($response->json('error') ?: $response->status()));
        }
        Cache::put($cacheKey, $token, max(60, (int) $response->json('expires_in', 3600) - 3600));
        return $token;
    }

    private function send(string $method, string $path, ?array $body = null): array
    {
        if (!$this->configured()) {
            throw new RuntimeException('Uber Direct is not configured.');
        }
        $url = self::API_URL . rawurlencode(self::setting('customer_id')) . $path;
        $call = fn (bool $fresh) => Http::timeout(30)->acceptJson()->withToken($this->token($fresh))
            ->send($method, $url, $body === null ? [] : ['json' => $body]);

        $response = $call(false);
        if ($response->status() === 401) {
            $response = $call(true);
        }
        if (!$response->successful()) {
            throw new RuntimeException('Uber: ' . ($response->json('message') ?: 'HTTP ' . $response->status()));
        }
        return (array) $response->json();
    }

    public function quote(array $body): array
    {
        return $this->send('POST', '/delivery_quotes', $body);
    }

    public function createDelivery(array $body): array
    {
        return $this->send('POST', '/deliveries', $body);
    }

    public function getDelivery(string $id): array
    {
        return $this->send('GET', '/deliveries/' . rawurlencode($id));
    }

    public function cancelDelivery(string $id): array
    {
        return $this->send('POST', '/deliveries/' . rawurlencode($id) . '/cancel');
    }
}
