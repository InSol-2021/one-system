<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\StoredSecrets;
use Illuminate\Console\Command;

class RemoveOldSecretsCommand extends Command
{
    protected $signature = 'cas:remove-old-secrets {--force : Do not ask}';

    protected $description = 'Remove secrets that earlier versions stored in readable form';

    public function handle(StoredSecrets $secrets): int
    {
        $found = $secrets->found();

        if ($found === []) {
            $this->info('Nothing to remove.');

            return self::SUCCESS;
        }

        $this->line('Earlier versions stored these. Nothing uses them any more:');

        foreach ($found as $what => $count) {
            $this->line("  {$count} {$what}");
        }

        $this->line('Accounts, links, the sign-in history and the mail settings stay.');

        if (! $this->option('force') && ! $this->confirm('Remove these secrets for good?')) {
            $this->line('Nothing was changed.');

            return self::SUCCESS;
        }

        $left = $secrets->remove();

        AuditLog::record([
            'event_type' => 'admin_action',
            'action' => 'old_secrets_removed',
            'description' => 'Secrets stored by earlier versions were removed on the command line',
            'details' => $found + ['files left' => count($left)],
            'success' => $left === [],
        ]);

        if ($left !== []) {
            $this->error('These files could not be deleted. Delete them as the user who owns them:');
            array_map($this->line(...), $left);

            return self::FAILURE;
        }

        $this->info('Done. Backups made before today still contain them.');

        return self::SUCCESS;
    }
}
