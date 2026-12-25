<?php

namespace Tests\Feature\Security;

use App\Models\ClientSystem;
use App\Models\User;
use Database\Seeders\SampleClientsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

/** Seeders run on servers with real accounts, some on every deployment. */
class SeederTest extends DatabaseTestCase
{
    /** Passwords and secrets that earlier versions installed, and everybody can read on GitHub. */
    private const KNOWN = ['admin123', 'password', 'user123', 'demo-secret-nodejs', 'demo-secret-laravel'];

    public function test_seeding_changes_no_existing_account_or_client(): void
    {
        $admin = $this->createAdmin(['username' => 'admin', 'email' => 'owner@example.test']);
        $rajan = $this->createUser(['username' => 'rajan', 'is_active' => false]);
        $portal = $this->createClientSystem([
            'name' => 'Laravel Customer Portal',
            'client_id' => 'laravel_customer_portal_id',
            'callback_url' => 'https://portal.example.test/callback',
        ], 'secret-in-use');

        $this->seedAs('local');

        $this->assertTrue(Hash::check(self::PASSWORD, $admin->fresh()->password));
        $this->assertSame('owner@example.test', $admin->fresh()->email);
        $this->assertFalse($rajan->fresh()->is_active);
        $this->assertTrue($portal->fresh()->verifyClientSecret('secret-in-use'));
        $this->assertSame('https://portal.example.test/callback', $portal->fresh()->callback_url);
    }

    public function test_a_new_installation_gets_one_administrator_with_an_unknown_password(): void
    {
        $output = $this->seedAs('production');

        $user = User::sole();
        $this->assertSame('admin', $user->role);
        $this->assertSame(0, ClientSystem::count());

        foreach (self::KNOWN as $known) {
            $this->assertFalse(Hash::check($known, $user->password), "The password is {$known}");
        }

        // Shown once, to whoever installs the server.
        $this->assertSame(1, preg_match('/Password: (\S{16,})/', $output, $match), $output);
        $this->assertTrue(Hash::check($match[1], $user->password));
    }

    public function test_no_second_administrator_appears(): void
    {
        $this->createAdmin(['username' => 'maria']);

        $this->seedAs('production');

        $this->assertSame(1, User::where('role', 'admin')->count());
    }

    public function test_an_ordinary_account_named_admin_does_not_stop_the_first_administrator(): void
    {
        $this->createUser(['username' => 'admin']);
        $this->createUser(['email' => 'admin2@example.com']);

        $output = $this->seedAs('production');

        $admin = User::where('role', 'admin')->sole();
        $this->assertStringContainsString("Username: {$admin->username}\n", $output);
    }

    public function test_a_sample_client_on_a_server_needs_a_secret_of_its_own(): void
    {
        $_ENV['NODEJS_CAS_SECRET'] = 'chosen-by-the-operator';
        $_ENV['LARAVEL_CAS_SECRET'] = 'demo-secret-laravel';

        try {
            $output = $this->seedAs('production', SampleClientsSeeder::class);
        } finally {
            unset($_ENV['NODEJS_CAS_SECRET'], $_ENV['LARAVEL_CAS_SECRET']);
        }

        $client = ClientSystem::sole();
        $this->assertSame('nodejs-sample', $client->client_id);
        $this->assertTrue($client->verifyClientSecret('chosen-by-the-operator'));
        $this->assertStringContainsString('LARAVEL_CAS_SECRET', $output);
    }

    public function test_seeding_again_changes_nothing_on_a_registered_sample(): void
    {
        $sample = $this->createClientSystem([
            'client_id' => 'nodejs-sample',
            'name' => 'Our Node.js Sample',
            'callback_url' => 'https://nodejs.example.test/callback',
        ], 'changed-by-an-admin');
        $before = $sample->fresh()->getAttributes();
        $_ENV['NODEJS_CAS_SECRET'] = 'the-first-secret';

        try {
            $this->seedAs('local', SampleClientsSeeder::class);
        } finally {
            unset($_ENV['NODEJS_CAS_SECRET']);
        }

        $this->assertSame($before, $sample->fresh()->getAttributes());
    }

    private function seedAs(string $environment, string $seeder = 'Database\\Seeders\\DatabaseSeeder'): string
    {
        $this->app['env'] = $environment;
        Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);

        return Artisan::output();
    }
}
