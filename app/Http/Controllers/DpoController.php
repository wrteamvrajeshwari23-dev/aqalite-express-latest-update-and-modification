<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\WalletTransaction;
use App\Models\User;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Jobs\SendEmailJob;
use App\Models\OrderItem;
use App\Services\PaymentGuard;

class DpoController extends Controller
{
    /**
     * DPO sends an HTTP POST to the notification URL when a payment is verified.
     * The payload includes: TransactionToken, TransactionRef, CompanyRef, TransactionFinalStatus, etc.
     *
     * CompanyRef format: order-{order_id}-{user_id}
     *                    wallet-{YmdHis}-{user_id}
     *                    subscription-{plan_id}-{user_id}
     */
    public function dpoCallback(Request $request)
    {
        $xml_content = $request->getContent();
        Log::info("DPO Callback received!", [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'xml' => $xml_content,
            'headers' => $request->headers->all()
        ]);

        if (empty($xml_content)) {
            $notification = $request->all();
        } else {
            try {
                $xml = simplexml_load_string($xml_content);
                $notification = json_decode(json_encode($xml), true);
            } catch (\Exception $e) {
                Log::error("DPO | Error parsing XML callback: " . $e->getMessage());
                $notification = $request->all();
            }
        }

        try {
            $final_status = $notification['TransactionFinalStatus'] ?? $notification['transaction_final_status'] ?? $notification['ResultExplanation'] ?? '';
            $company_ref  = $notification['CompanyRef'] ?? $notification['company_ref'] ?? '';
            $txn_ref      = $notification['TransactionRef'] ?? $notification['transaction_ref'] ?? '';
            $txn_token    = $notification['TransactionToken'] ?? $notification['transaction_token'] ?? '';
            $amount       = $notification['TransactionAmount'] ?? $notification['transaction_amount'] ?? 0;

            if (strtolower($final_status) === 'approved' || strtolower($final_status) === 'transaction paid') {
                // The callback is a public URL, so its body proves nothing. Ask DPO itself whether this token was paid
                // and use DPO's own reference and amount, never the posted ones.
                $verified = !empty($txn_token) ? $this->verifyDpoToken($txn_token) : null;
                if (!$this->isDpoApproved($verified)) {
                    Log::warning("DPO | Callback rejected: DPO did not confirm token payment", ['token_present' => !empty($txn_token)]);
                    return $request->isMethod('post') ? response('FAIL', 200) : $this->handleRedirect($company_ref, Transaction::$statusFailed, 'not verified');
                }
                // DPO's own record must name the same reference: a missing one is not a match.
                if ((string) ($verified['CompanyRef'] ?? '') === '' || (string) $verified['CompanyRef'] !== (string) $company_ref) {
                    Log::warning("DPO | Callback rejected: CompanyRef does not match DPO's record");
                    return $request->isMethod('post') ? response('FAIL', 200) : $this->handleRedirect($company_ref, Transaction::$statusFailed, 'mismatch');
                }
                $txn_ref = $verified['TransactionRef'] ?? $txn_ref;
                $amount  = $verified['TransactionAmount'] ?? $amount;
                $this->processDpoPayment($company_ref, $txn_token, $txn_ref, $amount);
                if ($request->isMethod('post')) {
                    return response('OK', 200);
                }
                return $this->handleRedirect($company_ref, Transaction::$statusSuccess);
            } else {
                Log::warning("DPO | Payment not approved. Status: $final_status, CompanyRef: $company_ref");
                $explode = explode('-', $company_ref);
                if (!empty($explode[0]) && $explode[0] === 'order' && !empty($explode[1])) {
                    // Cancel only an unpaid order, and only when DPO itself says this token's payment was declined or
                    // cancelled AND the token belongs to this order. A callback with no token, a pending one, or
                    // any posted body is just a say-so: order ids are sequential, so it used to cancel anyone's unpaid
                    // order. Abandoned orders are left to the expiry job.
                    $verified = !empty($txn_token) ? $this->verifyDpoToken($txn_token) : null;
                    if ($this->isDpoDeclined($verified) && (string) ($verified['CompanyRef'] ?? '') === (string) $company_ref) {
                        \App\Services\OrderStockService::cancelOrder((int) $explode[1], [OrderStatusList::$paymentPending], 'payment_not_completed');
                    }
                }
                if ($request->isMethod('post')) {
                    return response('FAIL', 200);
                }
                return $this->handleRedirect($company_ref, Transaction::$statusFailed, $final_status);
            }

        } catch (\Exception $e) {
            Log::error("DPO | Error processing callback: " . $e->getMessage());
            return response('ERROR', 500);
        }
    }

