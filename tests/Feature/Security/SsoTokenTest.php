<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\SsoToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class SsoTokenTest extends DatabaseTestCase
{
    private const SECRET = 'client-secret';

    private function requestToken($client, $user, string $secret = self::SECRET)
    {
        return $this->postJson('/api/sso/token', [
            'client_id' => $client->client_id,
            'client_secret' => $secret,
            'username' => $user->username,
        ]);
    }

    private function mintToken($client, $user): string
    {
        return $this->requestToken($client, $user)->assertOk()->json('token');
    }

    private function redeem(string $token, $client, string $secret = self::SECRET)
    {
        return $this->postJson('/api/validate-token', [
            'token' => $token,
            'client_id' => $client->client_id,
            'client_secret' => $secret,
        ]);
    }

    public function test_a_client_cannot_turn_a_token_into_a_one_system_session(): void
    {
        $token = $this->mintToken($this->createClientSystem(), $this->createAdmin());

        $this->postJson('/api/sso/process', ['token' => $token]);

        $this->assertGuest();
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
    }

    public function test_the_raw_token_is_never_stored(): void
    {
        $token = $this->mintToken($this->createClientSystem(), $this->createUser());

        $row = json_encode(DB::table('cas_user.sso_tokens')->latest('id')->first());

        $this->assertStringNotContainsString($token, $row);
    }

    public function test_the_token_exposes_no_personal_data(): void
    {
        $user = $this->createUser();
        $token = $this->mintToken($this->createClientSystem(), $user);

        // Anyone who sees the redirect URL can read these claims.
        $claims = base64_decode(strtr(explode('.', $token)[1], '-_', '+/'));

        $this->assertStringNotContainsString($user->email, $claims);
        $this->assertStringNotContainsString($user->username, $claims);
        $this->assertStringNotContainsString('role', $claims);
    }

    public function test_a_token_works_exactly_once(): void
    {
        $user = $this->createUser();
        $client = $this->createClientSystem();
        $token = $this->mintToken($client, $user);

        $this->redeem($token, $client)
            ->assertOk()
            ->assertJson(['valid' => true, 'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
            ]]);

        $this->redeem($token, $client)->assertUnauthorized();
    }

    public function test_two_simultaneous_requests_cannot_both_redeem_a_token(): void
    {
        $client = $this->createClientSystem();
        $token = $this->mintToken($client, $this->createUser());

        // The other request wins in the moment between reading and using it.
        SsoToken::retrieved(fn ($row) => DB::table('cas_user.sso_tokens')
            ->where('id', $row->id)
            ->update(['is_used' => true]));

        $this->redeem($token, $client)->assertUnauthorized();
    }

    public function test_a_token_cannot_be_redeemed_or_burned_by_another_client(): void
    {
        $owner = $this->createClientSystem();
        $other = $this->createClientSystem();
        $token = $this->mintToken($owner, $this->createUser());

        $this->redeem($token, $other)->assertUnauthorized();
        $this->redeem($token, $owner)->assertOk();
    }

    public function test_a_token_of_a_deactivated_user_is_refused(): void
    {
        $user = $this->createUser();
        $client = $this->createClientSystem();
        $token = $this->mintToken($client, $user);

        DB::table('cas_user.users')->where('id', $user->id)->update(['is_active' => false]);

        $this->redeem($token, $client)->assertUnauthorized();
    }

    public function test_no_token_is_issued_for_a_deactivated_user(): void
    {
        $this->requestToken($this->createClientSystem(), $this->createUser(['is_active' => false]))->assertNotFound();

        $this->assertSame(0, SsoToken::count());
    }

    public function test_a_deactivated_client_takes_no_part_in_single_sign_on(): void
    {
        $user = $this->createUser();
        $client = $this->createClientSystem();
        $token = $this->mintToken($client, $user);

        $client->update(['is_active' => false]);

        $this->redeem($token, $client)->assertUnauthorized();
        $this->requestToken($client, $user)->assertUnauthorized();
        $this->signInAs($user)->get('/sso/login?client_id=' . $client->client_id)
            ->assertRedirect(route('user.dashboard'))
            ->assertSessionHasErrors('error');
    }

    public function test_without_a_signing_key_no_token_is_issued(): void
    {
        config(['jwt.secret' => '']);

        $this->requestToken($this->createClientSystem(), $this->createUser())->assertStatus(500);

        $this->assertSame(0, SsoToken::count());
    }

    public function test_an_unused_token_dies_after_a_few_minutes(): void
    {
        $client = $this->createClientSystem();
        $token = $this->mintToken($client, $this->createUser());

        $this->travel(6)->minutes();

        $this->redeem($token, $client)->assertUnauthorized();
    }

    public function test_clients_still_receive_the_full_session_lifetime(): void
    {
        $client = $this->createClientSystem();

        $expiresAt = $this->redeem($this->mintToken($client, $this->createUser()), $client)
            ->assertOk()
            ->json('expires_at');

        $this->assertEqualsWithDelta(480, now()->diffInMinutes(Carbon::parse($expiresAt)), 2);
    }

    public function test_a_callback_url_that_already_has_a_query_stays_valid(): void
    {
        $client = $this->createClientSystem(['callback_url' => 'https://app.example.test/cb?tenant=7']);

        $this->signInAs($this->createUser())
            ->get('/sso/login?client_id=' . $client->client_id)
            ->assertRedirectContains('https://app.example.test/cb?tenant=7&token=');
    }

    public function test_guessing_a_client_secret_is_throttled(): void
    {
        $client = $this->createClientSystem();

        foreach (range(1, 10) as $ignored) {
            $this->redeem('x', $client, 'wrong')->assertUnauthorized();
        }

        $this->redeem('x', $client, 'wrong')->assertTooManyRequests();
        // Neither fills the audit log nor stops anybody else: not another
        // client, and not the real server of this one.
        $this->assertSame(10, AuditLog::where('success', false)->count());
        $this->redeem('x', $this->createClientSystem(), 'wrong')->assertUnauthorized();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->redeem('x', $client)->assertUnauthorized();
    }

    public function test_the_many_addresses_of_one_ipv6_connection_get_no_extra_guesses(): void
    {
        $client = $this->createClientSystem();
        $user = $this->createUser();
        $from = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => $address]);

        foreach (range(1, 10) as $i) {
            $from("2001:db8:0:1::{$i}")->requestToken($client, $user, 'wrong')->assertStatus(401);
        }

        $from('2001:db8:0:1:ffff::1')->requestToken($client, $user)->assertStatus(429);
        $from('2001:db8:0:2::1')->requestToken($client, $user)->assertOk();
    }

    public function test_somebody_who_is_signed_in_learns_why_an_application_did_not_open(): void
    {
        // Not only somewhere on the page: administrators see it in the audit log, too.
        $alert = '~role="alert">\s*<i [^>]*></i>\s*<span>[^<]*Invalid client ID~';

        foreach ([$this->createUser(), $this->createAdmin()] as $user) {
            $this->nextRequest();
            $page = $this->signInAs($user)->followingRedirects()->get('/sso/login?client_id=no-such-client')->assertOk();
            $this->assertMatchesRegularExpression($alert, $page->getContent());
        }

        // The same after signing in on the way.
        $this->post('/auth/logout');
        $this->nextRequest();
        $this->get('/sso/login?client_id=no-such-client');
        $page = $this->followingRedirects()->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD]);
        $this->assertMatchesRegularExpression($alert, $page->getContent());
    }

    public function test_a_busy_client_is_never_throttled(): void
    {
        $client = $this->createClientSystem();
        $user = $this->createUser();

        foreach (range(1, 11) as $ignored) {
            $this->redeem($this->mintToken($client, $user), $client)->assertOk();
        }
    }

    public function test_refused_tokens_and_wrong_secrets_are_audited(): void
    {
        $client = $this->createClientSystem();
        $user = $this->createUser();
        $token = $this->mintToken($client, $user);
        $this->redeem($token, $client)->assertOk();

        $this->redeem($token, $client);
        $this->redeem($token, $client, 'wrong');
        $this->requestToken($client, $user, 'wrong');

        $this->assertSame([
            ['sso_validation_failed', 'token_already_used'],
            ['sso_validation_failed', 'invalid_client_credentials'],
            ['sso_generation_failed', 'invalid_client_credentials'],
        ], AuditLog::where('success', false)->orderBy('id')->get()->map(fn ($entry) => [$entry->event_type, $entry->action])->all());
    }

    public function test_credentials_must_be_strings(): void
    {
        $this->postJson('/api/validate-token', ['token' => ['a'], 'client_id' => ['b'], 'client_secret' => ['c']])
            ->assertUnprocessable();
    }
}
