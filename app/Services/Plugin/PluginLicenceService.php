<?php

namespace App\Services\Plugin;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Purchase code check of an add-on with the WRTeam Validator (server side only; the product key never reaches the
 * browser): GET {validator}/plugin/{scope}/{slug}?purchase_code=&domain_url= with X-Product-Key: egrocer.
 * scope = egrocer for add-ons made for this product, universal-plugins for shared ones; the other one is tried when
 * the first answers "not found". Repeating the call for the same code and domain is safe (same token).
 *
 * Result: ok (accepted), reachable (false = could not ask: network, 5xx, 429), message (Validator wording or a
 * translation key), token, username, url.
 */
class PluginLicenceService
{
    /** $manifest: the add-on's module.json, for its Validator name (PluginManifest::validatorSlug). */
    public function verify(string $slug, string $code, string $scope = 'product', array $manifest = []): array
    {
        $slug = \App\Plugins\PluginManifest::validatorSlug($slug, $manifest);
        $base = rtrim((string) config('plugins.validator_url'), '/');
        $product = (string) config('plugins.product_key', 'egrocer');
        $scopes = $scope === 'universal' ? ['universal-plugins', $product] : [$product, 'universal-plugins'];

        $last = ['ok' => false, 'reachable' => false, 'message' => 'licence_validator_unreachable'];
        foreach ($scopes as $path) {
            $url = $base . '/plugin/' . $path . '/' . $slug;
            $result = $this->ask($url, $code);
            if ($result['ok'] || !$result['reachable'] || !$this->notFound($result['message'])) {
                return $result + ['url' => $url];
            }
            $last = $result + ['url' => $url];
        }
        return $last;
    }

    /** This site's address as the Validator should bind it. */
    public static function domain(): string
    {
        try {
            $host = request()->getSchemeAndHttpHost();
            if ($host && !app()->runningInConsole()) {
                return $host;
            }
        } catch (\Throwable $e) {
        }
        return rtrim((string) config('app.url'), '/');
    }

    private function ask(string $url, string $code): array
    {
        try {
            $response = Http::timeout(15)->acceptJson()
                ->withHeaders(['X-Product-Key' => (string) config('plugins.product_key', 'egrocer')])
                ->get($url, ['purchase_code' => $code, 'domain_url' => self::domain()]);
        } catch (\Throwable $e) {
            Log::warning('[Add-ons] Validator unreachable: ' . $e->getMessage());
            return ['ok' => false, 'reachable' => false, 'message' => 'licence_validator_unreachable'];
        }

        if ($response->status() === 429) {
            return ['ok' => false, 'reachable' => false, 'message' => 'licence_too_many_attempts'];
        }
        $body = $response->json();
        if (!is_array($body)) {
            return ['ok' => false, 'reachable' => $response->status() < 500, 'message' => $response->status() >= 500 ? 'licence_validator_unreachable' : 'licence_was_rejected'];
        }
        if (array_key_exists('error', $body) && $body['error'] === false) {
            return [
                'ok' => true, 'reachable' => true, 'message' => (string) ($body['message'] ?? ''),
                'token' => (string) ($body['token'] ?? ''), 'username' => (string) ($body['username'] ?? ''),
            ];
        }
        if ($response->status() >= 500) {
            return ['ok' => false, 'reachable' => false, 'message' => 'licence_validator_unreachable'];
        }
        return ['ok' => false, 'reachable' => true, 'message' => (string) ($body['message'] ?? 'licence_was_rejected')];
    }

    private function notFound(string $message): bool
    {
        $m = strtolower($message);
        return str_contains($m, 'not found') || str_contains($m, 'not available for this product') || str_contains($m, 'catalog scope');
    }
}
