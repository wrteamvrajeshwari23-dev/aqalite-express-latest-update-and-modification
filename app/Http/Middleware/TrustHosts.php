<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

class TrustHosts extends Middleware
{
    /**
     * Get the host patterns that should be trusted.
     *
     * @return array<int, string|null>
     */
    public function hosts()
    {
        // Opt-in: with TRUSTED_HOSTS empty nothing is restricted (a wrong list would lock the store out).
        // Set it to the domains the store is served from, e.g. TRUSTED_HOSTS=shop.example.com,www.example.com;
        // the APP_URL domain and its subdomains are always added. Requests with any other Host header get a 400,
        // so a forged Host cannot poison generated links (password-reset mails, redirects).
        $configured = array_filter(array_map('trim', explode(',', (string) config('app.trusted_hosts', ''))));
        if (!$configured) {
            return [];
        }

        return array_merge(
            array_map(fn ($host) => '^' . preg_quote($host, '/') . '$', $configured),
            [$this->allSubdomainsOfApplicationUrl()]
        );
    }
}
