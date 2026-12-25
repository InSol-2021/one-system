<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\UsersComponent;
use App\Livewire\User\UserProfile;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class PasswordResetTest extends DatabaseTestCase
{
    private function requestReset(string $email, string $host = 'localhost:8000')
    {
        $this->startSession();

        return $this->from(route('password.request'))
            ->post("http://{$host}/auth/forgot-password", ['email' => $email, '_token' => csrf_token()]);
    }

    /** What the user finds in the mail. */
    private function linkFor(User $user): string
    {
        $this->clearSentMail();
        $this->requestReset($user->email);

        return $this->linkIn($this->sentMail()[0]['html']);
    }

    private function reset(string $link, User $user, string $password = 'Another-Horse-8')
    {
        preg_match('~/auth/reset-password/([^?]+)~', $link, $match);

        return $this->resetWithToken($match[1], $user, $password);
    }

    private function resetWithToken(string $token, User $user, string $password = 'Another-Horse-8')
    {
        return $this->post('/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    private function assertStillHasTheOldPassword(User $user): void
    {
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_the_mailed_link_sets_a_new_password_once(): void
    {
        $user = $this->createUser();
        $link = $this->linkFor($user);

        $this->reset($link, $user, 'password1')->assertSessionHasErrors('password');
        $this->assertStillHasTheOldPassword($user);

        $this->reset($link, $user)->assertRedirect('/auth/login');
        $this->assertTrue(Hash::check('Another-Horse-8', $user->fresh()->password));
        $this->assertSame(['password_reset_requested', 'password_reset_completed'], $this->auditedActions($user));

        $this->reset($link, $user, 'Third-Horse-9');
        $this->assertTrue(Hash::check('Another-Horse-8', $user->fresh()->password));
    }

    public function test_the_own_user_name_is_no_password_but_only_the_owner_learns_that(): void
    {
        $user = $this->createUser(['username' => 'zuberi.k']);
        $link = $this->linkFor($user);

        $this->resetWithToken('a-wrong-token', $user, 'Zuberi.K@26')->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors('password');

        $this->reset($link, $user, 'Zuberi.K@26')->assertSessionHasErrors('password');
        $this->assertStillHasTheOldPassword($user);

        $this->reset($link, $user)->assertRedirect('/auth/login');
    }

    public function test_a_link_opens_only_the_account_it_was_sent_to(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $this->linkFor($other);

        $this->reset($this->linkFor($user), $other);

        $this->assertStillHasTheOldPassword($other);
    }

    public function test_reading_the_database_gives_no_working_link(): void
    {
        $user = $this->createUser();
        $this->linkFor($user);

        $this->resetWithToken(DB::table('cas_admin.password_resets')->value('token'), $user);

        $this->assertStillHasTheOldPassword($user);
    }

    public function test_a_link_works_for_the_configured_time(): void
    {
        SecuritySetting::updateSetting('password_reset_expiry', 30);
        $early = $this->createUser();
        $late = $this->createUser();
        $links = [$this->linkFor($early), $this->linkFor($late)];

        $this->travel(29)->minutes();
        $this->reset($links[0], $early);
        $this->assertTrue(Hash::check('Another-Horse-8', $early->fresh()->password));

        $this->travel(2)->minutes();
        $this->reset($links[1], $late);
        $this->assertStillHasTheOldPassword($late);
    }

    public function test_changing_the_password_ends_links_that_are_still_open(): void
    {
        $user = $this->createUser();
        $link = $this->linkFor($user);
        $this->signInAs($user);
        Livewire::test(UserProfile::class)
            ->set(['currentPassword' => self::PASSWORD, 'newPassword' => 'Another-Horse-8', 'newPassword_confirmation' => 'Another-Horse-8'])
            ->call('changePassword')
            ->assertHasNoErrors();
        $this->reset($link, $user, 'Third-Horse-9');
        $this->assertTrue(Hash::check('Another-Horse-8', $user->fresh()->password));

        $link = $this->linkFor($user);
        $this->signInAs($this->createAdmin());
        Livewire::test(UsersComponent::class)
            ->call('openEditModal', $user->id)
            ->set(['password' => 'Fourth-Horse-1', 'password_confirmation' => 'Fourth-Horse-1'])
            ->call('updateUser')
            ->assertHasNoErrors();
        $this->reset($link, $user, 'Third-Horse-9');
        $this->assertTrue(Hash::check('Fourth-Horse-1', $user->fresh()->password));
    }

    public function test_switching_the_function_off_also_stops_links_already_sent(): void
    {
        $user = $this->createUser();
        $link = $this->linkFor($user);
        SecuritySetting::updateSetting('enable_forgot_password', false);

        $this->reset($link, $user);
        $this->assertStillHasTheOldPassword($user);

        $this->clearSentMail();
        $this->requestReset($user->email)->assertSessionHasErrors('email');
        $this->assertSame([], $this->sentMail());
    }

    public function test_the_time_of_the_reply_does_not_reveal_accounts(): void
    {
        $sentBeforeReply = null;
        Event::listen(RequestHandled::class, function () use (&$sentBeforeReply) {
            $sentBeforeReply = count($this->sentMail());
        });

        $this->requestReset($this->createUser()->email);

        $this->assertSame(0, $sentBeforeReply);
        $this->assertCount(1, $this->sentMail());
    }

    public function test_a_deactivated_account_gets_no_mail(): void
    {
        $this->requestReset($this->createUser(['is_active' => false])->email)->assertSessionHasNoErrors();

        $this->assertSame([], $this->sentMail());
    }

    public function test_the_link_always_points_to_this_site_even_with_a_forged_host(): void
    {
        config(['app.url' => 'https://sso.example.test']);
        $user = $this->createUser();

        $this->requestReset($user->email, 'evil.example');

        $this->assertStringStartsWith(
            'https://sso.example.test/auth/reset-password/',
            $this->linkIn($this->sentMail()[0]['html'])
        );
    }

    public function test_the_reply_never_tells_whether_an_account_exists(): void
    {
        $user = $this->createUser();
        $this->requestReset('nobody@example.test')->assertSessionHasNoErrors();
        $unknown = session('message');
        $this->assertNotEmpty($unknown);

        // Also when the account has asked too often.
        foreach (range(1, 4) as $ignored) {
            session()->forget('message');
            $this->requestReset($user->email)->assertSessionHasNoErrors();
            $this->assertSame($unknown, session('message'));
        }

        $this->assertCount(3, $this->sentMail());
    }

    public function test_a_failing_mail_server_does_not_reveal_accounts_either(): void
    {
        $user = $this->createUser();
        // Nothing listens on port 1.
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1],
        ]);

        $this->requestReset('nobody@example.test');
        $unknown = session('message');
        session()->forget('message');

        $this->requestReset($user->email)->assertSessionHasNoErrors();
        $this->assertSame($unknown, session('message'));
    }

    public function test_a_message_that_could_not_be_sent_does_not_count(): void
    {
        $user = $this->createUser();
        $working = config('mail');
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1],
        ]);
        foreach (range(1, 3) as $ignored) {
            $this->requestReset($user->email);
        }

        config(['mail' => $working]);
        $this->requestReset($user->email);

        $this->assertCount(1, $this->sentMail());
    }

    public function test_the_new_password_works_at_once_although_the_account_was_locked(): void
    {
        $user = $this->createUser();
        $link = $this->linkFor($user);
        $signIn = fn (string $login, string $password) => $this->flushHeaders()->postJson('/api/login', ['login' => $login, 'password' => $password]);
        foreach ([$user->username, $user->email] as $login) {
            foreach (range(1, 5) as $ignored) {
                $signIn($login, 'forgotten');
            }
            $signIn($login, self::PASSWORD)->assertStatus(423);
        }

        $this->reset($link, $user);

        $signIn($user->email, 'Another-Horse-8')->assertOk();
        $signIn($user->username, 'Another-Horse-8')->assertOk();
    }

    public function test_when_mail_is_not_set_up_everybody_gets_the_same_honest_answer(): void
    {
        $user = $this->createUser();
        config(['mail.default' => 'log']);
        $this->app['env'] = 'production';

        foreach ([$user->email, 'nobody@example.test'] as $email) {
            $this->requestReset($email)->assertSessionHasErrors('email');
            $this->assertStringContainsString('administrator', session('errors')->first('email'));
            session()->forget('errors');
        }
    }

    public function test_a_deactivated_account_cannot_be_reset_with_an_earlier_link(): void
    {
        $user = $this->createUser();
        $link = $this->linkFor($user);
        $user->update(['is_active' => false]);

        $this->reset($link, $user);

        $this->assertStillHasTheOldPassword($user);
    }
}
