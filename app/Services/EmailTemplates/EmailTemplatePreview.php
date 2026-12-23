<?php

namespace App\Services\EmailTemplates;

use App\Mail\CadEntryAddedMail;
use App\Mail\IeTechnicalAuthorizedMail;
use App\Mail\MailboxConnectedMail;
use App\Mail\OrderApprovalMail;
use App\Mail\OrderApprovedMail;
use App\Mail\OrderSupplierMail;
use App\Mail\PasswordResetMail;
use App\Mail\SampleSubmittedMail;
use App\Mail\SourcingReminderMail;
use App\Mail\UserCreatedMail;
use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Sample;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;

/**
 * The Email Templates page's preview: an email drawn with the text being
 * written, for a made-up order and people. Nothing is saved or sent.
 */
class EmailTemplatePreview
{
    public function __construct(private readonly EmailTemplates $templates) {}

    /**
     * The email as it would look with $text in place of the template's
     * saved text: { subject, html }. `$viewer` (the Super Admin) is the
     * sender where an email is from whoever acts.
     */
    public function render(string $key, array $text, User $viewer): array
    {
        if ($key === EmailTemplates::SUPPLIER_INQUIRY) {
            // The starting text is the email's own subject and message: shown under the saved footer.
            $starting = $this->templates->render($key, $this->inquiryValues($viewer), $text);
            $mail = new OrderSupplierMail($this->order(), $starting->subject, $starting->body, $viewer, new Collection);

            return $this->draw($mail);
        }

        return $this->templates->previewing($key, $text, fn () => $this->draw($this->mailable($key, $viewer)));
    }

    /** @return array{subject: string, html: string} */
    private function draw(Mailable $mail): array
    {
        $html = $mail->render();

        return ['subject' => (string) $mail->envelope()->subject, 'html' => $html];
    }

    private function mailable(string $key, User $viewer): Mailable
    {
        $order = $this->order();
        $merchandiser = $order->creator;

        return match ($key) {
            EmailTemplates::IE_AUTHORIZED => new IeTechnicalAuthorizedMail($order, $this->report(), $this->person('Nusrat Jahan', 'nusrat')),
            EmailTemplates::CAD_ENTRY_ADDED => new CadEntryAddedMail($order, $order->cadEntry, $this->person('Kamal Hossain', 'kamal'), $merchandiser, [CadEntryAddedMail::ROLE_MERCHANT]),
            EmailTemplates::SAMPLE_SUBMITTED => new SampleSubmittedMail($order, $this->sample($order), $this->person('Sadia Akter', 'sadia'), $merchandiser),
            EmailTemplates::ORDER_APPROVAL => new OrderApprovalMail($this->completeOrder(), $merchandiser),
            EmailTemplates::ORDER_APPROVED => new OrderApprovedMail($order, $viewer),
            EmailTemplates::SOURCING_REMINDER => new SourcingReminderMail($merchandiser, collect([$order, $this->order(1025, '161', ['fabric_mill_id' => 3, 'fabric_price' => 2.35, 'down_supplier_id' => 5])]), $viewer),
            EmailTemplates::SUPPLIER_FOOTER => new OrderSupplierMail(
                $order,
                'Fabric inquiry: Style 160 - Padded Jacket',
                "Dear Sir/Madam,\n\nPlease send us your best price and lead time for the following order:\n\nStyle: 160\nItem: Padded Jacket\nQuantity: 2,400 pcs\n\nBest regards,\n{$viewer->name}",
                $viewer,
                new Collection,
            ),
            EmailTemplates::USER_CREATED => new UserCreatedMail($this->person('Tania Rahman', 'tania'), 'k7#Pq92x', $viewer),
            EmailTemplates::PASSWORD_RESET => new PasswordResetMail($merchandiser, 'preview'),
            EmailTemplates::MAILBOX_CONNECTED => new MailboxConnectedMail($viewer),
        };
    }

    /** The placeholders of a new email to suppliers, for two made-up styles with files. */
    private function inquiryValues(User $viewer): array
    {
        return [
            'styles' => 'Style 160, 161 - Padded Jacket',
            'style_details' => "Style: 160\nItem: Padded Jacket\nQuantity: 2,400 pcs\nComposition: 100% Nylon\n\nStyle: 161\nItem: Padded Jacket\nQuantity: 1,800 pcs\nComposition: 100% Polyester",
            'order_or_styles' => 'styles',
            'attachments_note' => 'The files of these styles are attached for your reference.',
            'sender_name' => $viewer->name,
        ];
    }

