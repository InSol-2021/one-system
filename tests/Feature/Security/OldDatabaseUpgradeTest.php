<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/** Installations from August 2025 store the backup codes in columns of type JSON. */
class OldDatabaseUpgradeTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cas_user.users', 'cas_user.user_security'] as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN two_factor_backup_codes TYPE JSON USING two_factor_backup_codes::json");
        }
    }

    public function test_the_upgrade_encrypts_readable_backup_codes_and_keeps_them(): void
    {
        $user = $this->createUser();
        DB::table('cas_user.users')->where('id', $user->id)->update(['two_factor_backup_codes' => '["ABCD1234","EFGH5678"]']);
        DB::table('cas_user.user_security')->insert(['user_id' => $user->id, 'two_factor_backup_codes' => '["IJKL9012"]']);

        $this->migrate('2026_06_18_000002_encrypt_existing_2fa_secrets');
        $this->migrate('2026_07_13_060000_store_encrypted_2fa_backup_codes_as_text');

        $this->assertSame(['ABCD1234', 'EFGH5678'], User::find($user->id)->two_factor_backup_codes);
        $this->assertStringNotContainsString('ABCD1234', DB::table('cas_user.users')->where('id', $user->id)->value('two_factor_backup_codes'));
        $this->assertSame('["IJKL9012"]', Crypt::decrypt(DB::table('cas_user.user_security')->where('user_id', $user->id)->value('two_factor_backup_codes')));
    }

    private function migrate(string $name): void
    {
        (require database_path("migrations/{$name}.php"))->up();
    }
}
