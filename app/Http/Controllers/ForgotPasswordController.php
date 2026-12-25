<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Rules\PasswordComplexity;
use App\Services\SystemMailer;
use App\Support\SignInLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    public function showForgotForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request, SystemMailer $mailer)
    {
        $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $settings = SecuritySetting::current();

        if (! $settings->enable_forgot_password) {
            return back()->withErrors(['email' => 'Password reset is currently disabled.']);
        }

        if (! $mailer->isConfigured()) {
            return back()->withErrors(['email' => 'This system cannot send email yet. Please ask your administrator to reset your password.']);
        }

        $email = mb_strtolower(trim($request->email));

        // Runs after the reply is sent. Neither the wording nor the time it
        // takes may tell whether an account with this address exists.
        defer(fn () => $this->mailResetLink($mailer, $email, $settings));

        return back()->with('message', 'If an account with that email exists, a password reset link has been sent.');
    }

    public function showResetForm(Request $request, $token)
    {
        $email = $request->query('email');

        return view('auth.reset-password', ['token' => $token, 'email' => is_string($email) ? $email : '']);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => ['required', 'string', 'max:255', 'confirmed', new PasswordComplexity()],
        ]);

        $email = mb_strtolower(trim($request->email));

        $validToken = SecuritySetting::current()->enable_forgot_password && DB::table('cas_admin.password_resets')
            ->where('email', $email)
            ->where('token', $this->hashToken($request->token))
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->exists();

        $user = $validToken ? $this->findByEmail($email) : null;

        if (! $user) {
            return back()->withErrors(['email' => 'This password reset token is invalid or has expired.']);
        }

        // Only now: the reply would tell others whether they guessed the user name.
        $request->validate(['password' => [new PasswordComplexity($user)]]);

        // A new password also ends every other session and "remember me" sign-in
        // of this user, see AuthenticateSession, and all open reset links, see User.
        $user->update([
            'password' => $request->password,
            'password_changed_at' => now(),
        ]);
        SignInLimits::unlockPassword($user);

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'password_reset',
            'action' => 'password_reset_completed',
            'description' => "Password reset completed for {$user->username}",
            'success' => true,
        ]);

        return redirect('/auth/login')->with('message', 'Your password has been reset successfully. Please log in with your new password.');
    }

    /**
     * A fast hash is enough for a long random token. A slow one would let the
     * reply time show whether a reset is pending for an address.
     */
    private function hashToken(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Nobody when several accounts have the address, which earlier versions
     * allowed in different capitals. A link must not open the account of another.
     */
    private function findByEmail(string $email): ?User
    {
        $users = User::active()->whereRaw('LOWER(email) = ?', [$email])->get();

        return $users->containsOneItem() ? $users->first() : null;
    }

    private function mailResetLink(SystemMailer $mailer, string $email, object $settings): void
    {
        $user = $this->findByEmail($email);

        if (! $user) {
            return;
        }

        $recentRequests = DB::table('cas_admin.password_resets')
            ->where('email', $email)
            ->where('created_at', '>', now()->subHour())
            ->count();

        if ($recentRequests >= $settings->max_reset_attempts) {
            return;
        }

        $token = Str::random(64);

        $id = DB::table('cas_admin.password_resets')->insertGetId([
            'email' => $email,
            'token' => $this->hashToken($token),
            'expires_at' => now()->addMinutes($settings->password_reset_expiry),
            'created_at' => now(),
        ]);

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'password_reset',
            'action' => 'password_reset_requested',
            'description' => "Password reset requested for {$user->username}",
            'success' => true,
        ]);

        try {
            $mailer->sendLink(
                $user->email,
                $user->username,
                'Reset your password',
                [
                    'Somebody asked to reset the password of your account.',
                    "If that was you, open the link below within {$settings->password_reset_expiry} minutes. If not, ignore this message: your password stays the same.",
                ],
                'Reset password',
                route('password.reset', ['token' => $token, 'email' => $user->email], absolute: false)
            );
        } catch (\Throwable $e) {
            Log::error('Password reset email failed', ['error' => $e->getMessage()]);
            // It must not count as one of the few messages allowed in an hour.
            DB::table('cas_admin.password_resets')->delete($id);
        }
    }
}
