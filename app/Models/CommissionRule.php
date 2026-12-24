<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A commission rate in percent of the taxable value. NULL seller means "every seller".
 */
class CommissionRule extends Model
{
    protected $fillable = ['category_id', 'seller_id', 'rate_percent', 'status', 'created_by'];

    protected $casts = [
        'rate_percent' => 'float',
        'status' => 'integer',
    ];
}
