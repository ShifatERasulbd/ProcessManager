<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\CadEntry;
use App\Models\Order;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the merchant who created an order, and the IE who authorized it,
 * that CAD has given its fabric consumption. Its wording is the Super
 * Admin's (see EmailTemplates).
 */
class CadEntryAddedMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::CAD_ENTRY_ADDED;

    public const ROLE_MERCHANT = 'merchant';

    public const ROLE_IE = 'ie';

    /**
     * @param  list<string>  $roles  Why `$recipient` gets it: ROLE_MERCHANT, ROLE_IE or both.
     */
    public function __construct(
        public Order $order,
        public CadEntry $entry,
        public User $enteredBy,
        public User $recipient,
        public array $roles,
    ) {}

    /** From the CAD user who entered it. */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: OrderSupplierMail::fromAddress($this->enteredBy),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.cad_entry_added',
            text: 'emails.cad_entry_added-text',
            with: [
                'text' => $this->emailText(),
                'orderUrl' => url("/order/{$this->order->id}"),
                'reason' => $this->reason(),
                'values' => $this->values(),
            ],
        );
    }

    protected function placeholders(): array
    {
        return [
            ...EmailTemplates::orderValues($this->order),
            'recipient_name' => $this->recipient->name,
            'entered_by' => $this->enteredBy->name,
            'which_order' => $this->reason(),
            'fabric_consumption' => $this->values()['Fabric Consumption'],
        ];
    }

    /** The order the recipient is told about, as their part in it. */
    private function reason(): string
    {
        $merchant = in_array(self::ROLE_MERCHANT, $this->roles, true);
        $ie = in_array(self::ROLE_IE, $this->roles, true);

        return match (true) {
            $merchant && $ie => 'the order you created and authorized at IE',
            $ie => 'the order you authorized at IE',
            default => 'the order you created',
        };
    }

    /** What CAD gave, label => value, as on the CAD sheet. */
    private function values(): array
    {
        return [
            'Fabric Consumption' => CadEntry::formatConsumption($this->entry->fabric_consumption, $this->entry->fabric_consumption_unit),
        ];
    }
}
