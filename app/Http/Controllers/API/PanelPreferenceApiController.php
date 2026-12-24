<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Per-login panel preferences (admin_preferences): list columns and filters, saved views, dashboard layout. The panel
 * keeps a copy in localStorage for instant loading and syncs it here, so the choices follow the login to other devices.
 * Every login reads and writes only its own rows.
 */
class PanelPreferenceApiController extends Controller
{
    private const KEY_RULE = '/^[a-z0-9_:.\-]{1,120}$/';
    private const MAX_BYTES = 20000;   // one value
    private const MAX_KEYS = 300;      // per login

    /** GET panel_prefs?keys[]=a&keys[]=b (no keys = every key of the login). */
    public function list(Request $request)
    {
        $keys = array_values(array_filter((array) $request->input('keys', []), fn ($k) => is_string($k) && preg_match(self::KEY_RULE, $k)));
        $rows = DB::table('admin_preferences')->where('admin_id', auth()->id())
            ->when($keys, fn ($q) => $q->whereIn('key', $keys))
            ->limit(self::MAX_KEYS)->pluck('value', 'key');
        return CommonHelper::responseWithData($rows->map(fn ($v) => json_decode($v, true)));
    }

    /** POST panel_prefs {key, value}; value null removes the key. */
    public function save(Request $request)
    {
        $key = (string) $request->input('key', '');
        if (!preg_match(self::KEY_RULE, $key)) {
            return CommonHelper::responseError('Invalid preference key.');
        }
        $adminId = (int) auth()->id();
        $value = $request->input('value');
        if ($value === null) {
            DB::table('admin_preferences')->where('admin_id', $adminId)->where('key', $key)->delete();
            return CommonHelper::responseSuccess('saved');
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return CommonHelper::responseError('Preference value is too large.');
        }
        $exists = DB::table('admin_preferences')->where('admin_id', $adminId)->where('key', $key)->exists();
        if (!$exists && DB::table('admin_preferences')->where('admin_id', $adminId)->count() >= self::MAX_KEYS) {
            return CommonHelper::responseError('Too many saved preferences.');
        }
        DB::table('admin_preferences')->updateOrInsert(
            ['admin_id' => $adminId, 'key' => $key],
            ['value' => $json, 'updated_at' => now()] + ($exists ? [] : ['created_at' => now()])
        );
        return CommonHelper::responseSuccess('saved');
    }
}
