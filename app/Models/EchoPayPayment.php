<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EchoPayPayment extends Model
{
    protected $table = 'echopay_payments';

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'settled_at' => 'datetime', 'expires_at' => 'datetime'];
}
