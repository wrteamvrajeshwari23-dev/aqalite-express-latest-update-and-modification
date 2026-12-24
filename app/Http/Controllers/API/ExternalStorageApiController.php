<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\MediaStorage;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;

class ExternalStorageApiController extends Controller
{
    private const PROVIDERS = ['s3', 'r2', 'spaces', 'minio'];

    public function index()
    {
        return CommonHelper::responseWithData([
            'enabled' => (int) Setting::get_value('external_storage_enabled'),
            'provider' => Setting::get_value('external_storage_provider') ?: 's3',
            'key' => Setting::get_value('external_storage_key'),
            // the secret is never sent back, only whether one is saved
            'has_secret' => Setting::get_value('external_storage_secret') !== '',
            'region' => Setting::get_value('external_storage_region'),
            'bucket' => Setting::get_value('external_storage_bucket'),
            'endpoint' => Setting::get_value('external_storage_endpoint'),
            'url' => Setting::get_value('external_storage_url'),
            'path_style' => (int) Setting::get_value('external_storage_path_style'),
            'synced' => (int) Setting::get_value('external_storage_synced'),
        ]);
    }

    public function test(Request $request)
    {
        $values = $this->validated($request);
        if ($values instanceof \Illuminate\Http\JsonResponse) {
            return $values;
        }
        $error = $this->probe($values);
        return $error === null
            ? CommonHelper::responseSuccess('external_storage_connection_successful')
            : CommonHelper::responseError($error);
    }

    public function save(Request $request)
    {
        // "Local (this server)": only switch external storage off. Saved bucket settings are kept as they are,
        // so they are not required here and the admin can switch back without retyping them.
        if ((int) $request->input('enabled') !== 1) {
            Setting::set_value('external_storage_enabled', 0);
            MediaStorage::forgetCache();
            return CommonHelper::responseSuccess('external_storage_saved_successfully');
        }

        $values = $this->validated($request);
        if ($values instanceof \Illuminate\Http\JsonResponse) {
            return $values;
        }
        $enabled = (int) $request->input('enabled') === 1;

        // Never switch on a bucket that cannot be written to: every upload would then fail.
        if ($enabled) {
            $error = $this->probe($values);
            if ($error !== null) {
                return CommonHelper::responseError($error);
            }
        }

        $wasEnabled = MediaStorage::enabled();
        $changed = false;
        foreach (['key', 'region', 'bucket', 'endpoint', 'url'] as $field) {
            $changed = $changed || Setting::get_value('external_storage_' . $field) !== (string) $values[$field];
        }
        $changed = $changed || (int) Setting::get_value('external_storage_path_style') !== (int) $values['path_style'];

        Setting::set_value('external_storage_provider', $values['provider']);
        foreach (['key', 'region', 'bucket', 'endpoint', 'url'] as $field) {
            Setting::set_value('external_storage_' . $field, (string) $values[$field]);
        }
        Setting::set_value('external_storage_path_style', (int) $values['path_style']);
        if ($request->filled('secret')) {
            Setting::set_value('external_storage_secret', Crypt::encryptString($request->input('secret')));
            $changed = true;
        }
        Setting::set_value('external_storage_enabled', $enabled ? 1 : 0);

        // Different bucket, or just switched on: local files are not known to be in the bucket until synced again.
        if ($changed || ($enabled && !$wasEnabled)) {
            Setting::set_value('external_storage_synced', 0);
        }
        MediaStorage::forgetCache();

        return CommonHelper::responseSuccess('external_storage_saved_successfully');
    }

    /** @return array|\Illuminate\Http\JsonResponse */
    private function validated(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'provider' => 'required|in:' . implode(',', self::PROVIDERS),
            'key' => 'required|string|max:255',
            'secret' => 'nullable|string|max:512',
            'bucket' => 'required|string|max:255',
            'region' => 'nullable|string|max:100',
            'endpoint' => 'nullable|url|max:255',
            'url' => 'nullable|url|max:255',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if (!$request->filled('secret') && Setting::get_value('external_storage_secret') === '') {
            return CommonHelper::responseError('external_storage_secret_required');
        }
        if ($request->input('provider') !== 's3' && !$request->filled('endpoint')) {
            return CommonHelper::responseError('external_storage_endpoint_required');
        }
        // The saved secret is used only for the saved connection. Test and save call the endpoint typed in the request, so
        // pointing it at another server while leaving the secret blank would send the saved key's signature there.
        if (!$request->filled('secret')) {
            foreach (['provider' => 'external_storage_provider', 'key' => 'external_storage_key', 'bucket' => 'external_storage_bucket',
                'region' => 'external_storage_region', 'endpoint' => 'external_storage_endpoint'] as $field => $setting) {
                $saved = (string) Setting::get_value($setting);
                if ($field === 'provider' && $saved === '') {
                    $saved = 's3';
                }
                if ((string) $request->input($field, '') !== $saved) {
                    return CommonHelper::responseError('external_storage_secret_required');
                }
            }
        }
        // The endpoint is called from this server: only a public https address (no loopback, private ranges or the cloud
        // metadata address), unless it is the one already saved or private endpoints are allowed in the config.
        $endpoint = trim((string) $request->input('endpoint', ''));
        if ($endpoint !== '' && $endpoint !== (string) Setting::get_value('external_storage_endpoint')
            && !config('filesystems.allow_private_storage_endpoint')) {
            $parts = parse_url($endpoint);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
                return CommonHelper::responseError('external_storage_endpoint_not_allowed');
            }
            $ips = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) ? [trim($host, '[]')] : (gethostbynamel($host) ?: []);
            // IPv6 too: a name with a public A record and a private / loopback AAAA record used to pass.
            if (!filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
                foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) {
                    if (!empty($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
            if (!$ips) {
                return CommonHelper::responseError('external_storage_endpoint_not_allowed');
            }
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return CommonHelper::responseError('external_storage_endpoint_not_allowed');
                }
            }
        }
        return [
            'provider' => $request->input('provider'),
            'key' => $request->input('key'),
            'secret' => $request->filled('secret') ? $request->input('secret') : MediaStorage::decryptedSecret(),
            'bucket' => $request->input('bucket'),
            'region' => (string) $request->input('region', ''),
            'endpoint' => (string) $request->input('endpoint', ''),
            'url' => (string) $request->input('url', ''),
            'path_style' => (int) $request->input('path_style', 0),
        ];
    }

    /** Write, check and delete a small file. Returns null on success or an error message. */
    private function probe(array $values): ?string
    {
        try {
            $disk = MediaStorage::buildFrom($values);
            $name = '_connection_test_' . bin2hex(random_bytes(4)) . '.txt';
            $disk->put($name, 'ok');
            $found = $disk->exists($name);
            $disk->delete($name);
            return $found ? null : 'external_storage_connection_failed';
        } catch (\Throwable $e) {
            \Log::warning('External storage test failed: ' . $e->getMessage());
            // provider error text (bad key, missing bucket ...) is useful to the admin and holds no secrets
            $detail = preg_replace('/\s+/', ' ', $e->getMessage());
            $detail = preg_replace('/ for https?:\/\/\S+\s*$/', '', $detail); // drop the repeated URL
            return 'Connection failed: ' . \Illuminate\Support\Str::limit(trim($detail), 400);
        }
    }
}
