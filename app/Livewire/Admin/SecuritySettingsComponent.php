<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\ManagesTwoFactor;
use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Services\SystemMailer;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SecuritySettingsComponent extends Component
{
    use AuthorizesAdmin;
    use ManagesTwoFactor;

    /** The fields of the form, except the write-only SMTP password. */
    private const SETTINGS = [
        'enable_forgot_password',
        'password_reset_expiry',
        'max_reset_attempts',
        'lockout_duration',
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_encryption',
        'from_email',
        'from_name',
    ];

    public $enable_forgot_password = true;
    public $password_reset_expiry = 60;
    public $max_reset_attempts = 3;
    public $lockout_duration = 30;

    // Email Settings
    public $smtp_host = '';
    public $smtp_port = 587;
    public $smtp_username = '';
    public $smtp_encryption = 'tls';
    public $from_email = '';
    public $from_name = 'CAS System';

    /** Never filled with the stored password: that would send it to the browser. */
    public $smtp_password = '';

    protected $rules = [
        'enable_forgot_password' => 'boolean',
        'password_reset_expiry' => 'required|integer|min:15|max:1440',
        'max_reset_attempts' => 'required|integer|min:1|max:10',
        'lockout_duration' => 'required|integer|min:5|max:1440',
        // Blank: the mail settings from .env are used.
        'smtp_host' => 'nullable|string|max:255',
        'smtp_port' => 'required|integer|min:1|max:65535',
        'smtp_username' => 'nullable|string|max:255',
        'smtp_encryption' => 'required|in:tls,ssl',
        // Blank keeps the stored password.
        'smtp_password' => 'nullable|string|max:255',
        'from_email' => 'required_with:smtp_host|nullable|email|max:255',
        'from_name' => 'required_with:smtp_host|nullable|string|max:255',
    ];

    public function mount()
    {
        $this->authorizeAdmin();
        SecuritySetting::initializeDefaults();

        foreach (self::SETTINGS as $name) {
            $this->{$name} = SecuritySetting::current()->{$name};
        }
    }

    public function saveSettings()
    {
        $this->authorizeAdmin();
        $this->validate();

        if (! $this->mayUseStoredPassword()) {
            return;
        }

        $stored = SecuritySetting::current();
        $changes = array_filter(
            $this->only(self::SETTINGS),
            fn ($value, $name) => (string) $value !== (string) $stored->{$name},
            ARRAY_FILTER_USE_BOTH
        );

        if ($this->smtp_password !== '') {
            $changes['smtp_password'] = $this->smtp_password;
        } elseif (blank($this->smtp_host) && $stored->smtp_password !== '') {
            $changes['smtp_password'] = '';
        }

        SecuritySetting::updateSettings($changes);
        $this->smtp_password = '';

        if ($changes) {
            AuditLog::record([
                'user_id' => Auth::id(),
                'event_type' => 'settings_changed',
                'action' => 'update_security_settings',
                'description' => 'Security settings changed',
                'details' => ['changed' => array_keys($changes)],
                'success' => true,
            ]);
        }

        session()->flash('message', 'Security settings updated successfully!');
    }

    public function testEmailConfiguration(SystemMailer $mailer)
    {
        $this->authorizeAdmin();
        $this->validate(['smtp_host' => 'required|string|max:255'] + array_intersect_key($this->rules, array_flip([
            'smtp_port', 'smtp_username', 'smtp_encryption', 'smtp_password',
        ])));

        if (! $this->mayUseStoredPassword()) {
            return;
        }

        try {
            $mailer->testConnection(
                (string) $this->smtp_host,
                (int) $this->smtp_port,
                (string) $this->smtp_username,
                $this->smtp_password !== '' ? $this->smtp_password : SecuritySetting::current()->smtp_password,
                $this->smtp_encryption
            );
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', 'The test failed. Check the server name, port, encryption, user name and password. The application log has the details.');

            return;
        }

        session()->flash('message', 'The server accepted the connection and the password.');
    }

    /**
     * The stored password belongs to the stored server. Sending it to another
     * one would hand it to whoever typed that name.
     */
    private function mayUseStoredPassword(): bool
    {
        $stored = SecuritySetting::current();

        if ($this->smtp_password !== ''
            || blank($this->smtp_host)
            || $stored->smtp_password === ''
            || strcasecmp($this->smtp_host, $stored->smtp_host) === 0) {
            return true;
        }

        $this->addError('smtp_password', 'Enter the password for this server. The stored one belongs to another server.');

        return false;
    }

    public function render()
    {
        return view('livewire.admin.security-settings-component');
    }
}
