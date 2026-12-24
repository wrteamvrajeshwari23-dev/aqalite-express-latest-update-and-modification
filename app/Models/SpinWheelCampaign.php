<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Model;

/** A spin-the-wheel campaign: the home-page game of one module (rules, design and placement). */
class SpinWheelCampaign extends Model
{
    use HasModuleContext;

    protected $table = 'spin_wheel_campaigns';
    protected $guarded = ['id'];
    protected $casts = ['theme' => 'array', 'placement' => 'array', 'start_at' => 'datetime', 'end_at' => 'datetime',
        'is_active' => 'integer', 'daily_budget' => 'float'];

    public function segments()
    {
        return $this->hasMany(SpinWheelSegment::class, 'campaign_id')->withoutGlobalScope('module')->orderBy('sort')->orderBy('id');
    }
}
