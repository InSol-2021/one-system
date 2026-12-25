<?php

namespace Tests\Feature\Security;

use App\Models\SsoToken;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\DatabaseTestCase;

/**
 * Accounts whose names or addresses differ only in capitals. Earlier versions
 * allowed them, and client systems may take one account for the other.
 */
class SharedNamesTest extends DatabaseTestCase
{
    private User $ceo;
    private User $impostor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ceo = $this->createUser(['username' => 'ceo', 'email' => 'ceo@example.test']);
        $this->impostor = $this->createUser(['username' => 'mallory']);
        $this->rename($this->impostor, ['email' => 'CEO@Example.test']);
    }

    public function test_they_get_no_sign_in_tokens_until_only_one_is_left(): void
    {
        $client = $this->createClientSystem();
        $request = fn (User $user) => $this->postJson('/api/sso/token', [
            'client_id' => $client->client_id,
            'client_secret' => 'client-secret',
            'username' => $user->username,
        ]);

        foreach ([$this->ceo, $this->impostor] as $user) {
            $request($user)->assertStatus(409);
            $this->signInAs($user)->get('/sso/login?client_id=' . $client->client_id)
                ->assertRedirect(route('user.dashboard'))
                ->assertSessionHasErrors('error');
            $this->nextRequest();
        }
        $this->assertSame(0, SsoToken::count());

        $this->rename($this->impostor, ['is_active' => false]);
        $request($this->ceo)->assertOk();
    }

    public function test_only_the_exact_spelling_signs_in(): void
    {
        $this->rename($this->impostor, ['username' => 'CEO']);
        $signIn = function (string $login) {
            $this->nextRequest();

            return $this->postJson('/api/login', ['login' => $login, 'password' => self::PASSWORD]);
        };

        $signIn('ceo')->assertOk()->assertJsonPath('user.id', $this->ceo->id);
        $signIn('CEO')->assertOk()->assertJsonPath('user.id', $this->impostor->id);
        $signIn('CEO@Example.test')->assertOk()->assertJsonPath('user.id', $this->impostor->id);
        $signIn('Ceo')->assertUnauthorized();
        $signIn('Ceo@example.test')->assertUnauthorized();
    }

    /** Otherwise the link sent to one of them could change the password of the other. */
    public function test_nobody_gets_a_reset_link(): void
    {
        $this->post('/auth/forgot-password', ['email' => 'ceo@example.test']);

        $this->assertSame([], $this->sentMail());
    }

    public function test_operators_hear_about_them(): void
    {
        Artisan::call('cas:security-check');
        $this->assertMatchesRegularExpression('/FAIL.*ceo@example\.test \(ceo, mallory\)/', Artisan::output());

        Artisan::call('cas:verify-data');
        $this->assertStringContainsString('duplicate emails', Artisan::output());
    }

    public function test_no_new_ones_can_be_made(): void
    {
        foreach ([['username' => 'Mallory'], ['email' => 'MALLORY'], ['username' => 'Ceo@example.test']] as $name) {
            try {
                $this->createUser($name);
                $this->fail('Created an account with ' . json_encode($name));
            } catch (ValidationException $e) {
                $this->assertSame(array_keys($name), array_keys($e->errors()));
            }
        }
    }

    public function test_an_account_that_shares_its_name_can_still_be_changed(): void
    {
        $this->impostor->refresh()->update(['first_name' => 'Mal']);
        $this->impostor->update(['email' => 'mallory@example.test']);

        $this->assertSame('mallory@example.test', $this->impostor->fresh()->email);
    }

    /** The check for a free name does not see what another request has not finished yet. */
    public function test_two_requests_at_the_same_moment_cannot_make_new_ones(): void
    {
        $this->createUser(['username' => 'racer', 'email' => 'racer@example.test']);

        config(['database.connections.other_request' => config('database.connections.pgsql')]);
        DB::setDefaultConnection('other_request');
        DB::beginTransaction();

        try {
            DB::statement("SET LOCAL lock_timeout = '300ms'");
            $this->expectExceptionMessage('lock timeout');
            $this->createUser(['username' => 'someone', 'email' => 'Racer@example.test']);
        } finally {
            DB::rollBack();
            DB::setDefaultConnection('pgsql');
            DB::purge('other_request');
        }
    }

    /** As an earlier version could have done it. */
    private function rename(User $user, array $values): void
    {
        DB::table('cas_user.users')->where('id', $user->id)->update($values);
        $user->refresh();
    }
}
