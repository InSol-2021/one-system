<?php

namespace Database\Seeders;

use App\Models\ClientSystem;
use Illuminate\Database\Seeder;

/**
 * Registers the example applications under examples/ as client systems.
 *
 * Each one needs its client secret in the environment, for example
 * NODEJS_CAS_SECRET, and the same value in examples/.env. Without it the
 * example is skipped. Only on a developer's computer the publicly known default
 * secrets are used instead. An example that is already registered stays as it
 * is: change it in the admin panel.
 *
 * Run on its own:  php artisan db:seed --class=Database\\Seeders\\SampleClientsSeeder
 */
class SampleClientsSeeder extends Seeder
{
    public function run(): void
    {
        // Host the browser is redirected back to. Override for a remote server,
        // e.g. SAMPLE_BASE_HOST=https://demo.example.com
        $host = rtrim(env('SAMPLE_BASE_HOST', 'http://localhost'), '/');

        // [key, Display name, port, callback path]
        $samples = [
            ['laravel',    'Laravel Sample',    9101, '/callback'],
            ['nodejs',     'Node.js Sample',    9102, '/callback'],
            ['javascript', 'JavaScript Sample', 9103, '/cas/callback'],
            ['python',     'Python Sample',     9104, '/callback'],
            ['java',       'Java Sample',       9105, '/callback'],
            ['dotnet',     '.NET Sample',       9106, '/cas/callback'],
            ['react',      'React Sample',      9107, '/'],
            ['nextjs',     'Next.js Sample',    9108, '/api/cas/callback'],
            ['vue',        'Vue Sample',        9109, '/auth/callback'],
            ['angular',    'Angular Sample',    9110, '/cas/callback'],
            ['rust',       'Rust Sample',       9111, '/cas/callback'],
        ];

        $registered = 0;

        foreach ($samples as [$key, $name, $port, $path]) {
            $clientId = "{$key}-sample";

            if (ClientSystem::where('client_id', $clientId)->exists()) {
                continue;
            }

            $secretEnv = strtoupper($key) . '_CAS_SECRET';
            $default = "demo-secret-{$key}";
            $isLocal = app()->environment('local', 'development');
            $secret = env($secretEnv);

            if (! $isLocal && (blank($secret) || $secret === $default)) {
                $this->command->warn("Skipped {$name}: set {$secretEnv} to a secret of its own.");

                continue;
            }

            // Most samples expose the credential-validation endpoint at /login;
            // Next.js (app router) exposes it at /api/login.
            $loginPath = $key === 'nextjs' ? '/api/login' : '/login';

            ClientSystem::create([
                'client_id' => $clientId,
                'client_secret' => $secret ?: $default,
                'is_active' => true,
                'name' => $name,
                'description' => "One System CAS example application ({$key}).",
                'callback_url' => "{$host}:{$port}{$path}",
                'allowed_scopes' => ['read', 'profile'],
                'credentials_viewed' => true,
                'server_config' => [
                    // Reachable from the CAS container over the shared docker network
                    // (the public host IP is not routable from containers here). Used by
                    // ClientCredentialValidator for the "Connect system" password check.
                    'validation_url' => "http://os-sample-{$key}:{$port}",
                    'login_path' => $loginPath,
                ],
            ]);

            $registered++;
        }

        $this->command->info("Registered {$registered} example client systems (ports 9101-9111).");
    }
}
