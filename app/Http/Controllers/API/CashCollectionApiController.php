<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\DeliveryBoy;
use App\Models\DeliveryBoyTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
class CashCollectionApiController extends Controller
{
    public function getCashCollection(Request $request){
        return $this->cashCollectionList($request, null);
    }

    /**
     * Seller panel (routes/panel/delivery_fleet.php): the same list for the logged-in seller's own riders only, so a
     * seller can settle the cash its fleet holds (the admin list covers the platform's riders only).
     */
    public function sellerCashCollection(Request $request)
    {
        $seller = auth()->user()->seller ?? null;
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        return $this->cashCollectionList($request, (int) $seller->id);
    }

    /** Seller panel: record cash handed in by one of the seller's own riders (save() refuses any other rider). */
    public function sellerSave(Request $request)
    {
        if (!(auth()->user()->seller ?? null)) {
            return CommonHelper::responseError('seller_not_found');
        }
        return $this->save($request);
    }

    /** Riders of one fleet: the platform's (null) or one seller's. */
    private function fleetRiders($sellerId)
    {
        return $sellerId ? DeliveryBoy::where('seller_id', $sellerId) : DeliveryBoy::whereNull('seller_id');
    }

    /**
     * Cash still held by the fleet's riders: the total, how many riders hold any, and the riders holding the most
     * (top 5), for the summary above the Cash Collection list.
     */
    private function cashSummary($sellerId): array
    {
        $holding = $this->fleetRiders($sellerId)->where('cash_received', '>', 0);
        $top = (clone $holding)->withAllTranslations()->orderByDesc('cash_received')->limit(5)
            ->get(['id', 'name', 'mobile', 'cash_received', 'balance']);
        return [
            'total_outstanding' => round((float) (clone $holding)->sum('cash_received'), 2),
            'riders_holding_cash' => (clone $holding)->count(),
            'top_riders' => $top->map(fn (DeliveryBoy $db) => [
                'id' => $db->id,
                'name' => $db->name,
                'mobile' => $db->mobile,
                'cash_received' => round((float) $db->cash_received, 2),
                'balance' => round((float) $db->balance, 2),
                'translations' => $db->relationLoaded('translations') ? $db->getRelation('translations')->toArray() : [],
            ])->values()->all(),
        ];
    }

    private function cashCollectionList(Request $request, $sellerId)
    {
        // Load delivery boys with all translations for language-wise display
        $deliveryBoys = $this->fleetRiders($sellerId)->withAllTranslations()
            ->orderBy('id', 'ASC')
            ->get(['id', 'name', 'mobile', 'cash_received', 'balance']);

        $transactions = DeliveryBoyTransaction::select('orders.*', 'delivery_boy_transactions.*', 'delivery_boys.name', 'delivery_boys.mobile')
            ->leftJoin('orders', 'delivery_boy_transactions.order_id', '=', 'orders.id')
            ->leftJoin('delivery_boys', 'delivery_boy_transactions.delivery_boy_id', '=', 'delivery_boys.id')
            ->where(function ($query) {
                $query->where('delivery_boy_transactions.type', DeliveryBoyTransaction::$paymentTypeCod)
                    ->orWhere('delivery_boy_transactions.type', 'delivery_boy_cash_collection');
            });

        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
            $endDate = Carbon::parse($request->input('endDate'))->endOfDay();

            $transactions->whereBetween('delivery_boy_transactions.created_at', [$startDate, $endDate]);
        }

        if (isset($request->delivery_boy_id) && $request->delivery_boy_id != "") {
            $transactions->where('delivery_boy_transactions.delivery_boy_id', $request->delivery_boy_id);
        }

        // Seller panel: only the seller's own riders' rows.
        if ($sellerId) {
            $transactions->where('delivery_boys.seller_id', $sellerId);
        }

