<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\DatabaseTestCase;

class SessionSecurityTest extends DatabaseTestCase
{
    private function signInWithPassword(User $user, bool $remember = false): void
    {
        $this->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD, 'remember' => $remember])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->nextRequest();
    }

    private function rememberedSignIn(User $user): Cookie
    {
        $cookie = $this->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD, 'remember' => '1'])
            ->getCookie(Auth::guard()->getRecallerName());
        $this->assertNotNull($cookie);

        return $cookie;
    }

    /** A new browser session that only has the remember-me cookie. */
    private function openDashboardWithOnly(Cookie $cookie): TestResponse
    {
        session()->flush();
        $this->nextRequest();

        return $this->withCookie($cookie->getName(), $cookie->getValue())->get('/user/dashboard');
    }

    public function test_a_deactivated_user_loses_access_at_once(): void
    {
        $user = $this->createUser();
        $client = $this->createClientSystem();
        $this->signInWithPassword($user);

        User::whereKey($user->id)->update(['is_active' => false]);

        $this->get('/user/dashboard')->assertRedirect(route('login'));
        $this->nextRequest();
        $this->getJson('/api/user')->assertUnauthorized();
        $this->nextRequest();
        $this->getJson('/api/user/dashboard')->assertUnauthorized();
        $this->nextRequest();
        // The single sign-on entry point has its own sign-in check.
        $this->get('/sso/login?client_id=' . $client->client_id)->assertRedirect(route('login'));
    }

    public function test_a_deactivated_user_sees_the_sign_in_page_instead_of_a_redirect_loop(): void
    {
        $user = $this->createUser();
        $this->signInWithPassword($user);
        User::whereKey($user->id)->update(['is_active' => false]);

        $this->get('/auth/login')->assertOk();
    }

    public function test_changing_the_password_signs_out_other_devices(): void
    {
        $user = $this->createUser();
        $this->signInWithPassword($user);

        // Changed on another device, or by an administrator.
        User::find($user->id)->update(['password' => 'Another-Horse-8']);

        $this->get('/user/dashboard')->assertRedirect(route('login'));
    }

    public function test_changing_the_password_keeps_the_current_device_signed_in(): void
    {
        $user = $this->createUser();
        $this->signInWithPassword($user);

        $this->callLivewire($this->livewireState('/user/profile', 'user.user-profile'), 'changePassword', [], [
            'currentPassword' => self::PASSWORD,
            'newPassword' => 'Another-Horse-8',
            'newPassword_confirmation' => 'Another-Horse-8',
        ])->assertOk();
        $this->assertTrue(Hash::check('Another-Horse-8', $user->fresh()->password));

        $this->nextRequest();
        $this->get('/user/dashboard')->assertOk();
    }

    public function test_changing_the_password_of_an_administrator_keeps_the_current_device_signed_in(): void
    {
        $admin = $this->createAdmin();
        $this->signInWithPassword($admin);

        $this->callLivewire($this->livewireState('/admin/profile', 'admin.profile-component'), 'changePassword', [], [
            'current_password' => self::PASSWORD,
            'new_password' => 'Another-Horse-8',
            'new_password_confirmation' => 'Another-Horse-8',
        ])->assertOk();
        $this->assertTrue(Hash::check('Another-Horse-8', $admin->fresh()->password));

        $this->nextRequest();
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_remember_me_stops_working_after_a_password_change(): void
    {
        $user = $this->createUser();
        $cookie = $this->rememberedSignIn($user);

        User::find($user->id)->update(['password' => 'Another-Horse-8']);

        $this->openDashboardWithOnly($cookie)->assertRedirect(route('login'));
    }

    /** Somebody who knows the password may have signed in before. */
    public function test_switching_two_factor_on_signs_out_other_devices_only(): void
    {
        $user = $this->createUser();
        $cookie = $this->rememberedSignIn($user);
        $this->nextRequest();
        $setup = $this->callLivewire($this->livewireState('/user/profile', 'user.user-profile'), 'setup2FA');
        $state = $setup->json('components.0.snapshot');
        $secret = json_decode($state, true)['data']['twoFactorSecret'];

        $this->callLivewire($state, 'enable2FA', [], [
            'twoFactorCode' => (new Google2FA())->getCurrentOtp($secret),
            'passwordCheck' => self::PASSWORD,
        ])->assertOk();
        $this->assertTrue($user->fresh()->two_factor_enabled);

        $this->nextRequest();
        $this->get('/user/dashboard')->assertOk();
        $this->openDashboardWithOnly($cookie)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    /** @return array<string, array{string, string, string, array<string, string>}> */
    public static function passwordForms(): array
    {
        return [
            'user' => ['user', '/user/profile', 'user.user-profile', [
                'currentPassword' => self::PASSWORD, 'newPassword' => 'Another-Horse-8', 'newPassword_confirmation' => 'Another-Horse-8',
            ]],
            'administrator' => ['admin', '/admin/profile', 'admin.profile-component', [
                'current_password' => self::PASSWORD, 'new_password' => 'Another-Horse-8', 'new_password_confirmation' => 'Another-Horse-8',
            ]],
        ];
    }

    #[DataProvider('passwordForms')]
    public function test_a_copied_cookie_of_this_device_ends_with_a_password_change(string $role, string $page, string $component, array $fields): void
    {
        $this->signInWithPassword($this->createUser(['role' => $role]));
        $state = $this->livewireState($page, $component);
        $copied = session()->getId();

        $this->withCookie(session()->getName(), $copied)->callLivewire($state, 'changePassword', [], $fields)->assertOk();

        $this->assertNotSame($copied, session()->getId());
        $this->assertSame('', session()->getHandler()->read($copied));
    }

    public function test_switching_an_account_on_again_brings_no_old_sign_in_back(): void
    {
        $user = $this->createUser();
        $cookie = $this->rememberedSignIn($user);

        User::find($user->id)->update(['is_active' => false]);
        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
        User::find($user->id)->update(['is_active' => true]);

        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
        $this->openDashboardWithOnly($cookie)->assertRedirect(route('login'));
    }

    /** A browser that made no request in the meantime would otherwise be signed in again. */
    public function test_switching_an_account_off_deletes_its_stored_sessions(): void
    {
        config(['session.driver' => 'database']);
        [$user, $other] = [$this->createUser(), $this->createUser()];
        foreach ([$user, $other] as $owner) {
            DB::table('sessions')->insert(['id' => "browser-{$owner->id}", 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        $user->update(['is_active' => false]);

        $this->assertSame([$other->id], DB::table('sessions')->pluck('user_id')->all());
    }

    /** Needed after a break-in: nobody knows then which cookies were copied. */
    public function test_an_operator_can_sign_out_everybody(): void
    {
        $user = $this->createUser();
        $cookie = $this->rememberedSignIn($user);
        $this->nextRequest();
        $this->get('/user/dashboard')->assertOk();

        $this->signOutEverybody('yes');

        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
        $this->openDashboardWithOnly($cookie)->assertRedirect(route('login'));
        $this->assertDatabaseHas('cas_audit.audit_logs', ['event_type' => 'critical_security_event', 'action' => 'everybody_signed_out']);

        $this->travel(2)->seconds();
        $this->signInWithPassword($user);
        $this->nextRequest();
        $this->get('/user/dashboard')->assertOk();
    }

    public function test_a_session_of_unknown_age_ends_too(): void
    {
        $this->signInWithPassword($this->createUser());
        // Versions before 2.2.0 did not store it.
        session()->forget('signed_in_at');

        $this->signOutEverybody('yes');

        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
    }

    public function test_nobody_is_signed_out_without_a_yes(): void
    {
        $this->signInWithPassword($this->createUser());

        $this->signOutEverybody('no');

        $this->nextRequest();
        $this->get('/user/dashboard')->assertOk();
    }

    private function signOutEverybody(string $answer): void
    {
        $this->artisan('cas:sign-out-everyone')
            ->expectsConfirmation('Everybody has to sign in again, on every device. Continue?', $answer)
            ->assertSuccessful()
            ->run();
    }

    #[TestWith(['user', '/user/profile', '/user/profile'])]
    #[TestWith(['admin', '/admin/users', '/admin/users'])]
    #[TestWith(['user', '/admin/users', '/user/dashboard'])]
    #[TestWith(['user', '/admin', '/user/dashboard'])]
    public function test_the_page_somebody_asked_for_opens_after_signing_in(string $role, string $asked, string $opened): void
    {
        $user = $this->createUser(['role' => $role]);

        $this->get($asked)->assertRedirect(route('login'));
        $this->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD])
            ->assertRedirect(url($opened));
    }

    /** Applications on other domains send people here. A mere link must not sign anybody out. */
    public function test_the_sign_out_page_asks_first(): void
    {
        $this->get('/auth/logout')->assertRedirect(route('login'));

        $user = $this->createUser();
        $this->signInWithPassword($user);
        $page = $this->get('/auth/logout')->assertOk()->assertSee('Sign out')->getContent();
        $this->assertAuthenticatedAs($user);

        // The button of the page, not one in a menu.
        $this->assertSame(1, preg_match('~<form[^>]+method="POST"[^>]+action="([^"]+)"~i', $page, $form));
        $this->post($form[1])->assertRedirect('/auth/login');
        $this->assertGuest();
    }

    /** Without a limit, a stolen cookie works for as long as somebody keeps using it. */
    public function test_a_session_ends_after_a_day_however_busy_it_is(): void
    {
        $client = $this->createClientSystem();
        $this->signInWithPassword($this->createUser());

        $this->travel(23)->hours();
        $this->get('/user/dashboard')->assertOk();

        $this->travel(2)->hours();
        $this->nextRequest();
        $this->get('/sso/login?client_id=' . $client->client_id)->assertRedirect(route('login'));
        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
    }

    public function test_a_new_sign_in_starts_a_new_day(): void
    {
        $this->signInWithPassword($this->createUser());
        $this->travel(23)->hours();

        // Somebody else signs in at the same computer. Nobody signed out before.
        $this->signInWithPassword($this->createUser());
        $this->travel(2)->hours();

        $this->get('/user/dashboard')->assertOk();
    }

    public function test_remember_me_starts_a_new_session_that_also_ends_after_a_day(): void
    {
        $cookie = $this->rememberedSignIn($this->createUser());

        $this->travel(25)->hours();
        $this->nextRequest();
        $this->withCookie($cookie->getName(), $cookie->getValue())->get('/user/dashboard')->assertOk();

        $this->defaultCookies = [];
        $this->travel(23)->hours();
        $this->nextRequest();
        $this->get('/user/dashboard')->assertOk();

        $this->travel(2)->hours();
        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
    }

    public function test_remember_me_lasts_for_a_month_at_most(): void
    {
        $cookie = $this->rememberedSignIn($this->createUser());

        $this->assertLessThanOrEqual(now()->addDays(30)->getTimestamp(), $cookie->getExpiresTime());
    }

    public function test_signing_in_starts_a_new_session(): void
    {
        $user = $this->createUser();
        $this->get('/auth/login');
        // Planted by somebody who wants to use the session afterwards.
        $known = session()->getId();
        $this->withCookie(session()->getName(), $known)->get('/auth/login');
        $this->assertSame($known, session()->getId());

        $this->signInWithPassword($user);

        $this->assertNotSame($known, session()->getId());
    }

    public function test_signing_in_and_out_is_audited(): void
    {
        $user = $this->createUser();

        $this->signInWithPassword($user);
        $this->post('/auth/logout');

        $this->assertSame(['user_login', 'logout'], $this->auditedActions($user));
    }

    public function test_signing_out_destroys_the_session(): void
    {
        $this->signInWithPassword($this->createUser());
        $sessionId = session()->getId();

        $this->withCookie(session()->getName(), $sessionId)->post('/auth/logout')->assertRedirect();

        $this->assertNotSame($sessionId, session()->getId());
        $this->assertGuest();
        $this->nextRequest();
        $this->get('/user/dashboard')->assertRedirect(route('login'));
    }

    public function test_a_saved_user_never_leaks_secrets_when_serialised(): void
    {
        $user = $this->createUser(['remember_token' => 'remember-me-token', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP']);

        $json = $user->toJson();

        $this->assertStringNotContainsString('remember-me-token', $json);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $json);
        $this->assertStringNotContainsString('$2y$', $json);
    }
}
