<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the first administrator of a new installation.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', 'admin')->exists()) {
            return;
        }

        $username = $this->freeUsername();
        $password = Str::password(24, symbols: false);

        User::create([
            'username' => $username,
            // example.com is reserved: nobody can receive a password reset link there.
            'email' => "{$username}@example.com",
            'password' => $password,
            'role' => 'admin',
            'first_name' => 'Admin',
            'last_name' => 'User',
            'is_active' => true,
        ]);

        $this->command->warn('Created the first administrator. This password is shown only once:');
        $this->command->line("  Username: {$username}");
        $this->command->line("  Password: {$password}");
        $this->command->line('Sign in and set your own e-mail address and password.');
    }

    /** "admin", or "admin2" and so on if an ordinary account has that name. */
    private function freeUsername(): string
    {
        $number = 1;

        do {
            $username = 'admin' . ($number > 1 ? $number : '');
            $number++;
        } while (User::isTaken($username) || User::isTaken("{$username}@example.com"));

        return $username;
    }
}
