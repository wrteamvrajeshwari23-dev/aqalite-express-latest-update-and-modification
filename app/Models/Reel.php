<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A seller's short video, shown in the customer reels feed of its module, with products attached. */
class Reel extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public function products()
    {
        return $this->belongsToMany(Product::class, 'reel_products')->withPivot('sort')->orderBy('reel_products.sort');
    }
}
