<?php

namespace App\Livewire\User;

use App\Livewire\Concerns\ActsAsCurrentUser;
use App\Livewire\Concerns\ManagesTwoFactor;
use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\UserClientLink;
use App\Rules\AccountEmail;
use App\Rules\PasswordComplexity;
use App\Services\AuthService;
use App\Services\EmailChangeService;
use Livewire\Component;

class UserProfile extends Component
{
    use ActsAsCurrentUser;
    use ManagesTwoFactor;

    public $currentPassword = '';
    public $newPassword = '';
    public $newPassword_confirmation = '';
    public $first_name = '';
    public $last_name = '';
    public $email = '';
    public $message = '';
    public $messageType = 'success';
    public $showPasswordForm = false;
    public $linkedSystems = [];
    public $activeTab = 'profile';

    public function mount()
    {
        $user = $this->currentUser();

        $this->first_name = $user->first_name ?? '';
        $this->last_name = $user->last_name ?? '';
        $this->email = $user->email;
        $this->loadLinkedSystems();

        if (session()->has('message')) {
            $this->showMessage(session('message'), session('messageType', 'success'));
        }
    }

    public function updateProfile(EmailChangeService $emailChange)
    {
        $user = $this->currentUser();

        $this->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => ['required', 'string', 'max:255', new AccountEmail($user->email)],
        ]);

        $newEmail = mb_strtolower(trim($this->email));
        $emailChanges = $newEmail !== mb_strtolower($user->email);

        if ($emailChanges) {
            $this->requireCurrentPassword($user);
            $emailChange->request($user, $newEmail);
        }

        $user->update([
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
        ]);

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'profile_update',
            'action' => 'update_profile',
            'description' => 'User updated profile information',
            'details' => ['requested_email' => $emailChanges ? $newEmail : null],
            'success' => true,
        ]);

        $this->email = $user->email;
        $this->passwordCheck = '';
        $this->showMessage($emailChanges
            ? "We sent a link to {$newEmail}. Your email address changes when you open it."
            : 'Profile updated successfully');
    }

    public function changePassword()
    {
        $user = $this->currentUser();

        $this->validate([
            'currentPassword' => 'required|string',
            'newPassword' => ['required', 'string', 'max:255', 'confirmed', new PasswordComplexity($user)],
        ]);

        $this->requireCurrentPassword($user, 'currentPassword');

        $user->update([
            'password' => $this->newPassword,
            'password_changed_at' => now(),
        ]);
        app(AuthService::class)->renewSession();

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'security',
            'action' => 'password_change',
            'description' => 'User changed password',
            'success' => true,
        ]);

        $this->reset('newPassword', 'newPassword_confirmation', 'showPasswordForm');
        $this->showMessage('Password changed. Other devices have been signed out.');
    }

    public function showMessage($message, $type = 'success')
    {
        $this->message = $message;
        $this->messageType = $type;
        $this->dispatch('show-message');
    }

    public function clearMessage()
    {
        $this->message = '';
    }

    public function loadLinkedSystems()
    {
        $settings = UserClientLink::where('user_id', $this->currentUser()->id)
            ->get()
            ->keyBy('client_system_id');

        $this->linkedSystems = ClientSystem::where('is_active', true)->get()->map(function ($clientSystem) use ($settings) {
            $setting = $settings->get($clientSystem->id);

            return [
                'id' => $setting?->id,
                'client_system_id' => $clientSystem->id,
                'name' => $clientSystem->name,
                'description' => $clientSystem->description ?? '',
                'callback_url' => $clientSystem->callback_url ?? '',
                'is_active' => $clientSystem->is_active,
                // Without a row the dashboard shows the system.
                'show_in_dashboard' => $setting?->show_in_dashboard ?? true,
            ];
        })->toArray();
    }

    public function toggleSystemVisibility($userClientSystemId, $clientSystemId = null)
    {
        $user = $this->currentUser();

        if ($userClientSystemId === null || $userClientSystemId === 'null') {
            $clientSystem = ClientSystem::where('is_active', true)->find($clientSystemId);

            if (! $clientSystem) {
                $this->showMessage('Client system not found', 'error');

                return;
            }

            $setting = UserClientLink::firstOrCreate(
                ['user_id' => $user->id, 'client_system_id' => $clientSystem->id],
                ['show_in_dashboard' => true]
            );
        } else {
            $setting = UserClientLink::where('user_id', $user->id)->find($userClientSystemId);

            if (! $setting) {
                $this->showMessage('System not found', 'error');

                return;
            }
        }

        $wasVisible = $setting->show_in_dashboard;
        $setting->update(['show_in_dashboard' => ! $wasVisible]);

        AuditLog::record([
            'user_id' => $user->id,
            'client_system_id' => $setting->client_system_id,
            'event_type' => 'client_system_management',
            'action' => $wasVisible ? 'hide_from_dashboard' : 'show_in_dashboard',
            'description' => 'User ' . ($wasVisible ? 'disabled' : 'enabled') . ' client system visibility in dashboard',
            'details' => ['system_name' => $setting->clientSystem?->name],
            'success' => true,
        ]);

        $this->loadLinkedSystems();
        $this->showMessage($wasVisible ? 'System hidden from dashboard' : 'System will now appear in your dashboard');
    }

    public function setActiveTab($tab)
    {
        $this->activeTab = $tab;
    }

    public function render()
    {
        return view('user.livewire.user-profile', ['user' => $this->currentUser()]);
    }
}
