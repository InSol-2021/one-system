<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\IpWhitelist;
use App\Models\SsoToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/** "php artisan cas:security-check" tells an operator what is unsafe on a server. */
class SecurityCheckTest extends DatabaseTestCase
{
    private const TWO_FACTOR = ['two_factor_enabled' => true, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['env'] = 'production';
        // Not the real folder: it may hold QR codes from earlier versions.
        $this->app->usePublicPath('/no-such-folder');

        // A server without problems. Each test spoils one thing.
        config([
            'app.debug' => false,
            'app.url' => 'https://cas.example.test',
            'app.allow_http_callbacks' => false,
            'jwt.secret' => str_repeat('k', 64),
            'mail.default' => 'smtp',
            'session.secure' => true,
            'session.encrypt' => true,
            'trustedproxy.proxies' => '127.0.0.1/8,172.18.0.2/16',
        ]);
    }

    public function test_a_well_configured_server_passes(): void
    {
        $this->createAdmin(self::TWO_FACTOR);
        $this->createClientSystem();

        [$status, $output] = $this->check();

        $this->assertStringNotContainsString('WARN', $output);
        $this->assertStringNotContainsString('FAIL', $output);
        $this->assertSame(0, $status, $output);
    }

    /** @return array<string, array{array<string, mixed>, string, int}> */
    public static function unsafeSettings(): array
    {
        return [
            'error pages with details' => [['app.debug' => true], 'APP_DEBUG', 1],
            'a signing key that can be guessed' => [['jwt.secret' => str_repeat('k', 31)], 'JWT_SECRET', 1],
            'no signing key' => [['jwt.secret' => null], 'JWT_SECRET', 1],
            'a signing key from an old settings file' => [['jwt.secret' => 'your-super-secure-jwt-secret-key-change-this'], 'JWT_SECRET', 1],
            'a signing key from old code' => [['jwt.secret' => 'cas-secret-key-change-in-production'], 'JWT_SECRET', 1],
            'the signing key of the tests' => [['jwt.secret' => 'test-only-secret-that-no-server-may-ever-use'], 'JWT_SECRET', 1],
            'every sender is a trusted proxy' => [['trustedproxy.proxies' => '*'], 'TRUSTED_PROXIES', 1],
            'every sender in a list' => [['trustedproxy.proxies' => '127.0.0.1, 0.0.0.0/0'], 'TRUSTED_PROXIES', 1],
            'every sender under another name' => [['trustedproxy.proxies' => 'REMOTE_ADDR'], 'TRUSTED_PROXIES', 1],
            'everybody in the own network' => [['trustedproxy.proxies' => '127.0.0.1, 192.168.0.0/16'], 'TRUSTED_PROXIES', 0],
            'everybody in any private network' => [['trustedproxy.proxies' => 'private_ranges'], 'TRUSTED_PROXIES', 0],
            'no HTTPS' => [['app.url' => 'http://cas.example.test'], 'APP_URL', 0],
            'the cookie travels without HTTPS' => [['session.secure' => false], 'SESSION_SECURE_COOKIE', 0],
            'readable sessions' => [['session.encrypt' => false], 'SESSION_ENCRYPT', 0],
            'nobody receives mail' => [['mail.default' => 'log'], 'MAIL_MAILER', 0],
        ];
    }

    #[DataProvider('unsafeSettings')]
    public function test_it_reports_unsafe_settings(array $settings, string $name, int $expected): void
    {
        config($settings);

        [$status, $output] = $this->check();

        $this->assertMatchesRegularExpression('/^\s*' . ($expected ? 'FAIL' : 'WARN') . ".*{$name}/m", $output);
        $this->assertSame($expected, $status);
    }

    public function test_it_finds_accounts_with_a_published_password(): void
    {
        $this->createUser(['username' => 'user', 'password' => 'user123']);
        $this->createUser(['username' => 'rajan']);

        [$status, $output] = $this->check();

        $this->assertMatchesRegularExpression('/FAIL.* password .*: user$/m', $output);
        $this->assertSame(1, $status);
    }

    public function test_it_finds_an_administrator_with_a_published_password_under_any_name(): void
    {
        $this->createAdmin(['username' => 'chief', 'password' => 'admin123']);
        // The first version stored passwords in this form.
        $old = $this->createAdmin(['username' => 'veteran']);
        DB::table('cas_user.users')->where('id', $old->id)->update(['password' => str_repeat('ab', 64) . '.0123456789abcdef']);

        [, $output] = $this->check();

        $this->assertMatchesRegularExpression('/FAIL.* password .*: chief$/m', $output);
    }

    public function test_it_finds_clients_with_a_published_secret(): void
    {
        $this->createClientSystem(['client_id' => 'nodejs-sample'], 'demo-secret-nodejs');
        $this->createClientSystem(['client_id' => 'python-sample']);
        $this->createClientSystem(['client_id' => 'client_0a1b2c'], 'laravel-portal-secret');

        [$status, $output] = $this->check();

        $this->assertMatchesRegularExpression('/FAIL.* secret .*: nodejs-sample, client_0a1b2c$/m', $output);
        $this->assertSame(1, $status);
    }

