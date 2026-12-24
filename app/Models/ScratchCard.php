<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScratchCard extends Model
{
    protected $table = 'scratch_cards';
    protected $guarded = ['id'];
    protected $casts = ['available_at' => 'datetime', 'expires_at' => 'datetime', 'scratched_at' => 'datetime', 'reward_value' => 'float'];
}
