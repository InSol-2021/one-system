<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Attempts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes a user's email address after its owner has confirmed it.
 *
 * Client applications sign people in by this address, so an unconfirmed one
 * would let a user claim somebody else's account there.
 */
class EmailChangeService
{
    private const VALID_MINUTES = 60;

    /** For one user, and to one address. */
    private const MESSAGES_PER_HOUR = 5;

    public function __construct(private readonly SystemMailer $mailer)
    {
    }

    /**
     * @throws ValidationException
     */
    public function request(User $user, string $email): void
    {
        if (! $this->mailer->isConfigured()) {
            $this->refuse('This system cannot send email yet, so the new address cannot be confirmed. Please ask your administrator to change it.');
        }

        if (User::isTaken($email, $user->id)) {
            $this->refuse('The email has already been taken.');
        }

        foreach (["user:{$user->id}", 'address:' . sha1(mb_strtolower($email))] as $counter) {
            if (! Attempts::take("email-change-messages:{$counter}", self::MESSAGES_PER_HOUR, 3600)) {
                $this->refuse('Too many confirmation messages were requested. Please try again in an hour.');
            }
        }

        $token = Str::random(64);

        // One pending change per user: a new request replaces the previous one.
        Cache::put(
            self::key($user),
            ['token' => hash('sha256', $token), 'email' => $email],
            now()->addMinutes(self::VALID_MINUTES)
        );

        try {
            $this->mailer->sendLink(
                $email,
                $user->username,
                'Confirm your new email address',
                [
                    "Somebody asked to use this address for the account \"{$user->username}\".",
                    'If that was you, sign in and open the link below within ' . self::VALID_MINUTES . ' minutes. If not, ignore this message: nothing will change.',
                ],
                'Confirm email address',
                route('user.email.confirm', $token, absolute: false)
            );
        } catch (\Throwable $e) {
            report($e);
            self::cancel($user);
            $this->refuse('The confirmation message could not be sent. Please try again later or contact your administrator.');
        }
    }

    /** Returns true when the address was changed. */
    public function confirm(User $user, #[\SensitiveParameter] string $token): bool
    {
        $pending = Cache::get(self::key($user));

        if (! $pending || ! hash_equals($pending['token'], hash('sha256', $token))) {
            return false;
        }

        self::cancel($user);

        if (User::isTaken($pending['email'], $user->id)) {
            return false;
        }

        $previous = $user->email;
        $user->update(['email' => $pending['email']]);

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'profile_update',
            'action' => 'email_changed',
            'description' => 'User confirmed a new email address',
            'details' => ['previous' => $previous, 'new' => $pending['email']],
            'success' => true,
        ]);

        rescue(fn () => $this->mailer->send($previous, $user->username, 'Your email address was changed', [
            "The email address of the account \"{$user->username}\" was changed.",
            'If that was not you, contact your administrator right away.',
        ]));

        return true;
    }

    /** A link that is still open stops working. */
    public static function cancel(User $user): void
    {
        Cache::forget(self::key($user));
    }

    private static function key(User $user): string
    {
        return "email-change:{$user->id}";
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }
}