        // Search over every page: id, order id, rider (name / mobile), type, amount, message
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            // The type is stored as a code (COD / delivery_boy_cash_collection) and shown as text ("Delivery Boy Cash Collection",
            // "Cash handed in", "COD collected"): a search that matches the shown text finds the rows of that type.
            $needle = mb_strtolower($search);
            $shown = fn (string ...$texts) => collect($texts)->contains(fn ($t) => mb_strpos(mb_strtolower($t), $needle) !== false);
            $handedIn = $shown('Delivery Boy Cash Collection', 'delivery_boy_cash_collection', __('cash_handed_in'));
            $cod = $shown('COD', __('cash_collected_cod'));
            $transactions->where(function ($q) use ($like, $handedIn, $cod) {
                $q->where('delivery_boy_transactions.id', 'like', $like)
                    ->when($handedIn, fn ($w) => $w->orWhere('delivery_boy_transactions.type', 'delivery_boy_cash_collection'))
                    ->when($cod, fn ($w) => $w->orWhere('delivery_boy_transactions.type', DeliveryBoyTransaction::$paymentTypeCod))
                    ->orWhere('orders.final_total', 'like', $like)
                    ->orWhere('orders.delivery_boy_bonus_amount', 'like', $like)
                    ->orWhere('delivery_boy_transactions.order_id', 'like', $like)
                    ->orWhere('delivery_boys.name', 'like', $like)
                    ->orWhere('delivery_boys.mobile', 'like', $like)
                    ->orWhere('delivery_boy_transactions.type', 'like', $like)
                    ->orWhere('delivery_boy_transactions.amount', 'like', $like)
                    ->orWhere('delivery_boy_transactions.message', 'like', $like);
                CommonHelper::orWhereDateLike($q, 'delivery_boy_transactions.transaction_date', $like);
            });
        }

        // Optional type filter: cod = cash taken on delivery, collection = cash handed in by the rider.
        $type = strtolower((string) $request->input('type', ''));
        if ($type === 'cod') {
            $transactions->where('delivery_boy_transactions.type', DeliveryBoyTransaction::$paymentTypeCod);
        } elseif ($type === 'collection') {
            $transactions->where('delivery_boy_transactions.type', 'delivery_boy_cash_collection');
        }

        $transactions = $transactions->orderBy('delivery_boy_transactions.id', 'DESC');

        // Server-side pagination: only when the caller sends `limit`
        $total = null;
        if ($request->has('limit')) {
            $total = (clone $transactions)->reorder()->count();
            $transactions->forPage(max(1, (int) $request->input('page', 1)), max(1, (int) $request->input('limit')));
        }
        $transactions = $transactions->get();
        
        // Load translations for delivery boys in transactions and attach them
        $deliveryBoyIds = $transactions->pluck('delivery_boy_id')->unique()->filter();
        if ($deliveryBoyIds->isNotEmpty()) {
            $deliveryBoysWithTranslations = DeliveryBoy::withAllTranslations()
                ->whereIn('id', $deliveryBoyIds)
                ->get()
                ->keyBy('id');
            
            // Attach translations to each transaction (convert to array for proper serialization)
            foreach ($transactions as $transaction) {
                if (isset($deliveryBoysWithTranslations[$transaction->delivery_boy_id])) {
                    $deliveryBoy = $deliveryBoysWithTranslations[$transaction->delivery_boy_id];
                    
                    // Get translations from the relationship (eager loaded via withAllTranslations)
                    // Check if relation is loaded first
                    if ($deliveryBoy->relationLoaded('translations')) {
                        $translations = $deliveryBoy->getRelation('translations');
                        // Convert collection to array if it's a collection
                        $transaction->translations = ($translations instanceof \Illuminate\Database\Eloquent\Collection) 
                            ? $translations->toArray() 
                            : (is_array($translations) ? $translations : []);
                    } else {
                        // If not loaded, load it and convert to array
                        $translations = $deliveryBoy->translations;
                        $transaction->translations = ($translations instanceof \Illuminate\Database\Eloquent\Collection) 
                            ? $translations->toArray() 
                            : (is_array($translations) ? $translations : []);
                    }
                }
            }
        }

        // Convert to array while preserving translations
        $transactionsArray = [];
        foreach($transactions as $index => $transaction) {
            $row = $transaction->toArray();
            
            // Preserve translations if they exist (already converted to array in previous step)
            if (isset($transaction->translations)) {
                $row['translations'] = $transaction->translations;
            }
            
            if($row['type'] == 'delivery_boy_cash_collection'){
                 $row['type'] = 'Delivery Boy Cash Collection';
                 $row['order_id'] = '-';
                 $row['final_total'] = '-';
                 $row['collected_amount'] = $row['amount'];
                 $row['amount'] = 0;
            }elseif($row['type'] == 'COD'){
                $row['collected_amount'] = 0;
            }

            $rawTransactionDate = $transaction->getAttributes()['transaction_date'] ?? null;
            if ($rawTransactionDate !== null && $rawTransactionDate !== '') {
                $row['transaction_date'] = CommonHelper::formatDateTime($rawTransactionDate);
            }

            $transactionsArray[] = $row;
        }

        $data = array(
            'deliveryBoys' => $deliveryBoys,
            'transactions' => $transactionsArray,
            'summary' => $this->cashSummary($sellerId),
        );

        return CommonHelper::responseWithData($data, $total);
    }
    public function save(Request $request){
        $validator = Validator::make($request->all(),[
            'deliveryBoy' => 'required|not_in:null',
            'amount' => 'required|numeric|gt:0',
            'transaction_date' => 'required',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $deliveryBoyId = CommonHelper::entityIdFromInput($request->deliveryBoy);
        if (!$deliveryBoyId || !DeliveryBoy::where('id', $deliveryBoyId)->exists()) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }
        $transactionDate = strtotime((string) $request->transaction_date);
        if ($transactionDate === false) {
            return CommonHelper::responseError('invalid_transaction_date');
        }

        // The rider row is locked while the balance is checked and reduced, so two submits at once (a double click, a
        // retry) cannot both pass the check and book the same cash twice.
        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $deliveryBoyId, $transactionDate) {
            $deliveryBoy = DeliveryBoy::where('id', $deliveryBoyId)->lockForUpdate()->first();
            if (!$deliveryBoy) {
                return 'delivery_boy_not_found';
            }
            // A seller's own rider is settled by that seller, the platform's riders by the platform.
            $collectorSeller = auth()->user()->seller ?? null;
            if ((int) ($deliveryBoy->seller_id ?? 0) !== (int) ($collectorSeller->id ?? 0)) {
                return 'delivery_boy_not_found';
            }
            // Collected cash can not be more than the cash the driver currently holds.
            if (round((float) $request->amount, 2) > round((float) $deliveryBoy->cash_received, 2)) {
                return 'you_can_not_enter_amount_greater_than_balance';
            }
            $transaction = new DeliveryBoyTransaction();
            $transaction->user_id = 0;
            $transaction->order_id = 0;
            $transaction->delivery_boy_id = $deliveryBoy->id;
            $transaction->type = 'delivery_boy_cash_collection';
            $transaction->amount = $request->amount;
            $transaction->status = "success";
            $transaction->message = $request->message;
            $transaction->transaction_date = date('Y-m-d H:i:s', $transactionDate);
            $transaction->save();

            $deliveryBoy->cash_received = ($deliveryBoy->cash_received - $request->amount);
            $deliveryBoy->save();
            return null;
        });
        if ($result) {
            return CommonHelper::responseError($result);
        }
        return CommonHelper::responseSuccess('fund_transfer_saved_successfully');
    }
}
