<?php

namespace App\Models;

use App\Traits\HasTranslations;
use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    use HasFactory, HasTranslations, HasModuleContext;

    protected $appends = ['image_url','is_applicable','validity','validity_status'];    
    protected $translatable = ['message'];
    protected $translationForeignKey = 'promo_code_id';

    public function users()
    {
        return $this->belongsToMany(User::class, 'promo_code_users', 'promo_code_id', 'user_id')->withTimestamps();
    }

    /** Whether the given user may use this code (always true for 'all' codes). */
    public function isAvailableToUser($user_id): bool
    {
        if (($this->applicable_type ?? 'all') !== 'specific') {
            return true;
        }
        return $this->users()->where('users.id', $user_id)->exists();
    }

    public function getImageUrlAttribute(){

        $image_url = '';
        if($this->image){
            $image_url = \App\Helpers\MediaStorage::url($this->image);
        } else {
            $image_url = \App\Helpers\CommonHelper::getPlaceholderImageUrl();
        }
        return $image_url;
    }

    public function getIsApplicableAttribute()
    {
        $start_date = $this->start_date;
        $end_date = $this->end_date;
        $current_date = now(); // Use Laravel's now() helper for consistent timezone

        // Convert dates to Carbon instances for proper comparison
        $start = \Carbon\Carbon::parse($start_date);
        // end_date is a DATE: the code stays valid for the whole last day (checkout accepts it then too).
        $end = \Carbon\Carbon::parse($end_date)->endOfDay();

        // Check if current date is within the valid range
        if ($current_date->lt($start)) {
            // Current date is before start date
            return 0;
        }

        if ($current_date->gt($end)) {
            // Current date is after end date
            return 0;
        }

        // Current date is within the valid range (inclusive of start and end dates)
        return 1;
    }

    /**
     * 'upcoming' (start date still ahead), 'active' (within start..end day) or 'expired' (end day passed),
     * computed in the app time zone. A future code used to show "Expired" (ADMIN-44).
     */
    public function getValidityStatusAttribute(): string
    {
        $now = now();
        if ($this->start_date && $now->lt(\Carbon\Carbon::parse($this->start_date))) {
            return 'upcoming';
        }
        if ($this->end_date && $now->gt(\Carbon\Carbon::parse($this->end_date)->endOfDay())) {
            return 'expired';
        }
        return 'active';
    }

    public function getValidityAttribute(){
        return match ($this->validity_status) {
            'upcoming' => __('upcoming'),
            'expired' => __('expired'),
            default => __('active'),
        };
    }



}