    /** A made-up order, with its customer, buying office, merchandiser and CAD entry; never saved. */
    private function order(int $id = 1024, string $style = '160', array $sourcing = []): Order
    {
        $order = (new Order)->forceFill([
            'id' => $id,
            'style' => $style,
            'item_name' => 'Padded Jacket',
            'order_qty' => $style === '160' ? 2400 : 1800,
            'inquiry_date' => Carbon::today()->subDays(12),
            'fabric_price' => 2.35,
            'down_price' => 4.1,
            ...$sourcing,
        ]);

        $order->setRelation('customer', (new Customer)->forceFill(['name' => 'Northwind Outdoor']));
        $order->setRelation('buyingOffice', (new BuyingOffice)->forceFill(['name' => 'Canary Sourcing']));
        $order->setRelation('creator', $this->person('Rahim Uddin', 'rahim'));
        $order->setRelation('cadEntry', (new CadEntry)->forceFill([
            'fabric_consumption' => 1.85,
            'fabric_consumption_unit' => 'yds',
            'completed_at' => Carbon::today()->subDays(3),
            'created_at' => Carbon::today()->subDays(3),
        ]));

        return $order;
    }

    /**
     * The made-up order at the end of its process, for the approval request:
     * every department done and its sourcing complete, with all it shows.
     */
    private function completeOrder(): Order
    {
        $order = $this->order(sourcing: [
            'composition' => '100% Nylon shell, 90/10 duck down fill',
            'item_received' => ['Image', 'Techpack'],
            'costing_requested_date' => Carbon::today()->addDays(6),
            'fabric_mill_id' => 3,
            'down_supplier_id' => 5,
            'zipper_supplier_id' => 6,
            'zipper_price' => 0.35,
            'fob_price' => 18.75,
            'freight_cost' => 1.2,
            'duty_cost' => 0.85,
            'other_costs' => [['label' => 'Testing', 'amount' => '0.3000'], ['label' => 'Inspection', 'amount' => '0.1500']],
            'created_at' => Carbon::today()->subDays(10),
        ]);

        $order->setRelation('fabricMill', (new FabricMill)->forceFill(['name' => 'Blue River Textiles']));
        $order->setRelation('downSupplier', (new Supplier)->forceFill(['name' => 'Allied Feather & Down']));
        $order->setRelation('zipperSupplier', (new Supplier)->forceFill(['name' => 'YKK Bangladesh']));
        $order->setRelation('attachments', new Collection([
            (new OrderAttachment)->forceFill(['type' => 'Image', 'original_name' => 'style-160-front.jpg']),
            (new OrderAttachment)->forceFill(['type' => 'Techpack', 'original_name' => 'style-160-techpack.pdf']),
        ]));
        $order->setRelation('ieTechnical', $this->report()->setRelation('authorizer', $this->person('Nusrat Jahan', 'nusrat')));
        $order->cadEntry->setRelation('creator', $this->person('Kamal Hossain', 'kamal'));
        // CAD signed its consumption the day it gave it.
        $order->cadEntry->forceFill(['signed_at' => Carbon::today()->subDays(3)])
            ->setRelation('signer', $this->person('Kamal Hossain', 'kamal'));
        $order->setRelation('sample', $this->sample($order)
            ->forceFill(['submission_date' => Carbon::today()->subDays(7)])
            ->setRelation('creator', $this->person('Sadia Akter', 'sadia')));

        return $order;
    }

    private function report(): IeTechnical
    {
        return (new IeTechnical)->forceFill([
            'smv' => '18.50',
            'cm' => '1.45',
            'ie_request_date' => Carbon::today()->subDays(10),
            'ie_receive_date' => Carbon::today()->subDays(8),
            'authorized_on' => Carbon::today()->subDays(7),
        ]);
    }

    private function sample(Order $order): Sample
    {
        $sample = (new Sample)->forceFill([
            'dev_sample_qty' => 15,
            'submission_date' => Carbon::today(),
        ]);

        return $sample->setRelation('order', $order);
    }

    private function person(string $name, string $mailbox): User
    {
        return (new User)->forceFill(['name' => $name, 'email' => "{$mailbox}@example.com"]);
    }
}
