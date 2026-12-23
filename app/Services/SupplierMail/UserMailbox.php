<?php

namespace App\Services\SupplierMail;

use App\Models\UserMailAccount;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * A user's own mailbox (UserMailAccount) as a mailer. Email sent through it
 * comes from the user's own address: their mail server is the one allowed to
 * send for it, so spam checks pass and nothing rewrites the From.
 */
class UserMailbox
{
    /** Seconds to wait for the mail server. */
    private const TIMEOUT = 20;

    /**
     * The mailer settings for a mailbox, saved or about to be.
     *
     * @param  UserMailAccount|array{host: string, port: int, security: string, username: string, password: string}  $account
     */
    public static function config(UserMailAccount|array $account): array
    {
        $settings = $account instanceof UserMailAccount
            ? $account->only(['host', 'port', 'security', 'username', 'password'])
            : $account;
        $ssl = $settings['security'] === UserMailAccount::SECURITY_SSL;

        return [
            'transport' => 'smtp',
            'scheme' => $ssl ? 'smtps' : 'smtp',
            'host' => $settings['host'],
            'port' => (int) $settings['port'],
            'username' => $settings['username'],
            'password' => $settings['password'],
            // STARTTLS is required, so the password never crosses the network in the clear.
            'require_tls' => ! $ssl,
            'timeout' => self::TIMEOUT,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ];
    }

    /**
     * Sets the user's mailbox up as a mailer and gives its name, for
     * Mail::mailer(). Set up afresh each time, so changed settings apply.
     */
    public static function mailer(UserMailAccount $account): string
    {
        $name = 'mailbox-'.$account->user_id;

        config(["mail.mailers.{$name}" => self::config($account)]);
        Mail::purge($name);

        return $name;
    }

    /**
     * Signs in to the mailbox without sending anything. Null when that
     * worked; otherwise what went wrong, in words for the user.
     *
     * @param  array{host: string, port: int, security: string, username: string, password: string}  $settings
     */
    public function verify(array $settings): ?string
    {
        if (($blocked = self::blockedHost($settings['host'])) !== null) {
            return $blocked;
        }

        try {
            $transport = Mail::createSymfonyTransport(self::config($settings));

            if ($transport instanceof SmtpTransport) {
                // Connects, starts TLS and signs in.
                $transport->start();
                $transport->stop();
            }

            return null;
        } catch (Throwable $exception) {
            return self::describe($exception, $settings['host'], (int) $settings['port']);
        }
    }

    /**
     * Why a server name cannot be used, or null when it can. Only public
     * servers are allowed, so the app cannot be pointed at its own network.
     */
    public static function blockedHost(string $host): ?string
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($addresses === []) {
            return "Could not find a mail server called {$host}. Check the server name.";
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return "{$host} is a private or local address. Use your email provider's public mail server.";
            }
        }

        return null;
    }

    /** What a mail server's refusal means, in words for the user. */
    public static function describe(Throwable $exception, string $host, int $port): string
    {
        $message = $exception->getMessage();
        $lower = Str::lower($message);

        if (str_contains($message, '535') || str_contains($lower, 'authentication') || str_contains($lower, 'credentials')) {
            return 'The mail server did not accept this username and password.';
        }

        if (str_contains($lower, 'connection could not be established') || str_contains($lower, 'timed out') || str_contains($lower, 'connection refused')) {
            return "Could not connect to {$host} on port {$port}. Check the server name, port and security.";
        }

        if (str_contains($lower, 'tls') || str_contains($lower, 'ssl') || str_contains($lower, 'certificate')) {
            return "Could not open a secure connection to {$host} on port {$port}. Try the other security option (SSL for port 465, STARTTLS for 587).";
        }

        return 'The mail server said: '.Str::limit(trim($message), 300);
    }
}
