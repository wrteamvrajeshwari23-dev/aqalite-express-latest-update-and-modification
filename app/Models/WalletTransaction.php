<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    use HasFactory;
    public static $statusSuccess = "success";
    public static $statusFailed = "failed";

    public static $paymentTypeCod = "COD";

    public static $paymentTypeStripe = "Stripe";
    public static $paymentTypeRazorpay = "Razorpay";
    public static $paymentTypePaystack = "Paystack";
    public static $paymentTypePaypal = "Paypal";

    /** Ledger messages written when a customer's own wallet top-up succeeds (every gateway). */
    public const RECHARGE_MESSAGES = ['wallet_successfully_recharged', 'Wallet successfully recharged.'];

    protected static function booted(): void
    {
        // Scratch card for a successful wallet recharge (Settings > Rewards). Admin credits, refunds, cashback and
        // reward credits use other messages / payment types, so they never earn a card.
        static::created(function (self $t) {
            if ($t->type !== 'credit' || $t->status !== self::$statusSuccess || !in_array($t->message, self::RECHARGE_MESSAGES, true)
                || strtolower((string) $t->payment_type) === 'admin') {
                return;
            }
            $userId = (int) $t->user_id;
            $amount = (float) $t->amount;
            $ref = (string) ($t->txn_id ?: 'wt' . $t->id);
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($userId, $amount, $ref) {
                app(\App\Services\RewardService::class)->onWalletRecharge($userId, $amount, $ref);
            });
        });
    }

    protected $fillable = [
        'user_id', 
        'txn_id',
        'payment_type',
        'transaction_date',
        'status',
        'type',
        'amount',
        'message'
    ];

     protected $casts = [
        'amount' => 'decimal:2',
    ];

    // Force output as float
    public function getAmountAttribute($value)
    {
        return (float) $value;
    }

}
