<?php

namespace App\Http\Controllers;

use App\Mail\OrderSupplierMail;
use App\Models\Order;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Services\SupplierMail\SupplierMailSender;
use App\Services\SupplierReplies\ReplyImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Email page: every email sent to suppliers from any order (Sent), and
 * everything that reached the company mailbox (Inbox), newest first, a page
 * at a time. The emails are the same ones each order's email-suppliers page
 * shows; here they are all in one place, each with the order it is about.
 */
class MailboxController extends Controller
{
    private const PER_PAGE = 50;

    private const MAX_RECIPIENTS = 50;

    /** How much of the email being answered is quoted under the answer. */
    private const QUOTE_CHARS = 8000;

    /**
     * Inbox emails: { emails, has_more, unread_count }. `filter` is "all" or
     * "unread"; `search` matches the sender, subject, text or order.
     */
    public function inbox(Request $request): JsonResponse
    {
        return response()->json($this->inboxPage($request));
    }

    /**
     * Reads new mail from the mailbox (at most every 30 seconds), then lists
     * the Inbox as `inbox` does, with `error` saying why the mailbox could not
     * be read, if it could not.
     */
    public function check(Request $request, ReplyImporter $importer): JsonResponse
    {
        $error = $importer->importIfDue();

        return response()->json([...$this->inboxPage($request), 'error' => $error]);
    }

