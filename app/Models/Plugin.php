<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An installed add-on (Settings > Add-ons). The files live in app/Modules/<slug>; this row keeps whether it is on and
 * its licence: the purchase code (encrypted, never sent to the panel), the Validator's answer and when it was checked.
 */
class Plugin extends Model
{
    protected $table = 'plugins';
    protected $guarded = [];
    protected $hidden = ['purchase_code', 'licence_token'];

    public const LICENCE_VALID = 'valid';
    public const LICENCE_INVALID = 'invalid';
    public const LICENCE_UNVERIFIED = 'unverified';

    protected $casts = [
        'manifest' => 'array',
        'lang_keys' => 'array',
        'enabled' => 'boolean',
        'purchase_code' => \App\Casts\SafeEncrypted::class,
        'licence_token' => \App\Casts\SafeEncrypted::class,
        'licence_verified_at' => 'datetime',
        'licence_checked_at' => 'datetime',
        'installed_at' => 'datetime',
    ];

    /** valid, or unverified (the stored code can not be read after an APP_KEY change): the add-on still runs. */
    public function licenceAllowsBoot(): bool
    {
        return in_array($this->licence_state, [self::LICENCE_VALID, self::LICENCE_UNVERIFIED], true);
    }

    public function setPurchaseCode(string $code): void
    {
        $this->purchase_code = $code;
        $this->purchase_code_last4 = substr($code, -4);
    }
}
