<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\ProfileComponent;
use App\Livewire\Admin\UsersComponent;
use App\Livewire\User\UserProfile;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class AccountChangesTest extends DatabaseTestCase
{
    private function requestEmailChange(User $user, string $email): string
    {
        $this->signInAs($user);
        $this->enterEmail($email)->assertHasNoErrors();

        $mail = $this->sentMail();
        $this->assertCount(1, $mail);
        $this->assertSame($email, $mail[0]['to']);

        return $this->linkIn($mail[0]['html']);
    }

    private function enterEmail(string $email): Testable
    {
        return Livewire::test(UserProfile::class)
            ->set('email', $email)
            ->set('passwordCheck', self::PASSWORD)
            ->call('updateProfile');
    }

    public function test_nobody_can_flood_people_with_confirmation_messages(): void
    {
        $this->signInAs($this->createUser());

        foreach (range(1, 5) as $n) {
            $this->enterEmail("stranger{$n}@example.test")->assertHasNoErrors();
        }

        $this->enterEmail('stranger6@example.test')->assertHasErrors('email');
        $this->assertCount(5, $this->sentMail());

        // Several accounts together cannot do it either.
        $this->clearSentMail();

        foreach (range(1, 6) as $n) {
            $this->signInAs($this->createUser());
            $this->enterEmail('victim@example.test');
        }

        $this->assertCount(5, $this->sentMail());

        $this->travel(61)->minutes();
        $this->enterEmail('victim@example.test')->assertHasNoErrors();
    }

    public function test_a_new_email_address_counts_only_after_its_owner_confirms_it(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);

        $link = $this->requestEmailChange($user, 'new@example.test');
        $this->assertSame('old@example.test', $user->fresh()->email);

        $this->get($link)->assertRedirect(route('user.profile'));
        $this->assertSame('new@example.test', $user->fresh()->email);

        // The previous owner of the account hears about it.
        $this->assertSame('old@example.test', $this->sentMail()[1]['to']);
        $this->assertSame(['update_profile', 'email_changed'], $this->auditedActions($user));
    }

    public function test_an_address_in_use_cannot_be_requested(): void
    {
        $this->createUser(['email' => 'Taken@Example.test']);
        $this->signInAs($this->createUser());

        Livewire::test(UserProfile::class)
            ->set('email', 'taken@example.test')
            ->set('passwordCheck', self::PASSWORD)
            ->call('updateProfile')
            ->assertHasErrors('email');

        $this->assertSame([], $this->sentMail());
    }

    public function test_only_the_link_from_the_message_confirms_an_address(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);
        $this->requestEmailChange($user, 'new@example.test');

        $this->get('/user/email/confirm/guessed');

        $this->assertSame('old@example.test', $user->fresh()->email);
    }

    public function test_the_owner_of_the_address_cannot_be_tricked_into_confirming_it_for_someone_else(): void
    {
        $attacker = $this->createUser();
        $link = $this->requestEmailChange($attacker, 'boss@example.test');

        // The boss gets the message and clicks: signed out, then as themselves.
        $this->post('/auth/logout');
        $this->get($link)->assertRedirect(route('login'));
        $this->signInAs($this->createUser())->get($link);

        $this->assertNotSame('boss@example.test', $attacker->fresh()->email);
    }

    public function test_a_confirmation_link_works_once_and_for_one_hour(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);
        $link = $this->requestEmailChange($user, 'new@example.test');
        $this->get($link);
        $user->fresh()->update(['email' => 'third@example.test']);

        $this->nextRequest();
        $this->get($link);
        $this->assertSame('third@example.test', $user->fresh()->email);

        $this->clearSentMail();
        $late = $this->requestEmailChange($user->fresh(), 'late@example.test');
        $this->travel(61)->minutes();
        $this->get($late);
        $this->assertSame('third@example.test', $user->fresh()->email);
    }

    public function test_a_password_change_ends_a_change_of_address_that_is_not_confirmed(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);
        // Requested by somebody who knew the password.
        $link = $this->requestEmailChange($user, 'new@example.test');
        User::find($user->id)->update(['password' => 'Another-Horse-8']);

        $this->signInAs($user->fresh())->get($link);

        $this->assertSame('old@example.test', $user->fresh()->email);
    }

    /** @return array<string, array{string}> */
    public static function addressesThatOnlyLookLikeOthers(): array
    {
        return [
            'a letter with an accent' => ["jane@ex\u{00E4}mple.test"],
            'an accent added to a letter' => ["jane\u{0301}@example.test"],
            'a Cyrillic letter' => ["j\u{0430}ne@example.test"],
            'a wide letter' => ["\u{FF4A}ane@example.test"],
            'quotation marks' => ['"jane"@example.test'],
        ];
    }

    /** Client systems recognise people by their address, and some ignore accents. */
    #[DataProvider('addressesThatOnlyLookLikeOthers')]
    public function test_no_form_accepts_an_address_that_only_looks_like_another(string $address): void
    {
        config(['auth.allow_self_registration' => true]);
        $this->postJson('/api/register', [
            'username' => 'newperson', 'email' => $address, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertJsonValidationErrors('email');

        $user = $this->createUser();
        $this->signInAs($user);
        $this->enterEmail($address)->assertHasErrors('email');

        $this->signInAs($this->createAdmin());
        Livewire::test(ProfileComponent::class)
            ->set(['email' => $address, 'passwordCheck' => self::PASSWORD])
            ->call('updateProfile')
            ->assertHasErrors('email');
        Livewire::test(UsersComponent::class)
            ->call('openEditModal', $user->id)
            ->set('email', $address)
            ->call('updateUser')
            ->assertHasErrors('email');
        Livewire::test(UsersComponent::class)
            ->call('openCreateModal')
            ->set(['username' => 'another', 'email' => $address, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->call('createUser')
            ->assertHasErrors('email');

        $this->assertSame([], $this->sentMail());
        $this->assertFalse(User::where('email', $address)->exists());
    }

    public function test_people_who_already_have_such_an_address_can_still_change_their_name(): void
    {
        foreach ([[UserProfile::class, 'user'], [ProfileComponent::class, 'admin']] as [$page, $role]) {
            $user = $this->createUser(['role' => $role, 'email' => "{$role}@ex\u{00E4}mple.test"]);
            $this->signInAs($user);

            Livewire::test($page)->set('first_name', 'Asha')->call('updateProfile')->assertHasNoErrors();
            $this->assertSame('Asha', $user->fresh()->first_name);
        }

        $colleague = $this->createUser(['email' => "colleague@ex\u{00E4}mple.test"]);
        Livewire::test(UsersComponent::class)
            ->call('openEditModal', $colleague->id)
            ->set('first_name', 'Asha')
            ->call('updateUser')
            ->assertHasNoErrors();
        $this->assertSame('Asha', $colleague->fresh()->first_name);
    }

    public function test_the_technical_form_of_a_domain_with_accents_is_accepted(): void
    {
        $this->signInAs($this->createUser());

        $this->enterEmail('jane@xn--exmple-cua.test')->assertHasNoErrors();
    }

    public function test_an_address_taken_in_the_meantime_is_refused(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);
        $link = $this->requestEmailChange($user, 'new@example.test');
        $this->createUser(['email' => 'New@Example.test']);

        $this->get($link);

        $this->assertSame('old@example.test', $user->fresh()->email);
    }

    public function test_changing_the_email_address_needs_the_current_password(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);
        $this->signInAs($user);

        Livewire::test(UserProfile::class)
            ->set('email', 'new@example.test')
            ->call('updateProfile')
            ->assertHasErrors('passwordCheck');

        $this->assertSame([], $this->sentMail());
        $this->assertSame('old@example.test', $user->fresh()->email);
    }

    public function test_without_working_mail_the_address_stays_and_the_user_is_told_what_to_do(): void
    {
        $user = $this->createUser(['email' => 'old@example.test']);
        $this->signInAs($user);
        config(['mail.default' => 'log']);
        $this->app['env'] = 'production';

        Livewire::test(UserProfile::class)
            ->set('email', 'new@example.test')
            ->set('passwordCheck', self::PASSWORD)
            ->call('updateProfile')
            ->assertHasErrors('email')
            ->assertSee('administrator');

        $this->assertSame('old@example.test', $user->fresh()->email);
    }

    public function test_the_name_can_be_changed_without_a_password_and_after_a_validation_error(): void
    {
        $user = $this->createUser();
        $this->signInAs($user);

        Livewire::test(UserProfile::class)
            ->set('first_name', '')
            ->call('updateProfile')
            ->assertHasErrors('first_name')
            ->set('first_name', 'Maya')
            ->call('updateProfile')
            ->assertHasNoErrors();

        $this->assertSame('Maya', $user->fresh()->first_name);
    }

    public function test_users_can_change_their_password(): void
    {
        $user = $this->createUser();
        $this->signInAs($user);

        Livewire::test(UserProfile::class)
            ->set('currentPassword', self::PASSWORD)
            ->set('newPassword', 'Another-Horse-8')
            ->set('newPassword_confirmation', 'Another-Horse-8')
            ->call('changePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('Another-Horse-8', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_changed_at);
    }

    /** @return array<string, array{class-string, string, array{string, string, string}}> */
    public static function passwordForms(): array
    {
        return [
            'user profile' => [UserProfile::class, 'user', ['currentPassword', 'newPassword', 'newPassword_confirmation']],
            'admin profile' => [ProfileComponent::class, 'admin', ['current_password', 'new_password', 'new_password_confirmation']],
        ];
    }

    #[DataProvider('passwordForms')]
    public function test_a_new_password_needs_the_current_one_and_has_to_be_strong(string $page, string $role, array $fields): void
    {
        $user = $this->createUser(['role' => $role, 'username' => 'zuberi.k']);
        $this->signInAs($user);
        [$current, $new, $repeated] = $fields;

        Livewire::test($page)
            ->set([$current => 'Wrong-Horse-7', $new => 'Another-Horse-8', $repeated => 'Another-Horse-8'])
            ->call('changePassword')
            ->assertHasErrors($current)
            ->set([$current => self::PASSWORD, $new => 'password1', $repeated => 'password1'])
            ->call('changePassword')
            ->assertHasErrors($new)
            ->set([$current => self::PASSWORD, $new => 'Zuberi.K@26', $repeated => 'Zuberi.K@26'])
            ->call('changePassword')
            ->assertHasErrors($new);

        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_an_admin_cannot_take_the_name_of_another_account(): void
    {
        $this->createUser(['username' => 'boss']);
        $this->signInAs($this->createAdmin());

        Livewire::test(ProfileComponent::class)
            ->set('username', 'BOSS')
            ->set('passwordCheck', self::PASSWORD)
            ->call('updateProfile')
            ->assertHasErrors('username');
    }

    public function test_an_admin_needs_the_current_password_to_change_the_sign_in_identity(): void
    {
        $admin = $this->createAdmin(['email' => 'admin@example.test']);
        $this->signInAs($admin);

        $form = Livewire::test(ProfileComponent::class)
            ->set('email', 'attacker@example.test')
            ->call('updateProfile')
            ->assertHasErrors('passwordCheck');
        $this->assertSame('admin@example.test', $admin->fresh()->email);

        $form->set('passwordCheck', self::PASSWORD)->call('updateProfile')->assertHasNoErrors();
        $this->assertSame('attacker@example.test', $admin->fresh()->email);
    }

    public function test_admin_account_changes_are_audited(): void
    {
        $admin = $this->createAdmin();
        $this->signInAs($admin);

        Livewire::test(ProfileComponent::class)
            ->set('first_name', 'Asha')
            ->call('updateProfile')
            ->set('current_password', self::PASSWORD)
            ->set('new_password', 'Another-Horse-8')
            ->set('new_password_confirmation', 'Another-Horse-8')
            ->call('changePassword')
            ->assertHasNoErrors();

        $this->assertSame(['update_profile', 'password_change'], $this->auditedActions($admin));
    }
}
