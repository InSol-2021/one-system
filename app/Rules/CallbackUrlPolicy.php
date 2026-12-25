<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Callback transport policy for client systems.
 *
 * - https:// is always accepted.
 * - http:// to localhost / 127.0.0.1 / ::1 is accepted for local development.
 * - Any other http:// callback is accepted only while
 *   CAS_ALLOW_HTTP_CALLBACKS=true (default, so existing HTTP clients keep
 *   working); such callbacks are labelled "Insecure callback" in the admin UI.
 *   Set CAS_ALLOW_HTTP_CALLBACKS=false once all clients have moved to HTTPS.
 * - Every other scheme (javascript:, data:, ftp:, ...) is rejected.
 * - An address with a user name or password is rejected: all users see it.
 */
class CallbackUrlPolicy implements ValidationRule
{
    /** What the column holds. */
    private const MAX_LENGTH = 255;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $url = parse_url((string) $value) ?: [];
        $scheme = strtolower($url['scheme'] ?? '');
        $host = $url['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            $fail('The callback URL must be an http(s) URL with a host.');

            return;
        }

        if (isset($url['user']) || isset($url['pass'])) {
            $fail('The callback URL must not contain a user name or password: all users see it.');
        }

        if (mb_strlen((string) $value) > self::MAX_LENGTH) {
            $fail('The callback URL must not be longer than ' . self::MAX_LENGTH . ' characters.');
        }

        if ($scheme === 'http' && ! self::isLocal($host) && ! config('app.allow_http_callbacks')) {
            $fail('The callback URL must use HTTPS. Plain HTTP is only allowed for localhost.');
        }
    }

    /**
     * True for a plain-HTTP callback to a non-local host.
     */
    public static function isInsecure(?string $url): bool
    {
        if (! $url) {
            return false;
        }

        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'http'
            && ! self::isLocal((string) parse_url($url, PHP_URL_HOST));
    }

    private static function isLocal(string $host): bool
    {
        $host = trim(strtolower($host), '[]');

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.localhost');
    }
}
