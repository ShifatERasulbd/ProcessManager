<?php

namespace App\Services\SupplierMail;

use App\Mail\OrderSupplierMail;
use App\Models\Order;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Models\Supplier;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends emails to suppliers (from an order's email page, or as an answer to
 * an Inbox email) and keeps each one, accepted by the mail server or not, for
 * the Sent folder. They go out from the sender's own mailbox, so they come
 * from their address, or through the company mail server when they have
 * none (see SendAsUser). When the server refuses, the email is saved as
 * failed with the reason; it is not retried another way.
 */
class SupplierMailSender
{
    public function __construct(private SendAsUser $sendAs) {}

    /**
     * Sends one email and saves it with what the mail server said.
     *
     * @param  array<int, array{email: string, name: ?string, supplier_id: ?int}>  $to  See labelled().
     * @param  array<int, string>  $cc
     * @param  array<int, string>  $bcc
     */
    public function send(?Order $order, array $to, array $cc, array $bcc, OrderSupplierMail $mail, ?OrderSupplierReply $answering = null): OrderSupplierEmail
    {
        $addresses = array_column($to, 'email');
        $sender = $mail->sender;
        $server = $this->sendAs->server($sender);

        $label = $order !== null ? "Order #{$order->id} email" : 'Email';
        $record = new OrderSupplierEmail([
            'order_id' => $order?->id,
            'in_reply_to_id' => $answering?->id,
            'from_address' => OrderSupplierMail::fromAddress($sender)->address,
            'recipients' => $to,
            'cc' => $cc,
            'bcc' => $bcc,
            'subject' => $mail->subjectLine,
            'message' => $mail->body,
            'attachments' => $mail->fileNames,
            'sent_by' => $sender->id,
            'internet_message_id' => $mail->messageId,
        ]);

        try {
            $message = Mail::mailer($this->sendAs->mailer($sender))
                ->to(array_map(fn (array $recipient) => new Address($recipient['email'], $recipient['name']), $to))
                ->cc($cc)
                ->bcc($bcc)
                ->send($mail);

            $record->fill(['status' => OrderSupplierEmail::STATUS_SENT, 'message_id' => $message?->getMessageId()]);
            Log::info("{$label} accepted by the mail server for ".implode(', ', $addresses).'.', [
                'order_id' => $order?->id,
                'in_reply_to_id' => $answering?->id,
                'from' => $record->from_address,
                'to' => $addresses,
                'cc' => $cc,
                'bcc' => $bcc,
                'message_id' => $message?->getMessageId(),
                ...$server,
            ]);
        } catch (Throwable $exception) {
            $error = $this->sendAs->describe($exception, $sender);
            $record->fill(['status' => OrderSupplierEmail::STATUS_FAILED, 'error' => Str::limit($error, 1000)]);
            Log::error("{$label} could not be sent to ".implode(', ', $addresses).": {$exception->getMessage()}", [
                'order_id' => $order?->id,
                'in_reply_to_id' => $answering?->id,
                'from' => $record->from_address,
                'to' => $addresses,
                'cc' => $cc,
                'bcc' => $bcc,
                'sent_by' => $sender->id,
                ...$server,
                'exception' => $exception,
            ]);
        }

        $record->save();

        return $record->setRelation('sender', $sender);
    }

    /**
     * The To addresses, each with the name and id of the supplier that has it,
     * when one does.
     *
     * @param  array<int, string>  $emails
     * @return array<int, array{email: string, name: ?string, supplier_id: ?int}>
     */
    public function labelled(array $emails): array
    {
        $suppliers = Supplier::query()
            ->whereIn('email', $emails)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->unique(fn (Supplier $supplier) => Str::lower($supplier->email))
            ->keyBy(fn (Supplier $supplier) => Str::lower($supplier->email));

        return array_map(fn (string $email) => [
            'email' => $email,
            'name' => $suppliers->get($email)?->name,
            'supplier_id' => $suppliers->get($email)?->id,
        ], $emails);
    }

    /**
     * The addresses every supplier email is blind-copied to, so the company
     * mailbox keeps a copy (config mail.supplier_emails.always_bcc).
     *
     * @return array<int, string>
     */
    public static function alwaysBcc(): array
    {
        return config('mail.supplier_emails.always_bcc', []);
    }
}
