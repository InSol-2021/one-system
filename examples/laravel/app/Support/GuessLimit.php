<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Stops people from guessing passwords.
 *
 * Counts wrong passwords for 15 minutes: for each account, and for each address,
 * so that nobody can try one password on many accounts. The counts are in the
 * cache. If your app runs on several servers, use a cache that they share.
 */
class GuessLimit
{
    private const WINDOW_SECONDS = 15 * 60;
    private const PER_ACCOUNT = 10;
    private const PER_ADDRESS = 100; // All password checks of the CAS server come from one address.

    /**
     * Call this before each password check.
     *
     * The password counts as wrong until takeBack(). Otherwise many requests at the
     * same moment would all pass.
     *
     * @return bool false after too many wrong passwords: do not check this one
     */
    public function tryCount(string $username, string $address): bool
    {
        $limits = $this->limits($username, $address);

        try {
            return $this->oneAtATime(function () use ($limits) {
                foreach ($limits as $key => $most) {
                    if (RateLimiter::tooManyAttempts($key, $most)) {
                        return false;
                    }
                }
                foreach ($limits as $key => $most) {
                    RateLimiter::hit($key, self::WINDOW_SECONDS);
                }

                return true;
            });
        } catch (LockTimeoutException $e) {
            return false; // too many requests at once
        }
    }

    /** Call this after a correct password. */
    public function takeBack(string $username, string $address): void
    {
        try {
            $this->oneAtATime(function () use ($username, $address) {
                foreach ($this->limits($username, $address) as $key => $most) {
                    RateLimiter::decrement($key, self::WINDOW_SECONDS);
                }
            });
        } catch (LockTimeoutException $e) {
            // The password was correct. It counts as one wrong try for 15 minutes.
        }
    }

    /** The file cache loses counts if two requests write them at the same moment. */
    private function oneAtATime(callable $work)
    {
        return Cache::lock('guess-limit', 10)->betweenBlockedAttemptsSleepFor(20)->block(5, $work);
    }

    /** @return array<string, int> key => how many wrong passwords it allows */
    private function limits(string $username, string $address): array
    {
        return [
            // Unknown names count too. Otherwise the reply tells who has an account.
            'account ' . Str::substr(Str::lower($username), 0, 100) => self::PER_ACCOUNT,
            'address ' . $address => self::PER_ADDRESS,
        ];
    }
}
