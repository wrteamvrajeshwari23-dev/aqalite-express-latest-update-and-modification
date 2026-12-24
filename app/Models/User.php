<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
class User extends Authenticatable implements OAuthenticatable
{
    use SoftDeletes, \App\Traits\HasPrivateDocumentUrls;
    use HasApiTokens, HasFactory, Notifiable,HasRoles;

    protected $fillable = ['email','name','password','mobile','friends_code','language_id','custom_field_values'];

    /** Signed links for the customer's private documents (see HasPrivateDocumentUrls). */
    protected $appends = ['custom_field_urls'];

    protected $hidden = ['password', 'email_verification_code'];

    protected $casts = [
        'custom_field_values' => 'array',
        'email_verification_code' => \App\Casts\SealedCode::class, // encrypted at rest (EM-62)
    ];


    /**
     * The number the way it is stored from now on: digits only, no leading zeros ("09876543210" and "9876543210" are the
     * same person). Customers registered earlier may still be stored with the leading 0, so lookups use mobileVariants().
     */
    public static function canonicalMobile($mobile): string
    {
        return ltrim(preg_replace('/\D/', '', (string) $mobile), '0');
    }

    /** Every way the same number may be stored: without and with leading zero, and as sent. */
    public static function mobileVariants($mobile): array
    {
        $raw = trim((string) $mobile);
        $canonical = self::canonicalMobile($raw);
        if ($canonical === '') {
            return [$raw];
        }
        return array_values(array_unique([$canonical, '0' . $canonical, $raw]));
    }

    /** where mobile is this number, with or without its leading 0. */
    public function scopeWhereMobile($query, $mobile)
    {
        return $query->whereIn('mobile', self::mobileVariants($mobile));
    }

    public static $deactive = 0;
    public static $active = 1;
    public static $register = 2;

    public static $activeStatus = "Active";
    public static $deactiveStatus = "Deactive";
    public static $registerStatus = "Register";

    public function getProfileAttribute($value){
        if(trim((string) $value) == ""){
            return asset('images/user_default_profile.png');
        }
        return \App\Helpers\MediaStorage::url($value);
    }

    public function language()
    {
        return $this->belongsTo(\App\Models\Language::class, 'language_id');
    }
}
