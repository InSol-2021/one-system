<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\RequiresCurrentPassword;
use App\Models\AuditLog;
use App\Models\User;
use App\Rules\AccountEmail;
use App\Rules\PasswordComplexity;
use App\Services\AuthService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ProfileComponent extends Component
{
    use AuthorizesAdmin;
    use RequiresCurrentPassword;

    public $username;
    public $email;
    public $first_name;
    public $last_name;
    public $current_password = '';
    public $new_password = '';
    public $new_password_confirmation = '';
    public $showPasswordSection = false;

    public function mount()
    {
        $user = Auth::user();

        $this->username = $user->username;
        $this->email = $user->email;
        $this->first_name = $user->first_name ?? '';
        $this->last_name = $user->last_name ?? '';
    }

    public function updateProfile()
    {
        $user = Auth::user();

        $this->validate([
            'username' => 'required|string|max:255',
            'email' => ['required', 'string', 'max:255', new AccountEmail($user->email)],
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
        ]);

        $changes = [
            'username' => trim($this->username),
            'email' => mb_strtolower(trim($this->email)),
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
        ];

        foreach (['username', 'email'] as $field) {
            if (User::isTaken($changes[$field], $user->id)) {
                $this->addError($field, "The {$field} has already been taken.");

                return;
            }
        }

        // The user name and email address are what the account signs in with.
        if ($changes['username'] !== $user->username || $changes['email'] !== mb_strtolower($user->email)) {
            $this->requireCurrentPassword($user);
        }

        $user->fill($changes);
        $changed = array_keys($user->getDirty());
        $user->save();

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'profile_update',
            'action' => 'update_profile',
            'description' => 'Admin updated their own profile',
            'details' => ['changed_fields' => $changed],
            'success' => true,
        ]);

        $this->email = $user->email;
        $this->passwordCheck = '';
        session()->flash('message', 'Profile updated successfully!');
    }

    public function changePassword()
    {
        $this->validate([
            'current_password' => 'required|string',
            'new_password' => ['required', 'string', 'max:255', 'confirmed', new PasswordComplexity()],
        ]);

        $user = Auth::user();
        $this->requireCurrentPassword($user, 'current_password');

        $user->update([
            'password' => $this->new_password,
            'password_changed_at' => now(),
        ]);
        app(AuthService::class)->renewSession();

        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'security',
            'action' => 'password_change',
            'description' => 'Admin changed their own password',
            'success' => true,
        ]);

        $this->reset('new_password', 'new_password_confirmation', 'showPasswordSection');
        session()->flash('message', 'Password changed. Other devices have been signed out.');
    }

    public function togglePasswordSection()
    {
        $this->showPasswordSection = ! $this->showPasswordSection;

        if (! $this->showPasswordSection) {
            $this->reset('current_password', 'new_password', 'new_password_confirmation');
            $this->resetErrorBag(['current_password', 'new_password']);
        }
    }

    public function render()
    {
        return view('livewire.admin.profile-component');
    }
}
