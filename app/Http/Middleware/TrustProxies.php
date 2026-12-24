<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    public function __construct()
    {
        // From TRUSTED_PROXIES (config/trustedproxy.php): empty = trust none, "*" = all, otherwise a comma separated list.
        $configured = trim((string) config('trustedproxy.proxies', ''));
        $this->proxies = $configured === '' ? null : ($configured === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $configured)))));
    }

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;
}
