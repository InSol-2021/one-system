<?php

namespace App\Http\Middleware;

use App\Models\SecuritySetting;
use Closure;
use Illuminate\Session\Middleware\AuthenticateSession as LaravelAuthenticateSession;

/**
 * Laravel ends the sessions of a user whose password has changed. This also ends
 * a session some time after the sign-in, however busy it is. Otherwise a stolen
 * cookie would work for as long as somebody keeps using it.
 */
class AuthenticateSession extends LaravelAuthenticateSession
{
    public function handle($request, Closure $next)
    {
        $session = $request->session();
        $oldest = now()->subMinutes(config('session.max_age'))->getTimestamp();

        // Zero: signed in at an earlier version of One System, nobody knows when.
        if ($session->has($this->guard()->getName())
            && $session->get('signed_in_at', 0) < max($oldest, SecuritySetting::signInsValidFrom())) {
            $session->invalidate();
        }

        // The account was switched off. Without this, the session would work again
        // as soon as somebody switches the account on.
        if (! $request->user() && $session->has($this->guard()->getName())) {
            $session->invalidate();
        }

        // Not set after a sign-in by "Remember me", which happens right here.
        if ($request->user() && ! $session->has('signed_in_at')) {
            $session->put('signed_in_at', now()->getTimestamp());
        }

        return parent::handle($request, $next);
    }
}
