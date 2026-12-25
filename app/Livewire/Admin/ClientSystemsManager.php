<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\ClientSystem;
use App\Rules\CallbackUrlPolicy;

class ClientSystemsManager extends Component
{
    use AuthorizesAdmin;

    // Component state
    public $clientSystems = [];
    public $loading = true;
    public $processing = false;

    // Form data
    public $showCreateForm = false;
    public $name = '';
    public $description = '';
    public $callback_url = '';


    // Credential display
    public $showCredentials = false;

    // Freshly generated plaintext credentials, shown to the admin once for
    // copying. Locked so the value cannot be tampered with from the browser,
    // and cleared as soon as the modal is dismissed.
    #[Locked]
    public $newCredentials = [
        'client_id' => '',
        'client_secret' => '',
    ];
    public $createdSystemName = '';

    // Messages
    public $message = '';
    public $messageType = 'success';

    // Editing
    public $editingSystemId = null;
    public $editName = '';
    public $editDescription = '';
    public $editCallbackUrl = '';
    public $editStatus = 'active';

    // List filters
    public $search = '';
    public $statusFilter = 'all';

    // Delete confirmation (named, typed confirmation before removal)
    public $showDeleteModal = false;
    #[Locked]
    public $deleteSystemId = null;
    #[Locked]
    public $deleteSystem = [];
    public $deleteConfirmName = '';

    // Regeneration
    public $showRegenerateModal = false;
    public $regenerateSystemId = null;
    public $regenerateReason = '';
    public $regenerateSystemName = '';

    public function mount()
    {
        $this->authorizeAdmin();

        $this->loadClientSystems();
    }

    public function loadClientSystems()
    {
        try {
            $this->loading = true;

            $systems = DB::table('cas_admin.client_systems')
                ->select(
                    'id',
                    'name',
                    'description',
                    'callback_url',
                    'client_id',
                    'is_active',
                    'credentials_viewed',
                    'credentials_viewed_at',
                    'credentials_regenerated_at',
                    'allowed_scopes',
                    'server_config',
                    'created_at',
                    'updated_at'
                )
                ->orderBy('created_at', 'desc')
                ->get();

            // Last sign-in on record: old ones may have been deleted (config/retention.php).
            $lastAccess = DB::table('cas_user.sso_tokens')
                ->whereIn('client_system_id', $systems->pluck('id'))
                ->groupBy('client_system_id')
                ->selectRaw('client_system_id, MAX(created_at) as last_accessed')
                ->pluck('last_accessed', 'client_system_id');

            $this->clientSystems = $systems->map(function ($system) use ($lastAccess) {
                return [
                    'id' => $system->id,
                    'name' => $system->name,
                    'description' => $system->description,
                    'callback_url' => $system->callback_url,
                    'client_id' => $system->client_id,
                    'is_active' => $system->is_active,
                    'status' => $system->is_active ? 'active' : 'inactive',
                    'created_at' => $system->created_at,
                    'last_accessed' => $lastAccess[$system->id] ?? null,
                    'insecure_callback' => CallbackUrlPolicy::isInsecure($system->callback_url),
                    'allowed_scopes' => $system->allowed_scopes ? json_decode($system->allowed_scopes, true) : [],
                    'server_config' => $system->server_config ? json_decode($system->server_config, true) : [],
                    'security_status' => [
                        'credentials_viewed' => (bool) $system->credentials_viewed,
                        'credentials_viewed_at' => $system->credentials_viewed_at,
                        'credentials_regenerated_at' => $system->credentials_regenerated_at,
                        'can_view_credentials' => !$system->credentials_viewed,
                    ]
                ];
            })->toArray();

        } catch (\Exception $e) {
            report($e);
            $this->showMessage('Failed to load client systems. Please try again.', 'error');
        } finally {
            $this->loading = false;
        }
    }

