<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
class NotificationPanelApiController extends Controller
{
    public function getNotifications(Request $request)
{
    $limit = (int) $request->input('per_page') > 0 ? min((int) $request->input('per_page'), 1000) : null; // a given value is clamped; none = the whole list
    $page = $request->input('page', 1);
    $offset = ($page - 1) * $limit;

    // Newest first. The id is a UUID, so ordering by it is effectively random - use the time.
    // Each user sees their own notifications, the same list the header bell shows. (Every order
    // creates one notification per admin / seller / delivery boy, so listing everyone's showed
    // the same order several times and let a seller read other sellers' notifications.)
    // Seller users: their seller's, filtered by their permissions, with their own read state; this module's only.
    $notifications = \App\Support\PanelNotificationAccess::query(auth()->user())
        ->orderBy('panel_notifications.created_at', 'DESC')->orderBy('panel_notifications.id', 'DESC');

    // Search runs on the server so it covers every page, not just the 10 rows on screen.
    $search = trim((string) $request->input('search', ''));
    if ($search !== '') {
        $notifications->where('panel_notifications.data', 'like', '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%');
    }

    $total = $notifications->count('panel_notifications.id');

    if ($limit) {
        $notifications = $notifications->limit($limit)->offset($offset);
    }

    $notifications = $notifications->get();

    return CommonHelper::responseWithData($notifications, $total);
}

}
