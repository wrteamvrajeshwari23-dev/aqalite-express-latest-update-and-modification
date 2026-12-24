<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;

/**
 * Passport 13: move oauth_clients to the new schema (owner morph, redirect_uris, grant_types) and hash the
 * client secrets, following Passport's UPGRADE.md. With integer client IDs Passport strongly recommends the
 * schema change (otherwise users whose ID equals a client ID get 401s), and it now always verifies hashed
 * secrets. Skips itself when the table is already on the new schema (fresh installs, re-runs).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('oauth_clients') || !Schema::hasColumn('oauth_clients', 'user_id')) {
            return;
        }

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->nullableMorphs('owner', after: 'user_id');

            $table->after('provider', function (Blueprint $table) {
                $table->text('redirect_uris')->nullable();
                $table->text('grant_types')->nullable();
            });
        });

        // Passport's Client model derives redirect_uris / grant_types from the old columns until they are set.
        foreach (Passport::client()->cursor() as $client) {
            Model::withoutTimestamps(fn () => $client->forceFill([
                'owner_id' => $client->user_id,
                'owner_type' => $client->user_id
                    ? config('auth.providers.' . ($client->provider ?: config('auth.guards.api.provider')) . '.model')
                    : null,
                'redirect_uris' => $client->redirect_uris,
                'grant_types' => $client->grant_types,
            ])->save());
        }

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn(['user_id', 'redirect', 'personal_access_client', 'password_client']);

            $table->text('redirect_uris')->nullable(false)->change();
            $table->text('grant_types')->nullable(false)->change();
        });

        // Secrets were stored in plain text by Passport 12; hash them once (skip any already hashed).
        DB::table('oauth_clients')->whereNotNull('secret')->orderBy('id')->each(function ($client) {
            if (password_get_info($client->secret)['algo'] === null) {
                DB::table('oauth_clients')->where('id', $client->id)->update(['secret' => Hash::make($client->secret)]);
            }
        });
    }

    public function down(): void
    {
        // Hashed secrets cannot be restored; the columns and their values can.
        if (!Schema::hasTable('oauth_clients') || Schema::hasColumn('oauth_clients', 'user_id')) {
            return;
        }

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->index()->after('id');
            $table->text('redirect')->nullable()->after('secret');
            $table->boolean('personal_access_client')->default(false)->after('redirect');
            $table->boolean('password_client')->default(false)->after('personal_access_client');
        });

        DB::table('oauth_clients')->orderBy('id')->each(function ($client) {
            $grants = json_decode($client->grant_types ?? '[]', true) ?: [];
            $redirects = json_decode($client->redirect_uris ?? '[]', true) ?: [];
            DB::table('oauth_clients')->where('id', $client->id)->update([
                'user_id' => $client->owner_id,
                'redirect' => implode(',', $redirects),
                'personal_access_client' => in_array('personal_access', $grants, true),
                'password_client' => in_array('password', $grants, true),
            ]);
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropMorphs('owner');
            $table->dropColumn(['redirect_uris', 'grant_types']);
        });
    }
};
