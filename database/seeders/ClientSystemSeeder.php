<?php

namespace Database\Seeders;

use App\Models\ClientSystem;
use Illuminate\Database\Seeder;

/**
 * A client system on the developer's own computer.
 */
class ClientSystemSeeder extends Seeder
{
    private const NAME = 'Laravel Customer Portal';
    private const CLIENT_ID = 'laravel_customer_portal_id';

    public function run(): void
    {
        if (ClientSystem::where('client_id', self::CLIENT_ID)->orWhere('name', self::NAME)->exists()) {
            return;
        }

        $secret = bin2hex(random_bytes(32));

        ClientSystem::create([
            'name' => self::NAME,
            'description' => 'Laravel-based customer portal with e-commerce features',
            'callback_url' => 'http://127.0.0.1:9001/cas/callback',
            'client_id' => self::CLIENT_ID,
            'client_secret' => $secret,
            'allowed_scopes' => ['read', 'write', 'orders'],
            'is_active' => true,
            'credentials_viewed' => true,
        ]);

        $this->command->warn('Created the client system "' . self::NAME . '". Its secret is shown only once:');
        $this->command->line('  Client ID: ' . self::CLIENT_ID);
        $this->command->line("  Client secret: {$secret}");
    }
}