    public function createClientSystem()
    {
        $this->authorizeAdmin();

        $this->name = trim((string) $this->name);
        $this->callback_url = trim((string) $this->callback_url);

        $this->validate([
            'name' => ['required', 'string', 'max:255', $this->uniqueNameRule()],
            'description' => 'required|string|max:500',
            'callback_url' => ['required', 'url', new CallbackUrlPolicy()],
        ], [
            'name.unique' => 'A client system with this name already exists.',
        ]);

        try {
            $clientSecret = ClientSystem::newSecret();
            $clientId = 'client_' . bin2hex(random_bytes(8));

            // Store via the model so the mutator hashes the secret at rest.
            // The plaintext is surfaced once to the admin via $newCredentials.
            $clientSystem = ClientSystem::create([
                'name' => $this->name,
                'description' => $this->description,
                'callback_url' => $this->callback_url,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'allowed_scopes' => ['read', 'write'],
                'is_active' => true,
                'credentials_viewed' => false,
                'credentials_shown' => false,
                'server_config' => [],
            ]);

            $clientSystem->audit('client_system_created', 'create_client_system', "Created client system: {$this->name}", [
                'callback_url' => $this->callback_url,
            ]);

            $this->newCredentials = [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ];

            $this->createdSystemName = $this->name;

            $this->resetCreateForm();
            $this->showCreateForm = false;
            $this->showCredentials = true;

            $this->loadClientSystems();

            $this->dispatch('$refresh');

        } catch (\Exception $e) {
            report($e);
            $this->showMessage('Failed to create client system. Please try again.', 'error');
        }
    }

    public function closeCredentials()
    {
        $this->authorizeAdmin();

        $clientSystem = ClientSystem::firstWhere('client_id', $this->newCredentials['client_id']);

        if ($clientSystem) {
            $clientSystem->update([
                'credentials_shown' => true,
                'credentials_viewed' => true,
                'credentials_viewed_at' => now(),
                'credentials_viewed_by' => Auth::id(),
            ]);

            $clientSystem->audit('security_event', 'credentials_viewed', 'Client system credentials marked as viewed');
        }

        $this->showCredentials = false;
        $this->newCredentials = ['client_id' => '', 'client_secret' => ''];
        $this->createdSystemName = '';
        $this->loadClientSystems();

        $this->dispatch('$refresh');
    }

    public function startEdit($systemId)
    {
        if ($this->processing) {
            return;
        }

        $system = collect($this->clientSystems)->firstWhere('id', $systemId);

        if ($system) {
            $this->editingSystemId = $systemId;
            $this->editName = $system['name'];
            $this->editDescription = $system['description'] ?? '';
            $this->editCallbackUrl = $system['callback_url'];
            $this->editStatus = $system['status'];
        }
    }

    public function updateClientSystem()
    {
        $this->authorizeAdmin();

        $this->editName = trim((string) $this->editName);
        $this->editCallbackUrl = trim((string) $this->editCallbackUrl);

        $this->validate([
            'editName' => ['required', 'string', 'max:255', $this->uniqueNameRule($this->editingSystemId)],
            'editDescription' => 'nullable|string|max:500',
            'editCallbackUrl' => ['required', 'url', new CallbackUrlPolicy()],
            'editStatus' => 'required|in:active,inactive',
        ], [
            'editName.unique' => 'A client system with this name already exists.',
        ]);

        $clientSystem = ClientSystem::find($this->editingSystemId);

        if (! $clientSystem) {
            $this->cancelEdit();
            $this->loadClientSystems();
            $this->showMessage('Client system no longer exists.', 'error');

            return;
        }

        try {
            $previousName = $clientSystem->name;
            $changes = [
                'name' => $this->editName,
                'description' => $this->editDescription,
                'callback_url' => $this->editCallbackUrl,
                'is_active' => $this->editStatus === 'active',
            ];
            $clientSystem->update($changes);

            $clientSystem->audit('client_system_updated', 'update_client_system', "Updated client system: {$this->editName}", $changes + [
                'previous_name' => $previousName,
            ]);

            $this->cancelEdit();
            $this->loadClientSystems();

            $this->dispatch('$refresh');

            $this->showMessage('Client system updated successfully', 'success');

        } catch (\Exception $e) {
            report($e);
            $this->showMessage('Failed to update client system. Please try again.', 'error');
        }
    }

