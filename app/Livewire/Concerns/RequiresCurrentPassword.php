<?php

namespace App\Livewire\Concerns;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuthService;
use App\Support\Attempts;
use Illuminate\Validation\ValidationException;

/**
 * Asks for the current password before a sensitive change, so that an unlocked
 * computer or a stolen session is not enough to take over an account.
 */
trait RequiresCurrentPassword
{
    public $passwordCheck = '';

    /**
     * @return string The password, which is no longer in the component.
     *
     * @throws ValidationException
     */
    protected function requireCurrentPassword(User $user, string $field = 'passwordCheck'): string
    {
        $password = (string) $this->{$field};
        $this->{$field} = '';

        if ($password === '') {
            throw ValidationException::withMessages([$field => 'Enter your current password to confirm this change.']);
        }

        $key = "password-check:{$user->id}";

        if (! Attempts::take($key, 5, 900)) {
            throw ValidationException::withMessages([
                $field => 'Too many attempts. Please try again in ' . Attempts::minutesLeft($key) . ' minute(s).',
            ]);
        }

        if (! app(AuthService::class)->passwordMatches($user, $password)) {
            AuditLog::record([
                'user_id' => $user->id,
                'event_type' => 'security_action',
                'action' => 'password_check_failed',
                'description' => 'Wrong password when confirming a sensitive change',
                'success' => false,
            ]);

            throw ValidationException::withMessages([$field => 'The current password is incorrect.']);
        }

        Attempts::clear($key);

        return $password;
    }
}
