<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Role;
use App\Support\AdminZones;
use App\Support\PanelUser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Order view: internal staff notes and the status / change history (admin panel and seller panel).
 *
 * Notes (table order_staff_notes) are never shown to customers.
 *  - Admin notes: panel 'admin'. Admin staff with order_list read them, order_update writes them. Sellers never see them.
 *  - Seller notes: panel 'seller' + seller_id. A seller (owner or seller user) reads / writes only its own store's notes,
 *    only for orders that hold its items. Admin staff read them (read-only, labelled with the store name).
 *  - Only the author deletes a note (the main Super Admin may delete any note from the admin panel).
 *
 * History: order_statuses rows (order level and item level) merged with the activity log rows of the order (module
 * "orders", record_id = order id, label "Order #id"; status writes are skipped there because order_statuses has them).
 * A seller sees the order-level statuses, the statuses of its own items and its own store's activity rows.
 */
class OrderStaffNoteApiController extends Controller
{
    private const NOTE_MAX = 2000;
    private const HISTORY_LIMIT = 100;

    /* ---------------------------------------------------------------- admin panel */

    public function adminList(Request $request)
    {
        if (!PanelUser::isAdminStaff() || !PanelUser::can('order_list')) {
            return CommonHelper::responseError('You are not allowed to view order notes.');
        }
        $order = $this->visibleOrder($request->input('order_id'));
        if (!$order) {
            return CommonHelper::responseError('Order not found.');
        }
        $rows = DB::table('order_staff_notes')->where('order_id', $order->id)
            ->select('id', 'panel', 'seller_id', 'admin_id', 'author_name', 'note', 'created_at')
            ->orderByDesc('id')->limit(200)->get();
        $stores = DB::table('sellers')->whereIn('id', $rows->pluck('seller_id')->filter()->unique()->values())
            ->pluck('store_name', 'id');
        $me = (int) auth()->id();
        $main = AdminZones::isMainSuperAdmin(auth()->user());
        return CommonHelper::responseWithData($rows->map(function ($r) use ($stores, $me, $main) {
            $own = $r->panel === 'admin' && (int) $r->admin_id === $me;
            return $this->noteRow($r, $own || $main, $r->panel === 'seller' ? ($stores[$r->seller_id] ?? null) : null);
        })->values());
    }

    public function adminSave(Request $request)
    {
        if (!PanelUser::isAdminStaff() || !PanelUser::can('order_update')) {
            return CommonHelper::responseError('You are not allowed to add order notes.');
        }
        [$note, $error] = $this->cleanNote($request->input('note'));
        if ($error !== null) {
            return CommonHelper::responseError($error);
        }
        $order = $this->visibleOrder($request->input('order_id'));
        if (!$order) {
            return CommonHelper::responseError('Order not found.');
        }
        return $this->insertNote($order->id, 'admin', null, $note);
    }

    public function adminDelete(Request $request)
    {
        if (!PanelUser::isAdminStaff() || !PanelUser::can('order_update')) {
            return CommonHelper::responseError('You are not allowed to delete order notes.');
        }
        $row = DB::table('order_staff_notes')->where('id', (int) $request->input('id'))->first();
        if (!$row || !$this->visibleOrder($row->order_id)) {
            return CommonHelper::responseError('Note not found.');
        }
        $own = $row->panel === 'admin' && (int) $row->admin_id === (int) auth()->id();
        if (!$own && !AdminZones::isMainSuperAdmin(auth()->user())) {
            return CommonHelper::responseError('Only the author can delete this note.');
        }
        DB::table('order_staff_notes')->where('id', $row->id)->delete();
        return CommonHelper::responseSuccess('Note deleted.');
    }

    public function adminHistory(Request $request)
    {
        if (!PanelUser::isAdminStaff() || !PanelUser::can('order_list')) {
            return CommonHelper::responseError('You are not allowed to view the order history.');
        }
        $order = $this->visibleOrder($request->input('order_id'));
        if (!$order) {
            return CommonHelper::responseError('Order not found.');
        }
        return CommonHelper::responseWithData($this->history($order, null));
    }

    /* ---------------------------------------------------------------- seller panel */

