<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Transaction;

class TransactionsApiController extends Controller
{
    public function index(){
        $transactions = Transaction::select('users.name', 'transactions.*')
            ->leftJoin('users', 'transactions.user_id', '=', 'users.id')
            ->orderBy('transactions.id','DESC');
        // ADMIN-160: the list is paged on the server, so the search runs here over all pages (and the count follows it)
        $search = trim((string) request()->input('search', ''));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $transactions->where(function ($q) use ($like) {
                foreach (['transactions.id', 'users.name', 'transactions.order_id', 'transactions.type', 'transactions.txn_id',
                    'transactions.amount', 'transactions.status', 'transactions.message', 'transactions.transaction_date'] as $col) {
                    $q->orWhere($col, 'like', $like);
                }
            });
        }
        $total = null;
        if (request()->has('limit')) {
            $limit = max(1, (int) request()->input('limit'));
            $total = (clone $transactions)->reorder()->count();
            $transactions->forPage(max(1, (int) request()->input('page', 1)), $limit);
        }
        $transactions = $transactions->get();
        foreach ($transactions as $t) {
            $t->message = CommonHelper::translateTransactionMessage($t->message);
            $t->type = CommonHelper::translateTransactionMessage($t->type);
        }

        $transactionsForResponse = $transactions->map(function (Transaction $t) {
            $row = $t->toArray();
            $rawCreated = $t->getAttributes()['transaction_date'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['transaction_date'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        return CommonHelper::responseWithData($transactionsForResponse, $total);
    }
}
