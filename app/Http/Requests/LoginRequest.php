<?php

namespace App\Http\Requests;

use App\Services\RecaptchaVerifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoginRequest extends FormRequest
{
    public const LOGIN_MAX = 255;
    public const PASSWORD_MAX = 255;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Accept the legacy "email" field from API clients as the identifier.
        if (! $this->filled('login') && $this->filled('email')) {
            $this->merge(['login' => $this->input('email')]);
        }
    }

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:' . self::LOGIN_MAX],
            'password' => ['required', 'string', 'max:' . self::PASSWORD_MAX],
            'remember' => ['nullable'],
            'g-recaptcha-response' => ['nullable', 'string', 'max:4096'],
        ];
    }

    /**
     * Verify reCAPTCHA for browser sign-ins before any credential check.
     * API/JSON clients cannot produce a browser token and are protected by
     * the rate-limit and lockout middleware instead.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || $this->isApiRequest()) {
                    return;
                }

                $verifier = app(RecaptchaVerifier::class);

                if (! $verifier->verify($this->input('g-recaptcha-response'), 'login', $this->ip())) {
                    $validator->errors()->add(
                        'captcha',
                        'Security verification failed. Please refresh the page and try again.'
                    );
                }
            },
        ];
    }

    public function isApiRequest(): bool
    {
        return $this->expectsJson() || $this->is('api/*');
    }

    public function messages(): array
    {
        return [
            'login.required' => 'Username or email address is required.',
            'login.max' => 'Username or email must not exceed ' . self::LOGIN_MAX . ' characters.',
            'password.required' => 'Password is required.',
            'password.max' => 'Password must not exceed ' . self::PASSWORD_MAX . ' characters.',
        ];
    }

    /**
     * Never flash the password back to the form.
     */
    protected $dontFlash = ['password'];
}
