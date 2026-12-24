<?php

namespace App\Console\Commands;

use App\Helpers\CommonHelper;
use App\Models\AdminCommissionTransaction;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Seller;
use App\Models\SellerWalletTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time clean-up for data from before return reversals existed. Dry run by default; --apply writes.
 *   1. Returned items that were already paid to the seller get their reversal rows (earning + commission taken back).
 *   2. Items that have a seller credit row but is_credited = 0 get the flag set, so they match their ledger.
 *   3. Pending seller withdrawals larger than the corrected wallet balance are listed for a manual check.
 */
class CommissionCleanup extends Command
{
    protected $signature = 'commission:cleanup {--apply : Write the changes (default is a dry run)}';

    protected $description = 'Post missing return reversals, fix is_credited flags and list withdrawals above the corrected balance';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'APPLY mode: changes will be written.' : 'Dry run: nothing is written. Use --apply to write.');

        $paid = fn () => SellerWalletTransaction::where('type', 'credit')->where('message', 'seller_wallet_order_item_commission');

        // 1. Reversals ---------------------------------------------------------------------------------
        $returned = OrderItem::withoutGlobalScopes()->where('active_status', OrderStatusList::$returned)
            ->whereIn('id', $paid()->pluck('order_item_id'))
            ->whereNotIn('id', SellerWalletTransaction::where('message', 'seller_wallet_order_item_return_reversal')->pluck('order_item_id'))
            ->get();
        $this->line("1. Returned items paid to the seller without a reversal: {$returned->count()}");
        foreach ($returned as $item) {
            $amount = (float) $paid()->where('order_item_id', $item->id)->value('amount');
            $this->line("   item {$item->id} (order {$item->order_id}, seller {$item->seller_id}): take back {$amount}");
            if ($apply) {
                CommonHelper::reverseSellerEarning($item);
            }
        }

        // 2. is_credited flags -------------------------------------------------------------------------
        $unflagged = OrderItem::withoutGlobalScopes()->where('is_credited', 0)->whereIn('id', $paid()->pluck('order_item_id'))->pluck('id');
        $this->line("2. Items with a credit row but is_credited = 0: {$unflagged->count()}" . ($unflagged->isNotEmpty() ? ' (' . $unflagged->implode(', ') . ')' : ''));
        if ($apply && $unflagged->isNotEmpty()) {
            OrderItem::withoutGlobalScopes()->whereIn('id', $unflagged)->update(['is_credited' => 1]);
        }

        // 3. Pending withdrawals vs balance ------------------------------------------------------------
        $this->line('3. Pending seller withdrawals above the wallet balance' . ($apply ? ' (after the changes above)' : ' (before the changes above)') . ':');
        $flagged = 0;
        $pending = DB::table('withdrawal_requests')->where('type', 'seller')->where('status', 0)->get()->groupBy('type_id');
        foreach ($pending as $sellerId => $requests) {
            $balance = (float) Seller::withoutGlobalScopes()->where('id', $sellerId)->value('balance');
            $sum = (float) $requests->sum('amount');
            if ($sum > $balance) {
                $flagged++;
                $this->warn("   seller {$sellerId}: pending {$sum} > balance {$balance} ({$requests->count()} request(s): ids " . $requests->pluck('id')->implode(', ') . ')');
            }
        }
        if (!$flagged) {
            $this->line('   none');
        }

        return self::SUCCESS;
    }
}
