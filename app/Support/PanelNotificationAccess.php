<?php

namespace App\Support;

use App\Models\PanelNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which panel notifications a login reads, and its read state.
 *
 * Notifications are stored once, on the login they were sent to (Admin::notifications() is the normal relation, so
 * Laravel's database channel never writes copies). A seller user (Admin::isSellerUser()) has none of its own: it reads
 * its seller's (Admin::notificationOwnerId()), limited by its role:
 *  - return types (RETURN_TYPES)               return_request_list
 *  - withdrawal types (type contains "withdraw") seller_withdrawal_list
 *  - other types with an order_id              order_list, or self_pickup_order_list for a self-pickup order
 *  - everything else (commission, registration...) always visible.
 * Its read state is its own (panel_notification_reads, migration step 33): marking read never changes the seller's
 * read_at, and notifications from before the user was created count as read (a new user does not start with a full badge).
 * Every other login: its own rows, read_at as stored (unchanged behaviour).
 */
class PanelNotificationAccess
{
    public const RETURN_TYPES = ['return_request_new', 'return_request_sent', 'return_request_status'];

    private const TABLE = 'panel_notifications';

    private static function sellerUser($user): bool
    {
        return $user && method_exists($user, 'isSellerUser') && $user->isSellerUser();
    }

    /** The seller whose notifications $user reads (a seller or one of its seller users), or 0 for anyone else. */
    private static function sellerIdOf($user): int
    {
        if (self::sellerUser($user)) {
            return (int) ($user->seller_id ?? 0);
        }
        if ((int) ($user->role_id ?? 0) !== 3) {
            return 0;
        }
        return (int) (\App\Models\Seller::withoutGlobalScopes()->where('admin_id', $user->id)->value('id') ?? 0);
    }

    /** True once step 33 added panel_notification_reads (cached per process). */
    public static function readsReady(): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = Schema::hasTable('panel_notification_reads');
            } catch (\Throwable $e) {
                $ready = false;
            }
        }
        return $ready;
    }

    /**
     * The notifications $user reads (no order applied). For a seller user: its seller's, filtered by its permissions,
     * with read_at replaced by its own read state.
     */
    public static function query($user)
    {
        $t = self::TABLE;
        $q = PanelNotification::query()
            ->where($t . '.notifiable_type', \App\Models\Admin::class)
            ->where($t . '.notifiable_id', $user->notificationOwnerId())
            // Only this module's order notifications (others: always), as the panel's module switch expects.
            ->forModule((int) (request()->header('X-Module-Id') ?: 1));
        // Sellers (and their seller users): only orders they still have an item in, matching their order lists.
        $sellerId = self::sellerIdOf($user);
        if ($sellerId) {
            $q->forSellerOrders($sellerId);
        }
        if (!self::sellerUser($user)) {
            return $q;
        }

        self::filterByPermission($q, (array) ($user->allPermissions ?? []));

        if (self::readsReady()) {
            $q->leftJoin('panel_notification_reads as pnr', function ($join) use ($user, $t) {
                $join->on('pnr.notification_id', '=', $t . '.id')->where('pnr.admin_id', '=', (int) $user->id);
            });
        }
        [$readAt, $bindings] = self::readAtSql($user);
        return $q->select([$t . '.id', $t . '.type', $t . '.notifiable_type', $t . '.notifiable_id', $t . '.data',
            $t . '.created_at', $t . '.updated_at'])
            ->selectRaw($readAt . ' as read_at', $bindings);
    }

    /**
     * A seller user's read_at: its own read row, else the notification's time when it is older than the user (counts as
     * read). [sql, bindings]; needs the join made in query().
     */
    private static function readAtSql($user): array
    {
        $t = self::TABLE;
        $own = self::readsReady() ? 'pnr.read_at' : 'NULL';
        if (!$user->created_at) {
            return [$own, []];
        }
        return ["COALESCE($own, CASE WHEN $t.created_at < ? THEN $t.created_at END)", [$user->created_at->toDateTimeString()]];
    }

    /** Limit $q to the notification types the permissions $held cover (see the class comment). */
    private static function filterByPermission($q, array $held): void
    {
        $t = self::TABLE;
        $type = "(CASE WHEN JSON_VALID($t.data) THEN JSON_UNQUOTE(JSON_EXTRACT($t.data, '$.type')) END)";
        $orderId = "(CASE WHEN JSON_VALID($t.data) THEN JSON_UNQUOTE(JSON_EXTRACT($t.data, '$.order_id')) END)";
        $hasOrder = "($orderId IS NOT NULL AND $orderId NOT IN ('', 'null'))";
        $returns = "'" . implode("','", self::RETURN_TYPES) . "'";
        $isReturn = "COALESCE($type, '') IN ($returns)";
        $isWithdraw = "COALESCE($type, '') LIKE '%withdraw%'";
        $isPickup = "EXISTS (SELECT 1 FROM orders o WHERE o.id = $orderId AND o.order_type = 'selfpickup')";

        $allowed = ["(NOT $isReturn AND NOT $isWithdraw AND NOT $hasOrder)"];
        if (in_array('return_request_list', $held, true)) {
            $allowed[] = "($isReturn)";
        }
        if (in_array('seller_withdrawal_list', $held, true)) {
            $allowed[] = "($isWithdraw AND NOT $isReturn)";
        }
        $isOrder = "(NOT $isReturn AND NOT $isWithdraw AND $hasOrder)";
        if (in_array('order_list', $held, true)) {
            $allowed[] = "($isOrder AND NOT $isPickup)";
        }
        if (in_array('self_pickup_order_list', $held, true)) {
            $allowed[] = "($isOrder AND $isPickup)";
        }
        $q->whereRaw('(' . implode(' OR ', $allowed) . ')');
    }

    /** Only the unread ones of query(). */
    public static function unread($q, $user)
    {
        if (!self::sellerUser($user)) {
            return $q->whereNull(self::TABLE . '.read_at');
        }
        [$readAt, $bindings] = self::readAtSql($user);
        return $q->whereRaw($readAt . ' IS NULL', $bindings);
    }

    public static function unreadCount($user): int
    {
        return self::unread(self::query($user), $user)->count(self::TABLE . '.id');
    }

    /**
     * Mark read: one notification ($id) or all of them. Owners and other logins: their own rows' read_at (as before).
     * Seller users: a read row for themselves only, and only for notifications they can see.
     */
    public static function markRead($user, $id = null): void
    {
        if (!self::sellerUser($user)) {
            $user->unreadNotifications
                ->when($id, fn ($rows) => $rows->where('id', $id))
                ->markAsRead();
            return;
        }
        if (!self::readsReady()) {
            return;
        }
        $q = self::unread(self::query($user), $user);
        if ($id) {
            $q->where(self::TABLE . '.id', $id);
        }
        $now = now();
        $q->reorder()->pluck(self::TABLE . '.id')->chunk(500)->each(function ($ids) use ($user, $now) {
            DB::table('panel_notification_reads')->insertOrIgnore($ids->map(fn ($nid) => [
                'notification_id' => $nid, 'admin_id' => (int) $user->id, 'read_at' => $now,
            ])->all());
        });
    }
}
