<?php

namespace App\Services\EchoPay;

use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** EchoPay REST API. The API key stays on the server; apps only ever receive the hosted payment page URL. */
class EchoPayClient
{
    public function apiKey(): string
    {
        return (string) (Setting::get_value('echopay_api_key') ?: config('services.echopay.key'));
    }

    public function baseUrl(): string
    {
        return rtrim((string) (Setting::get_value('echopay_base_url') ?: config('services.echopay.base_url')), '/');
    }

    private function token(bool $fresh = false): string
    {
        $key = $this->apiKey();
        if ($key === '') {
            throw new RuntimeException('EchoPay API key is not configured.');
        }
        $cacheKey = 'echopay_token:' . hash('sha256', $this->baseUrl() . '|' . $key);
        if ($fresh) {
            Cache::forget($cacheKey);
        }
        if ($token = Cache::get($cacheKey)) {
            return $token;
        }
        // The token endpoint takes no body but insists on Content-Length: 0.
        $response = Http::timeout(30)->acceptJson()
            ->withHeaders(['ep-api-key' => $key, 'Content-Length' => '0'])
            ->withBody('', 'application/json')
            ->post($this->baseUrl() . '/v2/token');
        $token = (string) $response->json('data.idToken');
        if (!$response->successful() || $token === '') {
            throw new RuntimeException('EchoPay sign-in failed: ' . ($response->json('message') ?: $response->status()));
        }
        Cache::put($cacheKey, $token, max(60, (int) $response->json('data.expiresIn', 3600) - 60));
        return $token;
    }

    private function send(string $method, string $path, array $body = []): array
    {
        $call = fn (bool $fresh): Response => Http::timeout(30)->acceptJson()->withToken($this->token($fresh))
            ->send($method, $this->baseUrl() . $path, $body ? ['json' => $body] : []);

        $response = $call(false);
        if ($response->status() === 401) {
            $response = $call(true);
        }
        if (!$response->successful() || $response->json('status') === 'error') {
            throw new RuntimeException('EchoPay: ' . ($response->json('message') ?: 'HTTP ' . $response->status()));
        }
        return (array) $response->json('data');
    }

    public function createLink(array $body): array
    {
        return $this->send('POST', '/v2/links', $body);
    }

    public function getLink(string $linkId): array
    {
        return $this->send('GET', '/v2/links/' . rawurlencode($linkId));
    }
}
