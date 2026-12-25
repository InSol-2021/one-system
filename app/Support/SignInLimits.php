<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Stops password guessing: a few wrong passwords lock the name they were tried
 * for, and one address cannot simply go on with other names. Two-factor codes
 * have a counter of their own for each account.
 *
 * The username and the email address of an account are counted apart. A shared
 * count would tell a stranger which address belongs to which username.
 */
final class SignInLimits
{
    public const WRONG_CODES = 5;
    public const WITHIN_SECONDS = 900;
    private const WRONG_PASSWORDS = 5;
    private const ADDRESS_WINDOW_SECONDS = 600;

    private readonly string $login;
    private readonly string $address;

    public function __construct(string $login, private readonly Request $request)
    {
        $this->login = mb_strtolower(trim($login));
        $this->address = 'sign-in-address:' . Sender::network($request);
    }

    /**
     * Count an attempt before its password is checked. Returns the reply for
     * the caller when no attempt is left.
     *
     * @return array{status: string, minutes?: int, seconds?: int}|null
     */
    public function take(): ?array
    {
        if ($refusal = $this->refusalWhileLocked()) {
            return $refusal;
        }

        $perAddress = (int) config('auth.sign_in.failures_per_address');

        foreach ([[$this->address, $perAddress, self::ADDRESS_WINDOW_SECONDS],
            [self::key($this->login), self::WRONG_PASSWORDS, self::WITHIN_SECONDS]] as [$key, $max, $seconds]) {
            if (! Attempts::take($key, $max, $seconds)) {
                return ['status' => 'throttled', 'seconds' => Attempts::secondsLeft($key)];
            }
        }

        // Another request may have set the lock in the meantime. That also starts
        // a new count, which must not give new attempts.
        return $this->refusalWhileLocked();
    }

    /** The password was right. Only failures count against the address. */
    public function succeeded(): void
    {
        Attempts::clear(self::key($this->login));
        Attempts::giveBack($this->address, self::ADDRESS_WINDOW_SECONDS);
    }

    public function failed(): void
    {
        if (Attempts::used(self::key($this->login)) < self::WRONG_PASSWORDS) {
            return;
        }

        $minutes = min(1440, max(5, (int) SecuritySetting::current()->lockout_duration));
        $until = now()->addMinutes($minutes);

        if (! Cache::add(self::lockKey($this->login), $until->timestamp, $until)) {
            return;
        }

        Attempts::clear(self::key($this->login));

        AuditLog::record($this->auditEntry(
            'account_locked_failed_attempts',
            'Account temporarily locked after repeated failed sign-in attempts',
            [
                'failed_attempts' => self::WRONG_PASSWORDS,
                'lockout_until' => $until->toDateTimeString(),
                'lockout_duration_minutes' => $minutes,
            ]
        ));

        Log::warning('Account locked after repeated failed sign-in attempts', ['ip_address' => $this->request->ip()]);
    }

    /** Minutes until the user can sign in again, 0 when nothing is locked. */
    public static function minutesLockedFor(User $user): int
    {
        $codes = self::codes($user);

        return max(
            self::minutesLocked($user->username),
            self::minutesLocked($user->email),
            Attempts::used($codes) < self::WRONG_CODES ? 0 : Attempts::minutesLeft($codes)
        );
    }

    public static function unlock(User $user): void
    {
        self::unlockPassword($user);
        Attempts::clear(self::codes($user));
    }

    /**
     * After a new password. The count of two-factor codes goes on: whoever reads
     * the user's mail could otherwise get new guesses with every reset.
     */
    public static function unlockPassword(User $user): void
    {
        foreach ([$user->username, $user->email] as $login) {
            Cache::forget(self::lockKey($login));
            Attempts::clear(self::key($login));
        }
    }

    /**
     * What to write to the audit log. People sometimes type their password as the
     * name, so a name that no account has is replaced by a code: the same one for
     * the same input.
     */
    public function nameForLog(): string
    {
        return User::named($this->login)->exists()
            ? $this->login
            : 'unknown name #' . substr(hash_hmac('sha256', $this->login, config('app.key')), 0, 8);
    }

    /**
     * The counter for two-factor codes. It belongs to the account and not to the
     * session, so that signing in again does not give new attempts.
     */
    public static function codes(User $user): string
    {
        return "2fa:{$user->id}";
    }

    /** @return array{status: string, minutes: int}|null */
    private function refusalWhileLocked(): ?array
    {
        $minutes = self::minutesLocked($this->login);

        if ($minutes === 0) {
            return null;
        }

        AuditLog::recordOnce("sign-in while locked {$this->login}", $this->auditEntry(
            'login_attempt_while_locked',
            'Sign-in attempt while account was temporarily locked',
            ['remaining_minutes' => $minutes]
        ));

        return ['status' => 'locked', 'minutes' => $minutes];
    }

    private static function minutesLocked(string $login): int
    {
        $until = (int) Cache::get(self::lockKey($login));

        return max(0, (int) ceil(($until - now()->timestamp) / 60));
    }

    private static function lockKey(string $login): string
    {
        return self::key($login) . ':locked';
    }

    private static function key(string $login): string
    {
        return 'sign-in:' . hash('sha256', mb_strtolower(trim($login)));
    }

    private function auditEntry(string $action, string $description, array $details): array
    {
        return [
            'event_type' => 'account_locked',
            'action' => $action,
            'description' => $description,
            'details' => ['login' => $this->nameForLog()] + $details,
            'success' => false,
        ];
    }
}
