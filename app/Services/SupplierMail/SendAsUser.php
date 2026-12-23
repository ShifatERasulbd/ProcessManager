<?php

namespace App\Services\SupplierMail;

use App\Models\User;
use Illuminate\Mail\Mailables\Address;
use Throwable;

/**
 * Every email the system sends is for the signed-in user who caused it. It
 * goes out through that user's own mailbox when there is one, so it comes
 * from their address: through the company's Microsoft 365 when it covers
 * their address (see Microsoft365), else through the mailbox they connected
 * on their profile (see UserMailbox). Without either, it goes out through the
 * company mail server (config mail.default), still from the user's address;
 * that server's own account is the envelope sender (config
 * mail.mailers.smtp.return_path).
 */
class SendAsUser
{
    public const VIA_MICROSOFT = 'microsoft365';

    public const VIA_MAILBOX = 'mailbox';

    public const VIA_COMPANY = 'company';

    public function __construct(private Microsoft365 $microsoft) {}

    /** How this user's emails go out. */
    public function via(User $user): string
    {
        return match (true) {
            blank($user->email) => self::VIA_COMPANY,
            $this->microsoft->covers($user->email) => self::VIA_MICROSOFT,
            $user->mailAccount !== null => self::VIA_MAILBOX,
            default => self::VIA_COMPANY,
        };
    }

    /** The mailer that sends this user's emails, for Mail::mailer(). */
    public function mailer(User $user): string
    {
        return match ($this->via($user)) {
            self::VIA_MICROSOFT => $this->microsoft->mailer($user),
            self::VIA_MAILBOX => UserMailbox::mailer($user->mailAccount),
            default => (string) config('mail.default'),
        };
    }

    /**
     * Who this user's emails are from: the address they sign in with, however
     * the email goes out. Only a user with no valid address sends from the
     * company address (config mail.from.address), under their name.
     */
    public function from(User $user): Address
    {
        $address = strtolower(trim((string) $user->email));

        return new Address(
            filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : strtolower(trim((string) config('mail.from.address'))),
            $user->name,
        );
    }

    /** What went wrong sending as this user, in words for them. */
    public function describe(Throwable $exception, User $user): string
    {
        $mailbox = $user->mailAccount;

        return match ($this->via($user)) {
            self::VIA_MICROSOFT => Microsoft365::describe($exception, $this->from($user)->address),
            self::VIA_MAILBOX => "Your mailbox ({$mailbox->host}) did not send it. ".UserMailbox::describe($exception, $mailbox->host, $mailbox->port).' Check it on your profile.',
            default => self::companyServer() !== null
                ? 'The company mail server did not send it. '.UserMailbox::describe($exception, ...self::companyServer()).' Ask your administrator to check the MAIL_ settings.'
                : $exception->getMessage(),
        };
    }

    /** Where this user's emails go out, for the log. */
    public function server(User $user): array
    {
        return match ($this->via($user)) {
            self::VIA_MICROSOFT => ['via' => self::VIA_MICROSOFT, 'host' => config('mail.microsoft.host'), 'port' => config('mail.microsoft.port')],
            self::VIA_MAILBOX => ['via' => self::VIA_MAILBOX, 'host' => $user->mailAccount->host, 'port' => $user->mailAccount->port],
            default => [
                'via' => self::VIA_COMPANY,
                'mailer' => config('mail.default'),
                ...(($server = self::companyServer()) !== null ? ['host' => $server[0], 'port' => $server[1]] : []),
            ],
        };
    }

    /**
     * The company mail server's host and port, when the default mailer is SMTP.
     *
     * @return array{0: string, 1: int}|null
     */
    private static function companyServer(): ?array
    {
        $mailer = config('mail.mailers.'.config('mail.default'), []);

        return ($mailer['transport'] ?? null) === 'smtp'
            ? [(string) ($mailer['host'] ?? ''), (int) ($mailer['port'] ?? 0)]
            : null;
    }
}
