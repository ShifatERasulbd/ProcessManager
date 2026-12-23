<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\OrderSupplierReply;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use App\Services\SupplierMail\SendAsUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address as MimeAddress;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * An approved order sent to suppliers: the subject and message the sender
 * wrote, with the order files they picked and any files they uploaded.
 * It is from the user who sent it, by their own address, through their own
 * mailbox or else the company mail server (see SendAsUser). Replies go to them,
 * and also to the Inbox mailbox when one is set up (config mail.supplier_emails.inbox),
 * where they are read into the email page's Inbox (ReplyImporter matches
 * them to this email by its Message-ID). An answer to an Inbox email (see
 * answering()) may be about no order. The line under the message is the
 * Super Admin's (EmailTemplates::SUPPLIER_FOOTER).
 */
class OrderSupplierMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::SUPPLIER_FOOTER;

    /** The attached files' names, listed under the message. */
    public array $fileNames;

    /** The Message-ID header it goes out with (without <>), saved to match replies. */
    public string $messageId;

    /** When it answers an Inbox email: that email's Message-ID, and the conversation's. */
    public ?string $inReplyTo = null;

    /** @var list<string> */
    public array $references = [];

    /**
     * @param  Collection<int, OrderAttachment>  $files  Order files.
     * @param  array<int, UploadedFile>  $uploads  Files uploaded with this email only.
     */
    public function __construct(
        public ?Order $order,
        public string $subjectLine,
        public string $body,
        public User $sender,
        public Collection $files,
        public array $uploads = [],
    ) {
        $this->fileNames = [
            ...$files->pluck('original_name')->all(),
            ...array_map(fn (UploadedFile $upload) => $upload->getClientOriginalName(), $uploads),
        ];

        // Its Message-ID names the sender's domain, whose mail server sends it.
        $domain = Str::after(self::fromAddress($sender)->address, '@') ?: 'localhost';
        $this->messageId = strtolower(Str::uuid().'@'.$domain);
    }

    /**
     * From the user who sent it, and nobody else: no other address is named
     * as a "Sender" (shown as "on behalf of") or envelope sender
     * (Return-Path), so bounces go back to them too.
     */
    public function envelope(): Envelope
    {
        $from = self::fromAddress($this->sender);

        return new Envelope(
            from: $from,
            replyTo: self::replyAddresses($from),
            subject: $this->subjectLine,
            using: [function (Email $message) {
                $message->getHeaders()->remove('Message-ID');
                $message->getHeaders()->addIdHeader('Message-ID', $this->messageId);

                if ($this->inReplyTo !== null) {
                    $message->getHeaders()->addIdHeader('In-Reply-To', $this->inReplyTo);
                    $message->getHeaders()->addIdHeader('References', $this->references);
                }
            }],
        );
    }

    /**
     * Makes it an answer to an Inbox email: In-Reply-To and References name
     * that email (and the supplier email it answered), so mail programs show
     * them as one conversation and the answer to this is matched to it.
     */
    public function answering(OrderSupplierReply $reply): static
    {
        // Ids made up for mail that had none, or that are not valid, cannot be named.
        $ids = array_values(array_filter(
            array_unique([$reply->email?->internet_message_id, $reply->internet_message_id]),
            fn (?string $id) => filled($id) && ! str_starts_with($id, 'no-id-') && self::isValidId($id),
        ));

        $this->inReplyTo = in_array($reply->internet_message_id, $ids, true) ? $reply->internet_message_id : null;
        $this->references = $this->inReplyTo !== null ? $ids : [];

        return $this;
    }

    private static function isValidId(string $id): bool
    {
        try {
            new MimeAddress($id);

            return true;
        } catch (RfcComplianceException) {
            return false;
        }
    }

    /**
     * Replies go to the sender, and to the mailbox the Inbox is read from when
     * one is set up. A supplier pressing Reply then sees both addresses.
     *
     * @return list<Address>
     */
    private static function replyAddresses(Address $from): array
    {
        $inbox = self::inboxAddress();

        if ($inbox === null || strcasecmp($inbox, $from->address) === 0) {
            return [];
        }

        return [$from, new Address($inbox)];
    }

    /** The mailbox replies are read from into the Inbox, if one is set up. */
    public static function inboxAddress(): ?string
    {
        $inbox = config('mail.supplier_emails.inbox', []);
        $address = strtolower(trim((string) ($inbox['username'] ?? '')));

        return filled($inbox['host'] ?? null) && filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }

    /** Who an email is from: the user who sends it, by the address they sign in with (see SendAsUser::from()). */
    public static function fromAddress(User $sender): Address
    {
        return app(SendAsUser::class)->from($sender);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order_supplier',
            text: 'emails.order_supplier-text',
            with: ['text' => $this->emailText()],
        );
    }

    protected function placeholders(): array
    {
        $email = trim((string) $this->sender->email);

        return [
            'sender' => $this->sender->name.($email !== '' ? " ({$email})" : ''),
            'sender_name' => $this->sender->name,
            'sender_email' => $email,
        ];
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [
            ...$this->files->map(fn (OrderAttachment $file) => Attachment::fromStorageDisk(OrderAttachment::DISK, $file->path)
                ->as($file->original_name)
                ->withMime($file->mime_type))
                ->all(),
            ...array_map(fn (UploadedFile $upload) => Attachment::fromPath($upload->getRealPath())
                ->as($upload->getClientOriginalName())
                ->withMime($upload->getMimeType() ?: 'application/octet-stream'), $this->uploads),
        ];
    }
}
