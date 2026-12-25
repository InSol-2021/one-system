<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Console\Command;

/** For an emergency: emptying the session store is not enough, "Remember me" would sign people in again. */
class SignOutEveryoneCommand extends Command
{
    protected $signature = 'cas:sign-out-everyone';

    protected $description = 'End all sessions and "Remember me" on all devices';

    public function handle(): int
    {
        if (! $this->confirm('Everybody has to sign in again, on every device. Continue?')) {
            $this->info('Nothing was changed.');

            return self::SUCCESS;
        }

        User::query()->toBase()->update(['remember_token' => null]);
        // The next second, so that the sessions of this one end, too.
        SecuritySetting::updateSetting('sign_ins_valid_from', now()->addSecond()->getTimestamp());

        AuditLog::record([
            'event_type' => 'critical_security_event',
            'action' => 'everybody_signed_out',
            'description' => 'All sessions ended from the command line',
            'success' => true,
        ]);

        $this->info('Nobody is signed in to One System any more.');
        $this->warn('Client systems have sessions of their own. End them there.');

        return self::SUCCESS;
    }
}
