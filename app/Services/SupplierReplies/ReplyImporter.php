<?php

namespace App\Services\SupplierReplies;

use App\Models\OrderAttachment;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Saves every email that reaches the company mailbox, for the Inbox of the
 * email-suppliers page. Replies to supplier emails are saved with the order
 * and email they answer; the rest have no order and show under "Other".
 *
 * A message is a reply when its In-Reply-To or References header names a
 * supplier email's Message-ID (or an earlier saved reply's, for replies to
 * replies). When a mail program drops those headers, a "Re:" subject from an
 * address the email went to still counts.
 *
 * The mailbox also holds a Bcc copy of each supplier email: those are not
 * saved, but an email sent before Message-IDs were kept learns its own from
 * its copy, so replies to it can be matched.
 */
class ReplyImporter
{
    /** How far the mailbox has been read (see Mailbox::newMessages). */
    public const CURSOR_KEY = 'supplier-replies:inbox-cursor';

    /** Pages may make the server read the mailbox at most this often (see importIfDue). */
    public const CHECK_EVERY_SECONDS = 30;

    /** Messages looked at per run; the next run carries on. */
    public const BATCH = 200;

    /** The first read goes back this far when no supplier email has been sent yet. */
    public const FIRST_READ_DAYS = 7;

    /** An email sent before Message-IDs were kept, and its Bcc copy, are this close in time. */
    public const COPY_WINDOW_MINUTES = 10;

    /** A message that fails this often is skipped, so it cannot hold up the rest. */
    public const MAX_TRIES = 3;

    public const MAX_ATTACHMENTS = 20;

    public const MAX_ATTACHMENT_BYTES = 25 * 1024 * 1024;

    /** Inline images smaller than this are logos and icons from signatures. */
    public const MIN_INLINE_IMAGE_BYTES = 20 * 1024;

    public const MAX_BODY_CHARS = 200_000;

    /** "Re:", "RE[2]:", "AW:", "回复:" and the like. */
    private const REPLY_PREFIX = '/^\s*(?:(?:re|aw|sv|antw|rv|res|vs|ref)\s*(?:\[\d+\])?|回复|答复|回覆)\s*[:：]/iu';

    public function __construct(private readonly Mailbox $mailbox) {}

    public function isConfigured(): bool
    {
        return $this->mailbox->isConfigured();
    }

    /**
     * Reads new mail because a page asked, unless a page did so in the last
     * CHECK_EVERY_SECONDS. Returns why the mailbox could not be read, or null.
     */
    public function importIfDue(): ?string
    {
        if (! $this->isConfigured()) {
            return 'No mailbox is set up to read replies from.';
        }

        if (! Cache::add('supplier-replies:checked', true, self::CHECK_EVERY_SECONDS)) {
            return null;
        }

        try {
            $this->import();
        } catch (Throwable $exception) {
            Log::warning("Could not read supplier replies from the mailbox: {$exception->getMessage()}", [
                'exception' => $exception::class,
            ]);

            return 'Could not check the mailbox for new replies: '.Str::limit($exception->getMessage(), 200);
        }

        return null;
    }

