<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use App\Support\Signatures;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the person who created an order that IE & Technical have authorized
 * its IE Technical report (SMV & CM), with the report and its signature.
 * Its wording is the Super Admin's (see EmailTemplates).
 */
class IeTechnicalAuthorizedMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::IE_AUTHORIZED;

    public function __construct(
        public Order $order,
        public IeTechnical $report,
        public User $authorizedBy,
    ) {}

    /** From the user who authorized the report. */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->authorizedBy),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.ie_technical_authorized',
            text: 'emails.ie_technical_authorized-text',
            with: [
                'text' => $this->emailText(),
                'orderUrl' => url("/order/{$this->order->id}"),
                'deadlineDays' => $this->report->ieDeadlineDays(),
                'variance' => self::describeVariance($this->report->ie_variance_days),
                'signature' => $this->signature(),
            ],
        );
    }

    protected function placeholders(): array
    {
        return [
            ...EmailTemplates::orderValues($this->order),
            'authorized_by' => $this->authorizedBy->name,
            'smv' => $this->report->smv ?? '—',
            'cm' => $this->report->cm !== null ? '$'.$this->report->cm : '—',
        ];
    }

    /** "1 day delay", "2 days advance", "On time", or "—" until SMV & CM are back. */
    public static function describeVariance(?int $days): string
    {
        if ($days === null) {
            return '—';
        }
        if ($days === 0) {
            return 'On time';
        }

        $count = abs($days);

        return $count.' '.($count === 1 ? 'day' : 'days').' '.($days > 0 ? 'delay' : 'advance');
    }

    /** The signature image to show in the email: { data, mime, name }, or null when unsigned. */
    private function signature(): ?array
    {
        $path = $this->report->signature_path;

        if (! Signatures::exists($path)) {
            return null;
        }

        return [
            'data' => Signatures::disk()->get($path),
            'mime' => Signatures::disk()->mimeType($path) ?: 'image/png',
            'name' => 'signature.'.pathinfo($path, PATHINFO_EXTENSION),
        ];
    }
}