    public function sellerList(Request $request)
    {
        $sellerId = $this->sellerFor('order_list');
        if (!$sellerId) {
            return CommonHelper::responseError('You are not allowed to view order notes.');
        }
        $order = $this->visibleOrder($request->input('order_id'), $sellerId);
        if (!$order) {
            return CommonHelper::responseError('Order not found.');
        }
        $me = (int) auth()->id();
        $rows = DB::table('order_staff_notes')->where('order_id', $order->id)
            ->where('panel', 'seller')->where('seller_id', $sellerId)
            ->select('id', 'panel', 'seller_id', 'admin_id', 'author_name', 'note', 'created_at')
            ->orderByDesc('id')->limit(200)->get();
        return CommonHelper::responseWithData($rows->map(fn ($r) => $this->noteRow($r, (int) $r->admin_id === $me, null))->values());
    }

    public function sellerSave(Request $request)
    {
        $sellerId = $this->sellerFor('order_update');
        if (!$sellerId) {
            return CommonHelper::responseError('You are not allowed to add order notes.');
        }
        [$note, $error] = $this->cleanNote($request->input('note'));
        if ($error !== null) {
            return CommonHelper::responseError($error);
        }
        $order = $this->visibleOrder($request->input('order_id'), $sellerId);
        if (!$order) {
            return CommonHelper::responseError('Order not found.');
        }
        return $this->insertNote($order->id, 'seller', $sellerId, $note);
    }

    public function sellerDelete(Request $request)
    {
        $sellerId = $this->sellerFor('order_update');
        if (!$sellerId) {
            return CommonHelper::responseError('You are not allowed to delete order notes.');
        }
        $row = DB::table('order_staff_notes')->where('id', (int) $request->input('id'))
            ->where('panel', 'seller')->where('seller_id', $sellerId)->first();
        if (!$row) {
            return CommonHelper::responseError('Note not found.');
        }
        if ((int) $row->admin_id !== (int) auth()->id()) {
            return CommonHelper::responseError('Only the author can delete this note.');
        }
        DB::table('order_staff_notes')->where('id', $row->id)->delete();
        return CommonHelper::responseSuccess('Note deleted.');
    }

    public function sellerHistory(Request $request)
    {
        $sellerId = $this->sellerFor('order_list');
        if (!$sellerId) {
            return CommonHelper::responseError('You are not allowed to view the order history.');
        }
        $order = $this->visibleOrder($request->input('order_id'), $sellerId);
        if (!$order) {
            return CommonHelper::responseError('Order not found.');
        }
        return CommonHelper::responseWithData($this->history($order, $sellerId));
    }

    /* ---------------------------------------------------------------- helpers */

    /** The store id of a seller login that holds the permission, else null. */
    private function sellerFor(string $permission): ?int
    {
        $sellerId = PanelUser::sellerId();
        return $sellerId && PanelUser::can($permission) ? $sellerId : null;
    }

    /**
     * The order when this login may see it: loaded through the Order model (zone scope stays on; the active module is
     * not a limit here, like the order view). A seller additionally needs one of its items in the order.
     */
    private function visibleOrder($orderId, ?int $sellerId = null): ?Order
    {
        $orderId = (int) $orderId;
        if ($orderId <= 0) {
            return null;
        }
        $order = Order::withoutGlobalScope('module')->select('id', 'user_id', 'created_at')->find($orderId);
        if (!$order) {
            return null;
        }
        if ($sellerId !== null
            && !DB::table('order_items')->where('order_id', $orderId)->where('seller_id', $sellerId)->exists()) {
            return null;
        }
        return $order;
    }

    /** [trimmed note, error message or null]. */
    private function cleanNote($note): array
    {
        $note = is_string($note) ? trim($note) : '';
        if ($note === '') {
            return [$note, 'Please write a note.'];
        }
        if (mb_strlen($note) > self::NOTE_MAX) {
            return [$note, 'The note may have at most ' . self::NOTE_MAX . ' characters.'];
        }
        return [$note, null];
    }

