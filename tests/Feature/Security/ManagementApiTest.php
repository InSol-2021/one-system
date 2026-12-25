<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\IpWhitelist;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class ManagementApiTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->signInAs($this->admin);
    }

    public function test_client_systems_can_be_created_listed_changed_and_deleted(): void
    {
        $created = $this->postJson('/api/client-systems', [
            'name' => 'Shop',
            'domain' => 'https://shop.example.test',
            'callback_url' => 'https://shop.example.test/callback',
        ])->assertCreated()->json();
        $id = $created['client_system']['id'];

        $this->assertSame(['client_secret', 'show_once', 'warning'], array_keys($created['sensitive_credentials']));
        $this->assertSecretWorks($created['client_system']['client_id'], $created['sensitive_credentials']['client_secret']);

        $list = $this->getJson('/api/client-systems')->assertOk();
        $this->assertSame([['Shop', 'active']], array_map(fn ($c) => [$c['name'], $c['status']], $list->json('client_systems')));
        $this->assertStringNotContainsString('secret', $list->getContent());

        $this->putJson("/api/client-systems/{$id}", ['name' => 'Shop 2', 'status' => 'inactive'])->assertOk();
        $this->assertSame(['Shop 2', false], array_values(ClientSystem::find($id)->only('name', 'is_active')));

        $this->deleteJson("/api/client-systems/{$id}")->assertNoContent();
        $this->assertNull(ClientSystem::find($id));
        $this->deleteJson("/api/client-systems/{$id}")->assertNotFound();

        $this->assertSame(
            ['client_system_created', 'client_system_updated', 'client_system_deleted'],
            AuditLog::where('user_id', $this->admin->id)->where('event_type', 'like', 'client_system%')->orderBy('id')->pluck('event_type')->all()
        );
        $this->assertSame('Shop 2', AuditLog::where('event_type', 'client_system_deleted')->sole()->details['client_name']);
    }

    /** @return array<string, array{string}> */
    public static function refusedCallbackAddresses(): array
    {
        return [
            'a script' => ['javascript://example.test/%0aalert(1)'],
            'an address with a password' => ['https://shop:s3cret@shop.example.test/callback'],
            'an address that does not fit' => ['https://shop.example.test/' . str_repeat('a', 230)],
        ];
    }

    #[DataProvider('refusedCallbackAddresses')]
    public function test_an_unsuitable_callback_address_is_refused(string $address): void
    {
        $client = $this->createClientSystem();

        $this->postJson('/api/client-systems', ['name' => 'Bad', 'callback_url' => $address])
            ->assertStatus(422)->assertJsonValidationErrors('callback_url');
        $this->putJson("/api/client-systems/{$client->id}", ['callback_url' => $address])
            ->assertStatus(422)->assertJsonValidationErrors('callback_url');
    }

    public function test_a_name_in_use_is_refused_in_any_spelling(): void
    {
        $this->createClientSystem(['name' => 'Portal']);
        $other = $this->createClientSystem();

        $this->postJson('/api/client-systems', ['name' => 'PORTAL', 'callback_url' => 'https://shop.example.test/callback'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->putJson("/api/client-systems/{$other->id}", ['name' => 'portal'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_new_credentials_replace_the_old_ones(): void
    {
        $client = $this->createClientSystem();
        $openSignIn = $this->requestToken($client->client_id, 'client-secret')->json('token');

        $new = $this->postJson("/api/client-systems/{$client->id}/regenerate-credentials", [
            'confirm_regeneration' => true,
            'reason' => 'Employee left',
        ])->assertOk()->json('sensitive_credentials.client_secret');

        $this->assertSecretWorks($client->client_id, $new);
        $this->requestToken($client->client_id, 'client-secret')->assertStatus(401);
        $this->postJson('/api/validate-token', ['token' => $openSignIn, 'client_id' => $client->client_id, 'client_secret' => $new])
            ->assertStatus(401);
        $this->assertSame('Employee left', AuditLog::where('action', 'credentials_regenerated')->sole()->details['reason']);
    }

    public function test_ip_rules_can_be_created_listed_changed_and_deleted(): void
    {
        $id = $this->postJson('/api/ip-whitelist', ['ip_address' => '127.0.0.1', 'description' => 'Tests'])->assertCreated()->json('entry.id');
        $this->assertSame('127.0.0.1', IpWhitelist::find($id)->rule());

        $list = $this->getJson('/api/ip-whitelist')->assertOk()->json('ip_whitelist');
        $this->assertSame([['127.0.0.1', $this->admin->username]], array_map(fn ($e) => [$e['ip_address'], $e['created_by']['username']], $list));

        $this->putJson("/api/ip-whitelist/{$id}", ['subnet_mask' => 8, 'status' => 'inactive'])->assertOk();
        $this->assertSame(['127.0.0.1/8', false], [IpWhitelist::find($id)->rule(), IpWhitelist::find($id)->is_active]);
        $this->putJson("/api/ip-whitelist/{$id}", ['subnet_mask' => 64])->assertStatus(422);

        $this->deleteJson("/api/ip-whitelist/{$id}")->assertOk();
        $this->assertNull(IpWhitelist::find($id));

        $this->assertSame(
            ['add_ip_whitelist', 'update_ip_whitelist', 'delete_ip_whitelist'],
            AuditLog::where('user_id', $this->admin->id)->where('event_type', 'ip_whitelist')->orderBy('id')->pluck('action')->all()
        );
    }

    public function test_a_new_address_does_not_inherit_the_network_of_the_old_one(): void
    {
        $id = $this->postJson('/api/ip-whitelist', ['ip_address' => '10.0.0.0', 'subnet_mask' => 8])->json('entry.id');

        $this->putJson("/api/ip-whitelist/{$id}", ['ip_address' => '10.0.0.0', 'description' => 'Office'])->assertOk();
        $this->assertSame('10.0.0.0/8', IpWhitelist::find($id)->rule());

        $this->putJson("/api/ip-whitelist/{$id}", ['ip_address' => '203.0.113.7'])->assertOk();
        $this->assertSame('203.0.113.7', IpWhitelist::find($id)->rule());
    }

    public function test_audit_logs_can_be_searched_page_by_page(): void
    {
        foreach (range(1, 3) as $i) {
            $this->log("Backup {$i}", ['event_type' => 'backup', 'user_id' => $this->admin->id]);
        }
        $this->log('Something else', ['event_type' => 'other']);

        $page = $this->getJson('/api/audit-logs?search=backup&per_page=2&page=2')->assertOk();
        $this->assertSame(['Backup 1'], array_column($page->json('logs'), 'description'));
        $this->assertSame([3, 2], [$page->json('pagination.total'), $page->json('pagination.total_pages')]);
        $this->assertSame($this->admin->username, $page->json('logs.0.username'));

        $this->getJson('/api/audit-logs?per_page=1000000')->assertStatus(422);
        $this->getJson('/api/audit-logs/' . $page->json('logs.0.id'))->assertOk()->assertJsonPath('log.description', 'Backup 1');
        $this->getJson('/api/audit-logs-stats')->assertOk()->assertJsonPath('stats.total_events', AuditLog::count());
    }

    public function test_other_users_have_no_access(): void
    {
        $client = $this->createClientSystem();
        $this->signInAs($this->createUser());

        foreach ([
            ['GET', '/api/client-systems'],
            ['DELETE', "/api/client-systems/{$client->id}"],
            ['POST', "/api/client-systems/{$client->id}/regenerate-credentials"],
            ['GET', '/api/ip-whitelist'],
            ['GET', '/api/audit-logs'],
            ['GET', '/api/audit-logs/export'],
        ] as [$method, $uri]) {
            $this->json($method, $uri)->assertStatus(403);
        }

        $this->assertNotNull($client->fresh());
    }

    private function assertSecretWorks(string $clientId, string $secret): void
    {
        $this->requestToken($clientId, $secret)->assertOk();
    }

    private function requestToken(string $clientId, string $secret): TestResponse
    {
        return $this->postJson('/api/sso/token', [
            'client_id' => $clientId,
            'client_secret' => $secret,
            'username' => $this->admin->username,
        ]);
    }

    private function log(string $description, array $fields): void
    {
        AuditLog::record($fields + ['action' => 'test', 'description' => $description, 'success' => true]);
    }
}
