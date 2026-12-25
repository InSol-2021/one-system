<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\AccountEmail;
use App\Rules\PasswordComplexity;
use App\Services\RecaptchaVerifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) config('auth.allow_self_registration');
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Self-registration is turned off. Please ask an administrator for an account.');
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9_-]+$/'],
            // Whether the address is known is not told, see AuthService::register().
            'email' => ['required', 'string', 'max:255', new AccountEmail()],
            'password' => ['required', 'string', 'max:255', 'confirmed', new PasswordComplexity()],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'g-recaptcha-response' => ['nullable', 'string', 'max:4096'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! app(RecaptchaVerifier::class)->verify($this->input('g-recaptcha-response'), 'register', $this->ip())) {
                    $validator->errors()->add('g-recaptcha-response', 'Security verification failed. Please try again.');
                } elseif (User::isTaken($this->input('username'))) {
                    // Only now: a program could otherwise find out thousands of names.
                    $validator->errors()->add('username', 'This username is already taken.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username can only contain letters, numbers, hyphens, and underscores.',
        ];
    }
}
