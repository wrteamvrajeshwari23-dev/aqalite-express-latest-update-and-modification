<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\SellerWalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SellerWalletTransactionsApiController extends Controller
{
    public function getSellerWalletTransactions(Request $request)
    {
        $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = ($request->offset) ?? 0;
        $search = $request->search ?? null;

        $langId = \App\Services\LanguageService::getCurrentId();
        $moduleId = \App\Traits\HasModuleContext::getCurrentModuleId();

        $query = SellerWalletTransaction::select(
                \Illuminate\Support\Facades\DB::raw("COALESCE(sellers.name, 'Deleted Seller') as name"),
                \Illuminate\Support\Facades\DB::raw('COALESCE(sellers.module_id, products.module_id) as module_id'),
                \Illuminate\Support\Facades\DB::raw('COALESCE(module_translations.name, modules.name) as module_name'),
                'seller_wallet_transactions.*',
                'order_items.product_name',
                'order_items.variant_name'
            )
            ->leftJoin('sellers', 'seller_wallet_transactions.seller_id', '=', 'sellers.id')
            ->leftJoin('order_items', 'seller_wallet_transactions.order_item_id', '=', 'order_items.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('modules', function ($join) {
                $join->on('modules.id', '=', \Illuminate\Support\Facades\DB::raw('COALESCE(sellers.module_id, products.module_id)'));
            })
            ->leftJoin('module_translations', function ($join) use ($langId) {
                $join->on('modules.id', '=', 'module_translations.module_id');
                if ($langId) {
                    $join->where('module_translations.language_id', '=', $langId);
                } else {
                    $join->whereRaw('1 = 0');
                }
            });

        if ($moduleId) {
            $query->where(\Illuminate\Support\Facades\DB::raw('COALESCE(sellers.module_id, products.module_id)'), $moduleId);
        }

        // Filter by Seller if logged in as seller
        if (isset(auth()->user()->seller->id) && auth()->user()->seller->id != null) {
            $query->where('sellers.id', auth()->user()->seller->id);
        }

        // Unified Search Filter
        if ($search) {
            $query->where(function ($q) use ($search) {
                // Text search
                $q->where('order_items.product_name', 'like', '%' . $search . '%')
                    ->orWhere('order_items.variant_name', 'like', '%' . $search . '%')
                    ->orWhere('seller_wallet_transactions.message', 'like', '%' . $search . '%')
                    ->orWhere('seller_wallet_transactions.amount', 'like', '%' . $search . '%')
                    ->orWhereRaw("COALESCE(sellers.name, 'Deleted Seller') like ?", ['%' . $search . '%'])
                    ->orWhere('modules.name', 'like', '%' . $search . '%')
                    ->orWhere('module_translations.name', 'like', '%' . $search . '%');

                // Numeric Search (IDs)
                if (is_numeric($search)) {
                    $q->orWhere('seller_wallet_transactions.id', $search)
                        ->orWhere('seller_wallet_transactions.order_id', $search)
                        ->orWhere('seller_wallet_transactions.order_item_id', $search);
                }

                // Date Search (Supports YYYY-MM-DD, YYYY-MM, etc)
                if (preg_match('/^[0-9\-\/]+$/', $search) && strlen($search) >= 4) {
                    try {
                        $date = \Carbon\Carbon::parse($search)->format('Y-m-d');
                        $q->orWhereDate('seller_wallet_transactions.created_at', $date);
                    } catch (\Exception $e) {
                        $q->orWhere('seller_wallet_transactions.created_at', 'like', '%' . $search . '%');
                    }
                }

                // Keyword Search (Type and Status)
                $searchLower = strtolower($search);
                $keywordMappings = [
                    'credit' => ['column' => 'type', 'value' => 'credit'],
                    'debit' => ['column' => 'type', 'value' => 'debit'],
                    'active' => ['column' => 'status', 'value' => 1],
                    'deactive' => ['column' => 'status', 'value' => 0],
                ];
                foreach ($keywordMappings as $keyword => $map) {
                    if (str_contains($keyword, $searchLower)) {
                        $q->orWhere('seller_wallet_transactions.' . $map['column'], $map['value']);
                    }
                }
            });
        }

        $total = $query->count();
        $walletTransactions = $query->orderBy('seller_wallet_transactions.id', 'DESC')
            ->skip($offset)->limit($limit)->get();

        $sellers = null;
        if (!isset(auth()->user()->seller->id)) {
            $sellers = Seller::withAllTranslations()->with('module.translations')->orderBy('id', 'DESC')->get();

            $sellerIds = $walletTransactions->pluck('seller_id')->unique()->filter();
            if ($sellerIds->isNotEmpty()) {
                $sellersWithTranslations = Seller::withAllTranslations()
                    ->whereIn('id', $sellerIds)
                    ->get()
                    ->keyBy('id');

                foreach ($walletTransactions as $transaction) {
                    if (isset($sellersWithTranslations[$transaction->seller_id])) {
                        $translations = $sellersWithTranslations[$transaction->seller_id]->translations;
                        $transaction->translations = is_array($translations) ? $translations : $translations->toArray();
                    }
                }
            }
        }

        foreach ($walletTransactions as $wt) {
            $wt->message = CommonHelper::translateTransactionMessage($wt->message);
        }

        $walletTransactionsForResponse = $walletTransactions->map(function (SellerWalletTransaction $wt) {
            $row = $wt->toArray();
            $rawCreated = $wt->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        if (!isset(auth()->user()->seller->id)) {
            return CommonHelper::responseWithData([
                'sellers' => $sellers,
                'walletTransactions' => $walletTransactionsForResponse,
            ], $total);
        }

        return CommonHelper::responseWithData($walletTransactionsForResponse, $total);
    }
    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'seller' => 'required|json',
            'type' => 'required|in:credit,debit',
            'amount' => 'required|numeric|gt:0',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $sellerData = json_decode($request->seller);

        // Check for JSON decoding errors
        if (json_last_error() !== JSON_ERROR_NONE || $sellerData === null) {
            return CommonHelper::responseError(__('please_select_seller'));
        }

        // Look the seller up first: a transaction for a missing seller used to be saved before the error.
        $seller = Seller::find($sellerData->id ?? null);
        if ($seller === null) {
            return CommonHelper::responseError(__('seller_not_found'));
        }
        $amount = round((float) $request->amount, 2);
        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($sellerData, $request, $amount) {
            // Row lock: the balance check and the write must see the same balance (the customer twin of this screen has both).
            $seller = Seller::where('id', $sellerData->id)->lockForUpdate()->first();
            if (!$seller) {
                return 'seller_not_found';
            }
            // A debit can not take the wallet below 0.
            if ($request->type == 'debit' && $amount > round((float) $seller->balance, 2)) {
                return 'you_can_not_enter_amount_greater_than_balance';
            }

            $sellerWalletTransactions = new SellerWalletTransaction();
            $sellerWalletTransactions->seller_id = $seller->id;
            $sellerWalletTransactions->type = $request->type;
            $sellerWalletTransactions->amount = $amount;
            $sellerWalletTransactions->message = $request->message;
            $sellerWalletTransactions->status = 1;
            // Who made the manual entry (column added by step 35 of the 4.0.4 migration; skipped where it is not migrated yet).
            if (\Illuminate\Support\Facades\Schema::hasColumn('seller_wallet_transactions', 'admin_id')) {
                $sellerWalletTransactions->admin_id = auth()->id();
            }
            $sellerWalletTransactions->save();

            $seller->balance = round((float) $seller->balance + ($request->type == 'debit' ? -$amount : $amount), 2);
            $seller->save();
            return true;
        });
        if ($result === true) {
            return CommonHelper::responseSuccess(__('seller_wallet_transaction_saved_successfully'));
        }
        return CommonHelper::responseError(__($result));
    }
}
