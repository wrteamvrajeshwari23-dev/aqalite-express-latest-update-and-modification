<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Model;

class ScratchCardReward extends Model
{
    use HasModuleContext;   // per module: X-Module-Id picks the wheel / card rewards

    protected $table = 'scratch_card_rewards';
    protected $guarded = ['id'];
}