    public function toggleSystemStatus($systemId)
    {
        $this->authorizeAdmin();

        if ($this->processing) {
            return;
        }

        $this->processing = true;

        try {
            $system = ClientSystem::find($systemId);

            if (! $system) {
                $this->loadClientSystems();
                $this->showMessage('Client system no longer exists.', 'error');

                return;
            }

            $newIsActive = ! $system->is_active;
            $statusText = $newIsActive ? 'activated' : 'deactivated';

            $system->update(['is_active' => $newIsActive]);

            $system->audit('client_system_status_changed', 'toggle_status', "Client system {$statusText}: {$system->name}", [
                'previous_status' => ! $newIsActive,
                'new_status' => $newIsActive,
            ]);

            $this->loadClientSystems();

            $this->dispatch('$refresh');

            $this->showMessage("Client system {$statusText}", 'success');

        } catch (\Exception $e) {
            report($e);
            $this->showMessage('Failed to change status. Please try again.', 'error');
        } finally {
            $this->processing = false;
        }
    }

    public function startRegenerate($systemId)
    {
        $system = collect($this->clientSystems)->firstWhere('id', $systemId);

        if ($system) {
            $this->regenerateSystemId = $systemId;
            $this->regenerateSystemName = $system['name'];
            $this->showRegenerateModal = true;
        }
    }

    public function regenerateCredentials()
    {
        $this->authorizeAdmin();

        $this->regenerateReason = trim((string) $this->regenerateReason);

        $this->validate([
            'regenerateReason' => 'required|string|min:10|max:500',
        ], [
            'regenerateReason.min' => 'Please give a meaningful reason (at least 10 characters).',
        ]);

        try {
            $clientSystem = ClientSystem::find($this->regenerateSystemId);

            if (!$clientSystem) {
                $this->showMessage('Client system not found', 'error');
                return;
            }

            $newClientSecret = $clientSystem->renewSecret();

            $clientSystem->audit('critical_security_event', 'credentials_regenerated', "Client system credentials regenerated: {$clientSystem->name}", [
                'reason' => $this->regenerateReason,
                'all_tokens_invalidated' => true,
            ]);

            $this->newCredentials = [
                'client_id' => $clientSystem->client_id,
                'client_secret' => $newClientSecret,
            ];

            $this->createdSystemName = $clientSystem->name;

            $this->cancelRegenerate();
            $this->showCredentials = true;

            $this->loadClientSystems();

            $this->dispatch('$refresh');

        } catch (\Exception $e) {
            report($e);
            $this->showMessage('Failed to regenerate credentials. Please try again.', 'error');
        }
    }

    /**
     * Step 1: open a confirmation dialog naming the exact client and showing
     * the impact. Nothing is deleted here.
     */
    public function startDelete($systemId)
    {
        $this->authorizeAdmin();

        $system = DB::table('cas_admin.client_systems')->where('id', $systemId)->first();

        if (! $system) {
            $this->loadClientSystems();
            $this->showMessage('Client system no longer exists.', 'error');

            return;
        }

        $this->deleteSystemId = $system->id;
        $this->deleteSystem = [
            'name' => $system->name,
            'client_id' => $system->client_id,
            'callback_url' => $system->callback_url,
            'is_active' => (bool) $system->is_active,
            'active_tokens' => DB::table('cas_user.sso_tokens')
                ->where('client_system_id', $system->id)
                ->where('is_active', true)
                ->where('expires_at', '>', now())
                ->count(),
            'linked_users' => DB::table('cas_user.user_client_links')
                ->where('client_system_id', $system->id)
                ->count(),
        ];
        $this->deleteConfirmName = '';
        $this->resetErrorBag('deleteConfirmName');
        $this->showDeleteModal = true;
    }

