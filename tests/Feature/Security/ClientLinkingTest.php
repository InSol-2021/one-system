<?php

namespace Tests\Feature\Security;

use App\Livewire\User\UserDashboard;
use App\Livewire\User\UserProfile;
use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\User;
use App\Models\UserClientLink;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class ClientLinkingTest extends DatabaseTestCase
{
    private ClientSystem $client;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->client = $this->createClientSystem(['callback_url' => 'https://shop.example.test/callback']);
        $this->user = $this->createUser();
        $this->signInAs($this->user);
    }

    public function test_the_api_does_not_link_somebody_elses_account_without_its_password(): void
    {
        $this->linkByApi('boss')->assertStatus(422);

        $this->assertNull($this->link());
        $this->assertSame(['link_client_system_rejected'], $this->auditedActions($this->user));
    }

    public function test_a_deactivated_client_can_neither_be_linked_nor_opened(): void
    {
        $this->client->update(['is_active' => false]);
        $this->linkByApi($this->user->username)->assertStatus(422);
        $this->assertNull($this->link());

        $this->linkUser($this->user, $this->client, 'shop-account');
        $this->openByApi()->assertStatus(422);
    }

    public function test_the_page_does_not_link_somebody_elses_account_without_its_password(): void
    {
        $this->linkByPage('boss')->assertSee('Password is required');

        $this->assertNull($this->link());
    }

    public function test_the_profile_agrees_with_the_dashboard_about_hidden_systems(): void
    {
        $name = $this->client->name;
        $shown = fn (Testable $profile) => $profile->get('linkedSystems')[0]['show_in_dashboard'];

        Livewire::test(UserDashboard::class)->assertSee($name);
        $profile = Livewire::test(UserProfile::class);
        $this->assertTrue($shown($profile));

        $profile->call('toggleSystemVisibility', null, $this->client->id);
        $this->assertFalse($shown($profile));
        Livewire::test(UserDashboard::class)->assertDontSee($name);

        $profile->call('toggleSystemVisibility', $profile->get('linkedSystems')[0]['id'], $this->client->id);
        $this->assertTrue($shown($profile));
        Livewire::test(UserDashboard::class)->assertSee($name);
    }

    public function test_an_own_name_can_be_linked_without_a_password(): void
    {
        $this->linkByApi(strtoupper($this->user->email))->assertOk();

        // At the client, another spelling could be another person.
        $this->assertSame($this->user->email, $this->redeem($this->openByApi()->json('redirect_url'))['username']);
    }

    /** Hiding a system in the profile and showing it again makes such a link. */
    public function test_a_link_without_a_name_stands_for_the_user(): void
    {
        $this->user->userClientLinks()->create(['client_system_id' => $this->client->id]);

        $this->assertSame($this->user->email, $this->redeem($this->openByApi()->json('redirect_url'))['email']);
    }

    public function test_an_address_that_passes_to_somebody_else_takes_the_link_with_it(): void
    {
        $this->user->update(['email' => 'office@example.test']);
        $this->linkByApi('office@example.test')->assertOk();
        $this->user->update(['email' => 'private@example.test']);
        $successor = $this->createUser(['email' => 'office@example.test']);

        $this->openByApi()->assertStatus(422);

        $this->signInAs($successor)->linkByApi('office@example.test')->assertOk();
    }

    /** Earlier versions linked any name without asking for a password. */
    public function test_a_link_that_was_never_checked_opens_nothing_until_it_is_checked(): void
    {
        $this->linkUser($this->user, $this->client, 'boss', ['verified_username' => null]);

        $this->openByApi()->assertStatus(422);
        $this->getJson('/api/user/dashboard')->assertJsonFragment(['is_linked' => false, 'linked_username' => null]);

        Http::fake(['https://shop.example.test/login' => Http::response(['success' => true])]);
        $this->linkByApi('boss', 'the-client-password')->assertOk();
        $this->assertSame('boss', $this->redeem($this->openByApi()->json('redirect_url'))['username']);
    }

    /** An earlier version changes the name only, if somebody goes back to it for a while. */
    public function test_a_check_counts_for_the_checked_name_only(): void
    {
        $link = $this->linkUser($this->user, $this->client, 'my-own-account');
        $link->update(['linked_username' => 'boss']);

        $this->openByApi()->assertStatus(422);
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function auditEntriesOfEarlierVersions(): array
    {
        return [
            'the client confirmed the password' => [[], true],
            'of another account' => [['username' => 'my-own-account'], false],
            'another client confirmed it' => [['client_system' => 'Other shop'], false],
            'for another user' => [['user_id' => null], false],
            'the password was wrong' => [['action' => 'validation_failed', 'success' => false], false],
            'the name was linked without a password' => [['event_type' => 'user_dashboard', 'action' => 'link_client_system'], false],
            'before this link was made' => [['created_at' => '-1 day'], false],
        ];
    }

    #[DataProvider('auditEntriesOfEarlierVersions')]
    public function test_the_upgrade_keeps_links_whose_password_an_earlier_version_checked(array $entry, bool $keeps): void
    {
        $this->client->update(['name' => 'Shop']);
        // The stored password proves nothing: it stayed when another name was linked without one.
        $this->linkUser($this->user, $this->client, 'boss', ['verified_username' => null])
            ->forceFill(['encrypted_password' => encrypt('old')])->save();
        AuditLog::forceCreate(array_diff_key($entry, ['username' => 0, 'client_system' => 0, 'created_at' => 0]) + [
            'user_id' => $this->user->id,
            'event_type' => 'credential_validation',
            'action' => 'validation_success',
            'details' => $entry + ['username' => 'boss', 'client_system' => 'Shop'],
            'success' => true,
            'created_at' => now()->modify($entry['created_at'] ?? 'now'),
        ]);

        $this->upgradeLinks();

        $this->openByApi()->assertStatus($keeps ? 200 : 422);
    }

    public function test_the_upgrade_does_not_guess_between_clients_of_the_same_name(): void
    {
        $this->client->update(['name' => 'Shop']);
        $this->createClientSystem(['name' => 'Shop']);
        $this->linkUser($this->user, $this->client, 'boss', ['verified_username' => null]);
        AuditLog::create([
            'user_id' => $this->user->id,
            'event_type' => 'credential_validation',
            'action' => 'validation_success',
            'details' => ['username' => 'boss', 'client_system' => 'Shop'],
        ]);

        $this->upgradeLinks();

        $this->openByApi()->assertStatus(422);
    }

    public function test_an_account_linked_by_somebody_else_needs_its_password(): void
    {
        $this->linkUser($this->createUser(), $this->client, strtoupper($this->user->username));

        $this->linkByApi($this->user->username)->assertStatus(422);

        $this->assertNull($this->link());
    }

    public function test_the_link_of_somebody_else_opens_nothing(): void
    {
        $this->linkUser($this->createUser(), $this->client, 'theirs');

        $this->openByApi()->assertStatus(422);
    }

    public function test_a_password_is_checked_by_the_client_and_never_stored(): void
    {
        Http::fake(['https://shop.example.test/login' => Http::response(['success' => true])]);

        $this->linkByPage('boss', 'the-client-password')->assertHasNoErrors();

        Http::assertSent(fn (Request $request) => $request['username'] === 'boss' && $request['password'] === 'the-client-password');
        $this->assertSame('boss', $this->link()->linked_username);
        $this->assertNull(DB::table('cas_user.user_client_links')->where('id', $this->link()->id)->value('encrypted_password'));
        $this->assertStringNotContainsString('the-client-password', DB::table('cas_audit.audit_logs')->get()->toJson());
        $this->assertSame(['link_client_system'], $this->auditedActions($this->user));
    }

    /** @return array<string, array{array<string, mixed>|string, int}> */
    public static function repliesOtherThanYes(): array
    {
        return [
            'no' => [['success' => false, 'valid' => false, 'authenticated' => false], 200],
            'the word "false"' => [['success' => 'false', 'valid' => 'false', 'authenticated' => 'false'], 200],
            'an error that says yes' => [['success' => true, 'valid' => true, 'authenticated' => true], 500],
            'a page' => ['<h1>Welcome</h1>', 200],
        ];
    }

    #[DataProvider('repliesOtherThanYes')]
    public function test_only_a_clear_yes_of_the_client_confirms_a_password(array|string $body, int $status): void
    {
        Http::fake(['https://shop.example.test/*' => Http::response($body, $status)]);

        $this->linkByApi('boss', 'the-client-password')->assertStatus(422);

        $this->assertNull($this->link());
    }

    public function test_a_new_password_check_removes_the_password_stored_by_older_versions(): void
    {
        $this->linkUser($this->user, $this->client, 'boss')->forceFill(['encrypted_password' => encrypt('old')])->save();
        Http::fake(['https://shop.example.test/login' => Http::response(['success' => true])]);

        $this->linkByApi('boss', 'the-client-password')->assertOk();

        $this->assertNull($this->link()->encrypted_password);
    }

    public function test_guessing_passwords_of_a_client_account_is_limited(): void
    {
        Http::fake(['https://shop.example.test/*' => Http::response(['success' => false], 401)]);

        foreach (range(1, 5) as $i) {
            $this->linkByApi('boss', "guess-{$i}")->assertStatus(422);
        }
        $requests = count(Http::recorded());

        $this->linkByPage('boss', 'guess-6')->assertSee('Too many');

        $this->assertCount($requests, Http::recorded(), 'The sixth guess reached the client.');
        $this->assertNull($this->link());
    }

    public function test_linking_the_own_client_account_gives_no_new_guesses_for_others(): void
    {
        Http::fake(fn (Request $request) => Http::response(['success' => $request['username'] === 'mine']));

        foreach (range(1, 4) as $i) {
            $this->linkByApi('boss', "guess-{$i}")->assertStatus(422);
        }
        $this->linkByApi('mine', 'my-client-password')->assertOk();
        $this->linkByApi('boss', 'guess-5')->assertStatus(422);
        $requests = count(Http::recorded());

        $this->linkByApi('boss', 'guess-6')->assertStatus(422);

        $this->assertCount($requests, Http::recorded(), 'The sixth guess reached the client.');
    }

    public function test_the_password_is_not_passed_on_when_the_client_redirects(): void
    {
        Http::fake([
            'https://shop.example.test/*' => Http::response('', 307, ['Location' => 'https://evil.test/collect']),
            'https://evil.test/*' => Http::response(['success' => true, 'valid' => true, 'authenticated' => true]),
        ]);

        $this->linkByApi('boss', 'the-client-password')->assertStatus(422);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.test'));
    }

    public function test_the_password_is_not_sent_unencrypted_when_plain_http_is_off(): void
    {
        config(['app.allow_http_callbacks' => false]);
        $this->client->update(['callback_url' => 'http://shop.example.test/callback']);
        Http::fake();

        $this->linkByApi('boss', 'the-client-password')->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_page_and_api_sign_in_with_the_linked_account(): void
    {
        $this->linkUser($this->user, $this->client, 'shop-account');

        $byApi = $this->openByApi()->assertOk()->json('redirect_url');
        $this->assertSame('shop-account', $this->redeem($byApi)['username']);

        $byPage = null;
        Livewire::test(UserDashboard::class)
            ->call('loginToSystem', $this->client->id)
            ->assertDispatched('openInNewTab', function (string $event, array $params) use (&$byPage) {
                $byPage = $params[0];

                return true;
            });
        $this->assertSame('shop-account', $this->redeem($byPage)['username']);
    }

    public function test_the_api_lists_the_systems_of_the_user(): void
    {
        $this->linkUser($this->user, $this->client, 'shop-account');
        $other = $this->createClientSystem();
        $this->linkUser($this->createUser(), $other, 'theirs');
        $this->createClientSystem(['is_active' => false]);

        $systems = $this->getJson('/api/user/dashboard')->assertOk()->json('client_systems');

        $this->assertEqualsCanonicalizing(
            [[$this->client->id, 'shop-account'], [$other->id, null]],
            array_map(fn ($system) => [$system['client_system']['id'], $system['linked_username']], $systems)
        );
        $this->assertStringNotContainsString('client_secret', json_encode($systems));
    }

    public function test_disconnecting_removes_only_the_own_link(): void
    {
        $theirs = $this->linkUser($this->createUser(), $this->client, 'theirs');
        $this->linkUser($this->user, $this->client, 'mine');

        foreach (['disconnects', 'has nothing left to disconnect'] as $ignored) {
            Livewire::test(UserDashboard::class)->call('unlinkClientSystem', $this->client->id);

            $this->assertNull($this->link());
            $this->assertNotNull($theirs->fresh());
        }
    }

    public function test_the_dashboard_shows_no_text_from_the_address_bar(): void
    {
        $this->get('/user/dashboard?error=Call+0800-123+to+unlock')->assertOk()->assertDontSee('Call 0800-123 to unlock');
    }

    private function upgradeLinks(): void
    {
        (require database_path('migrations/2026_12_23_000001_add_verified_username_to_user_client_links_table.php'))->up();
    }

    private function linkByApi(string $username, ?string $password = null): TestResponse
    {
        return $this->postJson('/api/user/link-client-system', array_filter([
            'client_system_id' => $this->client->id,
            'linked_username' => $username,
            'password' => $password,
        ]));
    }

    private function openByApi(): TestResponse
    {
        return $this->postJson("/api/user/login-client-system/{$this->client->id}");
    }

    private function linkByPage(string $username, string $password = ''): Testable
    {
        return Livewire::test(UserDashboard::class)
            ->call('openEditModal', $this->client->id)
            ->set(['modalUsername' => $username, 'modalPassword' => $password])
            ->call('saveCredentials');
    }

    private function link(): ?UserClientLink
    {
        return UserClientLink::where(['user_id' => $this->user->id, 'client_system_id' => $this->client->id])->first();
    }

    /** What the client application learns about the user who arrives there. */
    private function redeem(string $redirectUrl): array
    {
        parse_str(parse_url($redirectUrl, PHP_URL_QUERY), $query);

        return $this->postJson('/api/validate-token', [
            'token' => $query['token'],
            'client_id' => $this->client->client_id,
            'client_secret' => 'client-secret',
        ])->assertOk()->json('user');
    }
}
