<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResumesSso;
use App\Models\AuditLog;
use App\Services\AuthService;
use App\Services\TwoFactorService;
use App\Support\Attempts;
use App\Support\SignInLimits;
use Illuminate\Http\Request;

/**
 * The second step of signing in. The first step (AuthService::login) has
 * checked the password and left the account in the session, not signed in.
 */
class Auth2FAController extends Controller
{
    use ResumesSso;

    public function __construct(
        private readonly AuthService $authService,
        private readonly TwoFactorService $twoFactor,
    ) {
    }

    public function show2FA()
    {
        return $this->authService->pendingUser() ? view('auth.2fa') : redirect()->route('login');
    }

    public function verify2FA(Request $request)
    {
        $request->validate(['code' => 'required|string|max:20']);

        $user = $this->authService->pendingUser();

        if (! $user) {
            return $this->startOver('Your sign-in has expired. Please enter your password again.');
        }

        $attempts = SignInLimits::codes($user);

        if (! Attempts::take($attempts, SignInLimits::WRONG_CODES, SignInLimits::WITHIN_SECONDS)) {
            return $this->startOver('Too many wrong codes. Please try again in ' . Attempts::minutesLeft($attempts) . ' minute(s).');
        }

        if (! $this->twoFactor->verify($user, $request->input('code'))) {
            AuditLog::record([
                'user_id' => $user->id,
                'event_type' => 'authentication',
                'action' => '2fa_verification_failed',
                'description' => 'Failed 2FA verification attempt',
                'success' => false,
            ]);

            return back()->withErrors(['code' => 'Invalid or already used code. Please try the next one.']);
        }

        Attempts::clear($attempts);
        $remember = (bool) $request->session()->pull(AuthService::PENDING_2FA)['remember'];
        $this->authService->completeLogin($user, $request, $remember);

        return $this->afterSignIn($user, $request);
    }

    private function startOver(string $message)
    {
        session()->forget(AuthService::PENDING_2FA);

        return redirect()->route('login')->withErrors(['error' => $message]);
    }
}