    #[DataProvider('databaseConnections')]
    public function test_it_notices_a_readable_connection_to_the_database(string $server, bool $encrypted, bool $warns): void
    {
        // Answers the questions about the connection instead of PostgreSQL.
        DB::unprepared("CREATE SCHEMA pretended;
            CREATE FUNCTION pretended.inet_server_addr() RETURNS inet LANGUAGE sql AS 'SELECT ''{$server}''::inet';
            CREATE VIEW pretended.pg_stat_ssl AS SELECT pg_backend_pid() AS pid, " . ($encrypted ? 'true' : 'false') . ' AS ssl;
            SET LOCAL search_path TO pretended, pg_catalog, public');

        config(['database.connections.pgsql.host' => $server]);

        [, $output] = $this->check();

        $this->assertSame($warns, str_contains($output, 'DB_SSLMODE'), $output);
    }

    /** A database in a container sees another address than the one it is reached at. */
    #[DataProvider('namesOfThisComputer')]
    public function test_a_database_on_the_same_computer_needs_no_encryption(string $host): void
    {
        DB::unprepared("CREATE SCHEMA pretended;
            CREATE FUNCTION pretended.inet_server_addr() RETURNS inet LANGUAGE sql AS 'SELECT ''172.17.0.1''::inet';
            CREATE VIEW pretended.pg_stat_ssl AS SELECT pg_backend_pid() AS pid, false AS ssl;
            SET LOCAL search_path TO pretended, pg_catalog, public");
        config(['database.connections.pgsql.host' => $host]);

        $this->assertStringNotContainsString('DB_SSLMODE', $this->check()[1]);
    }

    /** @return array<string, array{string}> */
    public static function namesOfThisComputer(): array
    {
        return [
            'seen from a container' => ['host.docker.internal'],
            'the database in a container' => ['127.0.0.1'],
            'by name' => ['localhost'],
        ];
    }

    /** @return array<string, array{string, bool, bool}> */
    public static function databaseConnections(): array
    {
        return [
            'another host' => ['198.51.100.9', false, true],
            'another host, encrypted' => ['198.51.100.9', true, false],
            'this computer' => ['127.0.0.1', false, false],
        ];
    }

    public function test_it_names_client_servers_that_the_ip_rules_would_shut_out(): void
    {
        IpWhitelist::create(['ip_address' => '203.0.113.0', 'subnet_mask' => '24', 'is_active' => true]);
        $this->redeemedFrom('203.0.113.7');
        $this->redeemedFrom('198.51.100.7');
        $this->travel(-60)->days();
        $this->redeemedFrom('192.0.2.7');
        $this->travelBack();

        [, $output] = $this->check();

        $this->assertStringContainsString('198.51.100.7', $output);
        $this->assertStringNotContainsString('203.0.113.7', $output);
        $this->assertStringNotContainsString('192.0.2.7', $output);
    }

    public function test_it_tells_when_it_cannot_know_which_client_servers_there_are(): void
    {
        IpWhitelist::create(['ip_address' => '203.0.113.0', 'subnet_mask' => '24', 'is_active' => true]);
        // Earlier versions did not record who redeemed a token.
        $this->redeemedFrom(null);

        [, $output] = $this->check();
        $this->assertMatchesRegularExpression('~WARN.*IP whitelist.*203\.0\.113\.0/24~', $output);

        SsoToken::query()->delete();
        $this->redeemedFrom('203.0.113.7');

        [, $output] = $this->check();
        $this->assertDoesNotMatchRegularExpression('/WARN.*IP whitelist/', $output);
    }

    public function test_it_names_administrators_without_two_factor_sign_in(): void
    {
        $this->createAdmin(['username' => 'maria'] + self::TWO_FACTOR);
        $this->createAdmin(['username' => 'tomasz']);
        // Switched on, but without a secret no code is asked for.
        $this->createAdmin(['username' => 'halfway', 'two_factor_enabled' => true]);
        $this->createAdmin(['username' => 'former', 'is_active' => false]);

        [, $output] = $this->check();

        $this->assertStringContainsString('tomasz', $output);
        $this->assertStringContainsString('halfway', $output);
        $this->assertStringNotContainsString('maria', $output);
        $this->assertStringNotContainsString('former', $output);
    }

    public function test_it_names_links_that_were_never_checked(): void
    {
        $user = $this->createUser(['username' => 'jane']);
        $this->linkUser($user, $this->createClientSystem(['name' => 'Shop']), 'boss', ['verified_username' => null]);
        $this->linkUser($user, $this->createClientSystem(['name' => 'Portal']), 'JANE', ['verified_username' => null]);
        $this->linkUser($user, $this->createClientSystem(['name' => 'Wiki']), 'jane.k');

        [, $output] = $this->check();

        $this->assertMatchesRegularExpression('/WARN.*: jane as boss at Shop$/m', $output);
    }

    public function test_it_names_clients_that_receive_tokens_without_https(): void
    {
        $this->createClientSystem(['name' => 'Old Portal', 'callback_url' => 'http://portal.example.test/callback']);
        $this->createClientSystem(['name' => 'Loud Portal', 'callback_url' => 'HTTP://loud.example.test/callback']);
        $this->createClientSystem(['name' => 'Good Portal']);

        [, $output] = $this->check();

        $this->assertStringContainsString('Old Portal', $output);
        $this->assertStringContainsString('Loud Portal', $output);
        $this->assertStringNotContainsString('Good Portal', $output);
    }

    /** @return array{int, string} */
    private function check(): array
    {
        return [Artisan::call('cas:security-check'), Artisan::output()];
    }

    /** @param string|null $ip Null: the address was not recorded. */
    private function redeemedFrom(?string $ip): void
    {
        SsoToken::create([
            'token' => 'sha256:unused',
            'user_id' => $this->createUser()->id,
            'client_system_id' => $this->createClientSystem()->id,
            'user_role' => 'user',
            'payload' => [],
            'expires_at' => now(),
            'is_used' => true,
            'used_at' => now(),
        ]);

        if ($ip) {
            AuditLog::record(['event_type' => 'sso_validation', 'action' => 'token_redeemed', 'success' => true, 'ip_address' => $ip]);
        }
    }
}
