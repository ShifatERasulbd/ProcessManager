<?php

namespace App\Http\Controllers;

use App\Mail\OrderSupplierMail;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\OrderSupplierEmail;
use App\Services\EmailTemplates\EmailTemplates;
use App\Services\SupplierMail\SendAsUser;
use App\Services\SupplierMail\SupplierMailSender;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Emails an approved order to suppliers and any other addresses the user types. */
class OrderSupplierEmailController extends Controller
{
    /** Most mail servers refuse messages much over 25 MB; attachments grow about a third when encoded. */
    public const MAX_ATTACHMENT_BYTES = 15 * 1024 * 1024;

    private const MAX_RECIPIENTS = 50;

    /** Files uploaded with one email, besides the order's own files. Sizes are in kilobytes. */
    public const MAX_UPLOADS = 10;

    public const MAX_UPLOAD_KB = 10240;

    /** Kept in step with UPLOAD_EXTENSIONS in resources/js/components/supplierMail/composePane.jsx. */
    public const UPLOAD_EXTENSIONS = 'pdf,doc,docx,xls,xlsx,csv,ppt,pptx,txt,jpg,jpeg,png,gif,webp,heic,zip,rar,7z,ai,psd,dxf';

    /** Attachment columns sent with each style, as on the order itself. */
    private const ATTACHMENT_COLUMNS = 'attachments:id,order_id,type,original_name,mime_type,size,created_at';

    /**
     * The emails this order was sent in, newest first (the "Sent" folder),
     * with the address a new email goes out from and the addresses always
     * blind-copied, for the compose form to show. `styles` are the styles
     * saved with this order in one Create Order, this one included, that an
     * email can cover together. `starting_text` is the subject and message
     * a new email starts with, as the Super Admin wrote them, with their
     * {placeholders} for the compose form to fill in for the picked styles.
     */
    public function index(Request $request, Order $order, SendAsUser $sendAs, EmailTemplates $templates): JsonResponse
    {
        $emails = $order->supplierEmails()
            ->with('sender:id,name')
            ->latest()
            ->latest('id')
            ->get()
            ->map(fn (OrderSupplierEmail $email) => $this->present($email));

        // What the compose form shows: who a new email is from, how it goes out
        // (Microsoft 365, their connected mailbox, or the company mail server),
        // and who always gets a blind copy.
        $from = OrderSupplierMail::fromAddress($request->user());

        return response()->json([
            'emails' => $emails,
            'from' => [
                'name' => $from->name,
                'email' => $from->address,
                'via' => $sendAs->via($request->user()),
            ],
            'always_bcc' => SupplierMailSender::alwaysBcc(),
            'styles' => $this->styles($order),
            'starting_text' => $this->startingText($templates),
        ]);
    }

    /** The starting subject and message, with only {app_name} filled in: { subject, body }. */
    private function startingText(EmailTemplates $templates): array
    {
        $text = $templates->render(EmailTemplates::SUPPLIER_INQUIRY, []);

        return ['subject' => $text->subject, 'body' => $text->body];
    }

