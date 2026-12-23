<?php

namespace App\Mail\Concerns;

use App\Services\EmailTemplates\EmailTemplates;
use App\Services\EmailTemplates\EmailText;

/**
 * For an email whose wording the Super Admin writes on the Email Templates
 * page: the class names its template (const TEMPLATE, one of
 * EmailTemplates' keys) and the values of its placeholders.
 */
trait UsesEmailTemplate
{
    private ?EmailText $emailText = null;

    /** The value of each of the template's placeholders for this email. */
    abstract protected function placeholders(): array;

    /** This email's wording: its template's text, filled in. */
    public function emailText(): EmailText
    {
        return $this->emailText ??= app(EmailTemplates::class)->render(static::TEMPLATE, $this->placeholders());
    }
}
