<?php

namespace App\Services\Search;

use Illuminate\Support\Carbon;

/**
 * What the search box's input asks for, worked out before anything is
 * searched, so each table is searched for exactly that:
 *
 *  - "#12", or "order 12" at the start: order number 12.
 *  - "field: value" anywhere, or "field value" at the start ("style 34",
 *    "customer: H&M", "supplier ykk"): that value, in that field only. The
 *    fields are FIELDS' keys, by any of their names.
 *  - A list's name ("supplier", "orders", "mills", ...; see KINDS), when
 *    no value follows it at the start: only that list, all of it if nothing
 *    else is asked. "my" or "mine": what the user created or sent.
 *  - A sentence: the words around what is asked ("i am searching for",
 *    "where is the", "list", "please"; see STOP_WORDS) are left out, so
 *    "i am searching for supplier" is the supplier list.
 *  - An email address, or part of one with its "@" ("@ykk.com").
 *  - One date, or two for a range: "2026-12-22", "22/12/2026" (day first),
 *    "22 Dec 2026", "22-Dec-2026", "Dec 22", "Dec 2026" (the whole month),
 *    "today", "yesterday", "tomorrow", "this month", "last month". A date
 *    without a year is in this year. Days are in config app.local_timezone.
 *  - An order status: one of STATUSES' phrases ("missing sourcing",
 *    "pending approval", "approved", "cad pending", ...).
 *  - Everything else: words, each of which must be found in one of a list's
 *    fields; "quoted words" stay together.
 *
 * understood() says how the input was read, for the search box to show.
 */
final class SearchQuery
{
    /** The fields a value may be put in, by the names one may give them (the longest first). */
    public const FIELDS = [
        'order' => ['order number', 'order no', 'order id', 'order'],
        'style' => ['style no', 'style'],
        'item' => ['item name', 'item'],
        'customer' => ['customer', 'buyer'],
        'buying_office' => ['buying office', 'office'],
        'supplier' => ['down supplier', 'zipper supplier', 'supplier'],
        'fabric_mill' => ['fabric mill', 'mill'],
        'merchandiser' => ['merchandiser', 'merchant', 'created by', 'user'],
        'category' => ['supplier category', 'category'],
        'email' => ['email', 'mail'],
        'phone' => ['phone', 'mobile'],
        'date' => ['date'],
        'status' => ['status'],
    ];

    public const FIELD_LABELS = [
        'order' => 'Order',
        'style' => 'Style',
        'item' => 'Item',
        'customer' => 'Customer',
        'buying_office' => 'Buying office',
        'supplier' => 'Supplier',
        'fabric_mill' => 'Fabric mill',
        'merchandiser' => 'Merchandiser',
        'category' => 'Supplier category',
        'email' => 'Email',
        'phone' => 'Phone',
        'date' => 'Date',
        'status' => 'Status',
    ];

    /** The lists one may ask for by name. At the start, a field's name with a value after it is that field instead ("supplier ykk"). */
    public const KINDS = [
        'orders' => ['orders', 'order', 'styles', 'style'],
        'customers' => ['customers', 'customer', 'buyers', 'buyer'],
        'buying_offices' => ['buying offices', 'buying office', 'offices', 'office'],
        'suppliers' => ['suppliers', 'supplier'],
        'fabric_mills' => ['fabric mills', 'fabric mill', 'mills', 'mill'],
        'categories' => ['supplier categories', 'supplier category', 'categories', 'category'],
        'users' => ['users', 'user', 'merchandisers', 'merchandiser'],
        'emails' => ['emails', 'email', 'mails', 'mail'],
        'roles' => ['roles', 'role'],
    ];

    public const KIND_LABELS = [
        'orders' => 'Orders',
        'customers' => 'Customers',
        'buying_offices' => 'Buying offices',
        'suppliers' => 'Suppliers',
        'fabric_mills' => 'Fabric mills',
        'categories' => 'Supplier categories',
        'users' => 'Users',
        'emails' => 'Emails',
        'roles' => 'Roles',
    ];

