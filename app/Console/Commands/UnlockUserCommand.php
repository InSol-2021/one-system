<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\SignInLimits;
use Illuminate\Console\Command;

class UnlockUserCommand extends Command
{
    protected $signature = 'cas:unlock-user {email : The email address of the user to unlock}';
    protected $description = 'End the lock that follows repeated wrong passwords';

    public function handle(): int
    {
        $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($this->argument('email'))])->first();

        if (! $user) {
            $this->error("User not found: {$this->argument('email')}");

            return self::FAILURE;
        }

        SignInLimits::unlock($user);

        AuditLog::record([
            'event_type' => 'admin_action',
            'action' => 'unlock_user',
            'description' => "Unlocked user {$user->username} from the command line",
            'details' => ['username' => $user->username, 'subject_user_id' => $user->id],
            'success' => true,
        ]);

        $this->info("{$user->username} can try to sign in again.");

        if (! $user->is_active) {
            // Somebody switched this account off on purpose.
            $this->warn('The account is inactive. An administrator can activate it on the Users page.');
        }

        return self::SUCCESS;
    }
}
