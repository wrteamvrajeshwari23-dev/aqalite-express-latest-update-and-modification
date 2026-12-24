<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Ai\AiSettings;
use Illuminate\Http\Request;

/** Settings > Chat: which chats are on, how long order chats stay open, images, AI suggestions. */
class ChatSettingsApiController extends Controller
{
    private const SWITCHES = ['chat_enabled', 'chat_customer_seller', 'chat_customer_delivery_boy', 'chat_seller_delivery_boy', 'chat_attachments', 'chat_ai_enabled'];

    public function index()
    {
        $data = [];
        foreach (self::SWITCHES as $key) {
            $data[$key] = (string) Setting::get_value($key) === '1';
        }
        $data['chat_order_days_after_delivery'] = (int) (Setting::get_value('chat_order_days_after_delivery') ?: 7);
        $data['chat_contact_visibility'] = \App\Services\ChatService::contactVisibility();
        $data['ai_key_configured'] = AiSettings::enabled();
        $data['realtime_driver'] = in_array(config('broadcasting.default'), ['pusher', 'reverb'], true) ? config('broadcasting.default') : '';
        return CommonHelper::responseWithData($data);
    }

    public function save(Request $request)
    {
        $days = (int) $request->input('chat_order_days_after_delivery', 7);
        if ($days < 0 || $days > 90) {
            return CommonHelper::responseError('chat_days_between_0_and_90');
        }
        $values = ['chat_order_days_after_delivery' => (string) $days];
        foreach (self::SWITCHES as $key) {
            $values[$key] = filter_var($request->input($key), FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }
        // Contact details in chat, per viewer: email / mobile = full | masked | hidden.
        $visibility = \App\Services\ChatService::CONTACT_DEFAULTS;
        $posted = (array) $request->input('chat_contact_visibility', []);
        foreach ($visibility as $viewer => $fields) {
            foreach ($fields as $field => $mode) {
                $v = $posted[$viewer][$field] ?? null;
                if ($v !== null && !in_array($v, \App\Services\ChatService::CONTACT_MODES, true)) {
                    return CommonHelper::responseError('invalid_value');
                }
                $visibility[$viewer][$field] = $v ?? \App\Services\ChatService::contactVisibility()[$viewer][$field];
            }
        }
        $values['chat_contact_visibility'] = json_encode($visibility);
        foreach ($values as $variable => $value) {
            $setting = Setting::firstOrNew(['variable' => $variable]);
            $setting->value = $value;
            $setting->save();
        }
        return CommonHelper::responseSuccess('chat_settings_saved_successfully');
    }
}