    /** Where an order stands, by the phrases that ask for it. */
    public const STATUSES = [
        'pending approval' => 'awaiting_approval',
        'awaiting approval' => 'awaiting_approval',
        'ready for approval' => 'awaiting_approval',
        'not approved' => 'unapproved',
        'unapproved' => 'unapproved',
        'in progress' => 'in_progress',
        'approved' => 'approved',
        'missing sourcing' => 'sourcing_incomplete',
        'sourcing missing' => 'sourcing_incomplete',
        'sourcing incomplete' => 'sourcing_incomplete',
        'incomplete sourcing' => 'sourcing_incomplete',
        'sourcing pending' => 'sourcing_incomplete',
        'sourcing complete' => 'sourcing_complete',
        'sourcing done' => 'sourcing_complete',
        'ie pending' => 'ie_pending',
        'pending ie' => 'ie_pending',
        'ie authorized' => 'ie_done',
        'ie done' => 'ie_done',
        'cad pending' => 'cad_pending',
        'pending cad' => 'cad_pending',
        'cad complete' => 'cad_done',
        'cad done' => 'cad_done',
        'sample pending' => 'sample_pending',
        'pending sample' => 'sample_pending',
        'sample submitted' => 'sample_done',
        'sample done' => 'sample_done',
    ];

    public const STATUS_LABELS = [
        'awaiting_approval' => 'Pending approval',
        'unapproved' => 'Not approved',
        'in_progress' => 'In progress',
        'approved' => 'Approved',
        'sourcing_incomplete' => 'Missing sourcing',
        'sourcing_complete' => 'Sourcing complete',
        'ie_pending' => 'IE pending',
        'ie_done' => 'IE authorized',
        'cad_pending' => 'CAD pending',
        'cad_done' => 'CAD complete',
        'sample_pending' => 'Sample pending',
        'sample_done' => 'Sample submitted',
    ];

    /**
     * Words that only join the others ("orders from 1 Dec to 5 Dec") or ask
     * ("i am searching for", "where is", "show me the ... list"): never
     * searched for. The search box leaves the same out of its page names.
     */
    public const STOP_WORDS = [
        'a', 'about', 'all', 'am', 'an', 'and', 'any', 'are', 'at', 'be', 'between', 'by', 'can', 'check', 'could',
        'detail', 'details', 'display', 'do', 'does', 'find', 'finding', 'for', 'from', 'get', 'give', 'go', 'has',
        'have', 'here', 'how', 'i', "i'm", 'im', 'in', 'info', 'information', 'is', 'it', 'latest', 'let', 'lets',
        'list', 'lists', 'look', 'looking', 'me', 'named', 'called', 'need', 'of', 'on', 'open', 'or', 'page', 'please',
        'pls', 'plz', 'recent', 'search', 'searching', 'see', 'show', 'some', 'tell', 'that', 'the', 'there', 'these',
        'this', 'those', 'to', 'up', 'us', 'view', 'want', 'wanna', 'was', 'we', 'were', 'what', 'where', 'which',
        'who', 'whose', 'will', 'with', 'would', 'you', 'your',
    ];

    private const MONTH = '(january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sept|sep|oct|nov|dec)\.?';

    /**
     * @param  array<string, string>  $fields  field => value
     * @param  list<string>  $emails
     * @param  array{from: string, to: string, label: string}|null  $date  local days, Y-m-d
     * @param  list<string>  $statuses  STATUS_LABELS keys
     * @param  list<string>  $terms
     * @param  string|null  $onlyWord  the word that named the list, as typed
     */
    private function __construct(
        public readonly string $raw,
        public readonly ?string $only,
        public readonly bool $mine,
        public readonly ?int $orderId,
        public readonly array $fields,
        public readonly array $emails,
        public readonly ?array $date,
        public readonly array $statuses,
        public readonly array $terms,
        public readonly ?string $onlyWord = null,
    ) {}

