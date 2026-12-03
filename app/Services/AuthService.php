<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthService
{
    public function login($loginInput, $password, $request, bool $remember = false)
    {
        $loginInput = trim((string) $loginInput);
        $user = $this->findActiveUser($loginInput);

        if ($user && $this->verifyPassword($password, $user->password)) {
            // Check for 2FA
            if ($user->two_factor_enabled && $user->two_factor_secret) {
                session([
                    'temp_user_id' => $user->id,
                    'temp_username' => $user->username,
                    'temp_role' => $user->role,
                    'temp_remember' => $remember,
                    '2fa_required' => true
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
            'details' => ['login' => mb_substr(mb_strtolower($loginInput), 0, 255)],
            'success' => false,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return ['status' => 'failed'];
    }

    /**
     * Resolve an active user by username or email.
     *
     * An exact match wins; otherwise fall back to a case-insensitive match so
     * "User" and "user" (or a mixed-case email) resolve to the same account.
     * The is_active filter applies to every branch.
     */
    public function findActiveUser(string $loginInput): ?User
    {
        if ($loginInput === '') {
            return null;
        }

        $column = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $user = User::where('is_active', true)->where($column, $loginInput)->first();

        if (! $user) {
            $lower = mb_strtolower($loginInput);
            $user = User::where('is_active', true)
                ->where(function ($query) use ($lower) {
                    $query->whereRaw('LOWER(email) = ?', [$lower])
                        ->orWhereRaw('LOWER(username) = ?', [$lower]);
                })
                ->orderBy('id')
                ->first();
        }

        return $user;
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

        session(['user_id' => $user->id, 'username' => $user->username, 'role' => $user->role]);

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

    public function register(array $data, $request)
    {
        $user = User::create([
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => 'user',
            'first_name' => $data['first_name'] ?? '',
            'last_name' => $data['last_name'] ?? '',
            'is_active' => true,
        ]);

        // Prevent session fixation on the new authenticated session.
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        Auth::login($user);

        session(['user_id' => $user->id, 'username' => $user->username, 'role' => $user->role]);

        AuditLog::create([
            'user_id' => $user->id,
            'event_type' => 'register',
            'action' => 'user_registration',
            'description' => "New user {$user->username} registered",
            'details' => ['ip' => $request->ip()],
            'success' => true,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $user;
    }

    public function logout($request)
    {
        $userId = auth()->id() ?? session('user_id');
        if ($userId) {
            $this->logAuditEvent($userId, 'logout', ['ip' => $request->ip()]);
        }

        Auth::logout();
        session()->flush();
    }

    private function supportsRememberMe(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('cas_user.users', 'remember_token');
    }

    private function verifyPassword($password, $hash)
    {
        if (preg_match('/^\$2[ayb]\$/', $hash)) {
            return Hash::check($password, $hash);
        }

        return $this->verifyScryptPassword($password, $hash);
    }

    private function verifyScryptPassword($password, $hash)
    {
        $parts = explode('.', $hash);
        if (count($parts) !== 2) {
            return false;
        }

        if (!ctype_xdigit($parts[0])) {
            return false;
        }

        $storedHash = hex2bin($parts[0]);
        $salt = $parts[1];

        // PHP does not ship a global scrypt() function and the project does not
        // polyfill one. Guard against a missing implementation so a legacy
        // (non-bcrypt) hash cannot fatal the login request — fail closed by
        // treating verification as invalid.
        if (!function_exists('scrypt')) {
            Log::warning('Legacy scrypt password verification attempted but scrypt() is unavailable.');
            return false;
        }

        try {
            $hashedPassword = scrypt($password, $salt, 65536, 8, 1, 64);
        } catch (\Throwable $e) {
            Log::warning('Legacy scrypt password verification failed: ' . $e->getMessage());
            return false;
        }

        return hash_equals($storedHash, $hashedPassword);
    }

    private function logAuditEvent($userId, $action, $details, $clientSystemId = null)
    {
        AuditLog::create([
            'user_id' => $userId,
            'client_system_id' => $clientSystemId,
            'event_type' => $action,
            'action' => $action,
            'description' => ucfirst($action) . ' event',
            'details' => $details,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'success' => true,
        ]);
    }
}
