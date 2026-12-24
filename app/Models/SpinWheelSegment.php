<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Model;

class SpinWheelSegment extends Model
{
    use HasModuleContext;   // per module: X-Module-Id picks the wheel / card rewards

    protected $table = 'spin_wheel_segments';
    protected $guarded = ['id'];
}
