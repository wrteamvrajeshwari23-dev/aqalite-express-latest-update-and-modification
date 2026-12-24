<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRuleComponent extends Model
{
    protected $table = 'tax_rule_components';
    public $timestamps = false;

    protected $fillable = ['tax_rule_id', 'name', 'percentage', 'position'];

    protected $casts = ['percentage' => 'float'];
}
