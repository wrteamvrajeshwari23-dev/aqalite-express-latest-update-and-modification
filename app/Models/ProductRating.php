<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;


class ProductRating extends Model
{
    use HasFactory, HasModuleContext;
  
    protected $hidden = ['created_at','deleted_at'];

   
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->select(['id', 'name', 'profile']);
    } 
    public function images(){

        return $this->hasMany(RatingImages::class,'product_rating_id','id');
    }

    public function getImageUrlAttribute(){

        if($this->image){
            $image_url = \App\Helpers\MediaStorage::url($this->image);
        }else{
            $image_url = \App\Helpers\CommonHelper::getPlaceholderImageUrl();
        }
        return $image_url;
    }
}
