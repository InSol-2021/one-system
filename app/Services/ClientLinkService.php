<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\User;
use App\Models\UserClientLink;
use App\Support\Attempts;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Connects users with their accounts in the client systems.
 *
 * At every sign-in One System tells the client the linked name, so a link opens
 * that account like a password does. It therefore needs proof: the password of
 * the account, or a name that is the user's own here. A link that has lost its
 * proof, or never had one, counts as no link, see UserClientLink::isProven().
 */
class ClientLinkService
{
    private const PASSWORD_ATTEMPTS = 5;
    private const WITHIN_SECONDS = 900;

    public function __construct(
        private readonly ClientCredentialValidator $validator,
        private readonly SsoService $sso,
    ) {
    }

    /**
     * The active client systems the user has not hidden, by name, each with
     * the user's link if there is one.
     *
     * @return Collection<int, array{client: ClientSystem, link: UserClientLink|null}>
     */
    public function systemsFor(User $user): Collection
    {
        $links = UserClientLink::active()->with('user')->where('user_id', $user->id)->get()->keyBy('client_system_id');

        return ClientSystem::active()->orderBy('name')->get()
            ->filter(fn (ClientSystem $client) => $links->get($client->id)?->show_in_dashboard ?? true)
            ->map(fn (ClientSystem $client) => [
                'client' => $client,
                'link' => $links->get($client->id)?->isProven() ? $links->get($client->id) : null,
            ])
            ->values();
    }

    /**
     * @throws ValidationException
     */
    public function link(User $user, int $clientSystemId, string $username, #[\SensitiveParameter] string $password = ''): void
    {
        $client = $this->activeClient($clientSystemId);
        $username = trim($username);

        if ($password !== '') {
            $this->checkPassword($user, $client, $username, $password);
        } elseif ($user->ownName($username) === null) {
            $this->reject($user, $client, $username, 'Password is required to link a username or email different from your own CAS account.');
        } elseif ($this->isLinkedBySomebodyElse($user, $client, $username)) {
            $this->reject($user, $client, $username, 'This username or email is already linked to another CAS account. Enter its password to verify access.');
        }

        UserClientLink::firstOrNew(['user_id' => $user->id, 'client_system_id' => $client->id])->forceFill([
            'linked_username' => $username,
            'verified_username' => $password !== '' ? $username : null,
            'is_active' => true,
            // Older versions kept the password of the client account.
            'encrypted_password' => null,
        ])->save();

        $this->audit($user, $client, 'link_client_system', "Linked {$client->name} for single sign-on", [
            'linked_username' => $username,
            'password_checked' => $password !== '',
        ]);
    }

    public function unlink(User $user, int $clientSystemId): bool
    {
        $link = UserClientLink::with('clientSystem')
            ->where(['user_id' => $user->id, 'client_system_id' => $clientSystemId])
            ->first();

        if (! $link) {
            return false;
        }

        $link->delete();
        $this->audit($user, $link->clientSystem, 'unlink_client_system', "Unlinked {$link->clientSystem->name}", [
            'linked_username' => $link->linked_username,
        ]);

        return true;
    }

    /**
     * The address that signs the user in to a linked client system.
     *
     * @throws ValidationException
     */
    public function signInUrl(User $user, int $clientSystemId, Request $request): string
    {
        $client = $this->activeClient($clientSystemId);
        $link = UserClientLink::active()
            ->where(['user_id' => $user->id, 'client_system_id' => $client->id])
            ->first();

        if (! $link?->isProven()) {
            $this->refuse('Link this client system to your account first.');
        }

        $account = $link->accountName();
        $result = $this->sso->generateWebSsoToken($user, $client->client_id, $request, $account ? [
            'id' => $user->id,
            'username' => $account,
            'email' => $account,
        ] : null);

        if ($result['status'] !== 'success') {
            $this->refuse($result['message']);
        }

        $link->updateLastUsed();

        return $result['redirect_url'];
    }

    private function checkPassword(User $user, ClientSystem $client, string $username, #[\SensitiveParameter] string $password): void
    {
        $key = "link-client:{$user->id}:{$client->id}";

        if (! Attempts::take($key, self::PASSWORD_ATTEMPTS, self::WITHIN_SECONDS)) {
            $this->refuse('Too many failed attempts. Please try again in ' . Attempts::minutesLeft($key) . ' minute(s).');
        }

        if (! $this->validator->check($client, $username, $password)) {
            $this->reject($user, $client, $username, "{$client->name} did not confirm this user name and password.");
        }

        // Only this attempt. Otherwise a password the user knows would give new
        // guesses for the accounts of others.
        Attempts::giveBack($key, self::WITHIN_SECONDS);
    }

    private function isLinkedBySomebodyElse(User $user, ClientSystem $client, string $name): bool
    {
        return UserClientLink::active()
            ->where('client_system_id', $client->id)
            ->where('user_id', '!=', $user->id)
            ->whereRaw('LOWER(linked_username) = ?', [mb_strtolower($name)])
            ->with('user')
            ->get()
            ->contains(fn (UserClientLink $link) => $link->isProven());
    }

    private function activeClient(int $id): ClientSystem
    {
        return ClientSystem::active()->find($id) ?? $this->refuse('Client system not found or inactive');
    }

    /** Refuse an attempt to link an account and leave a trace of it. */
    private function reject(User $user, ClientSystem $client, string $username, string $message): never
    {
        $this->audit($user, $client, 'link_client_system_rejected', "Refused to link {$client->name}", [
            'linked_username' => mb_substr($username, 0, 255),
            'reason' => $message,
        ], success: false);

        $this->refuse($message);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['linked_username' => $message]);
    }

    private function audit(User $user, ClientSystem $client, string $action, string $description, array $details, bool $success = true): void
    {
        AuditLog::record([
            'user_id' => $user->id,
            'client_system_id' => $client->id,
            'event_type' => 'user_dashboard',
            'action' => $action,
            'description' => $description,
            'details' => ['client_system_name' => $client->name] + $details,
            'success' => $success,
        ]);
    }
}