    /**
     * Step 2: delete only after the admin types the exact client name.
     */
    public function confirmDelete()
    {
        $this->authorizeAdmin();

        if ($this->processing || ! $this->deleteSystemId) {
            return;
        }

        if (trim((string) $this->deleteConfirmName) !== trim($this->deleteSystem['name'])) {
            $this->addError('deleteConfirmName', 'Type the client name exactly as shown to confirm.');

            return;
        }

        $this->processing = true;

        try {
            $system = ClientSystem::find($this->deleteSystemId);

            if (! $system) {
                $this->cancelDelete();
                $this->loadClientSystems();
                $this->showMessage('Client system no longer exists.', 'error');

                return;
            }

            DB::transaction(function () use ($system) {
                // Audit first, with the name and immutable client_id, because
                // the FK on audit_logs.client_system_id is ON DELETE SET NULL.
                $system->audit('client_system_deleted', 'delete_client_system', "Deleted client system: {$system->name} ({$system->client_id})", [
                    'callback_url' => $system->callback_url,
                    'was_active' => $system->is_active,
                    'active_tokens_revoked' => $this->deleteSystem['active_tokens'] ?? 0,
                    'linked_users_removed' => $this->deleteSystem['linked_users'] ?? 0,
                ]);

                $system->delete();
            });

            $name = $system->name;
            $this->cancelDelete();
            $this->loadClientSystems();
            $this->dispatch('$refresh');
            $this->showMessage("Client system \"{$name}\" deleted", 'success');
        } catch (\Exception $e) {
            report($e);
            $this->showMessage('Failed to delete client system. Please try again.', 'error');
        } finally {
            $this->processing = false;
        }
    }

    public function cancelDelete()
    {
        $this->showDeleteModal = false;
        $this->deleteSystemId = null;
        $this->deleteSystem = [];
        $this->deleteConfirmName = '';
        $this->resetErrorBag('deleteConfirmName');
    }

    /**
     * Client systems matching the search box and status filter.
     */
    public function getFilteredClientSystemsProperty(): array
    {
        $term = mb_strtolower(trim((string) $this->search));

        return array_values(array_filter($this->clientSystems, function ($system) use ($term) {
            if ($this->statusFilter === 'active' && ! $system['is_active']) {
                return false;
            }
            if ($this->statusFilter === 'inactive' && $system['is_active']) {
                return false;
            }
            if ($term === '') {
                return true;
            }

            foreach (['name', 'client_id', 'callback_url', 'description'] as $field) {
                if (str_contains(mb_strtolower((string) ($system[$field] ?? '')), $term)) {
                    return true;
                }
            }

            return false;
        }));
    }

    public function clearFilters()
    {
        $this->search = '';
        $this->statusFilter = 'all';
    }

    private function uniqueNameRule($ignoreId = null)
    {
        return function ($attribute, $value, $fail) use ($ignoreId) {
            if (ClientSystem::nameIsTaken((string) $value, $ignoreId)) {
                $fail('A client system with this name already exists.');
            }
        };
    }

    public function resetCreateForm()
    {
        $this->name = '';
        $this->description = '';
        $this->callback_url = '';
    }

    public function cancelCreate()
    {
        $this->showCreateForm = false;
        $this->resetCreateForm();
    }

    public function cancelEdit()
    {
        $this->editingSystemId = null;
        $this->editName = '';
        $this->editDescription = '';
        $this->editCallbackUrl = '';
        $this->editStatus = 'active';
        $this->resetErrorBag();
    }

    public function cancelRegenerate()
    {
        $this->showRegenerateModal = false;
        $this->regenerateSystemId = null;
        $this->regenerateReason = '';
        $this->regenerateSystemName = '';
    }

    public function showMessage($message, $type = 'success')
    {
        $this->message = $message;
        $this->messageType = $type;

        $this->dispatch('hide-message');
    }

    public function hideMessage()
    {
        $this->message = '';
    }

    public function render()
    {
        return view('admin.livewire.client-systems-manager');
    }
}
