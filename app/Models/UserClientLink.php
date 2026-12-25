<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserClientLink extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'cas_user.user_client_links';

    protected $fillable = [
        'user_id',
        'client_system_id',
        'linked_username',
        'is_active',
        'last_used',
        'permissions',
        'show_in_dashboard',
    ];

    /** Written by older versions only. Linking an account again clears it. */
    protected $hidden = [
        'encrypted_password',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'show_in_dashboard' => 'boolean',
        'last_used' => 'datetime',
        'permissions' => 'array',
    ];

    /**
     * The account in the client system that this link opens, or null when nothing
     * shows that it is the user's. Either its password was checked, or it has the
     * user's own name: today, not only when the link was made, because an address
     * can pass to somebody else.
     */
    public function accountName(): ?string
    {
        return $this->verified_username === $this->linked_username
            ? $this->linked_username
            : $this->user->ownName((string) $this->linked_username);
    }

    /** A link without a name only holds settings and stands for the user's own identity. */
    public function isProven(): bool
    {
        return $this->linked_username === null || $this->accountName() !== null;
    }

    /**
     * User relationship
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Client system relationship
     */
    public function clientSystem()
    {
        return $this->belongsTo(ClientSystem::class, 'client_system_id');
    }

    /**
     * Scope for active links
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Update last used timestamp
     */
    public function updateLastUsed()
    {
        $this->update(['last_used' => now()]);
    }
}