    /** Gives the claim back when processing fails half way, so DPO's retry (or the redirect) can finish the job. */
    private function processDpoPayment($company_ref, $txn_token, $txn_ref, $amount)
    {
        try {
            $this->applyDpoPayment($company_ref, $txn_token, $txn_ref, $amount);
        } catch (\Throwable $e) {
            PaymentGuard::releaseClaims();
            throw $e;
        }
    }

    private function applyDpoPayment($company_ref, $txn_token, $txn_ref, $amount)
    {
        $explode = explode('-', $company_ref);
        if (empty($explode[0])) return;
        // DPO sends amounts like "1,250.00"
        $amount = str_replace(',', '', (string) $amount);

        if ($explode[0] === 'order') {
            $order_id = $explode[1];
            $user_id  = $explode[2];

            $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $order_id)->first();
            if (!$order) return;
            if ($order->trashed()) {
                Log::warning('DPO | Payment for a deleted order, not settled (refund it at the gateway)', ['order' => $order_id]);
                // EM-142: keep a refundable row (once per gateway transaction) instead of only a log line.
                \App\Services\PaymentGuard::recordDuplicatePayment(Transaction::$typeDpo, (string) $txn_token, $order, $amount, $user_id);
                return;
            }

            // Check if transaction already exists
            $existingTransaction = Transaction::where('payu_txn_id', $txn_token)->first();
            if ($existingTransaction) {
                Log::info("DPO | Order Transaction already processed: " . $txn_token);
                return;
            }

            // The order must belong to this user and cost what DPO says it took.
            if ((int) $order->user_id !== (int) $user_id || !PaymentGuard::amountMatches($amount, PaymentGuard::orderAmount($order))) {
                Log::warning('DPO | Payment rejected: amount or owner does not match the order', ['order' => $order_id, 'paid' => $amount]);
                return;
            }
            // Claim, paid mark, wallet debit, transaction, ledger row, order and items are one unit: a process killed half way
            // (or any error) leaves nothing behind and DPO's retry can settle the order.
            \Illuminate\Support\Facades\DB::beginTransaction();
            try {
            // Once: a parallel callback or a replayed token stops here; an order already paid / cancelled stays as it is.
            if (!PaymentGuard::claim('dpo', (string) $txn_token) || !PaymentGuard::markOrderPaid($order->id, PaymentGuard::paidStatus($order))) {
                \Illuminate\Support\Facades\DB::rollBack();
                return;
            }

            // The wallet part of the order must really be there: all or nothing, else the order stays unpaid.
            if (!PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                \Illuminate\Support\Facades\DB::rollBack();
                PaymentGuard::undoPaid((int) $order->id);
                Log::warning('DPO callback: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                return;
            }

            $transactionData = [
                'user_id'          => $user_id,
                'order_id'         => $order_id,
                'type'             => Transaction::$typeDpo,
                'txn_id'           => $txn_ref,
                'payu_txn_id'      => $txn_token,
                'amount'           => $amount,
                'status'           => Transaction::$statusSuccess,
                'message'          => 'txn_order_payment',
                'transaction_date' => now(),
            ];

            $transaction = Transaction::create($transactionData);

            $user = User::find($user_id);
            if ($order->order_type === 'selfpickup') {
                $order->active_status = OrderStatusList::$selfPickupPending;
            } else {
                $order->active_status = OrderStatusList::$received;
            }
            $order->transaction_id = $transaction->id ?? 0;

            if (isset($order->wallet_balance) && $order->wallet_balance > 0 && $user) {
                // The balance was already taken above (PaymentGuard::debitWallet); record the wallet transaction.
                CommonHelper::addWalletTransaction(
                    $order->id, 0, $user->id,
                    'debit', $order->wallet_balance,
                    'wallet_used_against_order_placement', 1,
                    Transaction::$paymentTypeDpo
                );
            }

            $order->save();

            $excludedStatuses = [OrderStatusList::$cancelled, OrderStatusList::$returned];
            OrderItem::where("order_id", $order->id)
                ->whereNotIn("active_status", $excludedStatuses)
                ->update(['active_status' => $order->active_status]);
            \Illuminate\Support\Facades\DB::commit();
            } catch (\Throwable $settleError) {
                \Illuminate\Support\Facades\DB::rollBack();
                PaymentGuard::undoPaid((int) $order->id);
                throw $settleError;
            }

            try {
                dispatch(function () use ($order) {
                    CommonHelper::sendNotificationOrderStatus($order);
                    CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
                })->afterResponse();
                dispatch(new SendEmailJob($order))->afterResponse();
                CommonHelper::sendSmsOrderStatus($order, $order->active_status);
            } catch (\Exception $e) {
                Log::error("DPO | Post-payment processing error: " . $e->getMessage());
            }

        } elseif ($explode[0] === 'wallet') {
            $user_id = $explode[2];
            $existingTxn = WalletTransaction::where('txn_id', $txn_ref)->first();
            if ($existingTxn) return;
            if (!is_numeric($amount) || (float) $amount <= 0 || !PaymentGuard::claim('dpo', (string) $txn_token)) return;

            // Ledger row and balance together; on a failure nothing is kept and the claim is given back, so DPO's retry is
            // not refused as "already processed" while the customer has paid and nothing was credited.
            try {
                $dateTime = Carbon::createFromFormat('YmdHis', $explode[1]);
                \Illuminate\Support\Facades\DB::transaction(function () use ($user_id, $txn_ref, $amount, $dateTime) {
                    WalletTransaction::create([
                        'user_id'          => $user_id,
                        'order_id'         => '',
                        'type'             => 'credit',
                        'payment_type'     => Transaction::$paymentTypeDpo,
                        'txn_id'           => $txn_ref,
                        'amount'           => $amount,
                        'status'           => Transaction::$statusSuccess,
                        'message'          => 'wallet_successfully_recharged',
                        'transaction_date' => $dateTime->format('Y-m-d H:i:s'),
                    ]);
                    CommonHelper::addUserWalletBalance($amount, $user_id);
                });
            } catch (\Throwable $e) {
                PaymentGuard::releaseClaims();
                throw $e;
            }

        } elseif ($explode[0] === 'subscription') {
            $plan_id = $explode[1];
            $user_id = $explode[2];

            $plan = SubscriptionPlan::find($plan_id);
            // A paid token activates the plan once (the old "same plan today" check let a replayed token buy it again),
            // and only for the price of the plan.
            if ($plan && PaymentGuard::amountMatches($amount, PaymentGuard::planAmount($plan)) && PaymentGuard::claim('dpo', (string) $txn_token)) {
                $sub_amount = $plan->discounted_price ?: $plan->price;
                // Transaction row and subscription together: either both exist or neither (claim given back on failure).
                try {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($user_id, $txn_ref, $txn_token, $sub_amount, $plan) {
                        Transaction::create([
                            'user_id'          => $user_id,
                            'order_id'         => 0,
                            'type'             => Transaction::$typeDpo,
                            'txn_id'           => $txn_ref,
                            'payu_txn_id'      => $txn_token,
                            'amount'           => $sub_amount,
                            'status'           => Transaction::$statusSuccess,
                            'message'          => 'txn_subscription_payment',
                            'transaction_date' => now(),
                        ]);

                        UserSubscription::create([
                            'user_id'              => $user_id,
                            'plan_id'              => $plan->id,
                            'plan_name'            => $plan->name,
                            'price_paid'           => $sub_amount,
                            'discounted_price'     => $plan->discounted_price,
                            'free_delivery_above'  => $plan->free_delivery_above,
                            'start_date'           => now()->toDateString(),
                            'end_date'             => now()->addDays($plan->days - 1)->toDateString(),
                            'status'               => 'active',
                        ]);
                    });
                } catch (\Throwable $e) {
                    PaymentGuard::releaseClaims();
                    throw $e;
                }
            }
        }
    }

    private function handleRedirect($company_ref, $status, $final_status = '')
    {
        $website_url = Setting::get_value('website_url') ?? "";
        $explode = explode('-', $company_ref);
        $type = $explode[0] ?? 'order';
        $id = $explode[1] ?? 0;

        if (!empty($website_url)) {
            $redirect_url = $website_url . '/web-payment-status?status=' . ($final_status ?: $status) . '&type=' . $type . '&payment_method=DPO&order_id=' . $id;
            return redirect($redirect_url);
        } else {
            return redirect()->route('dpo.redirect', ['order' => $company_ref, 'sig' => \App\Services\PaymentGuard::redirectSignature((string) $company_ref)]);
        }
    }

    public function dpoRedirect(Request $request)
    {
        Log::info("DPO Redirect received!", [
            'url' => $request->fullUrl(),
            'params' => $request->all()
        ]);

        $order_id = $request->order ?? $request->CompanyRef ?? '';
        $txn_token = $request->TransactionToken ?? $request->TransID ?? '';
        
        if (empty($order_id)) return redirect('/')->with('error', 'Invalid request');

        // Only a return URL we signed when the payment started may read a payment status (references are sequential).
        // DPO appends its own CompanyRef, so the signature is checked against the reference in `order` when it is sent.
        $dpoRef = (string) ($request->order ?? '');
        if ($dpoRef === '' || !\App\Services\PaymentGuard::validRedirectSignature($dpoRef, (string) $request->sig)) {
            $neutralUrl = trim((string) \App\Models\Setting::get_value('website_url'));
            return redirect($neutralUrl !== '' ? $neutralUrl : '/');
        }

        $explode = explode('-', $order_id);
        $status = Transaction::$statusFailed;

        // 1. Check DB first
        if ($explode[0] === 'order') {
            $status = Transaction::where('order_id', $explode[1])->where('user_id', $explode[2])->where('status', Transaction::$statusSuccess)->exists() ? Transaction::$statusSuccess : Transaction::$statusFailed;
        } elseif ($explode[0] === 'wallet') {
            $transactionDate = Carbon::createFromFormat('YmdHis', $explode[1])->format('Y-m-d H:i:s');
            $status = WalletTransaction::where('user_id', $explode[2])
                ->where('transaction_date', $transactionDate)
                ->where('status', Transaction::$statusSuccess)
                ->exists() ? Transaction::$statusSuccess : Transaction::$statusFailed;
        }

        // 2. Manual verification if not success in DB
        if ($status !== Transaction::$statusSuccess && !empty($txn_token)) {
            Log::info("DPO | Manual verification for token: " . $txn_token);
            $verification = $this->verifyDpoToken($txn_token);
            
            Log::info("DPO | Verification Response:", ['data' => $verification]);

            // The token must be one DPO says was paid, for THIS return URL's reference (a paid token of another order
            // must not settle this one).
            if ($this->isDpoApproved($verification) && (string) ($verification['CompanyRef'] ?? '') === (string) $order_id) {
                
                $status = Transaction::$statusSuccess;
                Log::info("DPO | Manual verification SUCCESS for token: " . $txn_token);

                // Process the payment immediately since callback hasn't arrived/finished
                $this->processDpoPayment(
                    $verification['CompanyRef'],
                    $txn_token,
                    $verification['TransactionRef'] ?? $txn_token,
                    $verification['TransactionAmount'] ?? 0
                );
            } else {
                Log::warning("DPO | Manual verification FAILED or PENDING for token: " . $txn_token);
            }
        }

        $website_url = Setting::get_value('website_url') ?? "";
        if (!empty($website_url)) {
            $redirect_url = $website_url . '/web-payment-status?status=' . $status . '&type=' . ($explode[0] ?? 'order') . '&payment_method=DPO&order_id=' . ($explode[1] ?? 0);
            return redirect($redirect_url);
        }
        return redirect('/')->with('status', $status);
    }

    /** DPO verifyToken result codes for a payment that definitively did not happen: 901 declined, 902 data mismatch, 904 cancelled. */
    private function isDpoDeclined($verification): bool
    {
        return is_array($verification) && in_array((string) ($verification['Result'] ?? ''), ['901', '902', '904'], true);
    }

    private function isDpoApproved($verification): bool
    {
        if (!is_array($verification) || strtolower($verification['Result'] ?? '') !== '000') {
            return false;
        }
        // "authorized" is a hold on the card, not a captured payment, so it does not count.
        $explanation = strtolower($verification['ResultExplanation'] ?? '');
        return in_array($explanation, ['approved', 'transaction paid'], true)
            || strtolower($verification['TransactionFinalStatus'] ?? '') === 'approved';
    }

    private function verifyDpoToken($token)
    {
        $company_token = Setting::get_value('dpo_company_token');
        if (empty($company_token)) return null;

        $xml_request = '<?xml version="1.0" encoding="utf-8"?><API3G><CompanyToken>' . htmlspecialchars($company_token, ENT_XML1, 'UTF-8') . '</CompanyToken><Request>verifyToken</Request><TransactionToken>' . htmlspecialchars($token, ENT_XML1, 'UTF-8') . '</TransactionToken></API3G>';

        try {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => 'https://secure.3gdirectpay.com/API/v6/',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $xml_request,
                CURLOPT_HTTPHEADER => ['Content-Type: application/xml'],
                CURLOPT_TIMEOUT => 30,
            ]);
            $response = curl_exec($ch);
            if ($response) {
                $xml = simplexml_load_string($response);
                return json_decode(json_encode($xml), true);
            }
        } catch (\Exception $e) {
            Log::error("DPO | Verification failed: " . $e->getMessage());
        }
        return null;
    }
}
