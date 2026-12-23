<?php

namespace App\Services\Search;

use App\Models\ApprovalEmail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The search box: everything the user may see that matches what they typed,
 * as SearchQuery read it, in a list per kind of record (orders, customers,
 * suppliers, emails, ...). A list asked for with something it has no field
 * for ("style 34" asks nothing of suppliers) is left out, and so is one the
 * user may not open. In each list the exact matches come first (the whole
 * text equals its name or style, or the order number is the one asked for),
 * then the closest; each result says which of its fields matched.
 */
final class GlobalSearch
{
    /** The results a list shows; how many matched in all is given beside them. */
    public const LIMIT = 5;

    public const ORDER_LIMIT = 8;

    /** The rows a list reads to rank, the exact and closest matches being read first. */
    private const CANDIDATES = 50;

    public function __construct(private readonly OrderResults $orders) {}

    /**
     * { query, understood: [{ type, label, value, key? }], ignored: [words],
     * groups: [{ key, label, total, url, items: [{ kind, id, title, subtitle,
     * url, exact, matched: [{ label, value }], badges: [{ label, tone }],
     * actions: [{ label, url } or { label, query }] }] }] }. An action with
     * `query` searches that.
     *
     * When what was typed finds nothing as read, it is read more loosely, and
     * `understood` says how: words found in no record at all are left out
     * (`ignored`); a field's value is looked for anywhere in the field's list
     * ("mill for dhaka": a mill with Dhaka in its address); and when a list's
     * name was among the words, every list is searched with that name as a
     * word ("blue mill co" may be a customer).
     */
    public function search(SearchQuery $query, User $user): array
    {
        $lists = $this->lists($user);
        $raw = $query->raw;
        $ignored = [];
        $groups = $this->groupsFor($lists, $query, $user);

        if ($groups === []) {
            // Each looser reading as read, then without its words found nowhere; the first that finds anything.
            $readings = array_filter([$query->fieldsAsWords(), $query->onlyWord !== null ? $query->withoutOnly() : null]);
            $tries = [fn () => $this->withoutDeadWords($lists, $query, $user)];
            foreach ($readings as $reading) {
                $tries[] = fn () => ($found = $this->groupsFor($lists, $reading, $user)) !== [] ? ['query' => $reading, 'groups' => $found, 'ignored' => []] : null;
                $tries[] = fn () => $this->withoutDeadWords($lists, $reading, $user);
            }

            foreach ($tries as $try) {
                if ($looser = $try()) {
                    ['query' => $query, 'groups' => $groups, 'ignored' => $ignored] = $looser;
                    break;
                }
            }
        }

        return ['query' => $raw, 'understood' => $query->understood(), 'ignored' => $ignored, 'groups' => $groups];
    }

