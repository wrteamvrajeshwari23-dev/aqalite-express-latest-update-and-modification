<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\DeliveryBoy;
use App\Models\FundTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
class FundTransfersApiController extends Controller
{
    public function index(){
        // Load delivery boys with all translations for language-wise display
        $deliveryBoys = DeliveryBoy::withAllTranslations()
            ->whereNull('seller_id')
            ->orderBy('id', 'DESC')
            ->get();

        $deliveryBoysForResponse = $deliveryBoys->map(function (DeliveryBoy $db) {
            $row = $db->toArray();
            $rawCreated = $db->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });
        
        // Load fund transfers with delivery boy data
        $fundTransfers = FundTransfer::select('delivery_boys.name','delivery_boys.mobile', 'fund_transfers.*')
            ->leftJoin('delivery_boys', 'fund_transfers.delivery_boy_id', '=', 'delivery_boys.id')
            ->orderBy('fund_transfers.id','DESC');

        // Optional list filters: rider, date range (created_at), type (credit / debit) and a search over the rider's
        // name / mobile, the message and the transfer id.
        $request = request();
        if ($request->filled('delivery_boy_id')) {
            $fundTransfers->where('fund_transfers.delivery_boy_id', (int) $request->delivery_boy_id);
        }
        if ($request->filled('startDate') && $request->filled('endDate')) {
            try {
                $fundTransfers->whereBetween('fund_transfers.created_at', [
                    \Carbon\Carbon::parse($request->startDate)->startOfDay(),
                    \Carbon\Carbon::parse($request->endDate)->endOfDay(),
                ]);
            } catch (\Throwable $e) {
                // an unreadable date is ignored (no filter)
            }
        }
        if (in_array($request->input('type'), [FundTransfer::$typeCredit, FundTransfer::$typeDebit], true)) {
            $fundTransfers->where('fund_transfers.type', $request->input('type'));
        }
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $fundTransfers->where(function ($q) use ($search) {
                $q->where('delivery_boys.name', 'like', "%{$search}%")
                    ->orWhere('delivery_boys.mobile', 'like', "%{$search}%")
                    ->orWhere('fund_transfers.message', 'like', "%{$search}%");
                if (is_numeric($search)) {
                    $q->orWhere('fund_transfers.id', (int) $search)->orWhere('fund_transfers.delivery_boy_id', (int) $search);
                }
            });
        }

        // Server-side pagination: only when the caller sends `limit`
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $fundTransfers)->reorder()->count();
            $fundTransfers->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $fundTransfers = $fundTransfers->get();
        
        // Load translations for delivery boys in fund transfers and attach them
        $deliveryBoyIds = $fundTransfers->pluck('delivery_boy_id')->unique()->filter();
        if ($deliveryBoyIds->isNotEmpty()) {
            $deliveryBoysWithTranslations = DeliveryBoy::withAllTranslations()
                ->whereIn('id', $deliveryBoyIds)
                ->get()
                ->keyBy('id');
            
            // Attach translations to each fund transfer (convert to array for proper serialization)
            foreach ($fundTransfers as $transfer) {
                if (isset($deliveryBoysWithTranslations[$transfer->delivery_boy_id])) {
                    $deliveryBoy = $deliveryBoysWithTranslations[$transfer->delivery_boy_id];
                    
                    // Get translations from the relationship (eager loaded via withAllTranslations)
                    // Check if relation is loaded first
                    if ($deliveryBoy->relationLoaded('translations')) {
                        $translations = $deliveryBoy->getRelation('translations');
                        // Convert collection to array if it's a collection
                        $transfer->translations = ($translations instanceof \Illuminate\Database\Eloquent\Collection) 
                            ? $translations->toArray() 
                            : (is_array($translations) ? $translations : []);
                    } else {
                        // If not loaded, load it and convert to array
                        $translations = $deliveryBoy->translations;
                        $transfer->translations = ($translations instanceof \Illuminate\Database\Eloquent\Collection) 
                            ? $translations->toArray() 
                            : (is_array($translations) ? $translations : []);
                    }
                }
            }
        }

        $fundTransfersForResponse = $fundTransfers->map(function (FundTransfer $transfer) {
            $row = $transfer->toArray();
            if (isset($transfer->translations)) {
                $row['translations'] = $transfer->translations;
            }
            $rawCreated = $transfer->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        $data = [
            'deliveryBoys' => $deliveryBoysForResponse,
            'fundTransfers' => $fundTransfersForResponse,
        ];
        return CommonHelper::responseWithData($data, $total);
    }
    public function save(Request $request){
        $validator = Validator::make($request->all(),[
            'deliveryBoy' => 'required',
            'amount' => 'required|numeric|gt:0',
            'message' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $deliveryBoyId = CommonHelper::entityIdFromInput($request->deliveryBoy);
        if (!$deliveryBoyId || !DeliveryBoy::where('id', $deliveryBoyId)->exists()) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        // The rider row is locked while the balance is checked and paid out, so a double submit cannot pay twice.
        $error = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $deliveryBoyId) {
            $deliveryBoy = DeliveryBoy::where('id', $deliveryBoyId)->lockForUpdate()->first();
            if (empty($deliveryBoy)) {
                return 'delivery_boy_not_found';
            }
            // A transfer pays out the driver's balance, so it can never exceed it (the balance would go negative).
            if (round((float) $request->amount, 2) > round((float) $deliveryBoy->balance, 2)) {
                return 'you_can_not_enter_amount_greater_than_balance';
            }
            CommonHelper::addFundTransfers($deliveryBoy->id, $request->amount, FundTransfer::$typeDebit, $request->message);
            return null;
        });
        if ($error) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccess('fund_transfer_saved_successfully');
    }
}
