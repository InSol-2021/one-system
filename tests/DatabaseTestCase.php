<?php

namespace Tests;

use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\User;
use App\Models\UserClientLink;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Base class for tests that need the real PostgreSQL schemas (cas_user,
 * cas_admin, cas_audit), which SQLite cannot provide.
 *
 * Runs against its own database, never the development one: the schemas are
 * dropped and rebuilt whenever a migration changes, and every test runs in a
 * transaction that is rolled back. Create the database once with:
 *
 *     createdb one_system_test
 *
 * or point TEST_DB_HOST / TEST_DB_PORT / TEST_DB_DATABASE / TEST_DB_USERNAME /
 * TEST_DB_PASSWORD at another one. Its name must end in "_test".
 */
abstract class DatabaseTestCase extends TestCase
{
    protected const PASSWORD = 'Correct-Horse-7';

    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTestDatabase();

        if (! self::$migrated) {
            $this->rebuildSchemasIfMigrationsChanged();
            self::$migrated = true;
        }

        DB::connection('pgsql')->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = DB::connection('pgsql');

        while ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }

        $connection->disconnect();

        parent::tearDown();
    }

    private function useTestDatabase(): void
    {
        $database = env('TEST_DB_DATABASE', 'one_system_test');

        if (! str_ends_with($database, '_test')) {
            $this->fail("Refusing to rebuild \"{$database}\": the test database name must end in \"_test\".");
        }

        $connection = array_merge(config('database.connections.pgsql'), [
            'url' => null,
            'host' => env('TEST_DB_HOST', '127.0.0.1'),
            'port' => env('TEST_DB_PORT', '5432'),
            'database' => $database,
            'username' => env('TEST_DB_USERNAME', get_current_user()),
            'password' => env('TEST_DB_PASSWORD', ''),
        ]);

        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => $connection,
        ]);

        DB::purge('pgsql');
    }

    private function rebuildSchemasIfMigrationsChanged(): void
    {
        $files = glob(database_path('migrations/*.php'));
        $fingerprint = md5(implode('', array_map(fn ($file) => basename($file) . md5_file($file), $files)));
        $built = DB::scalar("SELECT obj_description(to_regnamespace('cas_user'), 'pg_namespace')");

        if ($built === $fingerprint) {
            return;
        }

        foreach (['cas_audit', 'cas_admin', 'cas_user', 'cas_public', 'public'] as $schema) {
            DB::statement("DROP SCHEMA IF EXISTS {$schema} CASCADE");
        }

        DB::statement('CREATE SCHEMA public');

        Artisan::call('migrate', ['--force' => true]);

        // Written last, so an interrupted rebuild is never mistaken for a good one.
        DB::statement("COMMENT ON SCHEMA cas_user IS '{$fingerprint}'");
    }

    protected function createUser(array $attributes = []): User
    {
        $name = 'user' . Str::lower(Str::random(8));

        // forceFill: tests may set columns that must not be mass assignable.
        $user = (new User())->forceFill(array_merge([
            'username' => $name,
            'email' => "{$name}@example.test",
            'password' => self::PASSWORD,
            'role' => 'user',
            'first_name' => 'Test',
            'last_name' => 'User',
            'is_active' => true,
        ], $attributes));

        $user->save();

        return $user->fresh();
    }

    protected function createAdmin(array $attributes = []): User
    {
        return $this->createUser(['role' => 'admin'] + $attributes);
    }

    protected function createClientSystem(array $attributes = [], string $secret = 'client-secret'): ClientSystem
    {
        $id = Str::lower(Str::random(8));

        return ClientSystem::create(array_merge([
            'name' => "Client {$id}",
            'client_id' => "client-{$id}",
            'client_secret' => $secret,
            'callback_url' => "https://{$id}.example.test/callback",
            'is_active' => true,
        ], $attributes));
    }

    /** A link to an account whose password the client system has confirmed. */
    protected function linkUser(User $user, ClientSystem $client, string $identity, array $attributes = []): UserClientLink
    {
        return UserClientLink::forceCreate($attributes + [
            'user_id' => $user->id,
            'client_system_id' => $client->id,
            'linked_username' => $identity,
            'verified_username' => $identity,
            'is_active' => true,
        ]);
    }

    /**
     * Sign in the way the application does: through the session, which unlike
     * actingAs() also holds for later requests, plus the session keys that
     * older code still reads.
     */
    protected function signInAs(User $user): static
    {
        Auth::login($user);

        return $this->withSession([
            'user_id' => $user->id,
            'username' => $user->username,
            'role' => $user->role,
            'signed_in_at' => now()->getTimestamp(),
        ]);
    }

    /** The next request gets no user left over from the previous one. */
    protected function nextRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** Load a page and return the signed state of one Livewire component on it. */
    protected function livewireState(string $uri, string $component): string
    {
        $html = $this->get($uri)->assertOk()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

        foreach ($matches[1] as $encoded) {
            $state = html_entity_decode($encoded, ENT_QUOTES);

            if (json_decode($state, true)['memo']['name'] === $component) {
                return $state;
            }
        }

        $this->fail("No component \"{$component}\" on {$uri}");
    }

    /**
     * Send what a browser sends when somebody uses a Livewire page. Unlike
     * Livewire::test() this passes through all middleware.
     */
    protected function callLivewire(string $state, string $method, array $params = [], array $updates = []): TestResponse
    {
        $this->nextRequest();

        // Without credentials, JSON requests leave out cookies set by withCookie().
        return $this->withCredentials()->withHeaders(['X-Livewire' => '1'])->postJson('/livewire/update', [
            'components' => [[
                'snapshot' => $state,
                'updates' => (object) $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
            ]],
        ]);
    }

    /** @return list<string> What the audit log says this user did, oldest first. */
    protected function auditedActions(User $user): array
    {
        return AuditLog::where('user_id', $user->id)->orderBy('id')->pluck('action')->all();
    }

    /** @return list<array{to: string, subject: string, html: string}> Mail sent through the "array" mailer. */
    protected function sentMail(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent) => [
            'to' => $sent->getOriginalMessage()->getTo()[0]->getAddress(),
            'subject' => $sent->getOriginalMessage()->getSubject(),
            'html' => $sent->getOriginalMessage()->getHtmlBody(),
        ])->values()->all();
    }

    protected function clearSentMail(): void
    {
        app('mailer')->getSymfonyTransport()->flush();
    }

    protected function linkIn(string $html): string
    {
        $this->assertSame(1, preg_match("/href=['\"]([^'\"]+)['\"]/", $html, $match), 'The message contains no link.');

        return html_entity_decode($match[1], ENT_QUOTES);
    }

    /** Turn on real CSRF checks, which Laravel skips while testing. */
    protected function enforceCsrf(): void
    {
        $this->app['env'] = 'local';
    }
}
