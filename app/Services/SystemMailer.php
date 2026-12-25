<?php

namespace App\Services;

use App\Models\SecuritySetting;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;

/**
 * Sends the system's own messages: through the SMTP server from the admin
 * security settings or, when none is set there, through the mailer from .env.
 */
class SystemMailer
{
    /**
     * Whether messages reach people. Without any mail settings Laravel writes
     * them to the log.
     */
    public function reachesPeople(): bool
    {
        return filled(SecuritySetting::current()->smtp_host)
            || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** Whether to offer what needs mail. In development the log will do. */
    public function isConfigured(): bool
    {
        return $this->reachesPeople() || ! app()->isProduction();
    }

    /**
     * Send a message built around one link.
     *
     * @param  string  $path  Path on this site. The address always comes from
     *                        APP_URL: the Host header of a request is chosen by
     *                        the sender and must not end up in a message.
     * @param  list<string>  $lines
     */
    public function sendLink(string $to, string $name, string $subject, array $lines, string $button, string $path): void
    {
        $this->send($to, $name, $subject, $lines, $button, rtrim(config('app.url'), '/') . $path);
    }

    /**
     * @param  list<string>  $lines
     */
    public function send(string $to, string $name, string $subject, array $lines, ?string $button = null, ?string $url = null): void
    {
        $subject .= ' - ' . config('app.name');
        $settings = SecuritySetting::current();
        $hasServer = filled($settings->smtp_host);

        $mailer = $hasServer
            ? $this->smtp(
                $settings->smtp_host,
                (int) $settings->smtp_port,
                (string) $settings->smtp_username,
                (string) $settings->smtp_password,
                (string) $settings->smtp_encryption
            )
            : Mail::mailer();

        $content = [
            'html' => new HtmlString(view('emails.message', compact('name', 'subject', 'lines', 'button', 'url'))->render()),
            'text' => new HtmlString(implode("\n\n", array_filter(["Hello {$name},", ...$lines, $url]))),
        ];

        $mailer->send($content, [], function (Message $message) use ($to, $name, $subject, $settings, $hasServer) {
            $message->to($to, $name)->subject($subject);

            if ($hasServer) {
                $message->from($settings->from_email ?: config('mail.from.address'), $settings->from_name);
            }
        });
    }

    /**
     * Connect and sign in to an SMTP server without sending anything. Uses the
     * same connection as send(), so a passed test means messages can go out.
     */
    public function testConnection(string $host, int $port, string $username, #[\SensitiveParameter] string $password, string $encryption): void
    {
        $transport = $this->smtp($host, $port, $username, $password, $encryption)->getSymfonyTransport();
        $transport->start();
        $transport->stop();
    }

    private function smtp(string $host, int $port, string $username, #[\SensitiveParameter] string $password, string $encryption): Mailer
    {
        return Mail::build([
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password' => $password,
            'timeout' => 10,
            // Otherwise a connection whose encryption somebody removed on the
            // way would be used as it is, password included.
            'require_tls' => true,
        ]);
    }
}
