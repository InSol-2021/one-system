<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthenticated
{
    /**
     * Ensure the request is from a signed-in user. The Auth guard returns
     * active users only (see config/auth.php), so a deactivated account loses
     * access with its next request.
     *
     * On failure: redirect to the login route for web requests, or return a
     * 401 JSON response for API/expectsJson requests.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return $this->unauthenticated($request);
        }

        // Older code reads the user from these session keys.
        $request->session()->put('user_id', $user->getKey());
        $request->session()->put('username', $user->username);
        $request->session()->put('role', $user->role);

        return $next($request);
    }

    /**
     * Build the response for an unauthenticated request.
     */
    protected function unauthenticated(Request $request): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return redirect()->guest(route('login'));
    }
}
