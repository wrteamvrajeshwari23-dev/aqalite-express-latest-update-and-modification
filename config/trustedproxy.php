<?php

return [
    /*
    | Proxies (or CDN / load balancer addresses) whose X-Forwarded-* headers are trusted, so the real client address is used
    | by the per-IP throttles and the phone-verified binding. Set TRUSTED_PROXIES in .env:
    |   - empty (default): no proxy is trusted; the address of the connection is used
    |   - a comma separated list of IP addresses or CIDR ranges: "10.0.0.5,172.16.0.0/12"
    |   - "*": trust every proxy (only when the server is reachable through the proxy alone)
    | Behind a proxy or CDN with the default, every caller shares the proxy's address.
    */
    'proxies' => env('TRUSTED_PROXIES', ''),
];
