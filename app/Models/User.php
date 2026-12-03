<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Casts\EncryptedArrayFallback;
use App\Casts\EncryptedFallback;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The table associated with the model.
     */
    protected $table = 'cas_user.users';

    /**
     * The connection name for the model.
     */
    protected $connection = 'cas_user';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'email',
        'password',
        'role',
        'first_name',
        'last_name',
        'is_active',
        'last_login',
        'password_changed_at',
        'preferences',
        'two_factor_secret',
        'two_factor_enabled',
        'two_factor_backup_codes',
        'remember_token',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_backup_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_login' => 'datetime',
            'password_changed_at' => 'datetime',
            'preferences' => 'array',
            'two_factor_enabled' => 'boolean',
            'two_factor_secret' => EncryptedFallback::class,
            'two_factor_backup_codes' => EncryptedArrayFallback::class,
            'password' => 'hashed',
        ];
    }

    /**
     * Check if user is admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user is regular user
     */
    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    /**
     * Get full name
     */
    public function getFullNameAttribute(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    /**
     * Scope for active users
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for admin users
     */
    public function scopeAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    /**
     * Scope for regular users
     */
    public function scopeUsers($query)
    {
        return $query->where('role', 'user');
    }

    /**
     * User client links relationship
     */
    public function userClientLinks()
    {
        return $this->hasMany(UserClientLink::class, 'user_id');
    }

    /**
     * SSO tokens relationship
     */
    public function ssoTokens()
    {
        return $this->hasMany(SsoToken::class, 'user_id');
    }
}
