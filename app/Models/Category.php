<?php

namespace App\Models;

use App\Support\RequestMemo;
use App\Traits\HasTranslations;
use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory, HasTranslations, HasModuleContext;

    protected $translatable = [
        'name',
        'subtitle',
        'meta_title',
        'meta_keywords',
        'schema_markup',
        'meta_description',
    ];

    protected $translationModel = 'CategoryTranslation';

    protected $appends = ['image_url','has_child','has_active_child','translations']; 

    protected $hidden = ['created_at','updated_at','deleted_at'];

    protected static function booted()
    {
        // Sellers' allowed categories are resolved live from this table (Seller::allowedCategoryIds); keep its memo fresh.
        static::saved(fn () => Seller::flushAllowedCategoryCache());
        static::deleted(fn () => Seller::flushAllowedCategoryCache());
    }

    public function getImageUrlAttribute(){
        if($this->image){
            return \App\Helpers\MediaStorage::url($this->image);
        }
        return \App\Helpers\CommonHelper::getPlaceholderImageUrl();
    }

    public function attributes(){
        return $this->belongsToMany(Attribute::class, 'attribute_category')->with('values');
    }

    public function parent(){
        return $this->hasOne(Category::class,'id','parent_id');
    }

    public function allParents() {
        return $this->parent()->with('allParents');
    }

    public function childs() {
        return $this->hasMany(Category::class,'parent_id','id');
    }

    public function allChilds() {
        return $this->childs()->with('allChilds');
    }

    public function activeChilds() {
        return $this->hasMany(Category::class,'parent_id','id')->where('status',1);
    }

    public function allActiveChilds() {
        return $this->activeChilds()->with('allActiveChilds');
    }

    public function catChilds() {
        return $this->hasMany(Category::class,'parent_id','id');
    }

    public function getHasChildAttribute(){
        if ($this->relationLoaded('catChilds')) {
            return $this->getRelation('catChilds')->count() > 0;
        }
        if (RequestMemo::enabled()) {
            // Every category of a list asked this one by one; answer them all from one query per request.
            return isset(self::parentIdSet(false)[(int) $this->id]);
        }
        return Category::where('parent_id', $this->id)->exists();
    }

    /**
     * Ids of the categories that have a child (any status, or only active children), from one query per read-only
     * request; same scopes as the per-category exists() checks, so the answer is the same.
     */
    private static function parentIdSet(bool $activeOnly): array
    {
        return RequestMemo::remember('category_parent_ids', $activeOnly ? 'active' : 'all', function () use ($activeOnly) {
            $ids = Category::query()
                ->when($activeOnly, fn ($q) => $q->where('status', 1))
                ->whereNotNull('parent_id')
                ->distinct()
                ->pluck('parent_id');

            return array_fill_keys($ids->map(fn ($id) => (int) $id)->all(), true);
        });
    }

    public function catActiveChilds() {
        return $this->hasMany(Category::class,'parent_id','id')->where('status',1)->with('catActiveChilds');
    }

    public function getHasActiveChildAttribute(){
        if ($this->relationLoaded('catActiveChilds')) {
            return $this->getRelation('catActiveChilds')->count() > 0;
        }
        if (RequestMemo::enabled()) {
            return isset(self::parentIdSet(true)[(int) $this->id]);
        }
        return Category::where('parent_id', $this->id)->where('status', 1)->exists();
    }
}
