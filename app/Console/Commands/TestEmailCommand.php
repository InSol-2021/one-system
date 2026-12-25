<?php

namespace App\Console\Commands;

use App\Services\SystemMailer;
use Illuminate\Console\Command;
use Throwable;

class TestEmailCommand extends Command
{
    protected $signature = 'email:test {email? : Address that receives the message}';

    protected $description = 'Send a test message the way all other messages are sent';

    public function handle(SystemMailer $mailer): int
    {
        $email = $this->argument('email') ?? $this->ask('Send the test message to');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not an email address.');

            return self::FAILURE;
        }

        if (! $mailer->reachesPeople()) {
            $this->error('No mail server is set, so messages are only written to the log. Enter one in the admin panel under Security settings, or set MAIL_* in .env.');

            return self::FAILURE;
        }

        try {
            $mailer->send($email, $email, 'Test message', ['If you can read this, the server can send messages.']);
        } catch (Throwable $e) {
            $this->error("The message was not sent: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->info("The mail server accepted a message to {$email}. Look for it there, also in the spam folder.");

        return self::SUCCESS;
    }
}
