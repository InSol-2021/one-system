<?php

namespace Tests\Feature\Security;

use App\Console\Commands\RegenerateSecretsCommand;
use App\Models\ClientSystem;
use App\Models\SecuritySetting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\DatabaseTestCase;

class ConsoleCommandsTest extends DatabaseTestCase
{
    public function test_testing_a_client_shows_its_state_but_nothing_of_its_secret(): void
    {
        Http::fake(['portal.example.test*' => Http::response('', 200)]);
        $client = $this->createClientSystem(['name' => 'Portal', 'callback_url' => 'https://portal.example.test/callback']);

        // People know the client ID from the admin panel, older notes name the row.
        foreach ([$client->client_id, (string) $client->id] as $id) {
            $status = Artisan::call('cas:test-client', ['client_id' => $id]);
            $output = Artisan::output();

            $this->assertSame(0, $status, $output);
            $this->assertStringContainsString('https://portal.example.test/callback', $output);
            $this->assertStringNotContainsString(substr($client->fresh()->client_secret, -4), $output);
        }

        $this->artisan('cas:test-client', ['client_id' => 'client_unknown'])->assertFailed();
    }

    public function test_the_printed_secret_replaces_the_old_one_and_ends_open_sign_ins(): void
    {
        $client = $this->createClientSystem([], 'old-secret');
        $token = $this->postJson('/api/sso/token', [
            'client_id' => $client->client_id,
            'client_secret' => 'old-secret',
            'username' => $this->createUser()->username,
        ])->assertOk()->json('token');

        $secret = $this->printedSecret($client, $client->client_id);

        $client->refresh();
        $this->assertTrue($client->verifyClientSecret($secret));
        $this->assertFalse($client->verifyClientSecret('old-secret'));
        $this->assertNotSame($secret, $client->client_secret, 'The new secret is stored readable.');
        $this->assertNotNull($client->credentials_regenerated_at);
        $this->postJson('/api/validate-token', ['token' => $token, 'client_id' => $client->client_id, 'client_secret' => $secret])
            ->assertUnauthorized();
    }

    public function test_the_new_secret_is_printed_even_when_the_audit_log_cannot_be_written(): void
    {
        $client = $this->createClientSystem();
        DB::statement('ALTER TABLE cas_audit.audit_logs RENAME TO unavailable');

        $secret = $this->printedSecret($client, (string) $client->id);

        $this->assertTrue($client->fresh()->verifyClientSecret($secret));
    }

    public function test_the_secret_stays_unless_the_question_is_answered_with_yes(): void
    {
        $client = $this->createClientSystem([], 'old-secret');

        $this->regenerate($client->client_id, 'no');

        $this->assertTrue($client->fresh()->verifyClientSecret('old-secret'));
    }

    public function test_checking_a_user_counts_failed_sign_ins(): void
    {
        $user = $this->createUser();

        foreach (range(1, 4) as $attempt) {
            $this->postJson('/api/login', ['login' => $user->username, 'password' => 'wrong'])->assertStatus(401);
        }

        Artisan::call('cas:check-user', ['email' => $user->email]);

        $this->assertStringContainsString('Failed logins (7 days): 4', Artisan::output());
    }

    public function test_the_test_message_takes_the_same_way_as_all_other_messages(): void
    {
        config(['mail.default' => 'people', 'mail.mailers.people' => ['transport' => 'array']]);
        $this->artisan('email:test', ['email' => 'jane@example.test'])->assertSuccessful()->run();
        $this->assertSame(['jane@example.test'], array_column($this->sentMail(), 'to'));

        // From now on the server from the admin panel is used. Nothing listens there.
        SecuritySetting::updateSettings(['smtp_host' => '127.0.0.1', 'smtp_port' => 1]);
        $this->artisan('email:test', ['email' => 'jane@example.test'])->assertFailed();
    }

    public function test_a_test_message_that_only_reaches_the_log_is_a_failure(): void
    {
        config(['mail.default' => 'log']);

        $this->artisan('email:test', ['email' => 'jane@example.test'])->assertFailed();
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function maintenanceCommands(): array
    {
        return [
            'database status' => ['cas:db-status', []],
            'database test' => ['cas:test-db', []],
            'health' => ['cas:health-check', []],
            'performance' => ['cas:performance-check', []],
            'slow queries' => ['cas:slow-queries', []],
            'query monitor' => ['cas:query-monitor', ['--duration' => 1]],
            'data integrity' => ['cas:verify-data', []],
            'indexes' => ['cas:rebuild-indexes', ['--force' => true]],
            // Not --vacuum: PostgreSQL refuses it within the transaction of a test.
            'statistics' => ['cas:optimize-db', ['--analyze' => true]],
        ];
    }

    #[DataProvider('maintenanceCommands')]
    public function test_a_maintenance_command_works(string $command, array $options): void
    {
        $this->assertSame(0, Artisan::call($command, $options), Artisan::output());
    }

    private function printedSecret(ClientSystem $client, string $id): string
    {
        $output = $this->regenerate($id, 'yes');
        $this->assertMatchesRegularExpression('/^New client secret: \S+$/m', $output);

        return preg_replace('/.*^New client secret: (\S+)$.*/ms', '$1', $output);
    }

    /** @return string What the command prints. */
    private function regenerate(string $id, string $answer): string
    {
        $command = $this->app->make(RegenerateSecretsCommand::class);
        $command->setLaravel($this->app);
        $tester = (new CommandTester($command))->setInputs([$answer]);
        $tester->execute(['client_id' => $id]);

        return $tester->getDisplay();
    }
}
