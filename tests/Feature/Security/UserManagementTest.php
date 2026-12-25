<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\UsersComponent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class UserManagementTest extends DatabaseTestCase
{
    public function test_an_admin_can_switch_an_account_off_and_on(): void
    {
        $user = $this->createUser();
        $admin = $this->createAdmin();
        $this->signInAs($admin);

        $this->edit($user, ['isActive' => false])->assertHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);
        $this->signIn($user)->assertStatus(401);

        $entry = AuditLog::where('event_type', 'user_updated')->latest('id')->first();
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertContains('is_active', $entry->details['changed_fields']);

        $this->signInAs($admin);
        $this->edit($user, ['isActive' => true])->assertHasNoErrors();
        $this->signIn($user)->assertOk();
    }

    public function test_an_account_with_long_names_can_be_switched_off(): void
    {
        $user = $this->createUser(['username' => str_repeat('u', 60), 'first_name' => str_repeat('n', 255)]);
        $this->signInAs($this->createAdmin());

        $this->edit($user, ['isActive' => false])->assertHasNoErrors();

        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_admins_change_their_own_account_only_where_the_password_is_asked(): void
    {
        $admin = $this->createAdmin(['two_factor_enabled' => true, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->signInAs($admin);

        Livewire::test(UsersComponent::class)
            ->assertDontSeeHtml("openEditModal({$admin->id})")
            ->assertSeeHtml(route('admin.profile.livewire'))
            ->call('openEditModal', $admin->id)
            ->assertSet('showEditModal', false)
            ->call('resetTwoFactor', $admin->id);

        // A browser can send what the page does not offer.
        Livewire::test(UsersComponent::class)
            ->set([
                'showEditModal' => true,
                'selectedUserId' => $admin->id,
                'username' => $admin->username,
                'email' => $admin->email,
                'role' => 'admin',
                'password' => 'Another-Horse-8',
                'password_confirmation' => 'Another-Horse-8',
            ])
            ->call('updateUser');
        Livewire::test(UsersComponent::class)->set('selectedUserId', $admin->id)->call('deleteUser');

        $this->assertTrue($admin->fresh()?->two_factor_enabled);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->fresh()->password));
    }

    /** @return array<string, array{array<string, mixed>|null}> What to enter in the edit form, null to delete. */
    public static function waysToRemoveAnAdmin(): array
    {
        return [
            'taking the role away' => [['role' => 'user']],
            'switching the account off' => [['isActive' => false]],
            'deleting the account' => [null],
        ];
    }

    #[DataProvider('waysToRemoveAnAdmin')]
    public function test_an_admin_removed_a_moment_ago_cannot_remove_the_others(?array $fields): void
    {
        $admin = $this->createAdmin();
        $other = $this->createAdmin();
        $this->createAdmin();
        $this->signInAs($admin);

        // Somebody else's request, just after this one has loaded its user.
        DB::table('cas_user.users')->where('id', $admin->id)->update(['role' => 'user']);

        $fields ? $this->edit($other, $fields) : $this->remove($other);

        $this->assertSame(['admin', true], [$other->fresh()?->role, $other->fresh()?->is_active]);
    }

    public function test_two_admins_cannot_remove_each_other_at_the_same_moment(): void
    {
        $admin = $this->createAdmin();
        $other = $this->createAdmin();
        $this->signInAs($admin);

        // PostgreSQL marks a locked row in xmax. A request that wants to remove
        // $admin right now has to wait, and then finds that its sender has lost
        // the rights.
        $locked = false;
        User::updating(function () use ($admin, &$locked) {
            $locked = DB::table('cas_user.users')->where('id', $admin->id)->value(DB::raw("xmax <> '0'"));
        });

        $this->edit($other, ['role' => 'user'])->assertHasNoErrors();

        $this->assertTrue($locked);
        $this->assertSame('user', $other->fresh()->role);
    }

    public function test_the_list_shows_every_account_once(): void
    {
        $this->signInAs($this->createAdmin());
        // An import creates many accounts in the same second.
        $names = array_map(fn ($n) => "import{$n}", range(1, 150));
        User::insert(array_map(fn ($name) => [
            'username' => $name,
            'email' => "{$name}@example.test",
            'password' => 'unused',
            'created_at' => '2026-01-01 00:00:00',
        ], $names));

        $list = Livewire::test(UsersComponent::class)->set('search', 'import');
        $shown = array_merge(...array_map(
            fn ($page) => $list->call('gotoPage', $page)->viewData('users')->pluck('username')->all(),
            range(1, 10)
        ));

        $this->assertSame([], array_values(array_diff($names, $shown)));
    }

    public function test_new_and_deleted_accounts_are_audited(): void
    {
        $admin = $this->createAdmin();
        $this->signInAs($admin);

        $this->create(['username' => 'newperson'])->assertHasNoErrors();
        $this->remove(User::where('username', 'newperson')->sole());

        $this->assertFalse(User::where('username', 'newperson')->exists());
        $this->assertSame(['create_user', 'delete_user'], $this->auditedActions($admin));
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function refusedAccounts(): array
    {
        return [
            'an address in use' => [['email' => 'Boss@Company.test'], 'email'],
            'the address of another account as username' => [['username' => 'boss@company.test'], 'username'],
            'an unknown role' => [['role' => 'owner'], 'role'],
            'a weak password' => [['password' => 'password1', 'password_confirmation' => 'password1'], 'password'],
        ];
    }

    #[DataProvider('refusedAccounts')]
    public function test_an_unsafe_account_is_not_created(array $fields, string $error): void
    {
        $this->createUser(['email' => 'boss@company.test']);
        $this->signInAs($this->createAdmin());
        $accounts = User::count();

        $this->create($fields)->assertHasErrors($error);

        $this->assertSame($accounts, User::count());
    }

    public function test_an_admin_can_reset_the_second_factor_of_a_user_who_lost_it(): void
    {
        $user = $this->createUser(['two_factor_enabled' => true, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
        $admin = $this->createAdmin();
        $this->signInAs($admin);

        Livewire::test(UsersComponent::class)->call('resetTwoFactor', $user->id);

        $this->signIn($user)->assertOk();
        $entry = AuditLog::where('action', 'reset_two_factor')->sole();
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertSame($user->username, $entry->details['username']);
    }

    public function test_an_admin_can_unlock_an_account(): void
    {
        $user = $this->createUser();
        foreach ([$user->username, $user->email] as $login) {
            for ($i = 0; $i < 5; $i++) {
                $this->postJson('/api/login', ['login' => $login, 'password' => 'wrong']);
            }
        }
        $this->signIn($user)->assertStatus(423);

        $this->signInAs($this->createAdmin());
        Livewire::test(UsersComponent::class)->set('search', $user->username)
            ->assertSee('Locked')
            ->call('unlock', $user->id);

        $this->signIn($user)->assertOk();
        $this->nextRequest();
        $this->postJson('/api/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertTrue(AuditLog::where('action', 'unlock_user')->exists());
    }

    public function test_the_unlock_command_unlocks_without_switching_the_account_on(): void
    {
        $user = $this->createUser();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['login' => $user->username, 'password' => 'wrong']);
        }
        $user->update(['is_active' => false]);

        $this->artisan('cas:unlock-user', ['email' => $user->email])->assertSuccessful();

        $this->assertFalse($user->fresh()->is_active);
        $user->update(['is_active' => true]);
        $this->signIn($user)->assertOk();
    }

    private function create(array $fields): Testable
    {
        return Livewire::test(UsersComponent::class)
            ->call('openCreateModal')
            ->set($fields + [
                'username' => 'newperson',
                'email' => 'new@company.test',
                'password' => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
            ])
            ->call('createUser');
    }

    private function remove(User $user): void
    {
        Livewire::test(UsersComponent::class)->call('openDeleteModal', $user->id)->call('deleteUser');
    }

    private function edit(User $user, array $fields): Testable
    {
        return Livewire::test(UsersComponent::class)
            ->call('openEditModal', $user->id)
            ->set($fields)
            ->call('updateUser');
    }

    private function signIn(User $user): TestResponse
    {
        $this->nextRequest();

        return $this->postJson('/api/login', ['login' => $user->username, 'password' => self::PASSWORD]);
    }
}
