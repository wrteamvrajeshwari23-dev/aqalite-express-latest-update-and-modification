<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRule extends Model
{
    protected $table = 'tax_rules';

    protected $fillable = ['module_id', 'tax_id', 'country_id', 'state', 'place_of_supply', 'status'];

    protected $appends = ['total_rate'];

    public function components()
    {
        return $this->hasMany(TaxRuleComponent::class, 'tax_rule_id')->orderBy('position');
    }

    public function category()
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    public function getTotalRateAttribute()
    {
        return round((float) $this->components->sum('percentage'), 3);
    }
}
