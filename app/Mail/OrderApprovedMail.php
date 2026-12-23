<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\Order;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the person who created an order that it has been approved. Its
 * wording is the Super Admin's (see EmailTemplates).
 */
class OrderApprovedMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::ORDER_APPROVED;

    public function __construct(
        public Order $order,
        public User $approvedBy,
    ) {}

    /** From the user who approved the order. */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->approvedBy),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order_approved',
            text: 'emails.order_approved-text',
            with: ['text' => $this->emailText(), 'ordersUrl' => url('/order')],
        );
    }

    protected function placeholders(): array
    {
        return [
            ...EmailTemplates::orderValues($this->order),
            'approved_by' => $this->approvedBy->name,
        ];
    }
}
