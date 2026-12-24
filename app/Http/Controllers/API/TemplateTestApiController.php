<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\FirebaseHelper;
use App\Helpers\TwilioHelper;
use App\Http\Controllers\Controller;
use App\Models\AdminToken;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SmsTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * "Send test to me" for SMS templates and push-notification templates (email has its own test
 * mail in Store Settings). The template text is sent with its placeholders filled with sample
 * values. Admins only. Never throws: every problem comes back as a readable status-0 message.
 */
class TemplateTestApiController extends Controller
{
    private function isAdmin(): bool
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        return !in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true);
    }

    /**
     * Fill every placeholder style used by the templates with a sample value:
     * {{order_id}}, {order.id}, [Customer Name].
     */
    private function fillSamples(string $text): string
    {
        $sample = function (string $key): string {
            $k = strtolower(trim($key));
            $appName = (string) (Setting::get_value('app_name') ?: 'eMarket');
            if (str_contains($k, 'app') || str_contains($k, 'store_name') || str_contains($k, 'company')) return $appName;
            if (str_contains($k, 'otp') || str_contains($k, 'code')) return '123456';
            if (str_contains($k, 'status')) return 'Delivered';
            if (preg_match('/amount|total|price|balance|charge/', $k)) return '100.00';
            if (str_contains($k, 'date') || str_contains($k, 'time')) return date('d M Y');
            if (str_contains($k, 'id') || str_contains($k, 'number') || str_contains($k, 'no')) return '1001';
            if (str_contains($k, 'name') || str_contains($k, 'customer') || str_contains($k, 'user')) return 'Test Customer';
            return 'Sample';
        };
        $text = preg_replace_callback('/\{\{\s*([^}]+?)\s*\}\}/', fn ($m) => $sample($m[1]), $text);
        $text = preg_replace_callback('/\{\s*([A-Za-z0-9_.\- ]+?)\s*\}/', fn ($m) => $sample($m[1]), $text);
        $text = preg_replace_callback('/\[\s*([A-Za-z0-9_.\- ]+?)\s*\]/', fn ($m) => $sample($m[1]), $text);
        return $text;
    }

    /** POST sms_templates/send_test {id, phone, message?} */
    public function sms(Request $request)
    {
        if (!$this->isAdmin()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $phone = preg_replace('/[^\d+]/', '', (string) $request->input('phone'));
        if ($phone === '' || strlen(ltrim($phone, '+')) < 7) {
            return CommonHelper::responseError('enter_the_phone_number_with_country_code_e_g_919876543210');
        }
        if ($phone[0] !== '+') {
            $phone = '+' . $phone;
        }

        $message = trim((string) $request->input('message', ''));
        if ($message === '') {
            $template = SmsTemplate::find((int) $request->input('id'));
            if (!$template) {
                return CommonHelper::responseError('sms_template_not_found');
            }
            $message = (string) $template->message;
        }
        if ($message === '') {
            return CommonHelper::responseError('this_template_has_no_message_text');
        }

        if (!\App\Helpers\SmsHelper::enabled()) {
            return CommonHelper::responseError('sms_is_not_set_up_yet_turn_on_a_gateway_in_sms_settings');
        }

        $text = '[TEST] ' . $this->fillSamples($message);
        // DLT gateways send the template's variables, not the text: give them the same sample values.
        preg_match_all('/\[[^\]]+\]/', $message, $tokens);
        $values = [];
        foreach (array_unique($tokens[0]) as $token) {
            $values[$token] = $this->fillSamples($token);
        }
        try {
            $sent = \App\Helpers\SmsHelper::send((string) $phone, $text, ['type' => isset($template) ? (string) $template->type : '', 'values' => $values]);
        } catch (\Throwable $e) {
            Log::error('Test SMS failed: ' . $e->getMessage());
            $sent = false;
        }
        if (!$sent) {
            return CommonHelper::responseError('sms_gateway_did_not_accept_the_message_check_the_number_and_sms_settings');
        }
        return CommonHelper::responseWithData(['phone' => $phone, 'message' => $text], 1);
    }

    /** GET notification_templates/test_targets: how many devices this admin has registered. */
    public function pushTargets()
    {
        if (!$this->isAdmin()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $count = AdminToken::where('user_id', auth()->id())->whereNotNull('fcm_token')->where('fcm_token', '!=', '')->count();
        return CommonHelper::responseWithData(['my_devices' => $count]);
    }

    /** POST notification_templates/send_test {type|id, fcm_token?, platform?, title?, message?} */
    public function push(Request $request)
    {
        if (!$this->isAdmin()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        if (!trim((string) Setting::get_value('projectId')) || !is_file(base_path('config/firebase.json'))) {
            return CommonHelper::responseError('push_notifications_are_not_set_up_yet_add_the_firebase_keys_and_service_account');
        }

        $title = trim((string) $request->input('title', ''));
        $message = trim((string) $request->input('message', ''));
        if ($title === '' && $message === '') {
            $template = $request->filled('type')
                ? NotificationTemplate::where('type', $request->input('type'))->first()
                : NotificationTemplate::find((int) $request->input('id'));
            if (!$template) {
                return CommonHelper::responseError('notification_template_not_found');
            }
            $content = CommonHelper::getNotificationTemplateContent($template->type, CommonHelper::getDefaultLanguageId());
            $title = (string) ($content['title'] ?? '');
            $message = (string) ($content['message'] ?? '');
        }
        if ($title === '' && $message === '') {
            return CommonHelper::responseError('this_template_has_no_title_or_message');
        }
        $title = '[TEST] ' . $this->fillSamples($title);
        $message = $this->fillSamples($message);

        // Target: a token typed in the dialog, otherwise every device this admin is logged in on.
        $targets = [];
        $typed = trim((string) $request->input('fcm_token', ''));
        if ($typed !== '') {
            $platform = in_array($request->input('platform'), ['android', 'ios', 'web'], true) ? $request->input('platform') : 'android';
            $targets[] = ['token' => $typed, 'platform' => $platform];
        } else {
            foreach (AdminToken::where('user_id', auth()->id())->get(['fcm_token', 'platform']) as $row) {
                $t = trim((string) $row->fcm_token);
                if ($t !== '' && !in_array(strtolower($t), ['null', 'undefined'], true)) {
                    $targets[$t] = ['token' => $t, 'platform' => $row->platform ?: 'android'];
                }
            }
            $targets = array_values($targets);
        }
        if (!$targets) {
            return CommonHelper::responseError('no_device_to_send_to_allow_notifications_for_this_panel_in_your_browser_or_log_i');
        }

        $logo = Setting::get_value('logo');
        $icon = $logo ? url('/storage') . '/' . $logo : asset('images/favicon.png');
        $fcmMsg = [
            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
            'title' => $title,
            'message' => $message,
            'body' => $message,
            'type' => 'default',
            'id' => '',
            'sound_type' => '',
            'icon' => (string) $icon,
            'sound' => 'default',
            'type_slug' => '',
            'module_id' => '',
        ];
        $notification = ['title' => $title, 'body' => $message];

        $sent = 0;
        $errors = [];
        foreach ($targets as $target) {
            try {
                $res = FirebaseHelper::send($target['platform'], $target['token'], $fcmMsg, $notification);
                if (is_array($res) && isset($res['name'])) {
                    $sent++;
                } else {
                    $errors[] = is_array($res) && isset($res['error']['message']) ? $res['error']['message'] : 'not accepted by Firebase';
                }
            } catch (\Throwable $e) {
                Log::error('Test push failed: ' . $e->getMessage());
                $errors[] = $e->getMessage();
            }
        }
        if ($sent === 0) {
            return CommonHelper::responseError(__('firebase_did_not_deliver_the_test_error', ['error' => $errors[0] ?? 'unknown error']));
        }
        return CommonHelper::responseWithData(['sent' => $sent, 'devices' => count($targets), 'title' => $title, 'message' => $message], $sent);
    }
}