    public static function parse(string $input, ?Carbon $now = null): self
    {
        $now = ($now ?? now())->copy()->setTimezone(self::timezone());
        $raw = trim((string) preg_replace('/\s+/u', ' ', $input));
        // "i am searching for supplier", "show me the supplier list": what is asked is in the middle.
        $rest = self::trimStopWords($raw);
        $fields = [];

        // "field: value" pairs, each value running to the next field or the end.
        $names = self::alternation(array_merge(...array_values(self::FIELDS)));
        $parts = preg_split("/(?:^|\s)({$names})\s*[:=]\s*/iu", $rest, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (count($parts) > 1) {
            $rest = trim((string) array_shift($parts));
            foreach (array_chunk($parts, 2) as [$name, $value]) {
                $fields[self::fieldNamed($name)] = self::unquote(self::trimStopWords($value ?? ''));
            }
        } elseif (preg_match("/^({$names})\s+(.+)$/iu", $rest, $match)) {
            // "style 34", "customer shifat", "supplier named ykk": the field's name first, then the value.
            $fields[self::fieldNamed($match[1])] = self::unquote(self::trimStopWords($match[2]));
            $rest = '';
        }

        $fields = array_filter($fields, fn (string $value) => $value !== '');
        $orderId = null;
        $emails = [];
        $statuses = [];
        $dateText = [];

        // Values that name something more exact than words.
        if (isset($fields['order'])) {
            if (preg_match('/^#?\s*(\d+)$/', $fields['order'], $match)) {
                $orderId = (int) $match[1];
            } else {
                $rest = trim("orders {$fields['order']} {$rest}");
            }
            unset($fields['order']);
        }
        if (isset($fields['email'])) {
            $emails[] = $fields['email'];
            unset($fields['email']);
        }
        if (isset($fields['date'])) {
            $dateText[] = $fields['date'];
            unset($fields['date']);
        }
        if (isset($fields['status'])) {
            $status = self::STATUSES[mb_strtolower($fields['status'])] ?? null;
            if ($status !== null) {
                $statuses[] = $status;
            } else {
                $rest = trim("{$rest} {$fields['status']}");
            }
            unset($fields['status']);
        }

        // "#12": an order number.
        if (preg_match('/(?<![\w#])#\s?(\d+)\b/u', $rest, $match)) {
            $orderId ??= (int) $match[1];
            $rest = self::cut($rest, $match[0]);
        }

        // Email addresses, or a part of one with its "@".
        if (preg_match_all('/[^\s@,;<>"]*@[^\s@,;<>"]*/u', $rest, $matches)) {
            foreach ($matches[0] as $address) {
                if (mb_strlen($address) > 1) {
                    $emails[] = trim($address, '.');
                    $rest = self::cut($rest, $address);
                }
            }
        }

        // Dates: those given as the date field, then those among the words.
        $days = [];
        foreach ($dateText as $text) {
            $found = self::extractDates($text, $now);
            if ($found === []) {
                $rest = trim("{$rest} {$text}");
            } else {
                array_push($days, ...$found);
            }
        }
        array_push($days, ...self::extractDates($rest, $now));

        // Order statuses, the longest phrases first ("not approved" before "approved").
        $phrases = self::alternation(array_keys(self::STATUSES));
        if (preg_match_all("/(?<![\w])({$phrases})(?![\w])/iu", $rest, $matches)) {
            foreach ($matches[1] as $phrase) {
                $statuses[] = self::STATUSES[mb_strtolower($phrase)];
            }
            $rest = (string) preg_replace("/(?<![\w])({$phrases})(?![\w])/iu", ' ', $rest);
        }

        // A list's name: only that list. "my"/"mine": the user's own.
        $only = null;
        $onlyWord = null;
        $kinds = self::alternation(array_merge(...array_values(self::KINDS)));
        if (preg_match("/(?<![\w])({$kinds})(?![\w])/iu", $rest, $match)) {
            $only = self::kindNamed($match[1]);
            $onlyWord = $match[1];
            $rest = self::cut($rest, $match[0]);
        }
        $mine = false;
        if (preg_match('/(?<![\w])(my|mine)(?![\w])/iu', $rest, $match)) {
            $mine = true;
            $rest = self::cut($rest, $match[0]);
        }

        // What is left: words, "quoted words" kept together.
        $terms = [];
        preg_match_all('/"([^"]+)"|(\S+)/u', $rest, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $term = trim(($match[1] ?? '') !== '' ? $match[1] : $match[2], " \t,;:!?()[]{}'\"");
            if ($term !== '' && preg_match('/[\p{L}\p{N}]/u', $term) && ! in_array(mb_strtolower($term), self::STOP_WORDS, true)) {
                $terms[] = $term;
            }
        }

        return new self(
            raw: $raw,
            only: $only,
            mine: $mine,
            orderId: $orderId,
            fields: $fields,
            emails: array_values(array_unique($emails)),
            date: self::range($days),
            statuses: array_values(array_unique($statuses)),
            terms: array_values(array_unique($terms)),
            onlyWord: $onlyWord,
        );
    }

    /** The list each field belongs to, for fieldsAsWords(). */
    private const FIELD_KINDS = [
        'style' => 'orders',
        'item' => 'orders',
        'customer' => 'customers',
        'buying_office' => 'buying_offices',
        'supplier' => 'suppliers',
        'fabric_mill' => 'fabric_mills',
        'merchandiser' => 'users',
        'category' => 'categories',
    ];

    /**
     * The same search in the fields' list, their values as words found
     * anywhere in it ("mill for dhaka": a mill with Dhaka in its address);
     * null when no field names a list, or they name different ones.
     */
    public function fieldsAsWords(): ?self
    {
        $kinds = array_values(array_unique(array_filter(array_map(fn (string $field) => self::FIELD_KINDS[$field] ?? null, array_keys($this->fields)))));
        if (count($kinds) !== 1 || ($this->only !== null && $this->only !== $kinds[0])) {
            return null;
        }

        $fields = $this->fields;
        $terms = $this->terms;
        foreach ($fields as $field => $value) {
            if (isset(self::FIELD_KINDS[$field])) {
                foreach (preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    if (! in_array(mb_strtolower($word), self::STOP_WORDS, true)) {
                        $terms[] = $word;
                    }
                }
                unset($fields[$field]);
            }
        }

        return new self($this->raw, $kinds[0], $this->mine, $this->orderId, $fields, $this->emails, $this->date, $this->statuses, array_values(array_unique($terms)));
    }

    /** The same search for these words instead. */
    public function withTerms(array $terms): self
    {
        return new self($this->raw, $this->only, $this->mine, $this->orderId, $this->fields, $this->emails, $this->date, $this->statuses, array_values($terms), $this->onlyWord);
    }

    /** The same search in every list, the word that named the list searched for as a word ("Blue Supplier Ltd" may be a customer). */
    public function withoutOnly(): self
    {
        $terms = $this->terms;
        if ($this->onlyWord !== null) {
            // Back where it was typed, so "blue mill co" is still the phrase an exact match equals.
            $terms = array_values(array_unique([...$terms, $this->onlyWord]));
            $at = fn (string $term) => ($position = mb_stripos($this->raw, $term)) === false ? PHP_INT_MAX : $position;
            usort($terms, fn (string $a, string $b) => $at($a) <=> $at($b));
        }

        return new self($this->raw, null, $this->mine, $this->orderId, $this->fields, $this->emails, $this->date, $this->statuses, $terms);
    }

    /** Whether it asks for nothing at all. */
    public function isEmpty(): bool
    {
        return $this->only === null && ! $this->mine && $this->orderId === null && $this->fields === []
            && $this->emails === [] && $this->date === null && $this->statuses === [] && $this->terms === [];
    }

    /** The words searched for together, as one phrase: what an exact match equals. */
    public function phrase(): string
    {
        return implode(' ', $this->terms);
    }

    /**
     * How the input was read, in the order it narrows things down:
     * [{ type, label, value }].
     */
    public function understood(): array
    {
        $read = [];

        if ($this->only !== null) {
            $read[] = ['type' => 'kind', 'label' => 'Only', 'value' => self::KIND_LABELS[$this->only], 'key' => $this->only];
        }
        if ($this->mine) {
            $read[] = ['type' => 'mine', 'label' => 'Yours', 'value' => 'Created or sent by you'];
        }
        if ($this->orderId !== null) {
            $read[] = ['type' => 'order', 'label' => 'Order', 'value' => "#{$this->orderId}"];
        }
        foreach ($this->fields as $field => $value) {
            $read[] = ['type' => 'field', 'label' => self::FIELD_LABELS[$field], 'value' => $value];
        }
        foreach ($this->emails as $email) {
            $read[] = ['type' => 'email', 'label' => 'Email', 'value' => $email];
        }
        if ($this->date !== null) {
            $read[] = ['type' => 'date', 'label' => $this->date['from'] === $this->date['to'] ? 'Date' : 'Dates', 'value' => $this->date['label']];
        }
        foreach ($this->statuses as $status) {
            $read[] = ['type' => 'status', 'label' => 'Status', 'value' => self::STATUS_LABELS[$status]];
        }
        if ($this->terms !== []) {
            $read[] = ['type' => 'text', 'label' => count($this->terms) === 1 ? 'Word' : 'Words', 'value' => implode(' + ', $this->terms)];
        }

        return $read;
    }

    public static function timezone(): string
    {
        return (string) config('app.local_timezone', config('app.timezone'));
    }

    /**
     * Takes the dates out of `$text`: [{ from, to }] as local Y-m-d days, a
     * month being its first to its last day. Text that only looks like a date
     * (the 31st of February) stays.
     */
    private static function extractDates(string &$text, Carbon $now): array
    {
        $month = self::MONTH;
        $year = (int) $now->year;
        $found = [];

        $patterns = [
            // 2026-12-22, 2026/12/22
            '/(?<![\w])(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?![\w])/u' => fn ($m) => self::day((int) $m[1], (int) $m[2], (int) $m[3]),
            // 22/12/2026, 22-12-26, 22.12.2026: the day first, as dates are written here
            '/(?<![\w])(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})(?![\w])/u' => fn ($m) => self::day(self::fullYear($m[3]), (int) $m[2], (int) $m[1]),
            // 22 Dec 2026, 22-Dec-2026 (as the app shows dates), 22nd December
            "/(?<![\w])(\d{1,2})(?:st|nd|rd|th)?[\s\-\/.]*{$month}(?:[\s\-\/.,]+(\d{4}))?(?![\w])/iu" => fn ($m) => self::day(($m[3] ?? '') !== '' ? (int) $m[3] : $year, self::monthNumber($m[2]), (int) $m[1]),
            // Dec 22, December 22nd 2026
            "/(?<![\w]){$month}[\s\-\/.]*(\d{1,2})(?:st|nd|rd|th)?(?!\d)(?:,?[\s\-\/.]+(\d{4}))?(?![\w])/iu" => fn ($m) => self::day(($m[3] ?? '') !== '' ? (int) $m[3] : $year, self::monthNumber($m[1]), (int) $m[2]),
            // Dec 2026: the whole month
            "/(?<![\w]){$month}[\s\-\/.,]+(\d{4})(?![\w])/iu" => fn ($m) => self::month((int) $m[2], self::monthNumber($m[1])),
            '/(?<![\w])(today|yesterday|tomorrow)(?![\w])/iu' => fn ($m) => self::day(...self::ymd($now->copy()->addDays(['yesterday' => -1, 'today' => 0, 'tomorrow' => 1][mb_strtolower($m[1])]))),
            '/(?<![\w])(this|last|next) month(?![\w])/iu' => fn ($m) => self::month(...array_slice(self::ymd($now->copy()->startOfMonth()->addMonths(['last' => -1, 'this' => 0, 'next' => 1][mb_strtolower($m[1])])), 0, 2)),
        ];

        foreach ($patterns as $pattern => $read) {
            $text = (string) preg_replace_callback($pattern, function (array $match) use ($read, &$found) {
                $date = $read($match);
                if ($date === null) {
                    return $match[0];
                }
                $found[] = $date;

                return ' ';
            }, $text);
        }

        return $found;
    }

    /** The days found as one range from the first to the last; null when there are none. */
    private static function range(array $days): ?array
    {
        if ($days === []) {
            return null;
        }

        $from = min(array_column($days, 'from'));
        $to = max(array_column($days, 'to'));
        $first = Carbon::parse($from);
        $last = Carbon::parse($to);

        if ($from === $to) {
            $label = $first->format('j M Y');
        } elseif ($first->isSameDay($first->copy()->startOfMonth()) && $last->isSameDay($first->copy()->endOfMonth())) {
            $label = $first->format('M Y');
        } else {
            $label = $first->format('j M Y').' to '.$last->format('j M Y');
        }

        return ['from' => $from, 'to' => $to, 'label' => $label];
    }

    private static function day(int $year, int $month, int $day): ?array
    {
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);

        return ['from' => $date, 'to' => $date];
    }

