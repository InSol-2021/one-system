<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\AuditLog;
use Symfony\Component\HttpFoundation\Response;

class AccountLockoutMiddleware
{
    public const MAX_ATTEMPTS = 5;
    public const ATTEMPT_WINDOW_SECONDS = 900;
    public const LOCKOUT_MINUTES = 30;

    /**
     * Lock an identifier for LOCKOUT_MINUTES after MAX_ATTEMPTS failed logins
     * within ATTEMPT_WINDOW_SECONDS.
     *
     * The individual failed attempt is audited by AuthService (event_type
     * "login", success=false) so it is counted on the Dashboard; this
     * middleware only records the lockout events themselves.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $identifier = $request->input('login')
            ?? $request->input('email')
            ?? $request->input('username');

        if (! is_string($identifier) || trim($identifier) === '') {
            return $next($request);
        }

        $identifierKey = self::normalize($identifier);
        $lockoutKey = 'account-lockout:' . $identifierKey;
        $attemptsKey = 'failed-attempts:' . $identifierKey;
        $ip = $request->ip();

        if (Cache::has($lockoutKey)) {
            $lockoutUntil = Cache::get($lockoutKey);
            $remainingMinutes = max(1, (int) ceil((strtotime($lockoutUntil) - time()) / 60));

            AuditLog::record([
                'event_type' => 'account_locked',
                'action' => 'login_attempt_while_locked',
                'description' => 'Sign-in attempt while account was temporarily locked',
                'details' => [
                    'login' => $identifierKey,
                    'lockout_until' => $lockoutUntil,
                    'remaining_minutes' => $remainingMinutes,
                ],
                'success' => false,
                'ip_address' => $ip,
                'user_agent' => $request->userAgent(),
            ]);

            $message = "Too many failed sign-in attempts. Please try again in {$remainingMinutes} minute(s).";

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => $message,
                    'remaining_minutes' => $remainingMinutes,
                ], 423);
            }

            return redirect()->route('login')
                ->withErrors(['error' => $message])
                ->withInput($request->only('login'));
        }

        $response = $next($request);

        if (self::isFailedLogin($response)) {
            $this->handleFailedAttempt($identifierKey, $request);
        } elseif ($response->isRedirection() || $response->isSuccessful()) {
            Cache::forget($attemptsKey);
        }

        return $response;
    }

    public static function normalize(string $identifier): string
    {
        return mb_strtolower(trim($identifier));
    }

    /**
     * Detect a failed credential check from the auth outcome.
     *
     * - API/JSON flow: failure returns HTTP 401.
     * - Web flow: failure is a redirect carrying the "error" bag.
     * Validation failures (missing fields, bad captcha) use other keys and
     * are deliberately not counted as credential failures.
     */
    public static function isFailedLogin(Response $response): bool
    {
        $status = $response->getStatusCode();

        if ($status === 401) {
            return true;
        }

        if ($status >= 300 && $status < 400) {
            $errors = session()->get('errors');

            return $errors !== null && $errors->getBag('default')->has('error');
        }

        return false;
    }

    private function handleFailedAttempt(string $identifier, Request $request): void
    {
        $attemptsKey = 'failed-attempts:' . $identifier;
        $lockoutKey = 'account-lockout:' . $identifier;

        $attempts = (int) Cache::get($attemptsKey, 0) + 1;
        Cache::put($attemptsKey, $attempts, self::ATTEMPT_WINDOW_SECONDS);

        if ($attempts < self::MAX_ATTEMPTS) {
            return;
        }

        $lockoutUntil = now()->addMinutes(self::LOCKOUT_MINUTES)->toDateTimeString();
        Cache::put($lockoutKey, $lockoutUntil, self::LOCKOUT_MINUTES * 60);
        Cache::forget($attemptsKey);

        AuditLog::record([
            'event_type' => 'account_locked',
            'action' => 'account_locked_failed_attempts',
            'description' => 'Account temporarily locked after repeated failed sign-in attempts',
            'details' => [
                'login' => $identifier,
                'failed_attempts' => $attempts,
                'lockout_until' => $lockoutUntil,
                'lockout_duration_minutes' => self::LOCKOUT_MINUTES,
            ],
            'success' => false,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Log::warning('Account locked for excessive failed login attempts', [
            'login' => $identifier,
            'ip_address' => $request->ip(),
            'attempts' => $attempts,
            'lockout_until' => $lockoutUntil,
        ]);
    }
}
