<?php

namespace Tests\Fakes;

use App\Services\SupplierReplies\IncomingMail;
use App\Services\SupplierReplies\Mailbox;
use Carbon\CarbonInterface;
use RuntimeException;
use Throwable;

/** An in-memory mailbox: messages are added whole and listed by UID. */
class FakeMailbox implements Mailbox
{
    /** @var array<int, IncomingMail> */
    public array $messages = [];

    public int $uidValidity = 1;

    public bool $configured = true;

    /** Thrown by newMessages(), as when the server cannot be reached. */
    public ?Throwable $failWith = null;

    /** @var array<int, true> UIDs whose fetch() fails. */
    public array $brokenUids = [];

    /** @var list<array{uidvalidity: int, uid: int}|null> The cursor of each newMessages() call. */
    public array $cursors = [];

    /** @var list<int> */
    public array $fetched = [];

    public int $closed = 0;

    public function add(IncomingMail ...$messages): static
    {
        foreach ($messages as $message) {
            $this->messages[$message->uid] = $message;
        }

        return $this;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function newMessages(?array $cursor, CarbonInterface $since, int $limit): array
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        $this->cursors[] = $cursor;
        $after = $cursor !== null && $cursor['uidvalidity'] === $this->uidValidity ? $cursor['uid'] : 0;

        $uids = array_filter(array_keys($this->messages), fn (int $uid) => $uid > $after);
        sort($uids);
        $uids = array_slice($uids, 0, $limit);

        // Listed with headers only, as the real mailbox does.
        $headers = array_map(fn (int $uid) => new IncomingMail(
            uid: $uid,
            messageId: $this->messages[$uid]->messageId,
            references: $this->messages[$uid]->references,
            fromAddress: $this->messages[$uid]->fromAddress,
            fromName: $this->messages[$uid]->fromName,
            to: $this->messages[$uid]->to,
            cc: $this->messages[$uid]->cc,
            subject: $this->messages[$uid]->subject,
            date: $this->messages[$uid]->date,
        ), $uids);

        return [
            'messages' => array_values($headers),
            'cursor' => ['uidvalidity' => $this->uidValidity, 'uid' => $uids === [] ? $after : max($uids)],
        ];
    }

    public function fetch(int $uid): IncomingMail
    {
        $this->fetched[] = $uid;

        if (isset($this->brokenUids[$uid])) {
            throw new RuntimeException("Message {$uid} could not be read.");
        }

        return $this->messages[$uid];
    }

    public function close(): void
    {
        $this->closed++;
    }
}
