<?php

namespace App\Livewire\User;

use App\Livewire\Concerns\ActsAsCurrentUser;
use App\Models\UserClientLink;
use App\Rules\CallbackUrlPolicy;
use App\Services\ClientLinkService;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class UserDashboard extends Component
{
    use ActsAsCurrentUser;

    public $message = '';
    public $messageType = 'success';

    // The dialog for linking an account
    public $showLinkModal = false;
    public $selectedSystemId = null;
    public $modalUsername = '';
    public $modalPassword = '';

    public function openEditModal($clientSystemId)
    {
        $user = $this->currentUser();
        $link = UserClientLink::active()->where(['user_id' => $user->id, 'client_system_id' => $clientSystemId])->first();

        $this->reset('message', 'modalPassword');
        $this->selectedSystemId = $clientSystemId;
        $this->modalUsername = $link?->linked_username ?: $user->email;
        $this->showLinkModal = true;
    }

    public function closeLinkModal()
    {
        $this->reset('showLinkModal', 'selectedSystemId', 'modalUsername', 'modalPassword');
    }

    public function saveCredentials(ClientLinkService $links)
    {
        $this->validate([
            'modalUsername' => 'required|string|max:255',
            'modalPassword' => 'nullable|string|max:255',
        ], attributes: ['modalUsername' => 'username or email', 'modalPassword' => 'password']);

        try {
            $links->link($this->currentUser(), (int) $this->selectedSystemId, $this->modalUsername, (string) $this->modalPassword);
        } catch (ValidationException $e) {
            $this->showMessage($e->getMessage(), 'error');

            return;
        } finally {
            // Not kept in the page either.
            $this->modalPassword = '';
        }

        $this->closeLinkModal();
        $this->showMessage('System linked successfully');
    }

    public function unlinkClientSystem($clientSystemId, ClientLinkService $links)
    {
        $links->unlink($this->currentUser(), (int) $clientSystemId)
            ? $this->showMessage('Successfully unlinked from client system')
            : $this->showMessage('Link not found', 'error');
    }

    public function loginToSystem($clientSystemId, ClientLinkService $links)
    {
        try {
            $this->dispatch('openInNewTab', $links->signInUrl($this->currentUser(), (int) $clientSystemId, request()));
        } catch (ValidationException $e) {
            $this->showMessage($e->getMessage(), 'error');
        }
    }

    private function showMessage($message, $type = 'success')
    {
        $this->message = $message;
        $this->messageType = $type;
        $this->dispatch('show-message', message: $message, type: $type);
    }

    public function render(ClientLinkService $links)
    {
        $systems = $links->systemsFor($this->currentUser());
        $selected = $systems->first(fn (array $system) => $system['client']->id === (int) $this->selectedSystemId);

        return view('user.livewire.user-dashboard', [
            'user' => $this->currentUser(),
            'systems' => $systems,
            'selectedSystem' => $selected['client'] ?? null,
            'selectedLink' => $selected['link'] ?? null,
            'selectedIsInsecure' => $selected && CallbackUrlPolicy::isInsecure($selected['client']->callback_url),
        ]);
    }
}
