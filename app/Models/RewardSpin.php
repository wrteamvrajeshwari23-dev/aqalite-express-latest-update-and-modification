<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RewardSpin extends Model
{
    protected $table = 'reward_spins';
    protected $guarded = ['id'];
    protected $casts = ['available_at' => 'datetime', 'expires_at' => 'datetime', 'used_at' => 'datetime', 'reward_value' => 'float'];
}
