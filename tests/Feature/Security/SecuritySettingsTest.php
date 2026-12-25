<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\SecuritySettingsComponent;
use App\Models\AuditLog;
use App\Models\SecuritySetting;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class SecuritySettingsTest extends DatabaseTestCase
{
    private const SMTP_PASSWORD = 'smtp-app-password';

    public function test_the_smtp_password_is_encrypted_in_the_database(): void
    {
        $this->settings(['smtp_password' => self::SMTP_PASSWORD])->call('saveSettings')->assertHasNoErrors();

        $this->assertStringNotContainsString(self::SMTP_PASSWORD, $this->storedSmtpPassword());
        $this->assertSame(self::SMTP_PASSWORD, SecuritySetting::current()->smtp_password);
    }

    public function test_a_password_stored_before_encryption_still_works(): void
    {
        SecuritySetting::updateSetting('smtp_password', 'x');
        DB::table('cas_admin.security_settings')->where('setting_key', 'smtp_password')->update(['setting_value' => 'old-plain-text']);

        $this->assertSame('old-plain-text', SecuritySetting::current()->smtp_password);
    }

    /** The column allows it, and other programs or people may have written it. */
    public function test_empty_values_in_the_database_do_not_break_the_page(): void
    {
        $this->settings([])->call('saveSettings');
        DB::table('cas_admin.security_settings')->update(['setting_value' => null]);

        $this->get('/admin/security-settings')->assertOk();
        $this->get('/auth/login')->assertRedirect(route('admin.dashboard'));
    }

    public function test_saving_without_a_password_keeps_the_stored_one(): void
    {
        $this->settings(['smtp_password' => self::SMTP_PASSWORD])->call('saveSettings');

        $this->settings(['from_name' => 'Renamed'])->call('saveSettings')->assertHasNoErrors();

        $this->assertSame(self::SMTP_PASSWORD, SecuritySetting::current()->smtp_password);
        $this->assertSame('Renamed', SecuritySetting::current()->from_name);
    }

    public function test_the_stored_password_does_not_follow_to_another_server(): void
    {
        $this->settings(['smtp_password' => self::SMTP_PASSWORD])->call('saveSettings');

        $this->settings(['smtp_host' => 'mail.evil.test'])->call('saveSettings')->assertHasErrors('smtp_password');

        $this->assertSame('smtp.example.test', SecuritySetting::current()->smtp_host);
    }

    public function test_a_mail_server_is_optional_but_needs_a_sender(): void
    {
        $noServer = ['smtp_host' => '', 'smtp_username' => '', 'from_email' => ''];

        // Mail may be set up in .env instead.
        $this->settings($noServer + ['lockout_duration' => 45])->call('saveSettings')->assertHasNoErrors();
        $this->assertSame(45, SecuritySetting::current()->lockout_duration);

        $this->settings(['from_email' => ''])->call('saveSettings')->assertHasErrors('from_email');
    }

    public function test_removing_the_mail_server_removes_its_password(): void
    {
        $this->settings(['smtp_password' => self::SMTP_PASSWORD])->call('saveSettings');

        $this->settings(['smtp_host' => ''])->call('saveSettings')->assertHasNoErrors();

        $this->assertSame('', $this->storedSmtpPassword());
    }

    public function test_the_page_shows_why_it_cannot_be_saved_also_while_password_reset_is_off(): void
    {
        $this->settings(['enable_forgot_password' => false, 'password_reset_expiry' => 1, 'smtp_port' => 0])
            ->call('saveSettings')
            ->assertSee('The password reset expiry field must be at least 15')
            ->assertSee('The smtp port field must be at least 1');
    }

    public function test_the_connection_test_does_not_send_the_stored_password_to_another_server(): void
    {
        $this->settings(['smtp_password' => self::SMTP_PASSWORD])->call('saveSettings');
        ini_set('default_socket_timeout', '1');
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);

        $this->settings(['smtp_host' => '127.0.0.1', 'smtp_port' => $port])
            ->call('testEmailConfiguration')
            ->assertHasErrors('smtp_password');

        $this->assertFalse(@stream_socket_accept($server, 0), 'Somebody connected to the other server.');
    }

    public function test_a_failed_connection_test_shows_no_technical_details(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        $this->settings(['smtp_host' => '127.0.0.1', 'smtp_port' => $port, 'smtp_password' => 'x'])
            ->call('testEmailConfiguration')
            ->assertSee('The test failed')
            ->assertDontSee('refused');
    }

    public function test_changed_settings_are_audited_without_the_password(): void
    {
        $admin = $this->createAdmin();
        $this->settings(['smtp_password' => self::SMTP_PASSWORD, 'password_reset_expiry' => 45], $admin)->call('saveSettings');

        $entry = AuditLog::where('event_type', 'settings_changed')->sole();
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertContains('smtp_password', $entry->details['changed']);
        $this->assertContains('password_reset_expiry', $entry->details['changed']);
        $this->assertNotContains('max_reset_attempts', $entry->details['changed']);
        $this->assertStringNotContainsString(self::SMTP_PASSWORD, json_encode($entry->toArray()));
    }

    /** @return array<string, array{string, mixed}> */
    public static function unsafeValues(): array
    {
        return [
            'mail without encryption' => ['smtp_encryption', 'none'],
            'a lock that ends at once' => ['lockout_duration', 1],
            'reset links for a month' => ['password_reset_expiry', 43200],
        ];
    }

    #[DataProvider('unsafeValues')]
    public function test_unsafe_values_are_refused(string $field, mixed $value): void
    {
        $this->settings([$field => $value])->call('saveSettings')->assertHasErrors($field);
    }

    public function test_a_mistake_in_the_form_does_not_block_it(): void
    {
        $this->settings(['password_reset_expiry' => 1])
            ->call('saveSettings')
            ->assertHasErrors('password_reset_expiry')
            ->set('password_reset_expiry', 30)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertSame(30, SecuritySetting::current()->password_reset_expiry);
    }

    private function settings(array $fields, $admin = null): Testable
    {
        $this->signInAs($admin ?? $this->createAdmin());

        return Livewire::test(SecuritySettingsComponent::class)->set($fields + [
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'mailer',
            'from_email' => 'cas@example.test',
        ]);
    }

    private function storedSmtpPassword(): string
    {
        return DB::table('cas_admin.security_settings')->where('setting_key', 'smtp_password')->value('setting_value');
    }
}
