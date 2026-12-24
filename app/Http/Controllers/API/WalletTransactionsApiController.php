<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WalletTransactionsApiController extends Controller
{
    public function index(){
        // The customers are no longer sent with the list (every customer on every request): the Add transaction picker
        // searches them 20 at a time through the customers API when it is opened.
        $walletTransactions = WalletTransaction::select('users.name', 'wallet_transactions.*')
            ->leftJoin('users', 'wallet_transactions.user_id', '=', 'users.id')
            ->orderBy('wallet_transactions.id','DESC');
        // Search over every page: id, customer (name / mobile / email), type, amount, transaction id, message
        $filter = trim((string) request()->input('filter', ''));
        if ($filter !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filter) . '%';
            // The message is stored as a language key ("spin_wheel_reward") and shown translated ("Spin the wheel reward"):
            // search the text the table shows.
            $messageKeys = CommonHelper::translatedMessageKeys('wallet_transactions', 'message', $filter);
            $walletTransactions->where(function ($q) use ($like, $messageKeys) {
                $q->where('wallet_transactions.id', 'like', $like)
                    ->orWhere('wallet_transactions.user_id', 'like', $like)
                    ->orWhere('wallet_transactions.payment_type', 'like', $like)
                    ->when($messageKeys, fn ($w) => $w->orWhereIn('wallet_transactions.message', $messageKeys))
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('users.mobile', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('wallet_transactions.type', 'like', $like)
                    ->orWhere('wallet_transactions.amount', 'like', $like)
                    ->orWhere('wallet_transactions.txn_id', 'like', $like)
                    ->orWhere('wallet_transactions.message', 'like', $like);
                CommonHelper::orWhereDateLike($q, 'wallet_transactions.transaction_date', $like);
                CommonHelper::orWhereDateLike($q, 'wallet_transactions.updated_at', $like);
            });
        }
        $total = null;
        if (request()->has('limit')) {
            $limit = max(1, (int) request()->input('limit'));
            $total = (clone $walletTransactions)->reorder()->count();
            $walletTransactions->forPage(max(1, (int) request()->input('page', 1)), $limit);
        }
        $walletTransactions = $walletTransactions->get();
        foreach ($walletTransactions as $wt) {
            $wt->message = CommonHelper::translateTransactionMessage($wt->message);
        }
        $walletTransactions = $walletTransactions->map(function (WalletTransaction $wt) {
            $row = $wt->toArray();
            $rawUpdatedAt = $wt->getAttributes()['updated_at'] ?? null;
            $rawTransactionDate = $wt->getAttributes()['transaction_date'] ?? null;
            if ($rawUpdatedAt !== null && $rawUpdatedAt !== '') {
                $row['updated_at'] = CommonHelper::formatDateTime($rawUpdatedAt);
                $row['transaction_date'] = CommonHelper::formatDateTime($rawTransactionDate);
            }
            return $row;
        });
        $data = array(
            'walletTransactions' => $walletTransactions
        );
        return CommonHelper::responseWithData($data, $total);
    }
    public function save(Request $request){
        $validator = Validator::make($request->all(),[
            'customer' => 'required',
            'type' => 'required|in:credit,debit',
            // A single manual adjustment is capped, so a slip or a stolen session cannot mint unlimited wallet money.
            'amount' => 'required|numeric|gt:0|max:1000000',
            'message' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $customerId = CommonHelper::entityIdFromInput($request->customer);
        if (!$customerId || !User::where('id', $customerId)->exists()) {
            return CommonHelper::responseError('customer_record_not_found');
        }

        // The customer row is locked while the balance is checked and changed: two adjustments at once must not
        // overwrite each other's balance.
        $error = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $customerId) {
            $customer = User::where('id', $customerId)->lockForUpdate()->first();
            if (!$customer) {
                return 'customer_record_not_found';
            }
            // A debit can not take the wallet below 0.
            if ($request->type == 'debit' && round((float) $request->amount, 2) > round((float) $customer->balance, 2)) {
                return 'you_can_not_enter_amount_greater_than_balance';
            }
            $walletTransactions = new WalletTransaction();
            $walletTransactions->user_id = $customer->id;
            $walletTransactions->type = $request->type;
            $walletTransactions->amount = $request->amount;
            $walletTransactions->txn_id = 'admin';
            $walletTransactions->payment_type = 'admin';
            $walletTransactions->message = $request->message ?? ''; // column is NOT NULL
            $walletTransactions->status = 1;
            $walletTransactions->save();

            $customer->balance = ($request->type == 'debit') ? ($customer->balance - $request->amount) : ($customer->balance + $request->amount);
            $customer->save();

            \Illuminate\Support\Facades\Log::info('Admin wallet adjustment', [
                'by_admin_id' => auth()->id(), 'customer_id' => $customer->id, 'type' => $request->type, 'amount' => $request->amount,
            ]);
            return null;
        });
        if ($error) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccess('wallet_transaction_saved_successfully');
    }
}
