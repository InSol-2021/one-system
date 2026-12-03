<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Server-side reCAPTCHA v3 verification for the browser Sign In form.
 *
 * Enforcement turns on automatically when both RECAPTCHAV3_SITEKEY and
 * RECAPTCHAV3_SECRET are set; RECAPTCHAV3_ENABLED=true/false overrides that.
 * When enabled, verification fails closed: a missing token, an invalid key,
 * a low score, an action mismatch or an unreachable Google endpoint all
 * reject the sign-in before credentials are checked.
 */
class RecaptchaVerifier
{
    public function enabled(): bool
    {
        $flag = config('recaptchav3.enabled');

        if ($flag !== null && $flag !== '') {
            return filter_var($flag, FILTER_VALIDATE_BOOLEAN);
        }

        return filled(config('recaptchav3.sitekey')) && filled(config('recaptchav3.secret'));
    }

    public function siteKey(): string
    {
        return (string) config('recaptchav3.sitekey', '');
    }

    public function verify(?string $token, string $action, ?string $ip = null): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if (blank($token) || blank(config('recaptchav3.secret'))) {
            return false;
        }

        try {
            $body = Http::asForm()
                ->timeout(5)
                ->post(rtrim(config('recaptchav3.origin'), '/') . '/api/siteverify', [
                    'secret' => config('recaptchav3.secret'),
                    'response' => $token,
                    'remoteip' => $ip,
                ])
                ->json();
        } catch (\Throwable $e) {
            Log::warning('reCAPTCHA verification request failed', ['error' => $e->getMessage()]);

            return false;
        }

        if (($body['success'] ?? false) !== true) {
            Log::info('reCAPTCHA rejected', ['errors' => $body['error-codes'] ?? []]);

            return false;
        }

        if (isset($body['action']) && $body['action'] !== $action) {
            return false;
        }

        return (float) ($body['score'] ?? 0) >= (float) config('recaptchav3.min_score', 0.5);
    }
}