    /** Every list's results for the query, the lists with none left out. */
    private function groupsFor(array $lists, SearchQuery $query, User $user): array
    {
        if ($query->isEmpty()) {
            return [];
        }

        $groups = [];
        foreach ($lists as $list) {
            if (! $this->answers($list, $query)) {
                continue;
            }

            $group = $list['key'] === 'emails' ? $this->emails($list, $query, $user) : $this->group($list, $query, $user);
            if ($group['total'] > 0) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /**
     * The query without the words that, on their own, are in no record the
     * user may see ("i", "searching"... in a sentence, or a misspelling):
     * { query, groups, ignored }, or null when that changes nothing or still
     * finds nothing. What is kept must have a word of three letters or more,
     * or a number: "co" alone is in every ".com" address.
     */
    private function withoutDeadWords(array $lists, SearchQuery $query, User $user): ?array
    {
        if ($query->terms === []) {
            return null;
        }

        $alive = array_values(array_filter($query->terms, fn (string $term) => $this->finds($lists, $query->withTerms([$term]), $user)));
        $enough = array_filter($alive, fn (string $term) => mb_strlen($term) >= 3 || ctype_digit($term));
        if ($enough === [] || count($alive) === count($query->terms)) {
            return null;
        }

        $fewer = $query->withTerms($alive);
        $groups = $this->groupsFor($lists, $fewer, $user);

        return $groups === [] ? null : ['query' => $fewer, 'groups' => $groups, 'ignored' => array_values(array_diff($query->terms, $alive))];
    }

    /** Whether any list finds anything for the query. */
    private function finds(array $lists, SearchQuery $query, User $user): bool
    {
        foreach ($lists as $list) {
            if (! $this->answers($list, $query)) {
                continue;
            }

            $parts = $list['key'] === 'emails' ? [$this->sentEmails($user), ...($query->mine ? [] : [$this->receivedEmails()])] : [$list];
            foreach ($parts as $part) {
                if ($this->rows($part, $query, $user)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The lists the user may see, in the order they are shown. Each: key,
     * label, url (its page), criteria (what of a query it can answer besides
     * words; see criteria()), and how it is searched (see run()).
     */
    private function lists(User $user): array
    {
        $lists = [];

        if ($this->orders->visibleTo($user)) {
            $lists[] = $this->orders->list($user);
        }

        if ($user->can('read-customers')) {
            $lists[] = [
                'key' => 'customers',
                'label' => 'Customers',
                'url' => '/customer',
                'model' => Customer::class,
                'criteria' => ['field:customer'],
                'columns' => ['name' => 'Name'],
                'fields' => ['customer' => ['name']],
                'withCount' => ['orders'],
                'item' => fn (Customer $customer) => [
                    'title' => $customer->name,
                    'subtitle' => self::count($customer->orders_count, 'order'),
                    'url' => $user->can('update-customers') ? "/customer/{$customer->id}/edit" : '/customer',
                    'actions' => $this->ordersAction('customer', $customer->name, $customer->orders_count),
                ],
            ];
        }

        if ($user->can('read-buying-offices')) {
            $lists[] = [
                'key' => 'buying_offices',
                'label' => 'Buying offices',
                'url' => '/buying-office',
                'model' => BuyingOffice::class,
                'criteria' => ['field:buying_office'],
                'columns' => ['name' => 'Name'],
                'fields' => ['buying_office' => ['name']],
                'withCount' => ['orders'],
                'item' => fn (BuyingOffice $office) => [
                    'title' => $office->name,
                    'subtitle' => self::count($office->orders_count, 'order'),
                    'url' => $user->can('update-buying-offices') ? "/buying-office/{$office->id}/edit" : '/buying-office',
                    'actions' => $this->ordersAction('buying office', $office->name, $office->orders_count),
                ],
            ];
        }

        if ($user->can('read-suppliers')) {
            $lists[] = [
                'key' => 'suppliers',
                'label' => 'Suppliers',
                'url' => '/supplier',
                'model' => Supplier::class,
                'criteria' => ['email', 'field:supplier', 'field:category', 'field:phone'],
                'columns' => ['name' => 'Name', 'contact_person' => 'Contact', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address', 'category.name' => 'Category'],
                // A supplier "for down" is one in the Down category; asked for by name, the name is what makes it exact.
                'fields' => ['supplier' => ['name', 'contact_person', 'category.name'], 'category' => ['category.name'], 'phone' => ['phone']],
                'emailColumns' => ['email'],
                'with' => ['category:id,name'],
                'item' => fn (Supplier $supplier) => [
                    'title' => $supplier->name,
                    'subtitle' => self::join([$supplier->category?->name, $supplier->contact_person, $supplier->email, $supplier->phone]),
                    'url' => $user->can('update-suppliers') ? "/supplier/{$supplier->id}/edit" : '/supplier',
                    'actions' => $this->ordersAction('supplier', $supplier->name),
                ],
            ];
        }

        if ($user->can('read-fabric-mills')) {
            $lists[] = [
                'key' => 'fabric_mills',
                'label' => 'Fabric mills',
                'url' => '/fabric-mill',
                'model' => FabricMill::class,
                'criteria' => ['email', 'field:fabric_mill', 'field:phone'],
                'columns' => ['name' => 'Name', 'contact_person' => 'Contact', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address'],
                'fields' => ['fabric_mill' => ['name', 'contact_person'], 'phone' => ['phone']],
                'emailColumns' => ['email'],
                'withCount' => ['orders'],
                'item' => fn (FabricMill $mill) => [
                    'title' => $mill->name,
                    'subtitle' => self::join([$mill->contact_person, $mill->email, $mill->phone, self::count($mill->orders_count, 'order')]),
                    'url' => $user->can('update-fabric-mills') ? "/fabric-mill/{$mill->id}/edit" : '/fabric-mill',
                    'actions' => $this->ordersAction('mill', $mill->name, $mill->orders_count),
                ],
            ];
        }

        if ($user->can('read-supplier-categories')) {
            $lists[] = [
                'key' => 'categories',
                'label' => 'Supplier categories',
                'url' => '/supplier-category',
                'model' => SupplierCategory::class,
                'criteria' => ['field:category'],
                'columns' => ['name' => 'Name'],
                'fields' => ['category' => ['name']],
                'withCount' => ['suppliers'],
                'item' => fn (SupplierCategory $category) => [
                    'title' => $category->name,
                    'subtitle' => self::count($category->suppliers_count, 'supplier'),
                    'url' => $user->can('update-supplier-categories') ? "/supplier-category/{$category->id}/edit" : '/supplier-category',
                    'actions' => $category->suppliers_count > 0 && $user->can('read-suppliers')
                        ? [['label' => 'Its suppliers', 'query' => 'suppliers category: '.self::quote($category->name)]]
                        : [],
                ],
            ];
        }

        if ($user->can('read-users')) {
            $lists[] = [
                'key' => 'users',
                'label' => 'Users',
                'url' => '/users',
                'model' => User::class,
                'criteria' => ['email', 'field:merchandiser', 'field:phone'],
                'columns' => ['name' => 'Name', 'email' => 'Email', 'phone_number' => 'Phone', 'company_name' => 'Company'],
                'fields' => ['merchandiser' => ['name', 'email'], 'phone' => ['phone_number']],
                'emailColumns' => ['email'],
                'with' => ['roles:id,name'],
                'item' => fn (User $found) => [
                    'title' => $found->name,
                    'subtitle' => self::join([$found->email, $found->roles->pluck('name')->join(', ') ?: 'No role', $found->phone_number]),
                    'url' => $user->can('update-users') || $found->is($user) ? "/users/{$found->id}/edit" : '/users',
                    'actions' => $this->ordersAction('merchandiser', $found->name),
                ],
            ];
        }

        if ($user->can('read-orders')) {
            $lists[] = ['key' => 'emails', 'label' => 'Emails', 'url' => '/email', 'criteria' => ['order', 'mine', 'email', 'date']];
        }

        if ($user->can('read-approval-email')) {
            $lists[] = [
                'key' => 'approval_emails',
                'label' => 'Approval emails',
                'url' => '/approval-email',
                'model' => ApprovalEmail::class,
                'criteria' => ['email'],
                'columns' => ['email' => 'Email'],
                'emailColumns' => ['email'],
                'primary' => 'email',
                'item' => fn (ApprovalEmail $approval) => [
                    'title' => $approval->email,
                    'subtitle' => 'Gets the approval emails',
                    'url' => $user->can('update-approval-email') ? "/approval-email/{$approval->id}/edit" : '/approval-email',
                ],
            ];
        }

        if ($user->can('read-roles')) {
            $lists[] = [
                'key' => 'roles',
                'label' => 'Roles',
                'url' => '/roles',
                'model' => Role::class,
                'criteria' => [],
                'columns' => ['name' => 'Name', 'slug' => 'Slug'],
                'withCount' => ['users'],
                'item' => fn (Role $role) => [
                    'title' => $role->name,
                    'subtitle' => self::count($role->users_count, 'user'),
                    'url' => $user->can('update-roles') ? "/roles/{$role->id}/edit" : '/roles',
                ],
            ];
        }

        return $lists;
    }

    /** Whether the list can answer everything the query asks besides words, and is the one asked for if one was. */
    private function answers(array $list, SearchQuery $query): bool
    {
        return ($query->only === null || $query->only === $list['key'])
            && array_diff(self::criteria($query), $list['criteria']) === [];
    }

    /** What the query asks besides words: order, mine, email, date, status, and field:{name} for each field. */
    private static function criteria(SearchQuery $query): array
    {
        return array_merge(
            $query->orderId !== null ? ['order'] : [],
            $query->mine ? ['mine'] : [],
            $query->emails !== [] ? ['email'] : [],
            $query->date !== null ? ['date'] : [],
            $query->statuses !== [] ? ['status'] : [],
            array_map(fn (string $field) => "field:{$field}", array_keys($query->fields)),
        );
    }

    /** One list's results. */
    private function group(array $list, SearchQuery $query, User $user): array
    {
        $found = $this->run($list, $query, $user);
        $limit = $list['limit'] ?? self::LIMIT;

        return [
            'key' => $list['key'],
            'label' => $list['label'],
            'total' => $found['total'],
            'url' => $list['url'],
            'items' => $found['ranked']->take($limit)->map(fn (array $hit) => $this->item($list, $hit))->values()->all(),
        ];
    }

    /** The sent emails and the received ones, as one list. */
    private function emails(array $list, SearchQuery $query, User $user): array
    {
        $sent = $this->run($this->sentEmails($user), $query, $user);
        // Received emails are nobody's own.
        $received = $query->mine ? ['total' => 0, 'ranked' => collect()] : $this->run($this->receivedEmails(), $query, $user);
        $lists = ['sent' => $this->sentEmails($user), 'received' => $this->receivedEmails()];

        $hits = $sent['ranked']->map(fn (array $hit) => [...$hit, 'list' => 'sent'])
            ->concat($received['ranked']->map(fn (array $hit) => [...$hit, 'list' => 'received']))
            ->sortBy([['score', 'desc'], ['at', 'desc']])
            ->take(self::LIMIT);

        return [
            'key' => $list['key'],
            'label' => $list['label'],
            'total' => $sent['total'] + $received['total'],
            'url' => $list['url'],
            'items' => $hits->map(fn (array $hit) => $this->item($lists[$hit['list']], $hit))->values()->all(),
        ];
    }

    private function sentEmails(User $user): array
    {
        return [
            'key' => 'sent_email',
            'model' => OrderSupplierEmail::class,
            'columns' => ['subject' => 'Subject', 'recipients' => 'To', 'cc' => 'Cc', 'from_address' => 'From', 'message' => 'Text', 'order.style' => 'Style'],
            'primary' => 'subject',
            'emailColumns' => ['recipients', 'cc', 'from_address'],
            'with' => ['order:id,style,item_name'],
            'constrain' => function (Builder $emails, SearchQuery $query) use ($user) {
                $query->orderId !== null && $emails->where('order_id', $query->orderId);
                $query->mine && $emails->where('sent_by', $user->id);
                $query->date !== null && $emails->whereBetween('created_at', self::utcRange($query->date));
            },
            'at' => fn (OrderSupplierEmail $email) => $email->created_at,
            'item' => fn (OrderSupplierEmail $email) => [
                'title' => $email->subject ?: '(no subject)',
                'subtitle' => self::join(['To '.self::addresses($email->recipients, 1), self::when($email->created_at), self::styleOf($email->order)]),
                'url' => '/email?'.http_build_query(['folder' => 'sent', 'open' => $email->id]),
                'badges' => [$email->status === OrderSupplierEmail::STATUS_FAILED ? ['label' => 'Not sent', 'tone' => 'red'] : ['label' => 'Sent', 'tone' => 'blue']],
            ],
        ];
    }

    private function receivedEmails(): array
    {
        return [
            'key' => 'received_email',
            'model' => OrderSupplierReply::class,
            'columns' => ['subject' => 'Subject', 'from_name' => 'From', 'from_address' => 'From', 'to' => 'To', 'cc' => 'Cc', 'body' => 'Text', 'order.style' => 'Style'],
            'primary' => 'subject',
            'emailColumns' => ['from_address', 'to', 'cc'],
            'with' => ['order:id,style,item_name'],
            'constrain' => function (Builder $replies, SearchQuery $query) {
                $query->orderId !== null && $replies->where('order_id', $query->orderId);
                $query->date !== null && $replies->whereBetween('received_at', self::utcRange($query->date));
            },
            'at' => fn (OrderSupplierReply $reply) => $reply->received_at,
            'item' => fn (OrderSupplierReply $reply) => [
                'title' => $reply->subject ?: '(no subject)',
                'subtitle' => self::join(['From '.($reply->from_name ?: $reply->from_address), self::when($reply->received_at), self::styleOf($reply->order)]),
                'url' => '/email?'.http_build_query(['folder' => 'inbox', 'open' => $reply->id, 'search' => $reply->subject]),
                'badges' => [$reply->read_at === null ? ['label' => 'Unread', 'tone' => 'amber'] : ['label' => 'Received', 'tone' => 'slate']],
            ],
        ];
    }

    /**
     * Searches one list: { total, ranked: [{ row, score, exact, matched, at }] },
     * the best first. Every word must be found in one of its `columns` (a
     * related model's as "relation.column"), each field's value in its
     * `fields` columns, each email in its `emailColumns`; `constrain` adds
     * what else the list can be asked (order, date, status, ...) and `term`
     * more places a word may be found.
     */
    private function run(array $list, SearchQuery $query, User $user): array
    {
        $rows = $this->rows($list, $query, $user);

        $total = (clone $rows)->count();
        if ($total === 0) {
            return ['total' => 0, 'ranked' => collect()];
        }

        $primary = $list['primary'] ?? 'name';
        isset($list['first']) && ($list['first'])($rows, $query);
        self::exactFirst($rows, $primary, $query->phrase());

        $ranked = $rows->with($list['with'] ?? [])
            ->withCount($list['withCount'] ?? [])
            ->limit(self::CANDIDATES)
            ->get()
            ->map(function (Model $row) use ($list, $query, $primary) {
                $hit = self::rank($row, $list, $primary, $query);
                if (isset($list['rank'])) {
                    $more = ($list['rank'])($row, $query);
                    $hit['score'] += $more['score'];
                    $hit['exact'] = $hit['exact'] || $more['exact'];
                    $hit['matched'] = [...$more['matched'], ...$hit['matched']];
                }

                return ['row' => $row, 'at' => isset($list['at']) ? ($list['at'])($row)?->getTimestamp() : $row->getKey(), ...$hit];
            })
            ->sortBy([['exact', 'desc'], ['score', 'desc'], ['at', 'desc']])
            ->values();

        return ['total' => $total, 'ranked' => $ranked];
    }

    /** The list's rows the query asks for, in no order (see run()). */
    private function rows(array $list, SearchQuery $query, User $user): Builder
    {
        /** @var Builder $rows */
        $rows = $list['model']::query();

        foreach ($query->fields as $field => $value) {
            $rows->where(fn (Builder $where) => self::anyLike($where, $list['fields'][$field] ?? [], $value));
        }
        foreach ($query->emails as $email) {
            $rows->where(fn (Builder $where) => self::anyLike($where, $list['emailColumns'] ?? [], $email));
        }
        foreach ($query->terms as $term) {
            $rows->where(function (Builder $where) use ($list, $term) {
                self::anyLike($where, array_keys($list['columns']), $term);
                isset($list['term']) && ($list['term'])($where, $term);
            });
        }
        isset($list['constrain']) && ($list['constrain'])($rows, $query, $user);

        return $rows;
    }

    /** A result as the search box shows it. */
    private function item(array $list, array $hit): array
    {
        $row = $hit['row'];
        $shown = ($list['item'])($row);

        return array_filter([
            'kind' => $list['kind'] ?? Str::singular($list['key']),
            'id' => $row->getKey(),
            'title' => $shown['title'],
            'subtitle' => $shown['subtitle'] ?? '',
            'url' => $shown['url'],
            'exact' => $hit['exact'],
            'matched' => collect($hit['matched'])
                ->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])
                ->values()
                ->take(4)
                ->all(),
            'badges' => $shown['badges'] ?? [],
            // An order's departments: [{ label, done }].
            'steps' => $shown['steps'] ?? null,
            'actions' => $shown['actions'] ?? [],
        ], fn ($value) => $value !== null);
    }

    /**
     * How well a row matches: { score, exact, matched: [label => value] }. A
     * word or value equal to a column scores most, then one its words start
     * with, then one inside it; in the list's primary column (its name or
     * subject) three times as much as elsewhere. Exact: the words together,
     * or a field's or email's value, equal what they were looked for in.
     */
    private static function rank(Model $row, array $list, string $primary, SearchQuery $query): array
    {
        $score = 0;
        $exact = false;
        $matched = [];

        $phrase = $query->phrase();
        if ($phrase !== '' && self::how(self::text(data_get($row, $primary)), $phrase) === 3) {
            $score += 300;
            $exact = true;
        }

        foreach ($query->terms as $term) {
            foreach ($list['columns'] as $column => $label) {
                $value = self::text(data_get($row, $column));
                $how = self::how($value, $term);
                if ($how > 0) {
                    $score += $how * ($column === $primary ? 30 : 10);
                    $matched[$label] ??= self::excerpt($value, $term);
                }
            }
        }

        // A field's value is exact only in the field's first column (a supplier's name, not its
        // category); an email in any of its columns, a list of addresses holding it as one.
        $looked = [];
        foreach ($query->fields as $field => $value) {
            $looked[] = [$list['fields'][$field] ?? [], $value, false];
        }
        foreach ($query->emails as $email) {
            $looked[] = [$list['emailColumns'] ?? [], $email, true];
        }
        foreach ($looked as [$columns, $value, $isEmail]) {
            foreach ($columns as $index => $column) {
                $text = self::text(data_get($row, $column));
                $how = self::how($text, $value);
                if ($how > 0) {
                    $score += $how * ($index === 0 ? 30 : 10);
                    $exact = $exact
                        || ($how === 3 && ($isEmail || $index === 0))
                        || ($isEmail && $how === 2 && str_contains(mb_strtolower($text), '<'.mb_strtolower($value).'>'));
                    $matched[$list['columns'][$column] ?? Str::headline(Str::afterLast($column, '.'))] ??= self::excerpt($text, $value);
                }
            }
        }

        return ['score' => $score, 'exact' => $exact, 'matched' => $matched];
    }

    /** 3: the value is the term; 2: the value or one of its words starts with it; 1: it is inside; 0: not there. Case is ignored. */
    public static function how(string $value, string $term): int
    {
        $value = mb_strtolower(trim($value));
        $term = mb_strtolower(trim($term));

        if ($value === '' || $term === '') {
            return 0;
        }
        if ($value === $term) {
            return 3;
        }
        if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'/u', $value)) {
            return 2;
        }

        return str_contains($value, $term) ? 1 : 0;
    }

    /**
     * Where any of the columns (a related model's as "relation.column")
     * contains the value. LIKE ignores case in both MariaDB and SQLite; the
     * value's own % and _ are matched as they are.
     */
    public static function anyLike(Builder $query, array $columns, string $value): void
    {
        $pattern = '%'.self::escape($value).'%';

        foreach ($columns as $column) {
            if (str_contains($column, '.')) {
                [$relation, $field] = explode('.', $column, 2);
                $query->orWhereHas($relation, fn (Builder $related) => self::like($related, $field, $pattern));
            } else {
                self::like($query, $column, $pattern, 'or');
            }
        }

        // No column to look in: nothing matches.
        $columns === [] && $query->whereRaw('1 = 0');
    }

    private static function like(Builder $query, string $column, string $pattern, string $boolean = 'and'): void
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->getModel()->qualifyColumn($column));
        $query->whereRaw("{$wrapped} like ? escape '!'", [$pattern], $boolean);
    }

    public static function escape(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /** The rows whose primary column is the phrase first, then those starting with it, then the newest. */
    private static function exactFirst(Builder $query, string $column, string $phrase): void
    {
        if ($phrase !== '') {
            $wrapped = $query->getQuery()->getGrammar()->wrap($query->getModel()->qualifyColumn($column));
            $query->orderByRaw("case when lower({$wrapped}) = lower(?) then 0 when {$wrapped} like ? escape '!' then 1 else 2 end", [$phrase, self::escape($phrase).'%']);
        }

        $query->orderByDesc($query->getModel()->getQualifiedKeyName());
    }

    /** The local days of the range as UTC times, from its first moment to its last. */
    public static function utcRange(array $date): array
    {
        $zone = SearchQuery::timezone();

        return [
            Carbon::parse($date['from'], $zone)->startOfDay()->utc()->toDateTimeString(),
            Carbon::parse($date['to'], $zone)->endOfDay()->utc()->toDateTimeString(),
        ];
    }

    /** "Orders" searching the record's name in the field, when it has orders the user may see. */
    private function ordersAction(string $field, string $name, ?int $count = null): array
    {
        return $count === 0 ? [] : [['label' => 'Its orders', 'query' => "{$field}: ".self::quote($name)]];
    }

    /** A value as text: a list of addresses as "Name <address>, ...". */
    public static function text(mixed $value): string
    {
        if (is_array($value)) {
            return self::addresses($value);
        }
        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        return trim((string) $value);
    }

    /** Addresses ([{ email, name }] or plain strings) as "Name <address>, ..."; `$shown`: only that many, and "+N". */
    public static function addresses(?array $addresses, ?int $shown = null): string
    {
        $all = collect($addresses ?? [])->map(function ($address) {
            if (! is_array($address)) {
                return (string) $address;
            }
            $email = $address['email'] ?? $address['address'] ?? '';
            $name = trim((string) ($address['name'] ?? ''));

            return $name !== '' && $email !== '' ? "{$name} <{$email}>" : ($name ?: $email);
        })->filter()->values();

        if ($shown === null || $all->count() <= $shown) {
            return $all->join(', ');
        }

        return $all->take($shown)->join(', ').' +'.($all->count() - $shown);
    }

    /** The part of a long value around the term; a short value whole. */
    private static function excerpt(string $value, string $term): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));
        if (mb_strlen($value) <= 80) {
            return $value;
        }

        $at = mb_stripos($value, $term);
        $start = max(0, ($at === false ? 0 : $at) - 30);

        return ($start > 0 ? '…' : '').mb_substr($value, $start, 80).($start + 80 < mb_strlen($value) ? '…' : '');
    }

    private static function when(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone(SearchQuery::timezone())->format('j M Y, g:i a');
    }

    private static function styleOf(?Model $order): ?string
    {
        return $order ? "Style {$order->style}" : null;
    }

    /** "1 order", "3 orders" (Str::plural's own count needs the intl extension). */
    private static function count(int $count, string $noun): string
    {
        return $count.' '.Str::plural($noun, $count);
    }

    /** The parts there are, joined with " · ". */
    public static function join(array $parts): string
    {
        return implode(' · ', array_filter(array_map(fn ($part) => is_string($part) ? trim($part) : $part, $parts), fn ($part) => filled($part)));
    }

    private static function quote(string $value): string
    {
        return '"'.str_replace('"', '', $value).'"';
    }
}
