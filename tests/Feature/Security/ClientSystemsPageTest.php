<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\ClientSystemsManager;
use App\Models\ClientSystem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/** The page Admin > Client systems. */
class ClientSystemsPageTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->signInAs($this->admin);
    }

    public function test_the_secret_of_a_new_client_is_shown_once_and_stored_as_a_hash(): void
    {
        $page = $this->create([])->assertHasNoErrors();
        ['client_id' => $id, 'client_secret' => $secret] = $page->get('newCredentials');
        $page->assertSee($secret);

        $client = ClientSystem::where('client_id', $id)->sole();
        $this->assertTrue($client->verifyClientSecret($secret));
        $this->assertStringStartsWith('$2y$', $client->client_secret);
        $this->assertStringNotContainsString('$2y$', $client->toJson());

        $page->call('closeCredentials');
        $this->assertStringNotContainsString($secret, json_encode($page->snapshot));
    }

    /** @return array<string, array{string, string}> */
    public static function refusedValues(): array
    {
        return [
            'a script as callback address' => ['callback_url', 'javascript:alert(1)'],
            'a callback address with a password' => ['callback_url', 'https://shop:s3cret@shop.example.test/callback'],
            'a callback address that does not fit' => ['callback_url', 'https://shop.example.test/' . str_repeat('a', 230)],
            'a name in use' => ['name', 'PORTAL'],
        ];
    }

    #[DataProvider('refusedValues')]
    public function test_an_unsafe_client_is_neither_created_nor_saved(string $field, string $value): void
    {
        $this->createClientSystem(['name' => 'Portal']);
        $other = $this->createClientSystem();
        $fieldInEditForm = ['name' => 'editName', 'callback_url' => 'editCallbackUrl'][$field];

        $this->create([$field => $value])->assertHasErrors($field);
        $this->page()->call('startEdit', $other->id)
            ->set($fieldInEditForm, $value)
            ->call('updateClientSystem')
            ->assertHasErrors($fieldInEditForm);

        $this->assertSame(2, ClientSystem::count());
        $this->assertSame($other->$field, $other->fresh()->$field);
    }

    public function test_a_new_secret_replaces_the_old_one_and_ends_open_sign_ins(): void
    {
        $client = $this->createClientSystem([], 'old-secret');
        $token = $this->postJson('/api/sso/token', [
            'client_id' => $client->client_id,
            'client_secret' => 'old-secret',
            'username' => $this->admin->username,
        ])->assertOk()->json('token');

        $new = $this->regenerate($client)
            ->assertHasNoErrors()
            ->assertDontSee('created successfully')
            ->get('newCredentials')['client_secret'];

        $this->assertTrue($client->fresh()->verifyClientSecret($new));
        $this->assertFalse($client->fresh()->verifyClientSecret('old-secret'));
        $this->postJson('/api/validate-token', ['token' => $token, 'client_id' => $client->client_id, 'client_secret' => $new])
            ->assertUnauthorized();
        $this->assertContains('credentials_regenerated', $this->auditedActions($this->admin));
    }

    public function test_a_new_secret_is_shown_even_when_the_audit_log_cannot_be_written(): void
    {
        $client = $this->createClientSystem([], 'old-secret');
        DB::statement('ALTER TABLE cas_audit.audit_logs RENAME TO unavailable');

        $created = $this->create([])->get('newCredentials');
        $this->assertTrue(ClientSystem::where('client_id', $created['client_id'])->sole()->verifyClientSecret($created['client_secret']));

        $renewed = $this->regenerate($client)->get('newCredentials');
        $this->assertTrue($client->fresh()->verifyClientSecret($renewed['client_secret']));
    }

    public function test_a_client_is_deleted_only_after_typing_its_name(): void
    {
        $client = $this->createClientSystem(['name' => 'Portal']);

        $dialog = $this->page()->call('startDelete', $client->id)
            ->set('deleteConfirmName', 'portal')
            ->call('confirmDelete')
            ->assertHasErrors('deleteConfirmName');
        $this->assertNotNull($client->fresh());

        $dialog->set('deleteConfirmName', 'Portal')->call('confirmDelete');
        $this->assertNull($client->fresh());
        $this->assertSame(['delete_client_system'], $this->auditedActions($this->admin));
    }

    public function test_the_browser_cannot_swap_the_client_that_was_confirmed(): void
    {
        $dialog = $this->page()->call('startDelete', $this->createClientSystem()->id);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $dialog->set('deleteSystemId', $this->createClientSystem()->id);
    }

    private function page(): Testable
    {
        return Livewire::test(ClientSystemsManager::class);
    }

    private function regenerate(ClientSystem $client): Testable
    {
        return $this->page()->call('startRegenerate', $client->id)
            ->set('regenerateReason', 'An employee left')
            ->call('regenerateCredentials');
    }

    private function create(array $fields): Testable
    {
        return $this->page()
            ->set($fields + ['name' => 'Shop', 'description' => 'Web shop', 'callback_url' => 'https://shop.example.test/callback'])
            ->call('createClientSystem');
    }
}