    private function insertNote(int $orderId, string $panel, ?int $sellerId, string $note)
    {
        $user = auth()->user();
        $now = now();
        $row = (object) [
            'order_id' => $orderId,
            'panel' => $panel,
            'seller_id' => $sellerId,
            'admin_id' => (int) $user->id,
            'author_name' => mb_substr((string) ($user->username ?: ($user->email ?? 'Staff')), 0, 191),
            'note' => $note,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $row->id = DB::table('order_staff_notes')->insertGetId((array) $row);
        return CommonHelper::responseSuccessWithData('Note added.', $this->noteRow($row, true, null));
    }

    private function noteRow($r, bool $canDelete, ?string $storeName): array
    {
        $at = $r->created_at ? Carbon::parse($r->created_at) : null;
        return [
            'id' => (int) $r->id,
            'panel' => $r->panel,
            'author_name' => $r->author_name ?: 'Staff',
            'store_name' => $storeName,
            'note' => $r->note,
            'created_at' => $at ? $at->toIso8601String() : null,
            'created_at_text' => $at ? CommonHelper::formatDateTime($at) : '',
            'can_delete' => $canDelete,
        ];
    }

    /** Merged timeline (newest first, at most HISTORY_LIMIT rows). $sellerId limits it to what that seller may see. */
    private function history(Order $order, ?int $sellerId): array
    {
        $items = DB::table('order_items')->where('order_id', $order->id)
            ->when($sellerId !== null, fn ($q) => $q->where('seller_id', $sellerId))
            ->pluck('product_name', 'id');

        $statuses = DB::table('order_statuses')->where('order_id', $order->id)
            ->when($sellerId !== null, function ($q) use ($items) {
                $q->where(fn ($w) => $w->where('order_item_id', 0)->orWhereIn('order_item_id', $items->keys()));
            })
            ->select('id', 'order_item_id', 'status', 'created_by', 'user_type', 'created_at')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::HISTORY_LIMIT)->get();

        $names = $this->resolveActors($statuses, (int) $order->user_id);
        $events = [];
        foreach ($statuses as $s) {
            $actor = $names[$this->actorKey($s, (int) $order->user_id)] ?? ['name' => '', 'role' => ''];
            $itemId = (int) $s->order_item_id;
            $events[] = [
                'key' => 's' . $s->id,
                'type' => 'status',
                'status' => (int) $s->status,
                'level' => $itemId > 0 ? 'item' : 'order',
                'item_name' => $itemId > 0 ? ($items[$itemId] ?? null) : null,
                'by_name' => $actor['name'],
                'by_role' => $actor['role'],
                'title' => null,
                'detail' => null,
                'at' => $s->created_at,
            ];
        }

        // Activity log rows of this order (status writes skipped: order_statuses already has them).
        $logs = DB::table('activity_logs')
            ->where('created_at', '>=', $order->created_at ?: '1970-01-01')
            ->where('module', 'orders')->where('record_id', (string) $order->id)
            ->where('record_label', 'Order #' . $order->id)
            ->where('path', 'not like', '%status%')
            ->when($sellerId !== null, fn ($q) => $q->where('panel', 'seller')->where('seller_id', $sellerId))
            ->select('id', 'user_name', 'role_name', 'action', 'path', 'changes', 'created_at')
            ->orderByDesc('created_at')->limit(self::HISTORY_LIMIT)->get();
        foreach ($logs as $l) {
            $events[] = [
                'key' => 'a' . $l->id,
                'type' => 'activity',
                'status' => null,
                'level' => 'order',
                'item_name' => null,
                'by_name' => (string) $l->user_name,
                'by_role' => (string) $l->role_name,
                'title' => $this->activityTitle($l),
                'detail' => $this->activityFields($l->changes),
                'at' => $l->created_at,
            ];
        }

        usort($events, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
        $events = array_slice($events, 0, self::HISTORY_LIMIT);
        foreach ($events as &$e) {
            $at = $e['at'] ? Carbon::parse($e['at']) : null;
            $e['at'] = $at ? $at->toIso8601String() : null;
            $e['at_text'] = $at ? CommonHelper::formatDateTime($at) : '';
        }
        return $events;
    }

    /**
     * order_statuses.user_type: 0 = system, 2 = customer (created_by = users.id), any other value = the role_id of the
     * panel login (created_by = admins.id). Role 2 (Admin) shares the value 2 with customers: a "2" row whose
     * created_by is not the order's customer is read as a panel login.
     */
    private function actorKey($s, int $customerId): string
    {
        $type = (int) $s->user_type;
        if ($type === OrderStatus::$userTypeScript || (int) $s->created_by <= 0) {
            return 'system';
        }
        if ($type === OrderStatus::$userTypeUser && (int) $s->created_by === $customerId) {
            return 'user:' . (int) $s->created_by;
        }
        return 'admin:' . (int) $s->created_by;
    }

    /** Readable name + role for every actor of the rows, a few bulk queries. */
    private function resolveActors($statuses, int $customerId): array
    {
        $userIds = [];
        $adminIds = [];
        foreach ($statuses as $s) {
            [$kind, $id] = array_pad(explode(':', $this->actorKey($s, $customerId)), 2, null);
            if ($kind === 'user') {
                $userIds[(int) $id] = true;
            } elseif ($kind === 'admin') {
                $adminIds[(int) $id] = true;
            }
        }
        $out = ['system' => ['name' => 'System', 'role' => 'Automatic']];
        if ($userIds) {
            foreach (DB::table('users')->whereIn('id', array_keys($userIds))->pluck('name', 'id') as $id => $name) {
                $out['user:' . $id] = ['name' => (string) $name, 'role' => 'Customer'];
            }
            foreach (array_keys($userIds) as $id) {
                $out['user:' . $id] = $out['user:' . $id] ?? ['name' => 'Customer', 'role' => 'Customer'];
            }
        }
        if ($adminIds) {
            $admins = DB::table('admins')->whereIn('id', array_keys($adminIds))->get(['id', 'username', 'role_id', 'seller_id']);
            $roleNames = DB::table('roles')->whereIn('id', $admins->pluck('role_id')->unique()->values())->pluck('name', 'id');
            $ownerStores = DB::table('sellers')->whereIn('admin_id', $admins->pluck('id'))->pluck('store_name', 'admin_id');
            $staffStores = DB::table('sellers')->whereIn('id', $admins->pluck('seller_id')->filter()->unique()->values())->pluck('store_name', 'id');
            $riders = DB::table('delivery_boys')->whereIn('admin_id', $admins->where('role_id', Role::$roleDeliveryBoy)->pluck('id'))->pluck('name', 'admin_id');
            foreach ($admins as $a) {
                if (!empty($a->seller_id)) {
                    $role = 'Seller staff' . (isset($staffStores[$a->seller_id]) ? ' · ' . $staffStores[$a->seller_id] : '');
                    $name = $a->username;
                } elseif ((int) $a->role_id === Role::$roleSeller) {
                    $role = 'Seller';
                    $name = $ownerStores[$a->id] ?? $a->username;
                } elseif ((int) $a->role_id === Role::$roleDeliveryBoy) {
                    $role = 'Delivery boy';
                    $name = $riders[$a->id] ?? $a->username;
                } else {
                    $role = (string) ($roleNames[$a->role_id] ?? 'Admin');
                    $name = $a->username;
                }
                $out['admin:' . $a->id] = ['name' => (string) $name, 'role' => $role];
            }
            foreach (array_keys($adminIds) as $id) {
                $out['admin:' . $id] = $out['admin:' . $id] ?? ['name' => 'Deleted user', 'role' => ''];
            }
        }
        return $out;
    }

    /** "orders/assign_delivery_boy" -> "Assign delivery boy"; delete -> "Order deleted". */
    private function activityTitle($l): string
    {
        $tail = preg_replace('#^(seller/)?orders/?#', '', (string) $l->path);
        $tail = trim(str_replace(['/', '_', '-'], ' ', (string) $tail));
        if ($tail === '') {
            return $l->action === 'delete' ? 'Order deleted' : 'Order ' . $l->action . 'd';
        }
        return ucfirst(strtolower($tail));
    }

    /** Changed fields of the Order row in the log ("delivery boy id, courier name"), or null. */
    private function activityFields($changes): ?string
    {
        $list = is_string($changes) ? json_decode($changes, true) : null;
        if (!is_array($list)) {
            return null;
        }
        $fields = [];
        foreach ($list as $c) {
            if (($c['model'] ?? null) === 'Order' && is_array($c['fields'] ?? null)) {
                foreach (array_keys($c['fields']) as $f) {
                    if (!in_array($f, ['updated_at', 'delivery_boy_bonus_details'], true)) {
                        $fields[] = str_replace('_', ' ', $f);
                    }
                }
            }
        }
        return $fields ? implode(', ', array_slice(array_unique($fields), 0, 6)) : null;
    }
}
