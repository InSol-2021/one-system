<?php

namespace App\Services;

use App\Exceptions\SsoException;
use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\SsoToken;
use App\Models\User;
use App\Support\Sender;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class SsoService
{
    /** Wrong client secrets accepted per minute, per client and address. */
    private const MAX_CLIENT_AUTH_FAILURES = 10;

    private string $jwtSecret;

    public function __construct()
    {
        $this->jwtSecret = (string) config('jwt.secret');

        if ($this->jwtSecret === '') {
            throw new \RuntimeException('JWT secret not configured');
        }
    }

    /**
     * Issue a token to a client system that names the user itself. The token
     * can only be redeemed by that same client system.
     */
    public function generateToken($clientId, #[\SensitiveParameter] $clientSecret, $username, $request)
    {
        try {
            $clientSystem = $this->authenticateClient($clientId, $clientSecret, $request);
        } catch (SsoException $e) {
            $this->auditFailure('sso_generation_failed', $e, null, null, $request, ['client_id' => $clientId]);

            return ['status' => 'error', 'code' => $e->status, 'message' => $e->getMessage()];
        }

        $user = User::where('username', $username)
            ->active()
            ->first();

        if (! $user || $user->sharesNameWithAnother()) {
            $e = $user ? $this->sharedName() : new SsoException('User not found or inactive', 404, 'user_not_found');
            $this->auditFailure('sso_generation_failed', $e, null, $clientSystem->id, $request, ['username' => $username]);

            return ['status' => 'error', 'code' => $e->status, 'message' => $e->getMessage()];
        }

        $token = $this->issueToken($user, $clientSystem, $request, [
            'userId' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role ?? 'user',
        ]);

        $this->audit($user->id, $clientSystem, 'sso_login', 'generate_sso_token',
            "SSO token generated for user {$user->username} and client {$clientSystem->name}", $request);

        return [
            'status' => 'success',
            'redirect_url' => $this->callbackUrl($clientSystem, $token),
            'token' => $token,
        ];
    }

    /**
     * Issue a token for a user who is signed in to One System in the browser.
     */
    public function generateWebSsoToken(User $user, $clientId, $request, $linkedUser = null)
    {
        $clientSystem = ClientSystem::where('client_id', $clientId)
            ->active()
            ->first();

        $e = match (true) {
            ! $clientSystem => new SsoException('Invalid client ID', 400, 'invalid_client_id'),
            blank($clientSystem->callback_url) => new SsoException('This client system has no callback URL', 400, 'missing_callback_url'),
            $user->sharesNameWithAnother() => $this->sharedName(),
            default => null,
        };

        if ($e) {
            $this->auditFailure('sso_generation_failed', $e, $user->id, $clientSystem?->id, $request, ['client_id' => $clientId]);

            return ['status' => 'error', 'code' => $e->status, 'message' => $e->getMessage()];
        }

        $username = $linkedUser['username'] ?? $user->username;

        $token = $this->issueToken($user, $clientSystem, $request, [
            'userId' => $linkedUser['id'] ?? $user->id,
            'username' => $username,
            'email' => $linkedUser ? ($linkedUser['email'] ?? $username) : $user->email,
            'role' => $linkedUser ? 'user' : ($user->role ?? 'user'),
            'is_linked_account' => (bool) $linkedUser,
            'original_user_id' => $user->id,
        ]);

        $this->audit($user->id, $clientSystem, 'sso_login', 'generate_web_sso_token',
            "Web SSO token generated for user {$user->username} (linked as {$username}) and client {$clientSystem->name}",
            $request, ['linked_identity' => $linkedUser ? $username : null]);

        return [
            'status' => 'success',
            'redirect_url' => $this->callbackUrl($clientSystem, $token),
            'token' => $token,
        ];
    }

    /**
     * Redeem a token for the client system it was issued to. Works once.
     *
     * @throws SsoException
     */
    public function validateToken(#[\SensitiveParameter] $token, $clientId, #[\SensitiveParameter] $clientSecret, $request)
    {
        $clientSystem = null;

        try {
            $clientSystem = $this->authenticateClient($clientId, $clientSecret, $request);
            $ssoToken = $this->consumeToken($token, $clientSystem);
        } catch (SsoException $e) {
            $this->auditFailure('sso_validation_failed', $e, null, $clientSystem?->id, $request, ['client_id' => $clientId]);

            throw $e;
        }

        $user = $ssoToken->user;
        $identity = $ssoToken->payload;

        $userData = ! empty($identity['is_linked_account'])
            ? [
                'id' => $identity['userId'],
                'username' => $identity['username'],
                'email' => $identity['email'],
                'is_linked' => true,
            ]
            : [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
            ];

        $this->audit($user->id, $clientSystem, 'sso_validation', 'token_redeemed',
            "SSO token redeemed by client {$clientSystem->name}", $request);

        return [
            'valid' => true,
            'user' => $userData,
            'expires_at' => $ssoToken->created_at->addSeconds((int) config('jwt.ttl')),
        ];
    }

    /**
     * Find an active client system by its credentials.
     *
     * Only failures are counted, so a busy client is never slowed down, and
     * they are counted per client and address, so guessing one client's secret
     * cannot lock out another.
     *
     * @throws SsoException
     */
    private function authenticateClient(string $clientId, #[\SensitiveParameter] string $clientSecret, Request $request): ClientSystem
    {
        $clientSystem = ClientSystem::where('client_id', $clientId)
            ->active()
            ->first();

        $throttleKey = 'sso-client-auth:' . Sender::network($request) . '|' . ($clientSystem->id ?? 'unknown');

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_CLIENT_AUTH_FAILURES)) {
            throw new SsoException('Too many failed attempts. Try again in a minute.', 429, 'client_auth_throttled');
        }

        if (! $clientSystem || ! $clientSystem->verifyClientSecret($clientSecret)) {
            RateLimiter::hit($throttleKey, 60);

            throw new SsoException('Invalid client credentials', 401, 'invalid_client_credentials');
        }

        return $clientSystem;
    }

    /**
     * @throws SsoException
     */
    private function consumeToken(#[\SensitiveParameter] string $token, ClientSystem $clientSystem): SsoToken
    {
        try {
            JWT::decode($token, new Key($this->jwtSecret, 'HS256'));
        } catch (\Exception $e) {
            throw new SsoException('Invalid token', 401, 'invalid_token');
        }

        // Not by token_hash: that column has no index.
        $ssoToken = SsoToken::where('token', $this->storedForm($token))
            ->where('is_active', true)
            ->where('expires_at', '>', now())
            ->with('user')
            ->first();

        if (! $ssoToken) {
            throw new SsoException('Invalid or expired token', 401, 'invalid_token');
        }

        if ((int) $ssoToken->client_system_id !== (int) $clientSystem->id) {
            throw new SsoException('Token not valid for this client system', 401, 'token_for_other_client');
        }

        // The database decides who was first: of two simultaneous requests,
        // only one can change the row from unused to used.
        $consumed = SsoToken::whereKey($ssoToken->id)
            ->where('is_used', false)
            ->update(['is_used' => true, 'used_at' => now()]);

        if ($consumed !== 1) {
            throw new SsoException('Token has already been used', 401, 'token_already_used');
        }

        // Checked now, not only when the token was issued: the account may have
        // been switched off in between.
        if (! $ssoToken->user?->is_active) {
            throw new SsoException('Invalid or expired token', 401, 'user_inactive');
        }

        return $ssoToken;
    }

    /**
     * Create the token and remember who it stands for.
     *
     * The token ends up in browser history and access logs, so it carries no
     * personal data: the identity stays in the database and is handed over when
     * the client redeems the token. Only a hash of the token is stored, so
     * reading the table does not give usable tokens.
     */
    private function issueToken(User $user, ClientSystem $clientSystem, Request $request, array $identity): string
    {
        $issuedAt = now();
        $expiresAt = $issuedAt->copy()->addSeconds((int) config('jwt.redeem_ttl'));

        $token = JWT::encode([
            'iss' => config('app.url'),
            'aud' => $clientSystem->client_id,
            'iat' => $issuedAt->timestamp,
            'exp' => $expiresAt->timestamp,
            'jti' => bin2hex(random_bytes(16)),
        ], $this->jwtSecret, 'HS256');

        SsoToken::create([
            'token' => $this->storedForm($token),
            'user_id' => $user->id,
            'client_system_id' => $clientSystem->id,
            'user_role' => $identity['role'],
            'expires_at' => $expiresAt,
            'is_active' => true,
            'is_used' => false,
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
            'payload' => $identity,
        ]);

        return $token;
    }

    /** The client system might take the user for the other one. */
    private function sharedName(): SsoException
    {
        return new SsoException(
            'Another account has the same user name or email address in different capitals. An administrator has to change one of them.',
            409,
            'shared_name'
        );
    }

    private function storedForm(#[\SensitiveParameter] string $token): string
    {
        return 'sha256:' . hash('sha256', $token);
    }

    private function callbackUrl(ClientSystem $clientSystem, #[\SensitiveParameter] string $token): ?string
    {
        $url = $clientSystem->callback_url;

        if (blank($url)) {
            return null;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'token=' . $token;
    }

    private function audit(int $userId, ClientSystem $clientSystem, string $eventType, string $action, string $description, Request $request, array $details = []): void
    {
        AuditLog::record([
            'user_id' => $userId,
            'client_system_id' => $clientSystem->id,
            'event_type' => $eventType,
            'action' => $action,
            'description' => $description,
            'details' => ['client_system_name' => $clientSystem->name] + $details,
            'success' => true,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function auditFailure(string $eventType, SsoException $e, ?int $userId, ?int $clientSystemId, Request $request, array $details): void
    {
        // Refusals by the throttle are not logged: that would let anyone fill
        // the audit log.
        if ($e->status === 429) {
            return;
        }

        AuditLog::record([
            'user_id' => $userId,
            'client_system_id' => $clientSystemId,
            'event_type' => $eventType,
            'action' => $e->reason,
            'description' => $e->getMessage(),
            'details' => array_map(fn ($value) => mb_substr((string) $value, 0, 255), $details),
            'success' => false,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