    /**
     * Sent emails: { emails, has_more }. `filter` is "all", "mine" (sent by
     * the signed-in user) or "failed"; `search` matches the addresses,
     * subject, text or order.
     */
    public function sent(Request $request): JsonResponse
    {
        $validated = $this->validateList($request, ['all', 'mine', 'failed']);

        $query = OrderSupplierEmail::query()
            ->with(['sender:id,name', 'order:id,style,item_name'])
            ->withCount('replies');

        match ($validated['filter'] ?? 'all') {
            'mine' => $query->where('sent_by', $request->user()->id),
            'failed' => $query->where('status', OrderSupplierEmail::STATUS_FAILED),
            default => null,
        };

        if (filled($validated['search'] ?? null)) {
            $this->whereContains($query, $validated['search'], ['subject', 'message', 'from_address'], ['recipients', 'cc', 'bcc']);
        }

        $page = $query->latest()->latest('id')->simplePaginate(self::PER_PAGE, ['*'], 'page', $validated['page'] ?? 1);

        return response()->json([
            'emails' => $page->getCollection()->map(fn (OrderSupplierEmail $email) => $this->presentSent($email))->all(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    /** One sent email with the replies to it, newest first. */
    public function showSent(OrderSupplierEmail $supplierEmail): JsonResponse
    {
        $supplierEmail->load(['sender:id,name', 'order:id,style,item_name'])->loadCount('replies');

        $replies = $supplierEmail->replies()
            ->with('order:id,style,item_name')
            ->withExists('answers')
            ->latest('received_at')
            ->latest('id')
            ->get()
            ->map(fn (OrderSupplierReply $reply) => $this->presentReply($reply->setRelation('email', $supplierEmail)))
            ->all();

        return response()->json(['email' => $this->presentSent($supplierEmail), 'replies' => $replies]);
    }

    public function read(OrderSupplierReply $supplierReply): JsonResponse
    {
        if ($supplierReply->read_at === null) {
            $supplierReply->forceFill(['read_at' => now()])->save();
        }

        $supplierReply->load(['order:id,style,item_name', 'email:id,subject,created_at'])->loadExists('answers');

        return response()->json([
            'email' => $this->presentReply($supplierReply),
            'unread_count' => OrderSupplierReply::query()->whereNull('read_at')->count(),
        ]);
    }

    /**
     * Answers an Inbox email: from the signed-in user to the To and Cc
     * addresses (normally its sender), blind-copied to the company mailbox
     * like every supplier email, with the email quoted under the message.
     * Threading headers name the email, so mail programs keep the
     * conversation together and the next answer is matched to this one (and
     * to the order, when the email is about one). Saved for the Sent folder
     * whether the mail server accepts it or not: { email }, 502 when not.
     */
    public function reply(Request $request, OrderSupplierReply $supplierReply, SupplierMailSender $mailer): JsonResponse
    {
        $tidyList = fn ($value) => is_array($value)
            ? array_values(array_unique(array_map(fn ($email) => is_string($email) ? Str::lower(trim($email)) : $email, $value), SORT_REGULAR))
            : $value;

        $request->merge([
            'to' => $tidyList($request->input('to')),
            'cc' => $tidyList($request->input('cc')) ?? [],
            'subject' => is_string($request->input('subject')) ? Str::squish($request->input('subject')) : $request->input('subject'),
            'message' => is_string($request->input('message')) ? trim($request->input('message')) : $request->input('message'),
        ]);

        $validated = $request->validate(
            [
                'to' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
                'to.*' => ['required', 'string', 'email', 'max:255'],
                'cc' => ['array', 'max:'.self::MAX_RECIPIENTS],
                'cc.*' => ['required', 'string', 'email', 'max:255'],
                'subject' => ['required', 'string', 'max:255'],
                'message' => ['required', 'string', 'max:10000'],
                'files' => ['nullable', 'array', 'max:'.OrderSupplierEmailController::MAX_UPLOADS],
                'files.*' => ['file', 'max:'.OrderSupplierEmailController::MAX_UPLOAD_KB, 'extensions:'.OrderSupplierEmailController::UPLOAD_EXTENSIONS],
            ],
            [
                'to.required' => 'Add at least one address to send to.',
                'to.min' => 'Add at least one address to send to.',
                'to.*.email' => ':input is not a valid email address.',
                'cc.*.email' => ':input is not a valid email address.',
                'files.max' => 'Attach at most '.OrderSupplierEmailController::MAX_UPLOADS.' files to one email.',
                'files.*.max' => 'Each attached file must be '.(OrderSupplierEmailController::MAX_UPLOAD_KB / 1024).' MB or smaller.',
                'files.*.extensions' => 'Attach PDF, Office, text, image, zip or design (AI, PSD, DXF) files only.',
                'files.*.uploaded' => 'A file failed to upload. Try attaching it again.',
            ],
            ['to' => 'To', 'cc' => 'Cc', 'files.*' => 'file'],
        );

        $uploads = array_values($validated['files'] ?? []);
        $total = array_sum(array_map(fn (UploadedFile $upload) => $upload->getSize(), $uploads));
        if ($total > OrderSupplierEmailController::MAX_ATTACHMENT_BYTES) {
            throw ValidationException::withMessages([
                'files' => 'The attached files add up to '.round($total / 1048576, 1).' MB. One email can carry at most '
                    .(OrderSupplierEmailController::MAX_ATTACHMENT_BYTES / 1048576).' MB of files.',
            ]);
        }

        // Each address gets one copy: To wins over Cc, and Cc over the company mailbox's Bcc.
        $cc = array_values(array_diff($validated['cc'], $validated['to']));
        $bcc = array_values(array_diff(SupplierMailSender::alwaysBcc(), $validated['to'], $cc));

        $order = $supplierReply->order;
        $user = $request->user();
        $mail = (new OrderSupplierMail(
            $order,
            $validated['subject'],
            $validated['message']."\n\n".$this->quote($supplierReply),
            $user,
            new Collection,
            $uploads,
        ))->answering($supplierReply);

        $record = $mailer->send($order, $mailer->labelled($validated['to']), $cc, $bcc, $mail, $supplierReply);

        if ($record->status === OrderSupplierEmail::STATUS_SENT) {
            $activity = activity($order !== null ? 'Order' : 'Mail')->causedBy($user)->withProperties([
                'subject' => $record->subject,
                'to' => array_column($record->recipients, 'email'),
                'cc' => $cc,
                'in_reply_to' => $supplierReply->id,
                'files' => $record->attachments,
            ]);
            if ($order !== null) {
                $activity->performedOn($order)->event('updated');
            }
            $activity->log('Replied to an email from '.$supplierReply->from_address);
        }

        $email = $this->presentSent($record->load(['order:id,style,item_name'])->loadCount('replies'));

        if ($record->status !== OrderSupplierEmail::STATUS_SENT) {
            return response()->json(['message' => 'The email could not be sent. Check the mail settings and try again.', 'email' => $email], 502);
        }

        return response()->json(['email' => $email]);
    }

    /** The email being answered, quoted the way mail programs do. */
    private function quote(OrderSupplierReply $reply): string
    {
        $who = $reply->from_name ? "{$reply->from_name} <{$reply->from_address}>" : $reply->from_address;
        $intro = $reply->received_at ? 'On '.$reply->received_at->format('D, j M Y').", {$who} wrote:" : "{$who} wrote:";

        $lines = preg_split('/\r\n|\r|\n/', Str::limit(trim((string) $reply->body), self::QUOTE_CHARS, "\n…")) ?: [];

        return $intro."\n".implode("\n", array_map(fn (string $line) => $line === '' ? '>' : "> {$line}", $lines));
    }

    /** A file that came with an Inbox email, always downloaded. */
    public function attachment(OrderSupplierReply $supplierReply, int $index): StreamedResponse
    {
        return $supplierReply->downloadAttachment($index);
    }

    private function inboxPage(Request $request): array
    {
        $validated = $this->validateList($request, ['all', 'unread']);

        $query = OrderSupplierReply::query()
            ->with(['order:id,style,item_name', 'email:id,subject,created_at'])
            ->withExists('answers');

        if (($validated['filter'] ?? 'all') === 'unread') {
            $query->whereNull('read_at');
        }

        if (filled($validated['search'] ?? null)) {
            $this->whereContains($query, $validated['search'], ['subject', 'body', 'from_address', 'from_name']);
        }

        $page = $query->latest('received_at')->latest('id')->simplePaginate(self::PER_PAGE, ['*'], 'page', $validated['page'] ?? 1);

        return [
            'emails' => $page->getCollection()->map(fn (OrderSupplierReply $reply) => $this->presentReply($reply))->all(),
            'has_more' => $page->hasMorePages(),
            'unread_count' => OrderSupplierReply::query()->whereNull('read_at')->count(),
        ];
    }

    /** @param  array<int, string>  $filters */
    private function validateList(Request $request, array $filters): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'filter' => ['nullable', 'string', 'in:'.implode(',', $filters)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /**
     * Keeps rows where any of the columns, or the order's style or item name,
     * contains the search text. JSON columns are compared as lowercase text.
     * "!" escapes LIKE's wildcards, the same in MySQL and SQLite.
     *
     * @param  array<int, string>  $columns
     * @param  array<int, string>  $jsonColumns
     */
    private function whereContains(Builder $query, string $search, array $columns, array $jsonColumns = []): void
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Str::lower(trim($search))).'%';

        $query->where(function (Builder $where) use ($like, $columns, $jsonColumns) {
            foreach ($columns as $column) {
                $where->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$like]);
            }

            foreach ($jsonColumns as $column) {
                $where->orWhereRaw("LOWER(CAST({$column} AS CHAR)) LIKE ? ESCAPE '!'", [$like]);
            }

            $where->orWhereHas('order', fn (Builder $order) => $order
                ->whereRaw("LOWER(style) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(item_name) LIKE ? ESCAPE '!'", [$like]));
        });
    }

    private function presentSent(OrderSupplierEmail $email): array
    {
        return [
            ...$email->toMailArray(),
            'order' => self::orderLabel($email->order),
            'reply_count' => (int) ($email->replies_count ?? 0),
        ];
    }

    private function presentReply(OrderSupplierReply $reply): array
    {
        $answers = $reply->relationLoaded('email') ? $reply->email : null;

        return [
            ...$reply->toMailArray(),
            'order' => self::orderLabel($reply->order),
            'in_reply_to' => $answers?->only(['id', 'subject', 'created_at']),
            // Whether someone has answered it from the Email page.
            'answered' => (bool) ($reply->answers_exists ?? false),
        ];
    }

    private static function orderLabel(?Order $order): ?array
    {
        return $order?->only(['id', 'style', 'item_name']);
    }
}
