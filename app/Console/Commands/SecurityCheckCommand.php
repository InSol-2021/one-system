<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\IpWhitelist;
use App\Models\SsoToken;
use App\Models\User;
use App\Models\UserClientLink;
use App\Rules\CallbackUrlPolicy;
use App\Services\AuthService;
use App\Services\StoredSecrets;
use App\Services\SystemMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Looks for what is unsafe on this server. Run it before and after every
 * deployment: it only reads, and fails when something is seriously wrong.
 */
class SecurityCheckCommand extends Command
{
    protected $signature = 'cas:security-check';

    protected $description = 'Report unsafe settings and data on this server. Changes nothing.';

    /** Installed by earlier seeders, and readable in the public repository. */
    private const PUBLISHED_PASSWORDS = ['admin' => 'admin123', 'rajan' => 'password', 'user' => 'user123'];

    private const PUBLISHED_PORTAL_SECRETS = ['laravel_portal_secret', 'laravel-portal-secret'];

    /** Examples from earlier versions, and the key of the tests. */
    private const PUBLISHED_KEYS = [
        'your-super-secure-jwt-secret-key-change-this',
        'your-jwt-secret-key-32-chars-minimum',
        'cas-secret-key-change-in-production',
        'test-only-secret-that-no-server-may-ever-use',
    ];

    /** First and last address. */
    private const PRIVATE_NETWORKS = [
        '10.0.0.0' => '10.255.255.255',
        '172.16.0.0' => '172.31.255.255',
        '192.168.0.0' => '192.168.255.255',
        'fc00::' => 'fdff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
    ];

    private bool $failed = false;

