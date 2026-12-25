<?php

namespace Tests\Feature\Security;

use App\Livewire\User\UserProfile;
use App\Models\User;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Livewire pages are protected when they load. These tests replay the follow-up
 * requests a browser sends later, when the person's rights may have changed.
 */
class LivewireAuthorizationTest extends DatabaseTestCase
{
    public function test_an_admin_page_keeps_working_for_an_admin(): void
    {
        $this->signInAs($this->createAdmin());
        $victim = $this->createUser(['email' => 'victim@example.test']);

        $this->callLivewire($this->livewireState('/admin/users', 'admin.users-component'), 'openEditModal', [$victim->id])
            ->assertOk()
            ->assertSee('victim@example.test');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function lostRights(): array
    {
        return ['demoted' => [['role' => 'user']], 'deactivated' => [['is_active' => false]]];
    }

    #[DataProvider('lostRights')]
    public function test_an_open_admin_page_is_useless_once_the_admin_loses_their_rights(array $change): void
    {
        $admin = $this->createAdmin();
        $this->signInAs($admin);
        $victim = $this->createUser(['email' => 'victim@example.test']);
        $users = $this->livewireState('/admin/users', 'admin.users-component');

        User::whereKey($admin->id)->update($change);

        $reply = $this->callLivewire($users, 'openEditModal', [$victim->id]);
        $this->assertNotSame(200, $reply->getStatusCode());
        $reply->assertDontSee('victim@example.test');
    }

    public function test_an_open_admin_page_is_useless_after_signing_out(): void
    {
        $this->signInAs($this->createAdmin());
        $victim = $this->createUser(['email' => 'victim@example.test']);
        $users = $this->livewireState('/admin/users', 'admin.users-component');
        $this->post('/auth/logout');

        $reply = $this->callLivewire($users, 'openEditModal', [$victim->id]);

        $this->assertNotSame(200, $reply->getStatusCode());
        $reply->assertDontSee('victim@example.test');
    }

    public function test_every_admin_component_refuses_other_users_by_itself(): void
    {
        $this->signInAs($this->createUser());
        $components = array_map(fn ($file) => basename($file, '.php'), glob(app_path('Livewire/Admin/*.php')));
        $this->assertContains('UsersComponent', $components);

        foreach ($components as $component) {
            // Without the middleware of the page.
            Livewire::test("App\\Livewire\\Admin\\{$component}")->assertForbidden();
        }
    }

    public function test_a_profile_shows_and_changes_only_the_own_links(): void
    {
        $client = $this->createClientSystem();
        $theirs = $this->linkUser($this->createUser(), $client, 'theirs');
        $theirs->update(['show_in_dashboard' => false]);
        $this->signInAs($this->createUser());

        $profile = Livewire::test(UserProfile::class);
        $this->assertSame([[$client->id, null, true]], array_map(
            fn ($system) => [$system['client_system_id'], $system['id'], $system['show_in_dashboard']],
            $profile->get('linkedSystems')
        ));

        $profile->call('toggleSystemVisibility', $theirs->id);
        $this->assertFalse($theirs->fresh()->show_in_dashboard);
    }

    public function test_a_page_left_open_by_one_user_cannot_be_used_by_the_next(): void
    {
        $first = $this->createUser(['first_name' => 'First']);
        $this->signInAs($first);
        $profile = $this->livewireState('/user/profile', 'user.user-profile');
        $this->post('/auth/logout');

        $second = $this->createUser(['first_name' => 'Second']);
        $this->signInAs($second);
        $this->callLivewire($profile, 'updateProfile', [], ['first_name' => 'Changed']);

        $this->assertSame('First', $first->fresh()->first_name);
    }

    public function test_the_page_does_not_hand_out_account_internals(): void
    {
        $user = $this->createUser(['remember_token' => 'remember-me-token']);
        $this->signInAs($user);

        $html = $this->get('/user/profile')->assertOk()->getContent();

        $this->assertStringNotContainsString('remember-me-token', $html);
        $this->assertStringNotContainsString('$2y$', $html);
    }
}
