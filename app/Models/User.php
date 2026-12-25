<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Casts\EncryptedArrayFallback;
use App\Casts\EncryptedFallback;
use App\Services\EmailChangeService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The table associated with the model.
     */
    protected $table = 'cas_user.users';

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
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
     * No two accounts share a name, see isTaken(). Requests for the same name wait
     * for each other, because the check does not see what another request has not
     * finished yet.
     *
     * @throws ValidationException
     */
    public function save(array $options = []): bool
    {
        $names = array_intersect_key($this->getDirty(), ['username' => true, 'email' => true]);

        if ($names === []) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($names, $options) {
            $locks = array_unique(array_map(mb_strtolower(...), $names));
            // Always in the same order, or two requests could wait for each other forever.
            sort($locks);

            foreach ($locks as $name) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["user name {$name}"]);
            }

            foreach ($names as $field => $name) {
                if (self::isTaken($name, $this->id)) {
                    throw ValidationException::withMessages([$field => "The {$field} has already been taken."]);
                }
            }

            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        // An account that is switched off keeps no sign-in for the day when it is
        // switched on again. For sessions in files, see AuthenticateSession.
        static::updating(function (self $user) {
            if ($user->isDirty('is_active') && ! $user->is_active) {
                $user->setRememberToken(Str::random(60));

                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
            }
        });

        // Whoever holds a link that is still open could undo the change of the
        // password, or take over the account with another address.
        static::updated(function (self $user) {
            if ($user->wasChanged('password')) {
                DB::table('cas_admin.password_resets')->where('email', mb_strtolower($user->email))->delete();
                EmailChangeService::cancel($user);
            }
        });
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
     * Whether sign-in asks for a code. The flag alone is not enough: without a
     * secret there is nothing to compare a code with.
     */
    public function usesTwoFactor(): bool
    {
        return $this->two_factor_enabled && filled($this->two_factor_secret);
    }

    /**
     * Get full name
     */
    public function getFullNameAttribute(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    /**
     * Whether another account already uses this name, as its username or as its
     * email address, in any spelling. Both are accepted for signing in, so one
     * account's username must not be another account's address.
     */
    public static function isTaken(string $name, ?int $exceptId = null): bool
    {
        return self::named($name)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * Whether another active account has the same username or address in other
     * capitals. Earlier versions allowed that. Client systems may take one of the
     * accounts for the other.
     */
    public function sharesNameWithAnother(): bool
    {
        return self::active()
            ->whereKeyNot($this->id)
            ->where(fn ($query) => $query->named($this->username)->orWhere(fn ($query) => $query->named($this->email)))
            ->exists();
    }

    /** The user's own username or email address that the given name spells in any way. */
    public function ownName(string $name): ?string
    {
        return collect([$this->username, $this->email])
            ->first(fn (string $own) => mb_strtolower($own) === mb_strtolower($name));
    }

    /** Accounts with this username or email address in any spelling. */
    public function scopeNamed($query, string $name)
    {
        $name = mb_strtolower(trim($name));

        return $query->where(fn ($query) => $query
            ->whereRaw('LOWER(username) = ?', [$name])
            ->orWhereRaw('LOWER(email) = ?', [$name]));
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
