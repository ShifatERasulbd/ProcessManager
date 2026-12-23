<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent from a user's own mailbox to themself, when they ask, to show that
 * emails to suppliers will now come from their address. Its wording is the
 * Super Admin's (see EmailTemplates).
 */
class MailboxConnectedMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::MAILBOX_CONNECTED;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->user),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.standard',
            text: 'emails.standard-text',
            with: ['text' => $this->emailText(), 'buttonUrl' => null],
        );
    }

    protected function placeholders(): array
    {
        return [
            'user_name' => $this->user->name,
            'address' => OrderSupplierMail::fromAddress($this->user)->address,
        ];
    }
}
