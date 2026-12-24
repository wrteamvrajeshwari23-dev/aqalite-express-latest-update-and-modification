<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Model;

/** A saved, reusable Home/Page Builder section ("Save as template"), kept per module. */
class HomeLayoutTemplate extends Model
{
    use HasModuleContext;

    protected $table = 'home_layout_templates';
    protected $guarded = [];

    protected $casts = [
        'module_id'    => 'integer',
        'section_json' => 'array',
        'created_by'   => 'integer',
    ];
}
