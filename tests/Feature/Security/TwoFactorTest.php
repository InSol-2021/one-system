<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\SecuritySettingsComponent;
use App\Livewire\Admin\UsersComponent;
use App\Livewire\User\UserProfile;
use App\Models\User;
use App\Models\UserSecurity;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PragmaRX\Google2FA\Google2FA;
use Tests\DatabaseTestCase;

class TwoFactorTest extends DatabaseTestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private function userWithTwoFactor(array $attributes = []): User
    {
        return $this->createUser($attributes + [
            'two_factor_enabled' => true,
            'two_factor_secret' => self::SECRET,
            'two_factor_backup_codes' => ['ABCD1234', 'EFGH5678'],
        ]);
    }

    private function currentCode(string $secret = self::SECRET): string
    {
        return (new Google2FA())->getCurrentOtp($secret);
    }

    private function wrongCode(): string
    {
        return $this->currentCode() === '000000' ? '111111' : '000000';
    }

    private function enterPassword(User $user): void
    {
        $this->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD])
            ->assertRedirect(route('auth.2fa'));
        $this->assertGuest();
    }

    private function enterCode(string $code)
    {
        return $this->post('/auth/2fa/verify', ['code' => $code]);
    }

    private function assertCodeWorks(User $user, string $code): void
    {
        $this->enterPassword($user);
        $this->enterCode($code);
        $this->assertAuthenticatedAs($user);
        $this->post('/auth/logout');
    }

    private function assertCodeIsRefused(User $user, string $code): void
    {
        $this->enterPassword($user);
        $this->enterCode($code);
        $this->assertGuest();
    }

    private function saveLikeOlderVersions(User $user, array $backupCodes): void
    {
        UserSecurity::create(['user_id' => $user->id, 'two_factor_enabled' => true, 'two_factor_backup_codes' => $backupCodes]);
    }

    public function test_the_right_code_completes_the_sign_in(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);

        $this->enterCode($this->currentCode())->assertRedirect(route('user.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    #[TestWith(['/user/profile', '/user/profile'])]
    #[TestWith(['/admin/users', '/user/dashboard'])]
    public function test_the_page_somebody_asked_for_opens_after_the_code(string $asked, string $opened): void
    {
        $this->get($asked)->assertRedirect(route('login'));
        $this->enterPassword($this->userWithTwoFactor());

        $this->enterCode($this->currentCode())->assertRedirect(url($opened));
    }

    public function test_guessing_codes_is_stopped_after_five_attempts(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);

        foreach (range(1, 5) as $ignored) {
            $this->enterCode($this->wrongCode());
        }

        $this->enterCode($this->currentCode());
        $this->assertGuest();
        $this->assertSame(array_fill(0, 5, '2fa_verification_failed'), $this->auditedActions($user));
    }

    public function test_frequent_sign_ins_are_not_mistaken_for_guessing(): void
    {
        $codes = ['CODE0001', 'CODE0002', 'CODE0003', 'CODE0004', 'CODE0005', 'CODE0006'];
        $user = $this->userWithTwoFactor(['two_factor_backup_codes' => $codes]);

        foreach ($codes as $code) {
            $this->assertCodeWorks($user, $code);
        }
    }

    public function test_signing_in_again_does_not_reset_the_attempt_counter(): void
    {
        $user = $this->userWithTwoFactor();

        foreach (range(1, 5) as $ignored) {
            $this->enterPassword($user);
            $this->enterCode($this->wrongCode());
        }

        $this->enterPassword($user);
        $this->enterCode($this->currentCode());
        $this->assertGuest();
    }

    public function test_an_admin_can_end_the_wait_after_wrong_codes(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);
        foreach (range(1, 5) as $ignored) {
            $this->enterCode($this->wrongCode());
        }

        $this->signInAs($this->createAdmin());
        Livewire::test(UsersComponent::class)
            ->set('search', $user->username)
            ->assertSee('Locked')
            ->call('unlock', $user->id)
            ->assertDontSee('Locked');
        $this->post('/auth/logout');

        $this->assertCodeWorks($user, $this->currentCode());
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $user = $this->userWithTwoFactor();
        $code = $this->currentCode();

        $this->enterPassword($user);
        $this->enterCode($code);
        $this->assertAuthenticatedAs($user);
        $this->post('/auth/logout');

        $this->enterPassword($user);
        $this->enterCode($code);
        $this->assertGuest();
    }

    public function test_a_backup_code_signs_in_exactly_once(): void
    {
        $user = $this->userWithTwoFactor();

        $this->enterPassword($user);
        $this->enterCode('abcd-1234')->assertRedirect(route('user.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->post('/auth/logout');

        $this->enterPassword($user);
        $this->enterCode('ABCD1234');
        $this->assertGuest();
        $this->assertSame(['EFGH5678'], $user->fresh()->two_factor_backup_codes);
    }

    public function test_two_requests_at_the_same_moment_cannot_both_use_a_backup_code(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);

        // PostgreSQL marks a locked row in xmax. A second request has to wait
        // here, and then no longer finds the code.
        $locked = null;
        User::updating(function () use ($user, &$locked) {
            $locked ??= DB::table('cas_user.users')->where('id', $user->id)->value(DB::raw("xmax <> '0'"));
        });
        $this->enterCode('ABCD1234');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($locked);
    }

    public function test_a_used_backup_code_stays_used_when_the_audit_log_cannot_be_written(): void
    {
        $user = $this->userWithTwoFactor();
        DB::statement('ALTER TABLE cas_audit.audit_logs RENAME TO unavailable');

        $this->assertCodeWorks($user, 'ABCD1234');
        $this->assertCodeIsRefused($user, 'ABCD1234');
    }

    public function test_backup_codes_saved_by_older_versions_work_exactly_once(): void
    {
        $user = $this->userWithTwoFactor(['two_factor_backup_codes' => null]);
        $this->saveLikeOlderVersions($user, ['OLDCODE1', 'OLDCODE2']);

        $this->assertCodeWorks($user, 'OLDCODE1');
        $this->assertCodeIsRefused($user, 'OLDCODE1');
        $this->assertCodeWorks($user, 'OLDCODE2');
    }

    public function test_new_backup_codes_replace_all_earlier_ones(): void
    {
        $user = $this->userWithTwoFactor();
        $this->saveLikeOlderVersions($user, ['OLDCODE1']);
        $this->signInAs($user);

        Livewire::test(UserProfile::class)
            ->set('passwordCheck', self::PASSWORD)
            ->call('regenerateBackupCodes')
            ->assertHasNoErrors();
        $this->post('/auth/logout');

        $this->assertCodeIsRefused($user, 'ABCD1234');
        $this->assertCodeIsRefused($user, 'OLDCODE1');
    }

    public function test_the_secret_and_the_backup_codes_are_unreadable_in_the_database(): void
    {
        $row = json_encode(DB::table('cas_user.users')->find($this->userWithTwoFactor()->id));

        $this->assertStringNotContainsString(self::SECRET, $row);
        $this->assertStringNotContainsString('ABCD1234', $row);
    }

    public function test_a_half_finished_sign_in_expires(): void
    {
        $this->enterPassword($this->userWithTwoFactor());

        $this->travel(11)->minutes();

        $this->enterCode($this->currentCode())->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /** Whoever knows the old password may have got this far already. */
    public function test_a_half_finished_sign_in_ends_with_a_password_change(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);
        $user->update(['password' => 'Another-Horse-8']);

        $this->enterCode($this->currentCode())->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_a_password_reset_gives_no_new_attempts_at_the_code(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);
        foreach (range(1, 5) as $ignored) {
            $this->enterCode($this->wrongCode());
        }

        $this->post('/auth/forgot-password', ['email' => $user->email]);
        preg_match('~/auth/reset-password/([^?]+)~', $this->linkIn($this->sentMail()[0]['html']), $match);
        $this->post('/auth/reset-password', [
            'token' => $match[1],
            'email' => $user->email,
            'password' => 'Another-Horse-8',
            'password_confirmation' => 'Another-Horse-8',
        ])->assertRedirect('/auth/login');

        $this->post('/auth/login', ['login' => $user->username, 'password' => 'Another-Horse-8']);
        $this->enterCode($this->currentCode());
        $this->assertGuest();
    }

    public function test_an_account_switched_off_between_password_and_code_stays_out(): void
    {
        $user = $this->userWithTwoFactor();
        $this->enterPassword($user);
        $user->update(['is_active' => false]);

        $this->enterCode($this->currentCode());

        $this->assertGuest();
    }

    public function test_the_client_application_the_user_came_from_is_remembered(): void
    {
        $client = $this->createClientSystem();
        $user = $this->userWithTwoFactor();

        $this->get('/sso/login?client_id=' . $client->client_id)->assertRedirect(route('login'));
        $this->enterPassword($user);

        $this->enterCode($this->currentCode())
            ->assertRedirectContains($client->callback_url . '?token=');
    }

    public function test_setup_never_writes_the_secret_to_disk_or_sends_it_to_another_site(): void
    {
        $user = $this->createUser();
        $this->signInAs($user);
        $before = glob(public_path('assets/qr-codes/*'));

        $component = Livewire::test(UserProfile::class)->call('setup2FA');

        $this->assertSame($before, glob(public_path('assets/qr-codes/*')));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $component->get('twoFactorQrCode'));
    }

    public function test_the_admin_setup_page_loads_no_qr_code_from_another_site(): void
    {
        $this->signInAs($this->createAdmin());

        Livewire::test(SecuritySettingsComponent::class)
            ->call('setup2FA')
            ->assertSeeHtml('data:image/svg+xml;base64,')
            ->assertDontSeeHtml('api.qrserver.com');
    }

    /** @return array<string, array{class-string, string}> */
    public static function setupPages(): array
    {
        return [
            'user profile' => [UserProfile::class, 'user'],
            'admin security settings' => [SecuritySettingsComponent::class, 'admin'],
        ];
    }

    #[DataProvider('setupPages')]
    public function test_switching_two_factor_on_needs_the_password_and_a_right_code(string $page, string $role): void
    {
        $user = $this->createUser(['role' => $role]);
        $this->signInAs($user);

        $setup = Livewire::test($page)->call('setup2FA');
        $right = $this->currentCode($setup->get('twoFactorSecret'));

        $setup->set('twoFactorCode', $right)->call('enable2FA')->assertHasErrors('passwordCheck');
        $setup->set('twoFactorCode', $right === '000000' ? '111111' : '000000')
            ->set('passwordCheck', self::PASSWORD)
            ->call('enable2FA')
            ->assertHasErrors('twoFactorCode');

        $this->assertFalse((bool) $user->fresh()->two_factor_enabled);
    }

    public function test_the_browser_cannot_choose_the_secret(): void
    {
        $this->signInAs($this->createUser());

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(UserProfile::class)->call('setup2FA')->set('twoFactorSecret', self::SECRET);
    }

    #[DataProvider('setupPages')]
    public function test_backup_codes_shown_at_setup_work_at_sign_in(string $page, string $role): void
    {
        $user = $this->createUser(['role' => $role]);
        $this->signInAs($user);

        $component = Livewire::test($page);

        if ($page === UserProfile::class) {
            $component->call('setActiveTab', 'security');
        }

        $component->call('setup2FA')
            ->set('twoFactorCode', $this->currentCode($component->get('twoFactorSecret')))
            ->set('passwordCheck', self::PASSWORD)
            ->call('enable2FA')
            ->assertHasNoErrors();

        $shown = $component->get('backupCodes');
        $this->assertCount(8, $shown);
        $component->assertSee($shown[0]);
        $this->assertSame(['2fa_enabled', '2fa_backup_codes_created'], $this->auditedActions($user));

        $this->post('/auth/logout');
        $this->enterPassword($user);
        $this->enterCode($shown[0]);
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('setupPages')]
    public function test_a_hijacked_session_cannot_switch_two_factor_off(string $page, string $role): void
    {
        $user = $this->userWithTwoFactor(['role' => $role]);
        $this->signInAs($user);

        Livewire::test($page)->call('disable2FA')->assertHasErrors('passwordCheck');
        $this->assertTrue($user->fresh()->two_factor_enabled);

        Livewire::test($page)->set('passwordCheck', 'wrong')->call('disable2FA')->assertHasErrors('passwordCheck');
        $this->assertTrue($user->fresh()->two_factor_enabled);

        Livewire::test($page)->set('passwordCheck', self::PASSWORD)->call('disable2FA')->assertHasNoErrors();
        $this->assertFalse($user->fresh()->two_factor_enabled);
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertSame(['password_check_failed', '2fa_disabled'], $this->auditedActions($user));
    }

    public function test_a_hijacked_admin_session_cannot_obtain_backup_codes(): void
    {
        $admin = $this->userWithTwoFactor(['role' => 'admin']);
        $this->signInAs($admin);

        // Opening the page must not reveal stored codes or the secret.
        $page = $this->get('/admin/security-settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('ABCD1234', $page);
        $this->assertStringNotContainsString(self::SECRET, $page);
        $profile = $this->get('/admin/profile')->assertOk()->getContent();
        $this->assertStringNotContainsString('ABCD1234', $profile);
        $this->assertStringNotContainsString(self::SECRET, $profile);

        Livewire::test(SecuritySettingsComponent::class)
            ->call('regenerateBackupCodes')
            ->assertHasErrors('passwordCheck');
        $this->assertSame(['ABCD1234', 'EFGH5678'], $admin->fresh()->two_factor_backup_codes);
    }

    public function test_password_checks_cannot_be_used_to_guess_the_password(): void
    {
        $user = $this->userWithTwoFactor();
        $this->signInAs($user);

        foreach (range(1, 5) as $ignored) {
            Livewire::test(UserProfile::class)->set('passwordCheck', 'wrong')->call('disable2FA');
        }

        Livewire::test(UserProfile::class)->set('passwordCheck', self::PASSWORD)->call('disable2FA');
        $this->assertTrue($user->fresh()->two_factor_enabled);
    }
}
