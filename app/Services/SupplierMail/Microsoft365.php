<?php

namespace App\Services\SupplierMail;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Throwable;

/**
 * Sends a user's emails through the company's Microsoft 365, from their own
 * mailbox, without their password: the system signs in as an app registered
 * in Microsoft Entra ID (OAuth 2.0 client credentials) and Exchange Online
 * lets that app send as each mailbox an administrator gave it. The email goes
 * over SMTP with XOAUTH2, so it is sent as written (Message-ID, threading
 * headers, attachments) and a copy lands in the user's Sent Items.
 * Set up in config/mail.php, "Microsoft 365".
 */
class Microsoft365
{
    /** The mail transport name, registered in AppServiceProvider. */
    public const TRANSPORT = 'microsoft365';

    /** What the app's sign-in asks for: Exchange Online, with the permissions the admin granted (SMTP.SendAsApp). */
    private const SCOPE = 'https://outlook.office365.com/.default';

    /** Seconds to wait for Microsoft's servers. */
    private const TIMEOUT = 30;

    /** Seconds before a sign-in runs out when a new one is fetched. */
    private const EXPIRY_MARGIN = 300;

    /** Whether the app's sign-in details are set. */
    public function configured(): bool
    {
        $settings = config('mail.microsoft', []);

        return filled($settings['tenant_id'] ?? null) && filled($settings['client_id'] ?? null) && filled($settings['client_secret'] ?? null);
    }

    /** Whether emails from this address go out through Microsoft 365. */
    public function covers(?string $email): bool
    {
        if (! $this->configured() || ! filter_var((string) $email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $domains = config('mail.microsoft.domains', []);

        return $domains === [] || in_array(Str::lower(Str::after((string) $email, '@')), $domains, true);
    }

    /**
     * Sets up the user's Microsoft 365 mailbox as a mailer and gives its name,
     * for Mail::mailer(). Set up afresh each time, so it signs in with a
     * current access token.
     */
    public function mailer(User $user): string
    {
        $name = self::TRANSPORT.'-'.$user->id;

        config(["mail.mailers.{$name}" => [
            'transport' => self::TRANSPORT,
            'username' => Str::lower((string) $user->email),
            'host' => $this->host(),
            'port' => $this->port(),
        ]]);
        Mail::purge($name);

        return $name;
    }

    /**
     * The SMTP connection for one mailbox. It signs in with XOAUTH2 only:
     * never with a password, so a user's account never sees a failed sign-in.
     *
     * @param  array{username: string}  $config
     */
    public function transport(array $config): EsmtpTransport
    {
        $port = $this->port();
        // Port 465 opens with TLS; 587 starts it (STARTTLS), and it is required.
        $transport = new EsmtpTransport($this->host(), $port, $port === 465, authenticators: [new XOAuth2Authenticator]);
        $transport->setRequireTls(true);
        $transport->setUsername($config['username']);
        $transport->setPassword($this->accessToken());

        if (filled($domain = config('mail.mailers.smtp.local_domain'))) {
            $transport->setLocalDomain($domain);
        }

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::TIMEOUT);
        }

        return $transport;
    }

    /**
     * An access token for the app, kept until shortly before it runs out (an
     * hour). A changed client secret gets its own.
     *
     * @throws Microsoft365SignInFailed
     */
    public function accessToken(): string
    {
        $settings = config('mail.microsoft');
        $key = 'mail.microsoft.token.'.sha1($settings['tenant_id'].'|'.$settings['client_id'].'|'.$settings['client_secret']);

        if (is_string($token = Cache::get($key)) && $token !== '') {
            return $token;
        }

        try {
            $response = Http::asForm()
                ->timeout(self::TIMEOUT)
                ->post('https://login.microsoftonline.com/'.rawurlencode($settings['tenant_id']).'/oauth2/v2.0/token', [
                    'client_id' => $settings['client_id'],
                    'client_secret' => $settings['client_secret'],
                    'scope' => self::SCOPE,
                    'grant_type' => 'client_credentials',
                ]);
        } catch (Throwable $exception) {
            throw new Microsoft365SignInFailed('Could not reach Microsoft to sign in: '.$exception->getMessage(), previous: $exception);
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            // Microsoft's reason (e.g. "AADSTS7000215: Invalid client secret provided."), without its trace ids.
            $reason = Str::before((string) ($response->json('error_description') ?? $response->json('error') ?? 'HTTP '.$response->status()), "\r");

            throw new Microsoft365SignInFailed('Microsoft refused the app\'s sign-in: '.Str::limit(trim($reason), 300));
        }

        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - self::EXPIRY_MARGIN));

        return $token;
    }

    /** What went wrong sending from this address, in words for the user. */
    public static function describe(Throwable $exception, string $email): string
    {
        $message = $exception->getMessage();
        $lower = Str::lower($message);
        $admin = 'Ask your Microsoft 365 administrator to';

        if ($exception instanceof Microsoft365SignInFailed) {
            return "The system could not sign in to Microsoft 365. {$message} {$admin} check the MAIL_MICROSOFT_ settings.";
        }

        if (str_contains($message, '5.7.139') || str_contains($lower, 'smtpclientauthentication is disabled')) {
            return "Microsoft 365 has Authenticated SMTP turned off for {$email}. {$admin} turn it on for this mailbox.";
        }

        if (str_contains($message, '535') || str_contains($message, 'SendAsDenied') || str_contains($message, '5.7.60')) {
            return "Microsoft 365 did not let the system send as {$email}. {$admin} give the app access to this mailbox.";
        }

        if (str_contains($lower, 'connection could not be established') || str_contains($lower, 'timed out') || str_contains($lower, 'connection refused')) {
            return 'Could not connect to Microsoft 365 ('.config('mail.microsoft.host').'). Try again in a moment.';
        }

        return 'Microsoft 365 said: '.Str::limit(trim($message), 300);
    }

    private function host(): string
    {
        return (string) config('mail.microsoft.host', 'smtp.office365.com');
    }

    private function port(): int
    {
        return (int) config('mail.microsoft.port', 587);
    }
}
