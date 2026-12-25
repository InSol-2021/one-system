<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Counts attempts at guessing a password or a code.
 *
 * Take an attempt before checking the guess and clear the counter when the
 * guess was right. The lock matters because the file cache, which small
 * installations use, does not count atomically: without it, guesses sent at the
 * same moment would be counted as one.
 */
final class Attempts
{
    /** Count one attempt. Returns false once $max attempts have been used. */
    public static function take(string $key, int $max, int $seconds): bool
    {
        return Cache::lock("attempts:{$key}", 10)->block(5, function () use ($key, $max, $seconds) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return false;
            }

            RateLimiter::hit($key, $seconds);

            return true;
        });
    }

    public static function clear(string $key): void
    {
        RateLimiter::clear($key);
    }

    /** Return an attempt that turned out not to be a failed guess. */
    public static function giveBack(string $key, int $seconds): void
    {
        Cache::lock("attempts:{$key}", 10)->block(5, function () use ($key, $seconds) {
            if (RateLimiter::attempts($key) > 0) {
                RateLimiter::decrement($key, $seconds);
            }
        });
    }

    public static function used(string $key): int
    {
        return (int) RateLimiter::attempts($key);
    }

    /** Seconds until new attempts are allowed, at least one. */
    public static function secondsLeft(string $key): int
    {
        return max(1, RateLimiter::availableIn($key));
    }

    /** The same in whole minutes. */
    public static function minutesLeft(string $key): int
    {
        return (int) ceil(self::secondsLeft($key) / 60);
    }
}
