<?php

namespace App\Services\SupplierReplies;

use Carbon\CarbonInterface;

/**
 * The mailbox supplier replies arrive in. ImapMailbox reads the real one;
 * tests use an in-memory one. Reading must leave messages as they were
 * (unread, in place).
 */
interface Mailbox
{
    /** Whether there is a mailbox to read (host and login are set). */
    public function isConfigured(): bool;

    /**
     * The headers of messages that arrived after $cursor, oldest first, at
     * most $limit of them. Without a cursor (the first run, or the mailbox was
     * rebuilt), the messages received since $since. The returned cursor is
     * the one to pass next time.
     *
     * @param  array{uidvalidity: int, uid: int}|null  $cursor
     * @return array{messages: list<IncomingMail>, cursor: array{uidvalidity: int, uid: int}}
     */
    public function newMessages(?array $cursor, CarbonInterface $since, int $limit): array;

    /** One message listed by newMessages(), in full. */
    public function fetch(int $uid): IncomingMail;

    /** Logs out, if logged in. */
    public function close(): void;
}
