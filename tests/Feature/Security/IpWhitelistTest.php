<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\IpWhitelistManager;
use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\IpWhitelist;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\DatabaseTestCase;

class IpWhitelistTest extends DatabaseTestCase
{
    private ClientSystem $client;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = $this->createClientSystem();
        $this->user = $this->createUser();
    }

    public function test_without_entries_every_address_is_accepted(): void
    {
        $this->allow('192.0.2.10', active: false);

        $this->assertAccepted('203.0.113.5');
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function rules(): array
    {
        return [
            'one IPv4 address' => ['192.0.2.10', 'full', '192.0.2.10', '192.0.2.11'],
            'an IPv4 address in its IPv6 form' => ['192.0.2.10', 'full', '::ffff:192.0.2.10', '::ffff:192.0.2.11'],
            'an IPv4 network' => ['10.20.0.0', '16', '10.20.255.1', '10.21.0.1'],
            'one IPv6 address' => ['2001:db8::1', 'full', '2001:db8:0:0::1', '2001:db8::2'],
            'an IPv6 network' => ['2001:db8:5::', '48', '2001:db8:5:ffff::9', '2001:db8:6::9'],
        ];
    }

    #[DataProvider('rules')]
    public function test_only_matching_addresses_are_accepted(string $address, string $mask, string $inside, string $outside): void
    {
        $this->allow($address, $mask);

        $this->assertAccepted($inside);
        $this->assertRefused($outside);
    }

    /** @return array<string, array{string}> */
    public static function endpoints(): array
    {
        return [
            'asking for a token' => ['/api/sso/token'],
            'redeeming a token' => ['/api/validate-token'],
            'redeeming a token, second address' => ['/api/sso/validate'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_the_list_protects_every_endpoint_for_client_servers(string $endpoint): void
    {
        $this->allow('192.0.2.10');

        // The header is what a sender claims, REMOTE_ADDR where it really is.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->postJson($endpoint, [], ['X-Forwarded-For' => '192.0.2.10'])
            ->assertStatus(403);

        $this->assertSame('203.0.113.5', AuditLog::where('action', 'ip_not_whitelisted')->sole()->ip_address);
    }

    public function test_refusals_of_one_address_do_not_fill_the_audit_log(): void
    {
        $this->allow('192.0.2.10');

        foreach (['203.0.113.5', '203.0.113.5', '203.0.113.6', '2001:db8::1', '2001:db8::2'] as $address) {
            $this->assertRefused($address);
        }

        $recorded = fn () => AuditLog::where('action', 'ip_not_whitelisted')->pluck('ip_address')->all();
        $this->assertEqualsCanonicalizing(['203.0.113.5', '203.0.113.6', '2001:db8::1'], $recorded());

        $this->travel(11)->minutes();
        $this->assertRefused('203.0.113.5');
        $this->assertCount(4, $recorded());
    }

    public function test_an_expired_entry_neither_lets_its_address_in_nor_everybody_else(): void
    {
        $this->allow('192.0.2.10', expires: now()->subMinute());

        $this->assertRefused('192.0.2.10');
        $this->assertRefused('203.0.113.5');
    }

    public function test_nobody_gets_in_when_the_list_cannot_be_read(): void
    {
        DB::connection()->beforeExecuting(function (string $query) {
            if (str_contains($query, 'ip_whitelist')) {
                throw new RuntimeException('database down');
            }
        });

        $this->requestToken('203.0.113.5')->assertStatus(500);
    }

    public function test_the_test_on_the_admin_page_gives_the_real_answer(): void
    {
        $this->signInAs($this->createAdmin());

        $page = Livewire::test(IpWhitelistManager::class);
        $page->set('testIp', '203.0.113.5')->call('testIpAccess');
        $this->assertTrue($page->get('testResult')['is_allowed'], 'An empty list accepts everybody.');

        $this->allow('192.0.2.10');
        $page->call('testIpAccess');
        $this->assertFalse($page->get('testResult')['is_allowed']);

        $page->set('testIp', '192.0.2.10')->call('testIpAccess');
        $this->assertTrue($page->get('testResult')['is_allowed']);
        $this->assertSame('192.0.2.10', $page->get('testResult')['matched_rule']['rule']);
    }

    public function test_the_mask_has_to_fit_the_address(): void
    {
        $this->signInAs($this->createAdmin());

        $page = Livewire::test(IpWhitelistManager::class)->set(['ip_address' => '192.0.2.0', 'subnet_mask' => '64']);
        $page->call('createIpEntry')->assertHasErrors('subnet_mask');
        // Would let everybody in.
        $page->set('subnet_mask', '0')->call('createIpEntry')->assertHasErrors('subnet_mask');

        // The same form accepts the corrected values.
        $page->set(['ip_address' => '2001:db8::', 'subnet_mask' => '64'])->call('createIpEntry')->assertHasNoErrors();

        $page->call('startEdit', IpWhitelist::sole()->id)
            ->set('editIpAddress', '192.0.2.0')
            ->call('updateIpEntry')
            ->assertHasErrors('editSubnetMask');

        $this->assertSame('2001:db8::/64', IpWhitelist::sole()->rule());
    }

    public function test_adding_the_current_address_makes_sure_that_it_is_admitted(): void
    {
        $this->signInAs($this->createAdmin());
        $page = Livewire::test(IpWhitelistManager::class);
        $switchedOff = $this->allow('127.0.0.1', active: false);

        $page->call('addCurrentIp');
        $this->assertNotNull(IpWhitelist::check('127.0.0.1')['rule']);

        // A rule for the whole network does as well.
        IpWhitelist::whereKeyNot($switchedOff->id)->delete();
        $network = $this->allow('127.0.0.0', '8');
        $page->call('addCurrentIp')->assertSee('127.0.0.0/8');
        $this->assertEqualsCanonicalizing([$switchedOff->id, $network->id], IpWhitelist::pluck('id')->all());
    }

    public function test_switching_an_entry_off_is_audited(): void
    {
        $admin = $this->createAdmin();
        $this->signInAs($admin);
        $entry = $this->allow('192.0.2.10');

        Livewire::test(IpWhitelistManager::class)->call('toggleEntryStatus', $entry->id);

        $this->assertFalse((bool) $entry->fresh()->is_active);
        $log = AuditLog::where('action', 'update_ip_whitelist')->sole();
        $this->assertSame([$admin->id, false], [$log->user_id, $log->details['is_active']]);
    }

    public function test_an_entry_can_be_switched_off_in_the_edit_form(): void
    {
        $this->signInAs($this->createAdmin());
        $entry = $this->allow('192.0.2.10');

        Livewire::test(IpWhitelistManager::class)
            ->call('startEdit', $entry->id)
            ->assertSeeHtml('wire:model.boolean="editIsActive"')
            ->set('editIsActive', false)
            ->call('updateIpEntry')
            ->assertHasNoErrors();

        $this->assertFalse($entry->fresh()->is_active);
    }

    private function allow(string $address, string $mask = 'full', bool $active = true, $expires = null): IpWhitelist
    {
        return IpWhitelist::create([
            'ip_address' => $address,
            'subnet_mask' => $mask,
            'is_active' => $active,
            'expires_at' => $expires,
        ]);
    }

    private function assertAccepted(string $address): void
    {
        $this->requestToken($address)->assertOk();
    }

    private function assertRefused(string $address): void
    {
        $this->requestToken($address)->assertStatus(403);
    }

    private function requestToken(string $address)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->postJson('/api/sso/token', [
            'client_id' => $this->client->client_id,
            'client_secret' => 'client-secret',
            'username' => $this->user->username,
        ]);
    }
}
