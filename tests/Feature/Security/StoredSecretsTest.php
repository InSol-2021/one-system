<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Models\SsoToken;
use App\Models\User;
use App\Models\UserClientLink;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\DatabaseTestCase;

/** Secrets that earlier versions left in the database, and how long data is kept. */
class StoredSecretsTest extends DatabaseTestCase
{
    private const TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOjF9.c2lnbmF0dXJl';

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = sys_get_temp_dir() . '/one-system-public-' . bin2hex(random_bytes(4));
        File::makeDirectory("{$this->public}/assets/qr-codes", recursive: true);
        $this->app->usePublicPath($this->public);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->public);

        parent::tearDown();
    }

    public function test_nothing_is_removed_without_a_yes(): void
    {
        $this->leaveOldSecrets();

        $this->artisan('cas:remove-old-secrets')
            ->expectsConfirmation('Remove these secrets for good?', 'no');

        $this->assertSame('client password', UserClientLink::sole()->encrypted_password);
        $this->assertSame(self::TOKEN, SsoToken::sole()->token);
        $this->assertFileExists("{$this->public}/assets/qr-codes/qr_2fa_5_1767241438.svg");
    }

    public function test_only_the_secrets_are_removed(): void
    {
        $this->leaveOldSecrets();

        $this->artisan('cas:remove-old-secrets')
            ->expectsConfirmation('Remove these secrets for good?', 'yes')
            ->assertSuccessful();

        $link = UserClientLink::sole();
        $this->assertNull($link->encrypted_password);
        $this->assertSame('maria.client', $link->linked_username);
        $this->assertTrue($link->is_active);

        $token = SsoToken::sole();
        $this->assertSame('sha256:' . hash('sha256', self::TOKEN), $token->token);
        $this->assertNotNull($token->user_id);

        $stored = DB::table('cas_admin.security_settings')->where('setting_key', 'smtp_password')->value('setting_value');
        $this->assertStringNotContainsString('mail password', $stored);
        $this->assertSame('mail password', SecuritySetting::current()->smtp_password);

        $this->assertSame(['README.md'], array_map('basename', glob("{$this->public}/assets/qr-codes/*")));
    }

    public function test_a_file_that_cannot_be_deleted_is_named(): void
    {
        $this->leaveOldSecrets();
        // As if the files belonged to another user of the server.
        chmod("{$this->public}/assets/qr-codes", 0555);

        try {
            $status = Artisan::call('cas:remove-old-secrets', ['--force' => true]);
        } finally {
            chmod("{$this->public}/assets/qr-codes", 0755);
        }

        $this->assertSame(1, $status);
        $this->assertStringContainsString('qr_2fa_5_1767241438.svg', Artisan::output());
        $this->assertNull(UserClientLink::sole()->encrypted_password);
        $this->assertSame(1, AuditLog::where('action', 'old_secrets_removed')->count());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->leaveOldSecrets();
        Artisan::call('cas:remove-old-secrets', ['--force' => true]);
        $before = [SsoToken::sole()->token, SecuritySetting::firstWhere('setting_key', 'smtp_password')->setting_value];

        Artisan::call('cas:remove-old-secrets', ['--force' => true]);

        $this->assertStringContainsString('Nothing to remove', Artisan::output());
        $this->assertSame($before, [SsoToken::sole()->token, SecuritySetting::firstWhere('setting_key', 'smtp_password')->setting_value]);
    }

    public function test_the_security_check_points_to_old_secrets(): void
    {
        $this->leaveOldSecrets();

        Artisan::call('cas:security-check');

        $this->assertStringContainsString('cas:remove-old-secrets', Artisan::output());
    }

    public function test_old_data_is_kept_until_somebody_sets_a_limit(): void
    {
        $this->oldAndNewRecords();

        Artisan::call('model:prune');

        $this->assertSame(2, SsoToken::count());
        $this->assertSame(2, AuditLog::count());
    }

    public function test_data_older_than_the_limit_is_deleted(): void
    {
        config(['retention.sso_tokens' => 30, 'retention.audit_logs' => 365]);
        $this->oldAndNewRecords();

        Artisan::call('model:prune');

        $this->assertSame(['new'], SsoToken::pluck('token_hash')->all());
        $this->assertSame(['new'], AuditLog::pluck('action')->all());
    }

    private function leaveOldSecrets(): void
    {
        $user = $this->createUser();
        $client = $this->createClientSystem();
        $this->linkUser($user, $client, 'maria.client')->forceFill(['encrypted_password' => 'client password'])->save();
        $this->token($user, self::TOKEN);
        SecuritySetting::updateSetting('smtp_password', 'x');
        DB::table('cas_admin.security_settings')->where('setting_key', 'smtp_password')->update(['setting_value' => 'mail password']);
        File::put("{$this->public}/assets/qr-codes/qr_2fa_5_1767241438.svg", '<svg/>');
        File::put("{$this->public}/assets/qr-codes/README.md", 'keep');
    }

    private function oldAndNewRecords(): void
    {
        $user = $this->createUser();
        AuditLog::query()->delete();
        $this->travel(-400)->days();
        $this->token($user, 'old');
        AuditLog::record(['action' => 'old']);
        $this->travelBack();
        $this->token($user, 'new');
        AuditLog::record(['action' => 'new']);
    }

    private function token(User $user, string $token): void
    {
        SsoToken::create([
            'token' => $token,
            'token_hash' => $token,
            'user_id' => $user->id,
            'client_system_id' => $this->createClientSystem()->id,
            'user_role' => 'user',
            'payload' => [],
            'expires_at' => now(),
        ]);
    }
}
