<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\SignInLimits;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthService
{
    /** Session key of a sign-in that still needs the two-factor code. */
    public const PENDING_2FA = 'pending_2fa';

    private const PENDING_2FA_MINUTES = 10;

    public function login($loginInput, #[\SensitiveParameter] $password, $request, bool $remember = false)
    {
        $loginInput = trim((string) $loginInput);
        $limits = new SignInLimits($loginInput, $request);

        if ($refusal = $limits->take()) {
            return $refusal;
        }

        $user = $this->findActiveUser($loginInput);

        if (! $user) {
            // Hash anyway: an instant reply would tell that the account does
            // not exist.
            Hash::make($password);
        }

        if ($user && $this->passwordMatches($user, $password)) {
            $limits->succeeded();

            if ($user->usesTwoFactor()) {
                session()->put(self::PENDING_2FA, [
                    'user_id' => $user->id,
                    'password' => $this->fingerprint($user),
                    'remember' => $remember,
                    'expires_at' => now()->addMinutes(self::PENDING_2FA_MINUTES)->timestamp,
                ]);

                return ['status' => '2fa_required'];
            }

            $this->completeLogin($user, $request, $remember);

            return ['status' => 'success', 'user' => $user];
        }

        // Record every failed credential check as a "login" event so the
        // Dashboard failure count and success rate reflect reality.
        AuditLog::record([
            'user_id' => $user?->id,
            'event_type' => 'login',
            'action' => 'user_login_failed',
            'description' => 'Failed sign-in attempt',
            'details' => ['login' => $limits->nameForLog()],
            'success' => false,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $limits->failed();

        return ['status' => 'failed'];
    }

    /** The user whose password was right a moment ago and who still has to enter a code. */
    public function pendingUser(): ?User
    {
        $pending = session(self::PENDING_2FA);

        if (! $pending || $pending['expires_at'] < now()->timestamp) {
            return null;
        }

        $user = User::active()->where('two_factor_enabled', true)->find($pending['user_id']);

        // The old password no longer counts when it was changed in the meantime.
        return $user && hash_equals($this->fingerprint($user), $pending['password'] ?? '') ? $user : null;
    }

    /**
     * Sessions and "Remember me" cookies carry a fingerprint of the stored password,
     * see AuthenticateSession. The same password stored again has another one: that
     * ends all of them except this session.
     */
    public function signOutOtherDevices(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->update(['password' => $password]);
        $this->renewSession();
    }

    /** Give this session a new ID, so that a copied cookie of it no longer works. */
    public function renewSession(): void
    {
        session()->migrate(true);
    }

    private function fingerprint(User $user): string
    {
        return Auth::hashPasswordForCookie($user->getAuthPassword());
    }

    /**
     * Find an active user by username or email address in any spelling. Earlier
     * versions allowed accounts that differ only in capitals: for those, only the
     * exact spelling counts.
     */
    public function findActiveUser(string $loginInput): ?User
    {
        $column = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $users = User::active()->named($loginInput)->get();

        return $users->first(fn (User $user) => $user->{$column} === $loginInput)
            ?? ($users->containsOneItem() ? $users->first() : null);
    }

    public function completeLogin(User $user, $request, bool $remember = false)
    {
        $user->update(['last_login' => now()]);

        // Prevent session fixation: rotate the session id (and CSRF token)
        // immediately after successful credential verification, before
        // populating the authenticated identity into the session.
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }

        Auth::login($user, $remember && $this->supportsRememberMe());

        session([
            'user_id' => $user->id,
            'username' => $user->username,
            'role' => $user->role,
            'signed_in_at' => now()->getTimestamp(),
        ]);

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'login',
            'action' => 'user_login',
            'description' => "User {$user->username} logged in",
            'details' => ['ip' => $request->ip()],
            'success' => true,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    /**
     * Create an account that somebody asked for themselves. It stays switched
     * off until an administrator approves it: client applications trust the
     * email address of every active account, and nobody has checked this one.
     *
     * When the address is already known, nothing is created and its owner is told.
     * The visitor is not: anybody could find out that way who has an account.
     *
     * @param  array{username: string, email: string, password: string, first_name?: string|null, last_name?: string|null}  $data
     */
    public function register(#[\SensitiveParameter] array $data): void
    {
        $email = mb_strtolower($data['email']);
        // In both cases, because it takes long.
        $password = Hash::make($data['password']);

        if ($owner = User::named($email)->first()) {
            $this->tellOwnerAboutRegistration($owner);

            return;
        }

        $user = User::create([
            'username' => $data['username'],
            'email' => $email,
            'password' => $password,
            'role' => 'user',
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'is_active' => false,
        ]);

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'register',
            'action' => 'user_registration',
            'description' => "New user {$user->username} registered and waits for approval",
            'success' => true,
        ]);
    }

    /** Once a day at most: strangers can repeat this as often as they like. */
    private function tellOwnerAboutRegistration(User $owner): void
    {
        if (! Cache::add("registration-with-known-address:{$owner->id}", true, now()->addDay())) {
            return;
        }

        AuditLog::record([
            'user_id' => $owner->id,
            'event_type' => 'register',
            'action' => 'registration_with_known_address',
            'description' => "Somebody asked for a new account with the address of {$owner->username}",
            'success' => false,
        ]);

        // After the reply: the time it takes must not tell anything either.
        defer(fn () => rescue(fn () => app(SystemMailer::class)->send($owner->email, $owner->username, 'You already have an account', [
            "Somebody asked for a new account with your address. You already have one: \"{$owner->username}\".",
            'If that was you, sign in with it, or ask for a new password on the sign-in page. If it does not work, contact your administrator.',
            'If that was not you, ignore this message: nothing has changed.',
        ])));
    }

    public function logout($request)
    {
        if (Auth::check()) {
            AuditLog::record([
                'user_id' => Auth::id(),
                'event_type' => 'logout',
                'action' => 'logout',
                'description' => 'Logout event',
                'success' => true,
            ]);
        }

        Auth::logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    private function supportsRememberMe(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('cas_user.users', 'remember_token');
    }

    public function passwordMatches(User $user, #[\SensitiveParameter] string $password): bool
    {
        $hash = $user->password;

        if (preg_match('/^\$2[aby]\$/', $hash)) {
            // Other programs write $2a$ or $2b$ for what PHP calls $2y$.
            return Hash::check($password, substr_replace($hash, '$2y$', 0, 4));
        }

        return $this->verifyScryptPassword($password, $hash);
    }

    private function verifyScryptPassword(#[\SensitiveParameter] $password, $hash)
    {
        $parts = explode('.', $hash);

        // PHP needs an extension for scrypt. Without it, nobody can sign in with
        // such a hash and the user has to ask for a new password.
        if (count($parts) !== 2 || ! ctype_xdigit($parts[0]) || ! function_exists('scrypt')) {
            Log::warning('A stored password has a format that this server cannot check.');
            // As in login(): an instant reply would tell that the account exists.
            Hash::make($password);

            return false;
        }

        $storedHash = hex2bin($parts[0]);
        $salt = $parts[1];

        try {
            $hashedPassword = scrypt($password, $salt, 65536, 8, 1, 64);
        } catch (\Throwable $e) {
            Log::warning('Legacy scrypt password verification failed: ' . $e->getMessage());
            return false;
        }

        return hash_equals($storedHash, $hashedPassword);
    }
}
