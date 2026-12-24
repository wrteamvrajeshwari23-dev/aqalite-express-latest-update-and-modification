<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NV-2: every Passport client needs a provider. A client without one (an install upgraded from an older Passport) lets a
 * customer's token be read as the panel account with the same id. Lists the clients and, with --fix, gives every client
 * without a provider the one migration step 34 would: `users` for the customers' client (named "eMarket Customers"),
 * `admin_users` for any other.
 */
class CheckOauthClients extends Command
{
    protected $signature = 'security:check-oauth-clients {--fix : fill every empty provider}';

    protected $description = 'List the Passport clients and their providers; --fix fills the empty ones';

    public function handle(): int
    {
        if (!Schema::hasTable('oauth_clients') || !Schema::hasColumn('oauth_clients', 'provider')) {
            $this->warn('No oauth_clients table or provider column: nothing to check.');
            return self::SUCCESS;
        }

        $rows = DB::table('oauth_clients')->get(['id', 'name', 'provider']);
        $this->table(['id', 'name', 'provider'], $rows->map(fn ($r) => [$r->id, $r->name, $r->provider ?? '(none)'])->all());

        $missing = $rows->filter(fn ($r) => $r->provider === null || $r->provider === '');
        if ($missing->isEmpty()) {
            $this->info('Every client has a provider.');
            return self::SUCCESS;
        }

        if (!$this->option('fix')) {
            $this->error($missing->count() . ' client(s) have no provider. Run with --fix to set them.');
            return self::FAILURE;
        }

        foreach ($missing as $client) {
            $provider = (string) $client->name === 'eMarket Customers' ? 'users' : 'admin_users';
            DB::table('oauth_clients')->where('id', $client->id)->update(['provider' => $provider]);
            $this->line("Client {$client->id} ({$client->name}) -> {$provider}");
        }
        $this->info('Done.');
        return self::SUCCESS;
    }
}
