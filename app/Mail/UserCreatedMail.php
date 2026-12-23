<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent to a new user when an admin creates their account, with the email and
 * password the admin entered. Send it straight away and never queue it, so
 * the password is not stored in the jobs table. It is from the admin who
 * created the account. Its wording is the Super Admin's (see EmailTemplates);
 * the password is never one of its placeholders.
 */
class UserCreatedMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::USER_CREATED;

    public function __construct(
        public User $user,
        // Kept out of stack traces, so a failed send cannot log the password.
        #[\SensitiveParameter] public string $password,
        public User $createdBy,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->createdBy),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.user-created',
            text: 'emails.user-created-text',
            with: ['text' => $this->emailText(), 'loginUrl' => route('login')],
        );
    }

    protected function placeholders(): array
    {
        return [
            'user_name' => $this->user->name,
            'user_email' => $this->user->email,
            'created_by' => $this->createdBy->name,
            'login_url' => route('login'),
        ];
    }
}
