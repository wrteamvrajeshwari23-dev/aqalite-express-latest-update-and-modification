<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Support\NotificationChannels;
use App\Support\PanelUser;
use Illuminate\Http\Request;

/** Settings > Notification Settings: mail / SMS / push on or off per notification event and audience. Admin panel only. */
class NotificationChannelsApiController extends Controller
{
    private function allowed(): bool
    {
        return PanelUser::isAdminStaff() && PanelUser::can('manage_Notification_settings');
    }

    public function list()
    {
        if (!$this->allowed()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return CommonHelper::responseWithData([
            'rows' => NotificationChannels::rows(),
            'table_ready' => NotificationChannels::tableReady(),
        ]);
    }

    /** changes: [{event, audience, channel: mail|sms|push, on: bool}, ...] (not "value": PanelWriteGuard refuses a "value" repeated across rows) */
    public function save(Request $request)
    {
        if (!$this->allowed()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $changes = $request->input('changes');
        if (!is_array($changes) || array_filter($changes, fn ($c) => !is_array($c))) {
            return CommonHelper::responseError('Invalid notification settings.');
        }
        $error = NotificationChannels::save(array_values($changes));
        if ($error !== null) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccessWithData('Notification settings saved.', ['rows' => NotificationChannels::rows()]);
    }
}
