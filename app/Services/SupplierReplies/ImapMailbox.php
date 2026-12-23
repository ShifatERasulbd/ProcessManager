<?php

namespace App\Services\SupplierReplies;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Address;
use Webklex\PHPIMAP\Attachment;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ProtocolInterface;
use Webklex\PHPIMAP\Header;
use Webklex\PHPIMAP\Message;

/**
 * Reads the company mailbox over IMAP (config mail.supplier_emails.inbox).
 * The folder is opened with EXAMINE, which is read-only: nothing is marked
 * read, moved or deleted. Headers are read first, so whole messages (with
 * their attachments) are only downloaded for the replies worth keeping.
 */
class ImapMailbox implements Mailbox
{
    private ?Client $client = null;

    private bool $examined = false;

    private static ?Config $parserConfig = null;

    /** @param  array<string, mixed>  $config  mail.supplier_emails.inbox */
    public function __construct(private readonly array $config) {}

    public function isConfigured(): bool
    {
        return filled($this->config['host'] ?? null)
            && filled($this->config['username'] ?? null)
            && filled($this->config['password'] ?? null);
    }

    public function newMessages(?array $cursor, CarbonInterface $since, int $limit): array
    {
        $connection = $this->connection();
        $status = $this->examine($connection);
        $uidValidity = (int) ($status['uidvalidity'] ?? 0);
        // UIDs only carry on from the cursor while the folder keeps its UIDVALIDITY.
        $resume = $cursor !== null && (int) ($cursor['uidvalidity'] ?? -1) === $uidValidity;
        $after = $resume ? (int) $cursor['uid'] : 0;

        $found = $resume
            ? $connection->search(['UID', ($after + 1).':*'])->validatedData()
            : $connection->search(['SINCE', $since->format('j-M-Y')])->validatedData();

        // "n:*" always includes the newest message, even when its UID is below n.
        $uids = array_values(array_filter(array_map('intval', (array) $found), fn (int $uid) => $uid > $after));
        sort($uids);
        $uids = array_slice($uids, 0, $limit);

        $headers = $uids === [] ? [] : (array) $connection->headers($uids)->validatedData();
        $messages = [];
        foreach ($uids as $uid) {
            if (is_string($headers[$uid] ?? null)) {
                $messages[] = self::fromHeader($uid, $headers[$uid]);
            }
        }

        $last = match (true) {
            $uids !== [] => end($uids),
            $resume => $after,
            // Nothing since $since: carry on from the newest message there is.
            default => max(0, (int) ($status['uidnext'] ?? 1) - 1),
        };

        return ['messages' => $messages, 'cursor' => ['uidvalidity' => $uidValidity, 'uid' => $last]];
    }

    public function fetch(int $uid): IncomingMail
    {
        $connection = $this->connection();
        if (! $this->examined) {
            $this->examine($connection);
        }

        $header = $connection->headers([$uid])->validatedData()[$uid] ?? null;
        $body = $connection->content([$uid])->validatedData()[$uid] ?? null;

        if (! is_string($header) || ! is_string($body)) {
            throw new RuntimeException("Message {$uid} could not be read from the mailbox.");
        }

        return self::fromRaw($uid, rtrim($header, "\r\n")."\r\n\r\n".$body);
    }

    public function close(): void
    {
        if ($this->client !== null) {
            try {
                $this->client->disconnect();
            } catch (Throwable) {
                // Already gone.
            }
        }

        $this->client = null;
        $this->examined = false;
    }

    /** A message from its header block alone, as newMessages() lists it. */
    public static function fromHeader(int $uid, string $rawHeader): IncomingMail
    {
        return self::build($uid, new Header($rawHeader, self::parserConfig()));
    }