    /**
     * Saves the emails that arrived since the last run.
     *
     * @return int|null How many were saved, or null when another run is busy.
     *
     * @throws Throwable When the mailbox cannot be read.
     */
    public function import(): ?int
    {
        $lock = Cache::lock('supplier-replies:import', 300);
        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->run();
        } finally {
            $this->mailbox->close();
            $lock->release();
        }
    }

    private function run(): int
    {
        // The first read starts the day before the first supplier email.
        $firstSent = OrderSupplierEmail::query()->min('created_at');
        $since = $firstSent !== null ? Carbon::parse($firstSent)->subDay() : now()->subDays(self::FIRST_READ_DAYS);

        $batch = $this->mailbox->newMessages(Cache::get(self::CURSOR_KEY), $since, self::BATCH);

        $saved = 0;
        $progress = null;

        foreach ($batch['messages'] as $headers) {
            $isNew = ! $this->isCopyOfSentEmail($headers)
                && ! OrderSupplierReply::query()->where('internet_message_id', self::messageKey($headers))->exists();

            if ($isNew) {
                try {
                    $saved += $this->save($this->mailbox->fetch($headers->uid), $this->answers($headers)) ? 1 : 0;
                } catch (Throwable $exception) {
                    $tries = $this->countTry($batch['cursor']['uidvalidity'], $headers->uid);

                    if ($tries < self::MAX_TRIES) {
                        // Try again next run, from this message on.
                        if ($progress !== null) {
                            Cache::forever(self::CURSOR_KEY, $progress);
                        }
                        throw $exception;
                    }

                    Log::error('Gave up saving an email from the supplier mailbox.', [
                        'uid' => $headers->uid,
                        'message_id' => $headers->messageId,
                        'from' => $headers->fromAddress,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            $progress = ['uidvalidity' => $batch['cursor']['uidvalidity'], 'uid' => $headers->uid];
        }

        Cache::forever(self::CURSOR_KEY, $batch['cursor']);

        return $saved;
    }

    /**
     * Whether the message is the mailbox's Bcc copy of a supplier email. An
     * email sent before Message-IDs were kept is recognised by its sender,
     * subject and time, and takes the copy's Message-ID.
     */
    private function isCopyOfSentEmail(IncomingMail $mail): bool
    {
        $key = self::messageKey($mail);

        if (OrderSupplierEmail::query()->where('internet_message_id', $key)->exists()) {
            return true;
        }

        if ($mail->messageId === null || $mail->date === null || $mail->fromAddress === '') {
            return false;
        }

        $sentAt = Carbon::instance($mail->date)->setTimezone(config('app.timezone'));
        $email = OrderSupplierEmail::query()
            ->whereNull('internet_message_id')
            ->where('from_address', $mail->fromAddress)
            ->whereRaw('LOWER(subject) = ?', [mb_strtolower(Str::squish($mail->subject))])
            ->whereBetween('created_at', [
                $sentAt->copy()->subMinutes(self::COPY_WINDOW_MINUTES),
                $sentAt->copy()->addMinutes(self::COPY_WINDOW_MINUTES),
            ])
            ->oldest('id')
            ->first();

        if ($email === null) {
            return false;
        }

        $email->update(['internet_message_id' => $key]);

        return true;
    }

    /** The supplier email a message answers, if any. */
    private function answers(IncomingMail $mail): ?OrderSupplierEmail
    {
        if ($mail->references !== []) {
            $email = OrderSupplierEmail::query()->whereIn('internet_message_id', $mail->references)->latest('id')->first();
            if ($email !== null) {
                return $email;
            }

            $earlier = OrderSupplierReply::query()
                ->whereIn('internet_message_id', $mail->references)
                ->whereNotNull('order_supplier_email_id')
                ->with('email')
                ->latest('id')
                ->first();
            if ($earlier?->email !== null) {
                return $earlier->email;
            }
        }

        return $this->answersBySubject($mail);
    }

    /** A "Re:" of a supplier email's subject, from an address that email went to. */
    private function answersBySubject(IncomingMail $mail): ?OrderSupplierEmail
    {
        if ($mail->fromAddress === '' || ! preg_match(self::REPLY_PREFIX, $mail->subject)) {
            return null;
        }

        $subject = self::baseSubject($mail->subject);
        if ($subject === '') {
            return null;
        }

        return OrderSupplierEmail::query()
            ->where('status', OrderSupplierEmail::STATUS_SENT)
            ->whereRaw('LOWER(subject) = ?', [$subject])
            ->latest('id')
            ->limit(50)
            ->get()
            ->first(fn (OrderSupplierEmail $email) => in_array($mail->fromAddress, [
                ...array_column($email->recipients ?? [], 'email'),
                ...($email->cc ?? []),
                ...($email->bcc ?? []),
            ], true));
    }

    /** The subject without reply and forward prefixes, lowercased. */
    public static function baseSubject(string $subject): string
    {
        $prefix = '/^\s*(?:(?:re|aw|sv|antw|rv|res|vs|ref|fw|fwd|wg|tr|enc)\s*(?:\[\d+\])?|回复|答复|回覆|转发|轉寄)\s*[:：]\s*/iu';

        do {
            $subject = preg_replace($prefix, '', $subject, 1, $count) ?? '';
        } while ($count > 0);

        return mb_strtolower(Str::squish($subject));
    }

    /**
     * Saves the email and its files, with the supplier email it answers (or
     * none). False if it was saved already.
     */
    private function save(IncomingMail $mail, ?OrderSupplierEmail $email): bool
    {
        $key = self::messageKey($mail);
        if (OrderSupplierReply::query()->where('internet_message_id', $key)->exists()) {
            return false;
        }

        $reply = OrderSupplierReply::query()->create([
            'order_id' => $email?->order_id,
            'order_supplier_email_id' => $email?->id,
            'internet_message_id' => $key,
            'from_address' => Str::limit(self::clean($mail->fromAddress) ?: 'unknown', 250, ''),
            'from_name' => $mail->fromName ? Str::limit(self::clean($mail->fromName), 250, '') : null,
            'to' => $mail->to,
            'cc' => $mail->cc,
            'subject' => Str::limit(self::clean($mail->subject) ?: '(no subject)', 250, ''),
            'body' => self::bodyText($mail),
            'received_at' => $mail->date?->setTimezone(config('app.timezone')) ?? now(),
        ]);

        $folder = 'supplier-replies/'.($email?->order_id ?? 'other')."/{$reply->id}";
        $disk = Storage::disk(OrderAttachment::DISK);

        try {
            $files = [];
            foreach (self::keptAttachments($mail) as $number => $attachment) {
                $name = self::fileName($attachment['name']);
                $path = $folder.'/'.($number + 1).'-'.$name;

                if (! $disk->put($path, $attachment['content'])) {
                    throw new RuntimeException("Could not save {$name}.");
                }

                $files[] = ['name' => $name, 'path' => $path, 'size' => strlen($attachment['content']), 'mime' => $attachment['mime']];
            }

            $reply->update(['attachments' => $files]);
        } catch (Throwable $exception) {
            $disk->deleteDirectory($folder);
            $reply->delete();

            throw $exception;
        }

        Log::info('Email from the supplier mailbox saved.', [
            'order_id' => $email?->order_id,
            'supplier_email_id' => $email?->id,
            'reply_id' => $reply->id,
            'from' => $reply->from_address,
            'files' => count($files),
        ]);

        return true;
    }

    /** The plain-text body; HTML-only emails are turned into text. */
    public static function bodyText(IncomingMail $mail): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", self::clean($mail->text)));

        if ($text === '' && trim($mail->html) !== '') {
            $text = self::htmlToText(self::clean($mail->html));
        }

        return Str::limit($text, self::MAX_BODY_CHARS, "\n…");
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|head|title)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace('#</(p|div|tr|li|h[1-6]|blockquote|table|pre)\s*>#i', "\n", $html) ?? $html;

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/ *\n */", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * The files worth keeping: not signature logos, not too big, not too many.
     *
     * @return list<array{name: string, mime: string, content: string, inline: bool}>
     */
    private static function keptAttachments(IncomingMail $mail): array
    {
        $kept = [];
        foreach ($mail->attachments as $attachment) {
            $size = strlen($attachment['content']);

            if ($attachment['inline'] && str_starts_with($attachment['mime'], 'image/') && $size < self::MIN_INLINE_IMAGE_BYTES) {
                continue;
            }

            if ($size > self::MAX_ATTACHMENT_BYTES) {
                Log::warning('A supplier reply file was too big to keep.', ['name' => $attachment['name'], 'bytes' => $size]);

                continue;
            }

            $kept[] = $attachment;
        }

        return array_slice($kept, 0, self::MAX_ATTACHMENTS);
    }

    /** A file name safe to store and to send back in a download. */
    private static function fileName(string $name): string
    {
        $name = self::clean(basename(str_replace('\\', '/', $name)));
        $name = trim(preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', $name) ?? '', " .");
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $stem = pathinfo($name, PATHINFO_FILENAME);

        if ($stem === '') {
            return 'attachment'.($extension !== '' ? '.'.$extension : '');
        }

        return mb_substr($stem, 0, 120).($extension !== '' ? '.'.mb_substr($extension, 0, 10) : '');
    }

    /** The reply's Message-ID, or one made up from its headers when it has none. */
    private static function messageKey(IncomingMail $mail): string
    {
        return $mail->messageId !== null
            ? Str::limit($mail->messageId, 250, '')
            : 'no-id-'.sha1($mail->fromAddress.'|'.$mail->date?->toIso8601String().'|'.$mail->subject);
    }

    /** Drops invalid UTF-8, which the database would refuse. */
    private static function clean(string $value): string
    {
        return mb_scrub($value, 'UTF-8');
    }

    private function countTry(int $uidValidity, int $uid): int
    {
        $key = "supplier-replies:tries:{$uidValidity}:{$uid}";
        $tries = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $tries, now()->addDays(2));

        return $tries;
    }
}