    public function handle(SystemMailer $mailer, StoredSecrets $secrets, AuthService $auth): int
    {
        $this->line('Settings');
        $this->checkSettings($mailer);

        $this->line('Accounts and client systems');
        $this->checkCredentials($auth);
        $this->checkIdentities();
        $this->checkCallbacks();
        $this->checkIpRules();

        $this->line('Stored data');
        $this->warnIf($secrets->found() !== [], 'No old secrets are stored',
            'Earlier versions left secrets in the database. See them with "php artisan cas:remove-old-secrets"; it asks before it removes anything.');

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function checkSettings(SystemMailer $mailer): void
    {
        $key = (string) config('jwt.secret');

        $this->failIf((bool) config('app.debug'), 'Error pages show no details',
            'APP_DEBUG is on: error pages show source code and settings to visitors.');
        $this->failIf(strlen($key) < 32 || in_array($key, self::PUBLISHED_KEYS, true), 'The key for sign-in tokens is long enough and not published',
            'JWT_SECRET has fewer than 32 characters or is published in the repository: anybody could sign tokens. Create a new one with "openssl rand -hex 48".');
        $this->checkProxies();
        $this->warnIf(! str_starts_with((string) config('app.url'), 'https://'), 'The server is used through HTTPS',
            'APP_URL has no https: passwords and tokens can be read on the way.');
        $this->warnIf(! config('session.secure'), 'The session cookie is sent through HTTPS only',
            'SESSION_SECURE_COOKIE is off: the cookie is also sent without HTTPS.');
        $this->warnIf(! config('session.encrypt'), 'Sessions are stored encrypted',
            'SESSION_ENCRYPT is off: whoever reads the session store sees its contents.');
        $this->warnIf(! $mailer->isConfigured(), 'Messages can be sent',
            'MAIL_MAILER only writes to the log: nobody receives password reset or confirmation links.');
        $this->warnIf($this->databaseIsReadableOnTheWay(), 'The connection to the database is protected',
            'The database is on another host and the connection is not encrypted. Set DB_SSLMODE=verify-full, or at least "require".');
    }

    /** Who may name the sender of a request can avoid the sign-in limits and the IP whitelist. */
    private function checkProxies(): void
    {
        $proxies = array_map('trim', explode(',', (string) config('trustedproxy.proxies')));

        if (array_intersect($proxies, ['*', '**', 'REMOTE_ADDR', '0.0.0.0/0', '::/0']) !== []) {
            $this->failIf(true, '', 'TRUSTED_PROXIES lets anybody pretend to have another address, which defeats the sign-in limits and the IP whitelist. Enter the address of your proxy, or leave it empty if the proxy runs on this server.');

            return;
        }

        $wholeNetworks = array_filter($proxies, fn (string $proxy) => in_array($proxy, ['private_ranges', 'PRIVATE_SUBNETS'], true)
            || collect(self::PRIVATE_NETWORKS)->contains(fn (string $last, string $first) => IpUtils::checkIp($first, $proxy) && IpUtils::checkIp($last, $proxy)));
        $this->warnIf($wholeNetworks !== [], 'Only known proxies may name the sender of a request',
            'TRUSTED_PROXIES covers a whole private network (' . implode(', ', $wholeNetworks) . '). Everybody in it can pretend to have another address, which defeats the sign-in limits and the IP whitelist. Enter the address of your proxy, or leave it empty if the proxy runs on this server.');
    }

    private function checkCredentials(AuthService $auth): void
    {
        $admins = User::active()->admins()->get();

        // The administrators too: one of them may be a renamed seeded account.
        $accounts = User::active()->whereIn('username', array_keys(self::PUBLISHED_PASSWORDS))->get()->merge($admins)
            ->filter(fn (User $user) => collect(self::PUBLISHED_PASSWORDS)
                ->contains(fn (string $password) => $auth->passwordMatches($user, $password)));
        $this->failIf($accounts->isNotEmpty(), 'No account has a password from this repository',
            'These accounts still have a password that is published in the repository: ' . $accounts->implode('username', ', '));

        $clients = ClientSystem::where('is_active', true)->get()->filter($this->acceptsPublishedSecret(...));
        $this->failIf($clients->isNotEmpty(), 'No client system has a secret from this repository',
            'These client systems still accept a secret that is published in the repository: ' . $clients->implode('client_id', ', '));

        $withPasswordOnly = $admins->reject(fn (User $user) => $user->usesTwoFactor());
        $this->warnIf($withPasswordOnly->isNotEmpty(), 'All administrators use two-factor sign-in',
            'Administrators without two-factor sign-in: ' . $withPasswordOnly->implode('username', ', '));
    }

    /** Earlier versions let people use names and accounts that are not theirs. */
    private function checkIdentities(): void
    {
        $shared = User::active()->orderBy('id')->get()
            ->flatMap(fn (User $user) => array_map(
                fn (string $name) => ['name' => $name, 'user' => $user->username],
                array_unique([mb_strtolower($user->username), mb_strtolower($user->email)])
            ))
            ->groupBy('name')
            ->filter(fn ($users) => $users->count() > 1)
            ->map(fn ($users, string $name) => "{$name} (" . $users->implode('user', ', ') . ')');
        $this->failIf($shared->isNotEmpty(), 'No two accounts share a user name or email address',
            'These accounts have the same user name or email address in different capitals. They cannot sign on to client systems until you change or switch off the wrong one: ' . $shared->implode(', '));

        $unproven = UserClientLink::active()->with('user', 'clientSystem')->orderBy('id')->get()
            ->reject(fn (UserClientLink $link) => $link->isProven());
        $this->warnIf($unproven->isNotEmpty(), 'All linked client accounts belong to their users',
            'Nothing shows that these users own the client account they linked, for earlier versions did not ask for its password. The links open nothing until the users link the account again: '
            . $unproven->map(fn (UserClientLink $link) => "{$link->user->username} as {$link->linked_username} at {$link->clientSystem->name}")->implode(', '));
    }

    private function checkCallbacks(): void
    {
        $insecure = ClientSystem::where('is_active', true)->get()
            ->filter(fn (ClientSystem $client) => CallbackUrlPolicy::isInsecure($client->callback_url));
        $this->warnIf($insecure->isNotEmpty(), 'All client systems receive tokens through HTTPS',
            'These client systems receive sign-in tokens without HTTPS: ' . $insecure->implode('name', ', '));
    }

    /** Earlier versions admitted more addresses than the rules say. */
    private function checkIpRules(): void
    {
        $since = now()->subDays(30);
        $refused = AuditLog::where('success', true)
            ->where('created_at', '>=', $since)
            ->where(fn ($query) => $query->where('event_type', 'sso_validation')->orWhere('action', 'generate_sso_token'))
            ->whereNotNull('ip_address')
            ->distinct()
            ->pluck('ip_address')
            ->reject(fn (string $ip) => IpWhitelist::check($ip)['allowed']);
        $this->warnIf($refused->isNotEmpty(), 'The IP whitelist admits all client servers seen in the last 30 days',
            'The IP whitelist refuses these servers, although they used the SSO endpoints in the last 30 days: ' . $refused->implode(', '));

        // They also did not record who redeemed a token.
        $rules = IpWhitelist::where('is_active', true)->get()->map(fn (IpWhitelist $rule) => $rule->rule());
        $redeemed = SsoToken::where('is_used', true)->where('used_at', '>=', $since)->count();
        $recorded = AuditLog::where('success', true)->where('event_type', 'sso_validation')->where('created_at', '>=', $since)->count();

        if ($rules->isNotEmpty() && $redeemed > $recorded) {
            $this->report('WARN', 'There may be more client servers: an earlier version did not record where tokens were redeemed. '
                . 'The IP whitelist refuses all of them except ' . $rules->implode(', '));
        }
    }

    private function acceptsPublishedSecret(ClientSystem $client): bool
    {
        $published = self::PUBLISHED_PORTAL_SECRETS;

        if (str_ends_with($client->client_id, '-sample')) {
            $published[] = 'demo-secret-' . substr($client->client_id, 0, -strlen('-sample'));
        }

        return collect($published)->contains(fn (string $secret) => $client->verifyClientSecret($secret));
    }

    private function databaseIsReadableOnTheWay(): bool
    {
        $host = (string) config('database.connections.pgsql.host');

        // The second is the name of the computer that runs this container.
        if ($this->isThisComputer($host) || $host === 'host.docker.internal') {
            return false;
        }

        // The address the server itself sees; empty for a local socket.
        $server = DB::selectOne('SELECT host(inet_server_addr()) AS ip, (SELECT ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()) AS encrypted');

        return ! $server->encrypted && $server->ip !== null && ! $this->isThisComputer($server->ip);
    }

    private function isThisComputer(string $host): bool
    {
        return in_array($host, ['localhost', '::1', '[::1]'], true) || str_starts_with($host, '127.');
    }

    private function failIf(bool $problem, string $good, string $advice): void
    {
        $this->failed = $this->failed || $problem;
        $this->report($problem ? 'FAIL' : 'OK', $problem ? $advice : $good);
    }

    private function warnIf(bool $problem, string $good, string $advice): void
    {
        $this->report($problem ? 'WARN' : 'OK', $problem ? $advice : $good);
    }

    private function report(string $result, string $text): void
    {
        $style = ['OK' => 'info', 'WARN' => 'comment', 'FAIL' => 'error'][$result];
        $this->line("  <{$style}>{$result}</{$style}>" . str_repeat(' ', 6 - strlen($result)) . $text);
    }
}
