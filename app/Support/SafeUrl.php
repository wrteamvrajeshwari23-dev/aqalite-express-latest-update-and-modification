<?php

namespace App\Support;

/**
 * Outgoing calls to an address an admin typed (the "Custom" AI provider's base URL) must not reach the server's own
 * network: the host has to resolve to public addresses only. pinFor() returns the cURL option that pins the request to
 * the address that was checked, so DNS cannot be switched to an internal one between the check and the call.
 */
final class SafeUrl
{
    /** @return array<int, mixed>|null cURL options, or null when the URL is not a public http(s) address */
    public static function pinFor(string $url): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }
        $host = trim($host, '[]');
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if (!$ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }
        return [CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ips[0]]];
    }

    private static function resolve(string $host): array
    {
        $ips = [];
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
            if (!empty($r['ip'])) $ips[] = $r['ip'];
            if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
        }
        if (!$ips) {
            $ips = (array) @gethostbynamel($host);
        }
        return array_values(array_unique(array_filter($ips)));
    }
}
