<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ClientSystem;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class TestClientCommand extends Command
{
    protected $signature = 'cas:test-client {client_id : The client ID}';

    protected $description = 'Show the state of a client system and whether its server answers';

    public function handle(): int
    {
        $client = ClientSystem::findByAnyId($this->argument('client_id'));

        if (! $client) {
            $this->error("Client system not found: {$this->argument('client_id')}");

            return self::FAILURE;
        }

        $this->line("Name:         {$client->name}");
        $this->line("Client ID:    {$client->client_id}");
        $this->line('Secret:       ' . (filled($client->client_secret) ? 'set (stored as a hash)' : 'missing'));
        $this->line('Status:       ' . ($client->is_active ? 'active' : 'inactive: nobody can sign in to it'));
        $this->line('Callback URL: ' . ($client->callback_url ?: 'missing'));
        $this->line('Activity:     ' . AuditLog::where('client_system_id', $client->id)->recent(7)->count() . ' events in 7 days');

        if (blank($client->callback_url)) {
            return self::FAILURE;
        }

        // The start page, not the callback URL: that one expects a token.
        $origin = preg_replace('#^(https?://[^/?\#]+).*$#i', '$1', $client->callback_url);

        try {
            $status = Http::timeout(10)->withoutRedirecting()->get($origin)->status();
            $this->line("Server:       {$origin} answers with HTTP {$status}");
        } catch (ConnectionException) {
            $this->warn("Server:       {$origin} does not answer");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