    /** A whole message (RFC 822 source), with its text, HTML and attachments. */
    public static function fromRaw(int $uid, string $raw): IncomingMail
    {
        $message = Message::fromString($raw, self::parserConfig());

        $attachments = [];
        foreach ($message->getAttachments() as $attachment) {
            /** @var Attachment $attachment */
            $content = $attachment->getContent();
            if (! is_string($content) || $content === '') {
                continue;
            }

            $attachments[] = [
                'name' => self::decode((string) $attachment->getName()) ?: 'attachment',
                // The type the sender declared; the guess from the content only if there is none.
                'mime' => strtolower(trim(explode(';', (string) ($attachment->content_type ?: $attachment->getMimeType() ?: 'application/octet-stream'))[0])),
                'content' => $content,
                'inline' => strtolower((string) $attachment->disposition) === 'inline',
            ];
        }

        return self::build(
            $uid,
            $message->getHeader(),
            text: (string) $message->getTextBody(),
            html: (string) $message->getHTMLBody(),
            attachments: $attachments,
        );
    }

    private static function build(int $uid, Header $header, string $text = '', string $html = '', array $attachments = []): IncomingMail
    {
        $from = self::addresses($header, 'from')[0] ?? ['email' => '', 'name' => null];
        $references = array_map(fn ($id) => IncomingMail::normalizeId((string) $id), [
            ...$header->get('in_reply_to')->all(),
            ...$header->get('references')->all(),
        ]);
        $date = $header->get('date')->first();

        return new IncomingMail(
            uid: $uid,
            messageId: IncomingMail::normalizeId((string) $header->get('message_id')->first()),
            references: array_values(array_unique(array_filter($references))),
            fromAddress: $from['email'],
            fromName: $from['name'],
            to: self::addresses($header, 'to'),
            cc: self::addresses($header, 'cc'),
            subject: self::decode((string) $header->get('subject')->first()),
            date: $date instanceof DateTimeInterface ? CarbonImmutable::instance($date) : null,
            text: $text,
            html: $html,
            attachments: $attachments,
        );
    }

    /** @return list<array{email: string, name: ?string}> */
    private static function addresses(Header $header, string $field): array
    {
        $list = [];
        foreach ($header->get($field)->all() as $address) {
            if (! $address instanceof Address || ! str_contains((string) $address->mail, '@')) {
                continue;
            }

            $email = strtolower(trim($address->mail));
            $name = trim(self::decode((string) $address->personal), " \t\"'");
            $list[] = ['email' => $email, 'name' => $name !== '' && strcasecmp($name, $email) !== 0 ? $name : null];
        }

        return $list;
    }

    /** Decodes =?charset?...?= words the parser left alone. */
    private static function decode(string $value): string
    {
        if (str_contains($value, '=?')) {
            $decoded = iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            $value = $decoded === false ? $value : $decoded;
        }

        return trim($value);
    }

    private static function parserConfig(): Config
    {
        // Without ext-imap, the default decoder leaves =?UTF-8?...?= words in headers.
        return self::$parserConfig ??= Config::make([
            'decoding' => ['options' => ['header' => 'iconv', 'message' => 'iconv', 'attachment' => 'iconv']],
        ]);
    }

    private function folder(): string
    {
        return (string) ($this->config['folder'] ?? 'INBOX') ?: 'INBOX';
    }

    /** @return array<string, mixed> The folder's status (uidvalidity, uidnext, ...). */
    private function examine(ProtocolInterface $connection): array
    {
        $status = $connection->examineFolder($this->folder())->validatedData();
        $this->examined = true;

        return (array) $status;
    }

    private function connection(): ProtocolInterface
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('No mailbox is set up for supplier replies (MAIL_INBOX_HOST, MAIL_INBOX_USERNAME, MAIL_INBOX_PASSWORD).');
        }

        if ($this->client === null) {
            $client = (new ClientManager)->make([
                'host' => $this->config['host'],
                'port' => (int) ($this->config['port'] ?? 993),
                'encryption' => $this->config['encryption'] ?: false,
                'validate_cert' => (bool) ($this->config['validate_cert'] ?? true),
                'username' => $this->config['username'],
                'password' => $this->config['password'],
                'protocol' => 'imap',
                'timeout' => 30,
            ]);
            $client->connect();
            $this->client = $client;
        }

        return $this->client->getConnection();
    }
}