    /**
     * Sends the email from the signed-in user to the To addresses, copying the
     * Cc addresses and blind-copying the Bcc addresses plus the company
     * mailbox (config mail.supplier_emails.always_bcc). Normally that is one
     * email; with "separately" each To address gets its own email (copied the
     * same), so recipients do not see each other and one rejected address does
     * not stop the rest. Every email is saved, accepted or not. Responds with
     * the saved emails; 502 when the mail server accepted none.
     *
     * `order_ids` adds other styles of the same order (see index) to the
     * email: their files can be attached too. They must be approved as well.
     * The email is saved under this order.
     */
    public function store(Request $request, Order $order, SupplierMailSender $mailer): JsonResponse
    {
        if ($order->approval !== Order::APPROVAL_APPROVED) {
            return response()->json(['message' => 'Only approved orders can be sent to suppliers.'], 409);
        }

        $tidyList = fn ($value) => is_array($value)
            ? array_values(array_unique(array_map(fn ($email) => is_string($email) ? Str::lower(trim($email)) : $email, $value), SORT_REGULAR))
            : $value;

        $request->merge([
            'to' => $tidyList($request->input('to')),
            'cc' => $tidyList($request->input('cc')) ?? [],
            'bcc' => $tidyList($request->input('bcc')) ?? [],
            'subject' => is_string($request->input('subject')) ? Str::squish($request->input('subject')) : $request->input('subject'),
            'message' => is_string($request->input('message')) ? trim($request->input('message')) : $request->input('message'),
        ]);

        $validated = $request->validate(
            [
                'to' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
                'to.*' => ['required', 'string', 'email', 'max:255'],
                'cc' => ['array', 'max:'.self::MAX_RECIPIENTS],
                'cc.*' => ['required', 'string', 'email', 'max:255'],
                'bcc' => ['array', 'max:'.self::MAX_RECIPIENTS],
                'bcc.*' => ['required', 'string', 'email', 'max:255'],
                'separately' => ['sometimes', 'boolean'],
                'subject' => ['required', 'string', 'max:255'],
                'message' => ['required', 'string', 'max:10000'],
                'order_ids' => ['nullable', 'array', 'max:50'],
                'order_ids.*' => ['integer', 'distinct'],
                'attachment_ids' => ['nullable', 'array'],
                'attachment_ids.*' => ['integer', 'distinct'],
                'files' => ['nullable', 'array', 'max:'.self::MAX_UPLOADS],
                'files.*' => ['file', 'max:'.self::MAX_UPLOAD_KB, 'extensions:'.self::UPLOAD_EXTENSIONS],
            ],
            [
                'to.required' => 'Add at least one address to send to.',
                'to.min' => 'Add at least one address to send to.',
                'to.max' => 'Send to at most '.self::MAX_RECIPIENTS.' addresses at a time.',
                'to.*.email' => ':input is not a valid email address.',
                'cc.*.email' => ':input is not a valid email address.',
                'bcc.*.email' => ':input is not a valid email address.',
                'files.max' => 'Attach at most '.self::MAX_UPLOADS.' files of your own to one email.',
                'files.*.max' => 'Each attached file must be '.(self::MAX_UPLOAD_KB / 1024).' MB or smaller.',
                'files.*.extensions' => 'Attach PDF, Office, text, image, zip or design (AI, PSD, DXF) files only.',
                'files.*.uploaded' => 'A file failed to upload. Try attaching it again.',
            ],
            ['to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc', 'attachment_ids' => 'files', 'files.*' => 'file'],
        );

        $recipients = $mailer->labelled($validated['to']);
        // Each address gets one copy: To wins over Cc, and Cc over Bcc.
        $cc = array_values(array_diff($validated['cc'], $validated['to']));
        $bcc = array_values(array_diff(
            array_unique([...$validated['bcc'], ...SupplierMailSender::alwaysBcc()]),
            $validated['to'],
            $cc,
        ));
        $styles = $this->includedStyles($order, $validated['order_ids'] ?? []);
        $files = $this->files($styles, $validated['attachment_ids'] ?? []);
        $uploads = array_values($validated['files'] ?? []);
        $this->ensureFitsInOneEmail($files, $uploads);

        $groups = ($validated['separately'] ?? false)
            ? array_map(fn (array $recipient) => [$recipient], $recipients)
            : [$recipients];

        $sender = $request->user();
        $records = array_map(
            fn (array $to) => $mailer->send(
                $order, $to, $cc, $bcc, new OrderSupplierMail($order, $validated['subject'], $validated['message'], $sender, $files, $uploads)
            ),
            $groups,
        );

        $accepted = array_filter($records, fn (OrderSupplierEmail $record) => $record->status === OrderSupplierEmail::STATUS_SENT);

        // Logged on every style the email covered.
        if ($accepted !== []) {
            foreach ($styles as $style) {
                activity('Order')
                    ->performedOn($style)
                    ->causedBy($sender)
                    ->event('updated')
                    ->withProperties([
                        'subject' => $validated['subject'],
                        'to' => array_merge(...array_map(fn ($record) => array_column($record->recipients, 'email'), $accepted)),
                        'cc' => $cc,
                        'bcc' => $bcc,
                        'files' => $records[0]->attachments,
                        'styles' => $styles->pluck('style')->all(),
                        'sent_from_order_id' => $order->id,
                    ])
                    ->log('Order emailed to suppliers');
            }
        }

        $emails = array_map(fn (OrderSupplierEmail $record) => $this->present($record), $records);

        if ($accepted === []) {
            return response()->json([
                'message' => 'The email could not be sent. Check the mail settings and try again.',
                'emails' => $emails,
            ], 502);
        }

        return response()->json(['emails' => $emails]);
    }

