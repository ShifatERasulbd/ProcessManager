<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\Order;
use App\Models\Sample;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Tells the merchant who created an order that the sample department has
 * submitted its dev sample: how many pieces, when it was requested and
 * submitted, and the delay or advance against the sample deadline. Its
 * wording is the Super Admin's (see EmailTemplates).
 */
class SampleSubmittedMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::SAMPLE_SUBMITTED;

    public const ROLE_MERCHANT = 'merchant';

    public function __construct(
        public Order $order,
        public Sample $sample,
        public User $submittedBy,
        public User $recipient,
    ) {}

    /** From the sample user who submitted it. */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->submittedBy),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.sample_submitted',
            text: 'emails.sample_submitted-text',
            with: [
                'text' => $this->emailText(),
                'orderUrl' => url("/order/{$this->order->id}"),
                'values' => $this->values(),
            ],
        );
    }

    protected function placeholders(): array
    {
        return [
            ...EmailTemplates::orderValues($this->order),
            'recipient_name' => $this->recipient->name,
            'submitted_by' => $this->submittedBy->name,
            'sample_qty' => $this->values()['Dev Sample Requirement'],
        ];
    }

    /** What was submitted, label => value, as on the sample sheet. */
    private function values(): array
    {
        $requested = $this->sample->requestedDate();
        $qty = (int) $this->sample->dev_sample_qty;

        return array_filter([
            'Dev Sample Requirement' => $qty.' '.($qty === 1 ? 'pc' : 'pcs'),
            'Submission Requested' => self::date($requested),
            'Sample Submitted' => self::date($this->sample->submission_date),
            'Delay or Advance' => $this->variance(),
        ], fn ($value) => filled($value));
    }

    /** "2 days delay", "1 day advance" or "On time", against the deadline; null without a request. */
    private function variance(): ?string
    {
        $days = $this->sample->variance_days;
        if ($days === null) {
            return null;
        }

        $count = abs($days);
        $label = match (true) {
            $days > 0 => "{$count} day".($count > 1 ? 's' : '').' delay',
            $days < 0 => "{$count} day".($count > 1 ? 's' : '').' advance',
            default => 'On time',
        };

        return $label.' ('.Sample::deadlineDays().'-day deadline)';
    }

    private static function date(Carbon|string|null $date): ?string
    {
        return $date ? Carbon::parse($date)->format('M d, Y') : null;
    }
}
