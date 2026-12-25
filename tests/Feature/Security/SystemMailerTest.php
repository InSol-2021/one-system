<?php

namespace Tests\Feature\Security;

use App\Models\SecuritySetting;
use App\Services\SystemMailer;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\DatabaseTestCase;
use Throwable;

class SystemMailerTest extends DatabaseTestCase
{
    /** An SMTP server that offers no encryption and prints everything it receives. */
    private const SERVER_WITHOUT_TLS = <<<'PHP'
        $server = stream_socket_server('tcp://127.0.0.1:0');
        echo explode(':', stream_socket_get_name($server, false))[1], "\n";
        $client = stream_socket_accept($server, 20);
        stream_set_timeout($client, 5);
        fwrite($client, "220 test\r\n");
        while (($line = fgets($client)) !== false) {
            echo $line;
            fwrite($client, match (strtoupper(substr($line, 0, 4))) {
                'EHLO' => "250-test\r\n250 AUTH LOGIN PLAIN\r\n",
                'AUTH' => "235 welcome\r\n",
                default => "250 ok\r\n",
            });
        }
        PHP;

    /** @return array<string, array{Closure(int): void}> */
    public static function waysToUseAServer(): array
    {
        $send = fn () => app(SystemMailer::class)->send('jane@example.test', 'Jane', 'Reset your password', ['secret link']);

        return [
            'the test of the settings page' => [
                fn (int $port) => app(SystemMailer::class)->testConnection('127.0.0.1', $port, 'mailer', 'smtp-password', 'tls'),
            ],
            'a message through the server from the admin panel' => [function (int $port) use ($send) {
                SecuritySetting::updateSettings([
                    'smtp_host' => '127.0.0.1', 'smtp_port' => $port, 'smtp_username' => 'mailer', 'smtp_password' => 'smtp-password',
                    'smtp_encryption' => 'tls', 'from_email' => 'cas@example.test', 'from_name' => 'CAS',
                ]);
                $send();
            }],
            'a message through the server from .env' => [function (int $port) use ($send) {
                config(['mail.default' => 'smtp', 'mail.mailers.smtp' => [
                    'host' => '127.0.0.1', 'port' => $port, 'username' => 'mailer', 'password' => 'smtp-password',
                ] + config('mail.mailers.smtp')]);
                $send();
            }],
        ];
    }

    /** @param Closure(int): void $use */
    #[DataProvider('waysToUseAServer')]
    public function test_neither_password_nor_message_is_sent_unencrypted(Closure $use): void
    {
        $server = proc_open([PHP_BINARY, '-r', self::SERVER_WITHOUT_TLS], [1 => ['pipe', 'w']], $pipes);
        $port = (int) fgets($pipes[1]);

        try {
            $use($port);
            $error = null;
        } catch (Throwable $error) {
        }

        $received = stream_get_contents($pipes[1]);
        proc_close($server);

        $this->assertNotNull($error, 'An unencrypted connection counts as working.');
        $this->assertStringContainsString('EHLO', $received);
        $this->assertStringNotContainsString('AUTH', $received);
        $this->assertStringNotContainsString('secret link', $received);
    }

    public function test_a_server_can_be_used_without_a_user_name_and_a_sender_of_its_own(): void
    {
        SecuritySetting::updateSettings(['smtp_host' => '127.0.0.1', 'smtp_port' => 1]);

        // Nothing listens there: getting as far as the connection is enough.
        $this->expectException(TransportExceptionInterface::class);
        app(SystemMailer::class)->send('jane@example.test', 'Jane', 'Reset your password', ['secret link']);
    }
}
