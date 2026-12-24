<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A customer's legal company name and tax ID for invoices. One row per customer (user_id is unique); the profile and
 * the checkout both edit this same row (App\Services\BusinessDetailsService). Orders keep their own copy
 * (orders.business_legal_name / business_tax_id), so editing or deleting this row never changes an old invoice.
 */
class UserBusinessDetail extends Model
{
    protected $table = 'user_business_details';

    protected $fillable = ['user_id', 'legal_name', 'tax_id', 'use_by_default'];

    protected $casts = [
        'user_id' => 'integer',
        'use_by_default' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
