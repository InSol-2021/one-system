<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ClientSystem extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'cas_admin.client_systems';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'client_id',
        'client_secret',
        'description',
        'callback_url',
        'allowed_scopes',
        'is_active',
        'credentials_viewed',
        'credentials_viewed_at',
        'credentials_viewed_by',
        'credentials_shown',
        'credentials_regenerated_at',
        'credentials_regenerated_by',
        'server_config',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'client_secret',
        'webhook_secret', // no longer used, but older rows hold a hash
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'allowed_scopes' => 'array',
        'server_config' => 'array',
        'is_active' => 'boolean',
        'credentials_viewed' => 'boolean',
        'credentials_shown' => 'boolean',
        'credentials_viewed_at' => 'datetime',
        'credentials_regenerated_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the user client systems for this client system.
     */
    public function userClientSystems()
    {
        return $this->hasMany(UserClientLink::class, 'client_system_id');
    }

    /**
     * Get the users linked to this client system.
     */
    public function users()
    {
        return $this->belongsToMany(User::class, 'user_client_links', 'client_system_id', 'user_id')
            ->withPivot(['linked_username', 'is_active', 'last_used'])
            ->withTimestamps();
    }

    /**
     * Scope to get only active client systems.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** By the client ID from the admin panel, or by the number of the row. */
    public static function findByAnyId(string $id): ?self
    {
        return self::where('client_id', $id)->first() ?? (ctype_digit($id) ? self::find((int) $id) : null);
    }

    /** Names are compared in any spelling: people choose a system by its name. */
    public static function nameIsTaken(string $name, ?int $exceptId = null): bool
    {
        return self::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public static function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Replace the secret and end the sign-ins that were requested with the old
     * one. Only a hash is stored: the caller has to show the returned secret.
     */
    public function renewSecret(): string
    {
        $secret = self::newSecret();

        DB::transaction(function () use ($secret) {
            $this->update([
                'client_secret' => $secret,
                'credentials_shown' => false,
                'credentials_regenerated_at' => now(),
                'credentials_regenerated_by' => Auth::id(),
            ]);

            SsoToken::where('client_system_id', $this->id)->update(['is_active' => false]);
        });

        return $secret;
    }

    /** Record what somebody did with this client. */
    public function audit(string $eventType, string $action, string $description, array $details = []): void
    {
        AuditLog::record([
            'user_id' => Auth::id(),
            'client_system_id' => $this->id,
            'event_type' => $eventType,
            'action' => $action,
            'description' => $description,
            'details' => ['client_name' => $this->name, 'client_id' => $this->client_id] + $details,
            'success' => true,
        ]);
    }

    /**
     * Check if the client system is active.
     */
    public function isActive()
    {
        return $this->is_active === true;
    }

    /**
     * Determine whether the given value already looks like a bcrypt hash.
     */
    protected function looksHashed($value): bool
    {
        return is_string($value)
            && (str_starts_with($value, '$2y$') || str_starts_with($value, '$2a$'));
    }

    /**
     * Hash the client secret on assignment unless it already looks hashed
     * (prevents double-hashing of already-stored values).
     */
    public function setClientSecretAttribute($value): void
    {
        if ($value === null || $value === '' || $this->looksHashed($value)) {
            $this->attributes['client_secret'] = $value;

            return;
        }

        $this->attributes['client_secret'] = Hash::make($value);
    }

    /**
     * Verify a plaintext client secret against the stored value.
     *
     * Works before and after the hashing migration: if the stored value is a
     * bcrypt hash, use Hash::check; otherwise fall back to a constant-time
     * comparison against the legacy plaintext value.
     */
    public function verifyClientSecret(#[\SensitiveParameter] ?string $plain): bool
    {
        return $this->verifySecret($this->attributes['client_secret'] ?? null, $plain);
    }

    /**
     * Shared verification helper for hashed-or-legacy-plaintext secrets.
     */
    protected function verifySecret(#[\SensitiveParameter] ?string $stored, #[\SensitiveParameter] ?string $plain): bool
    {
        if ($stored === null || $stored === '' || $plain === null || $plain === '') {
            return false;
        }

        if ($this->looksHashed($stored)) {
            return Hash::check($plain, $stored);
        }

        return hash_equals($stored, $plain);
    }
}