    private static function month(int $year, int $month): ?array
    {
        if ($month < 1 || $month > 12) {
            return null;
        }

        $first = Carbon::create($year, $month, 1);

        return ['from' => $first->toDateString(), 'to' => $first->copy()->endOfMonth()->toDateString()];
    }

    /** @return array{int, int, int} */
    private static function ymd(Carbon $date): array
    {
        return [(int) $date->year, (int) $date->month, (int) $date->day];
    }

    private static function fullYear(string $year): int
    {
        return strlen($year) === 2 ? 2000 + (int) $year : (int) $year;
    }

    private static function monthNumber(string $name): int
    {
        $short = substr(mb_strtolower(rtrim($name, '.')), 0, 3);

        return (int) array_search($short, ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
    }

    private static function fieldNamed(string $name): string
    {
        $name = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
        foreach (self::FIELDS as $field => $names) {
            if (in_array($name, $names, true)) {
                return $field;
            }
        }

        return 'style';
    }

    private static function kindNamed(string $name): string
    {
        $name = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
        foreach (self::KINDS as $kind => $names) {
            if (in_array($name, $names, true)) {
                return $kind;
            }
        }

        return 'orders';
    }

    /** The text without the STOP_WORDS before and after the rest ("i am searching for supplier list" is "supplier"). */
    private static function trimStopWords(string $text): string
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $isStop = fn (string $word) => in_array(mb_strtolower(trim($word, ",.?!")), self::STOP_WORDS, true);
        // A status phrase is kept whole: "in progress" is not "progress".
        $statuses = self::alternation(array_keys(self::STATUSES));
        $startsStatus = fn () => (bool) preg_match("/^(?:{$statuses})\b/iu", implode(' ', $words));
        $endsStatus = fn () => (bool) preg_match("/\b(?:{$statuses})[,.?!]*$/iu", implode(' ', $words));

        while ($words !== [] && $isStop($words[0]) && ! $startsStatus()) {
            array_shift($words);
        }
        while ($words !== [] && $isStop($words[count($words) - 1]) && ! $endsStatus()) {
            array_pop($words);
        }

        return implode(' ', $words);
    }

    /** Names as a regex alternation, the longest first, spaces matching any whitespace. */
    private static function alternation(array $names): string
    {
        usort($names, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        return implode('|', array_map(fn (string $name) => str_replace('\ ', '\s+', preg_quote($name, '/')), $names));
    }

    private static function unquote(string $value): string
    {
        return trim(trim($value), '"\'');
    }

    /** The text without the first `$part`. */
    private static function cut(string $text, string $part): string
    {
        $at = mb_strpos($text, $part);

        return $at === false ? $text : trim(mb_substr($text, 0, $at).' '.mb_substr($text, $at + mb_strlen($part)));
    }
}
