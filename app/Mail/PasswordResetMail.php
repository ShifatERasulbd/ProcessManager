<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The link to choose a new password, for "Forgot password". Laravel's
 * ResetPassword notification sends it (see AppServiceProvider), from the
 * company address. Its wording is the Super Admin's (see EmailTemplates).
 */
class PasswordResetMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::PASSWORD_RESET;

    public function __construct(
        public User $user,
        #[\SensitiveParameter] private string $token,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->emailText()->subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.standard',
            text: 'emails.standard-text',
            with: ['text' => $this->emailText(), 'buttonUrl' => $this->resetUrl()],
        );
    }

    /** The page where they choose a new password, as Laravel's own reset email links to it. */
    public function resetUrl(): string
    {
        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $this->user->getEmailForPasswordReset(),
        ], false));
    }

    protected function placeholders(): array
    {
        return [
            'user_name' => $this->user->name,
            'expire_minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
        ];
    }
}
