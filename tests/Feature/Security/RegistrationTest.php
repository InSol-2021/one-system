<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\UsersComponent;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class RegistrationTest extends DatabaseTestCase
{
    public function test_self_registration_is_closed_unless_it_is_turned_on(): void
    {
        $this->register()->assertStatus(403);

        $this->assertNull($this->registered());
    }

    public function test_a_new_account_waits_for_an_administrator(): void
    {
        $this->openRegistration();

        $this->register(['role' => 'admin', 'is_active' => true])->assertCreated()->assertJson(['pending_approval' => true]);

        $user = $this->registered();
        $this->assertFalse($user->is_active);
        $this->assertSame('user', $user->role);
        $this->assertNull(Auth::user());
        $this->assertSame(['user_registration'], $this->auditedActions($user));

        $this->postJson('/api/login', ['login' => 'newperson', 'password' => self::PASSWORD])->assertStatus(401);

        $user->update(['is_active' => true]);
        $this->postJson('/api/login', ['login' => 'newperson', 'password' => self::PASSWORD])->assertOk();
    }

    public function test_a_weak_password_is_refused(): void
    {
        $this->openRegistration();

        $this->register(['password' => 'password1', 'password_confirmation' => 'password1'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_a_name_in_use_is_refused_in_any_spelling(): void
    {
        $this->openRegistration();
        $this->createUser(['username' => 'NewPerson']);

        $this->register()->assertStatus(422)->assertJsonValidationErrors('username');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function accountsWithTheAddress(): array
    {
        return [
            'in another spelling' => [['username' => 'maya', 'email' => 'New@Example.test']],
            'as a user name' => [['username' => 'new@example.test']],
            'switched off' => [['username' => 'maya', 'email' => 'new@example.test', 'is_active' => false]],
        ];
    }

    /** Otherwise anybody could find out who has an account here. */
    #[DataProvider('accountsWithTheAddress')]
    public function test_only_the_owner_learns_that_an_address_is_already_known(array $account): void
    {
        $this->openRegistration();
        $new = $this->register(['username' => 'first', 'email' => 'first@example.test'])->assertCreated()->json();
        $owner = $this->createUser($account);

        $known = $this->register(['username' => 'first2'])->assertCreated()->json();

        $this->assertSame(
            str_replace(['first2', 'new@'], ['first', 'first@'], json_encode($known)),
            json_encode($new)
        );
        $this->assertFalse(User::where('username', 'first2')->exists());
        $this->assertSame([$owner->email], array_column($this->sentMail(), 'to'));
        $this->assertStringContainsString($owner->username, $this->sentMail()[0]['html']);
        $this->assertSame(['registration_with_known_address'], $this->auditedActions($owner));
    }

    public function test_nobody_can_flood_the_owner_of_an_address_with_messages(): void
    {
        $this->openRegistration();
        $this->createUser(['email' => 'new@example.test']);

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->register(['username' => "person{$i}"])->assertCreated();
        }

        $this->assertCount(1, $this->sentMail());
    }

    /** Before it answers whether a name is taken, too: a program could try thousands. */
    public function test_the_captcha_is_checked_first_when_it_is_configured(): void
    {
        $this->openRegistration();
        $this->createUser(['username' => 'newperson']);
        config(['recaptchav3.enabled' => true, 'recaptchav3.sitekey' => 'site', 'recaptchav3.secret' => 'secret']);
        Http::fake(['*/siteverify' => Http::response(['success' => false])]);

        $this->register(['g-recaptcha-response' => 'forged'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('g-recaptcha-response')
            ->assertJsonMissingValidationErrors('username');

        $this->assertNull($this->registered());
    }

    public function test_the_administrator_is_told_that_nobody_checked_the_person(): void
    {
        $this->openRegistration();
        $this->register()->assertCreated();
        $ordinary = $this->createUser(['is_active' => false]);
        $this->signInAs($this->createAdmin());
        $hint = 'registered here without an invitation';

        Livewire::test(UsersComponent::class)
            ->call('openEditModal', $this->registered()->id)->assertSee($hint)
            ->call('openEditModal', $ordinary->id)->assertDontSee($hint);
    }

    private function openRegistration(): void
    {
        config(['auth.allow_self_registration' => true]);
    }

    private function register(array $fields = []): TestResponse
    {
        return $this->postJson('/api/register', $fields + [
            'username' => 'newperson',
            'email' => 'new@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]);
    }

    private function registered(): ?User
    {
        return User::where('email', 'new@example.test')->first();
    }
}
