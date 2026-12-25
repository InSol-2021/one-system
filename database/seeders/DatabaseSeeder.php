<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Runs on every deployment on some servers, so no seeder called here may
 * change what is already there.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);

        if (app()->environment('local', 'development')) {
            $this->call(ClientSystemSeeder::class);
        }
    }
}
