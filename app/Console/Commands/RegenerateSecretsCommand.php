<?php

namespace App\Console\Commands;

use App\Models\ClientSystem;
use Illuminate\Console\Command;

class RegenerateSecretsCommand extends Command
{
    protected $signature = 'cas:regenerate-secrets {client_id : The client ID}';

    protected $description = 'Give a client system a new secret';

    public function handle(): int
    {
        $client = ClientSystem::findByAnyId($this->argument('client_id'));

        if (! $client) {
            $this->error("Client system not found: {$this->argument('client_id')}");

            return self::FAILURE;
        }

        $this->info("New secret for: {$client->name}");

        if (! $this->confirm('The old secret stops working at once. Until the client system has the new one, nobody can sign in to it. Continue?')) {
            $this->info('Nothing was changed.');

            return self::SUCCESS;
        }

        $secret = $client->renewSecret();
        $client->audit('critical_security_event', 'credentials_regenerated', "Client system credentials regenerated: {$client->name}", [
            'reason' => 'cas:regenerate-secrets',
            'all_tokens_invalidated' => true,
        ]);

        $this->line("New client secret: {$secret}");
        $this->warn('Copy it now: it is stored as a hash and cannot be shown again. Then enter it in the configuration of the client system.');

        return self::SUCCESS;
    }
}
