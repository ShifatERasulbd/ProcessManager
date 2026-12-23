<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\Order;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use App\Support\OrderApprovalDetails;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Asks a superior to approve an order, at the end of the process: IE &
 * Technical, CAD and the sample department have all finished their part and
 * the merchandiser has completed its sourcing (see OrderApprovalRequest).
 * `requestedBy` is the user who finished the last part. It carries
 * everything about the order (OrderApprovalDetails), so the superior can
 * decide from the email; its wording is the Super Admin's (see EmailTemplates).
 */
class OrderApprovalMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::ORDER_APPROVAL;

    public function __construct(
        public Order $order,
        public User $requestedBy,
    ) {}

    /** From the user who finished the last part. */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->requestedBy),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.approval_notification',
            text: 'emails.approval_notification-text',
            with: [
                'text' => $this->emailText(),
                'details' => OrderApprovalDetails::for($this->order),
                // The order's details page, with the Approve button.
                'approvalUrl' => url("/order/{$this->order->id}"),
            ],
        );
    }

    protected function placeholders(): array
    {
        return [
            ...EmailTemplates::orderValues($this->order),
            'submitted_by' => $this->requestedBy->name,
        ];
    }
}
