<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One rejection of a seller / delivery boy registration request (short history: number, date, reason, permanent flag).
 * No field values, files or snapshots are kept here.
 */
class RegistrationRejection extends Model
{
    public const TYPE_SELLER = 'seller';
    public const TYPE_DELIVERY_BOY = 'delivery_boy';

    public $timestamps = false;

    protected $table = 'registration_rejections';

    protected $fillable = ['subject_type', 'subject_id', 'rejection_no', 'reason', 'permanent', 'rejected_by', 'created_at'];

    protected $casts = [
        'permanent' => 'boolean',
        'rejection_no' => 'integer',
        'created_at' => 'datetime',
    ];
}
