<?php

namespace App\Models;

use App\Casts\EncryptedArrayFallback;
use App\Casts\EncryptedFallback;
use Illuminate\Database\Eloquent\Model;

/**
 * Two-factor data of earlier versions. It is stored with the user now; only
 * backup codes are still read from here, see TwoFactorService.
 */
class UserSecurity extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'cas_user.user_security';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'two_factor_secret',
        'two_factor_enabled',
        'two_factor_backup_codes',
        'two_factor_setup_at',
        'password_reset_required',
        'failed_login_attempts',
        'locked_until',
        'security_preferences',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'two_factor_enabled' => 'boolean',
        'two_factor_secret' => EncryptedFallback::class,
        'two_factor_backup_codes' => EncryptedArrayFallback::class,
        'two_factor_setup_at' => 'datetime',
        'password_reset_required' => 'boolean',
        'locked_until' => 'datetime',
        'security_preferences' => 'array',
    ];
}
