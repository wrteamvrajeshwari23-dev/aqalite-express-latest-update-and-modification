<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Cash register sessions of the POS (pos_registers): the totals of a session and closing the open sessions of a login.
 *
 * An open register's figures are worked out from its sales, refunds and cash in / out. A closed register reports the
 * expected / counted cash and the difference saved when it was closed (never worked out again).
 */
class PosRegisterService
{
    /** Display names of logins: seller user name, else seller name, else the admins username. */
    public static function loginNames(array $adminIds): array
    {
        $adminIds = array_values(array_unique(array_filter(array_map('intval', $adminIds))));
        if (!$adminIds) {
            return [];
        }
        $names = DB::table('admins')->whereIn('id', $adminIds)->pluck('username', 'id')->all();
        foreach (DB::table('sellers')->whereIn('admin_id', $adminIds)->pluck('name', 'admin_id') as $id => $name) {
            $names[$id] = $name;
        }
        foreach (DB::table('seller_users')->whereIn('admin_id', $adminIds)->pluck('name', 'admin_id') as $id => $name) {
            $names[$id] = $name;
        }
        return array_map('strval', $names);
    }

    /** Totals of these register sessions, in the same order: one grouped query per table for all of them. */
    public static function summaries($registers): array
    {
        $registers = collect($registers)->values();
        if ($registers->isEmpty()) {
            return [];
        }
        $ids = $registers->pluck('id')->map(fn ($v) => (int) $v)->all();
        $sales = DB::table('pos_orders')->whereIn('pos_register_id', $ids)
            ->selectRaw('pos_register_id, payment_method, COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as amount')
            ->groupBy('pos_register_id', 'payment_method')->get()->groupBy('pos_register_id');
        $refunds = DB::table('pos_returns')->whereIn('pos_register_id', $ids)
            ->selectRaw('pos_register_id, refund_method, COUNT(*) as returns_count, COALESCE(SUM(refund_amount), 0) as amount')
            ->groupBy('pos_register_id', 'refund_method')->get()->groupBy('pos_register_id');
        $moves = DB::table('pos_cash_movements')->whereIn('pos_register_id', $ids)
            ->selectRaw('pos_register_id, type, COALESCE(SUM(amount), 0) as amount')
            ->groupBy('pos_register_id', 'type')->get()->groupBy('pos_register_id');
        $names = self::loginNames($registers->pluck('admin_id')->merge($registers->pluck('closed_by'))->all());

        return $registers->map(function ($register) use ($sales, $refunds, $moves, $names) {
            $s = collect($sales->get($register->id, []))->keyBy('payment_method');
            $r = collect($refunds->get($register->id, []))->keyBy('refund_method');
            $m = collect($moves->get($register->id, []))->pluck('amount', 'type');

            $opening = (float) $register->opening_cash;
            $cashSales = (float) optional($s->get('cash'))->amount;
            $cashRefunds = (float) optional($r->get('cash'))->amount;
            $cashIn = (float) ($m['in'] ?? 0);
            $cashOut = (float) ($m['out'] ?? 0);
            $closed = $register->closed_at !== null;
            // Closed: the figure saved at closing. Open: worked out now.
            $expected = $closed && $register->expected_cash !== null
                ? round((float) $register->expected_cash, 2)
                : round($opening + $cashSales - $cashRefunds + $cashIn - $cashOut, 2);

            $salesByMethod = [];
            $refundsByMethod = [];
            foreach (['cash', 'card', 'upi'] as $method) {
                $salesByMethod[$method] = round((float) optional($s->get($method))->amount, 2);
                $refundsByMethod[$method] = round((float) optional($r->get($method))->amount, 2);
            }

            return [
                'id' => (int) $register->id,
                'opened_at' => $register->opened_at,
                'opening_cash' => round($opening, 2),
                'opening_note' => $register->opening_note,
                'cash_sales' => round($cashSales, 2),
                'cash_refunds' => round($cashRefunds, 2),
                'cash_in' => round($cashIn, 2),
                'cash_out' => round($cashOut, 2),
                'expected_cash' => $expected,
                'orders_count' => (int) $s->sum('orders'),
                'total_sales' => round((float) $s->sum('amount'), 2),
                'sales_by_method' => $salesByMethod,
                'returns_count' => (int) $r->sum('returns_count'),
                'total_refunds' => round((float) $r->sum('amount'), 2),
                'refunds_by_method' => $refundsByMethod,
                'opened_by' => ['id' => (int) $register->admin_id, 'name' => $names[$register->admin_id] ?? ''],
                'closed_at' => $register->closed_at,
                'closed_by' => $register->closed_by ? ['id' => (int) $register->closed_by, 'name' => $names[$register->closed_by] ?? ''] : null,
                'counted_cash' => $register->counted_cash !== null ? round((float) $register->counted_cash, 2) : null,
                'difference' => $register->difference !== null ? round((float) $register->difference, 2) : null,
                'closing_note' => $register->closing_note,
            ];
        })->all();
    }

    public static function summary(object $register): array
    {
        return self::summaries([$register])[0];
    }

    /** Cash that should be in the drawer of a register session now. */
    public static function expectedCash(object $register): float
    {
        return (float) self::summary($register)['expected_cash'];
    }

    /**
     * Close every open register session of a login (e.g. when the login is disabled or deleted), counted cash =
     * expected cash. Returns how many were closed. Call inside the caller's transaction.
     */
    public static function closeOpenRegistersOf(int $adminId, ?int $byAdminId = null, ?string $note = null): int
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('pos_registers')) {
            return 0;
        }
        $open = DB::table('pos_registers')->where('admin_id', $adminId)->whereNull('closed_at')->orderBy('id')->lockForUpdate()->get();
        foreach ($open as $register) {
            $expected = self::expectedCash($register);
            DB::table('pos_registers')->where('id', $register->id)->update([
                'closed_at' => now(),
                'closed_by' => $byAdminId ?: $adminId,
                'counted_cash' => $expected,
                'expected_cash' => $expected,
                'difference' => 0,
                'closing_note' => $note ?? __('pos_register_closed_login_disabled'),
                'updated_at' => now(),
            ]);
        }
        return $open->count();
    }
}