    /**
     * The styles of this order's batch, this one first, with their files, for
     * the compose form: which styles one email can cover, and their details.
     */
    private function styles(Order $order): array
    {
        return Order::query()
            ->stylesOf($order)
            ->with(self::ATTACHMENT_COLUMNS)
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$order->id])
            ->orderBy('id')
            ->get()
            ->map(fn (Order $style) => [
                'id' => $style->id,
                'style' => $style->style,
                'item_name' => $style->item_name,
                'order_qty' => $style->order_qty,
                'color' => $style->color,
                'size' => $style->size,
                'composition' => $style->composition,
                'approval' => $style->approval,
                'attachments' => $style->attachments,
            ])
            ->all();
    }

    /**
     * This order and the other styles picked for the email, in the order
     * they were entered. Each must be a style of this order and approved.
     *
     * @return Collection<int, Order>
     */
    private function includedStyles(Order $order, array $otherIds): Collection
    {
        $ids = array_values(array_unique([$order->id, ...array_map('intval', $otherIds)]));
        $styles = Order::query()->stylesOf($order)->whereKey($ids)->orderBy('id')->get();

        if ($styles->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'order_ids' => 'One of the picked styles is not part of this order. Reload the page and try again.',
            ]);
        }

        $notApproved = $styles->reject(fn (Order $style) => $style->approval === Order::APPROVAL_APPROVED);

        if ($notApproved->isNotEmpty()) {
            throw ValidationException::withMessages([
                'order_ids' => 'Style '.$notApproved->pluck('style')->join(', ', ' and ')
                    .' is not approved yet, so it cannot be emailed to suppliers.',
            ]);
        }

        return $styles;
    }

    /** The picked files of the styles in the email. They must still be on them and in storage. */
    private function files(Collection $styles, array $ids): Collection
    {
        $files = OrderAttachment::query()->whereIn('order_id', $styles->modelKeys())->whereKey($ids)->get();

        if ($files->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'attachment_ids' => 'One of the picked files is no longer on this order. Reload the page and try again.',
            ]);
        }

        $missing = $files->reject(fn (OrderAttachment $file) => Storage::disk(OrderAttachment::DISK)->exists($file->path));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'attachment_ids' => 'These files are missing from storage: '.$missing->pluck('original_name')->join(', ').'.',
            ]);
        }

        return $files;
    }

    /**
     * The order files and uploaded files together must fit in one email.
     *
     * @param  array<int, UploadedFile>  $uploads
     */
    private function ensureFitsInOneEmail(Collection $files, array $uploads): void
    {
        $total = $files->sum('size') + array_sum(array_map(fn (UploadedFile $upload) => $upload->getSize(), $uploads));

        if ($total > self::MAX_ATTACHMENT_BYTES) {
            throw ValidationException::withMessages([
                'attachment_ids' => 'The attached files add up to '.round($total / 1048576, 1).' MB. One email can carry at most '
                    .(self::MAX_ATTACHMENT_BYTES / 1048576).' MB of files.',
            ]);
        }
    }

    private function present(OrderSupplierEmail $email): array
    {
        return $email->toMailArray();
    }
}
