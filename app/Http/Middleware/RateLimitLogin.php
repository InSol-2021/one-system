<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class RateLimitLogin
{
    /**
     * Limit failed login attempts to 5 per minute per IP + identifier.
     * Successful logins clear the counter.
     */
    public function handle(Request $request, Closure $next): HttpResponse
    {
        $key = $this->resolveKey($request);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $message = "Too many sign-in attempts. Please try again in {$seconds} seconds.";

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => $message,
                    'retry_after' => $seconds,
                ], 429);
            }

            return redirect()->route('login')
                ->withErrors(['throttle' => $message])
                ->withInput($request->only('login'));
        }

        $response = $next($request);

        if (AccountLockoutMiddleware::isFailedLogin($response)) {
            RateLimiter::hit($key, 60);
        } elseif ($response->isRedirection() || $response->isSuccessful()) {
            RateLimiter::clear($key);
        }

        return $response;
    }

    private function resolveKey(Request $request): string
    {
        $identifier = $request->input('login')
            ?? $request->input('email')
            ?? $request->input('username')
            ?? '';

        return 'login-attempts:' . $request->ip() . '|' . AccountLockoutMiddleware::normalize((string) $identifier);
    }
}
