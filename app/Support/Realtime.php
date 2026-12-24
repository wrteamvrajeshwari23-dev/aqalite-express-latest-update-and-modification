<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Public realtime (Pusher / Reverb) connection details, returned as the plain `realtime` object by the
 * customer, seller and delivery boy settings APIs. Only public values: never the app secret.
 */
class Realtime
{
    public static function connection(): array
    {
        $driver = Setting::get_value('broadcast_driver');
        $driver = in_array($driver, ['pusher', 'reverb'], true) ? $driver : '';

        $data = [
            'broadcast_driver' => $driver,
            'enabled' => 0,
            'key' => '',
            'cluster' => '',
            'host' => '',
            'port' => '',
            'scheme' => '',
        ];

        if ($driver === 'pusher') {
            $data['key'] = trim((string) Setting::get_value('pusher_app_key'));
            $data['cluster'] = trim((string) Setting::get_value('pusher_app_cluster'));
            $data['enabled'] = ($data['key'] !== '' && $data['cluster'] !== '') ? 1 : 0;
        } elseif ($driver === 'reverb') {
            $data['key'] = trim((string) Setting::get_value('reverb_app_key'));
            $data['host'] = trim((string) Setting::get_value('reverb_host'));
            $data['port'] = trim((string) Setting::get_value('reverb_port'));
            $data['scheme'] = trim((string) Setting::get_value('reverb_scheme'));
            $data['enabled'] = ($data['key'] !== '' && $data['host'] !== '') ? 1 : 0;
        }

        return $data;
    }

    /** For seller and delivery boy logins: private channels are signed by /broadcasting/auth (Bearer token). */
    public static function forPartner(): array
    {
        return self::connection() + ['auth_endpoint' => url('broadcasting/auth')];
    }
}
