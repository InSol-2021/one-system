<?php

namespace App\Services;

use App\Models\ClientSystem;
use App\Rules\CallbackUrlPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks a client system whether a password belongs to one of its accounts. The
 * password is passed on once and not kept.
 */
class ClientCredentialValidator
{
    public function check(ClientSystem $client, string $username, #[\SensitiveParameter] string $password): bool
    {
        $baseUrl = $this->baseUrl($client);

        if ($baseUrl === null) {
            Log::warning('Password check refused: the client system has no HTTPS address', ['client_system_id' => $client->id]);

            return false;
        }

        // Each kind of client offers one of these, with its own word for yes.
        $endpoints = [
            [$this->loginPath($client), 'client_validation', 'success'],
            ['/auth/validate', 'validation_only', 'valid'],
            ['/api/auth', 'validate_only', 'authenticated'],
        ];

        foreach ($endpoints as [$path, $flag, $yes]) {
            try {
                // A redirect could carry the password to another server.
                $response = Http::timeout(10)->withoutRedirecting()->post($baseUrl . $path, [
                    'username' => $username,
                    'password' => $password,
                    $flag => true,
                ]);
            } catch (ConnectionException $e) {
                Log::warning('Client system not reachable for a password check', [
                    'client_system_id' => $client->id,
                    'error' => $e->getMessage(),
                ]);

                return false;
            }

            if ($response->successful() && $response->json($yes) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where this server reaches the client. That is the host of its callback
     * URL, unless server_config.validation_url names another address, such as
     * one inside a Docker network. Null when the password would cross a public
     * network unencrypted although plain HTTP is switched off.
     */
    private function baseUrl(ClientSystem $client): ?string
    {
        if ($configured = $client->server_config['validation_url'] ?? null) {
            return rtrim($configured, '/');
        }

        if (CallbackUrlPolicy::isInsecure($client->callback_url) && ! config('app.allow_http_callbacks')) {
            return null;
        }

        $parts = parse_url((string) $client->callback_url);

        return isset($parts['scheme'], $parts['host'])
            ? "{$parts['scheme']}://{$parts['host']}" . (isset($parts['port']) ? ":{$parts['port']}" : '')
            : null;
    }

    /** Some applications have their login elsewhere, Next.js at /api/login. */
    private function loginPath(ClientSystem $client): string
    {
        return '/' . ltrim(($client->server_config['login_path'] ?? null) ?: '/login', '/');
    }
}
