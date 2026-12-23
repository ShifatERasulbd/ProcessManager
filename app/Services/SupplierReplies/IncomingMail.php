<?php

namespace App\Services\SupplierReplies;

use Carbon\CarbonImmutable;

/**
 * One message from the mailbox. Listed with its headers only (text, html and
 * attachments empty); Mailbox::fetch() returns it in full.
 */
final class IncomingMail
{
    /**
     * @param  list<string>  $references  Message-IDs from In-Reply-To and References, without <>.
     * @param  list<array{email: string, name: ?string}>  $to
     * @param  list<array{email: string, name: ?string}>  $cc
     * @param  list<array{name: string, mime: string, content: string, inline: bool}>  $attachments
     */
    public function __construct(
        public readonly int $uid,
        public readonly ?string $messageId,
        public readonly array $references,
        public readonly string $fromAddress,
        public readonly ?string $fromName,
        public readonly array $to,
        public readonly array $cc,
        public readonly string $subject,
        public readonly ?CarbonImmutable $date,
        public readonly string $text = '',
        public readonly string $html = '',
        public readonly array $attachments = [],
    ) {}

    /** Message-IDs are compared without <> and case. */
    public static function normalizeId(?string $id): ?string
    {
        $id = strtolower(trim((string) $id, " \t\r\n<>"));

        return $id === '' ? null : $id;
    }
}
