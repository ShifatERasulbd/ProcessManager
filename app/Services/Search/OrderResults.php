<?php

namespace App\Services\Search;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The search box's orders: found by number, style, item, composition,
 * customer, buying office, merchandiser, fabric mill or supplier, by any of
 * their dates (inquiry, buyer deadline, created, IE received or authorized, CAD
 * complete, sample submitted) and by where they stand. Each shows where it
 * stands at every department and links to the pages the user may open for it.
 * Seen by whoever reads orders or one department's sheet, which lists every
 * order too.
 */
final class OrderResults
{
    /** The fields a value may be given for ("customer: H&M"), and the columns each looks in. */
    private const FIELDS = [
        'style' => ['style'],
        'item' => ['item_name'],
        'customer' => ['customer.name'],
        'buying_office' => ['buyingOffice.name'],
        'supplier' => ['downSupplier.name', 'zipperSupplier.name'],
        'fabric_mill' => ['fabricMill.name'],
        'merchandiser' => ['creator.name', 'creator.email'],
    ];

    /** Where a word may be found, and what the result calls it. */
    private const COLUMNS = [
        'style' => 'Style',
        'item_name' => 'Item',
        'color' => 'Color',
        'size' => 'Size',
        'composition' => 'Composition',
        'customer.name' => 'Customer',
        'buyingOffice.name' => 'Buying office',
        'creator.name' => 'Merchandiser',
        'fabricMill.name' => 'Fabric mill',
        'downSupplier.name' => 'Down supplier',
        'zipperSupplier.name' => 'Zipper supplier',
    ];

    public function visibleTo(User $user): bool
    {
        return $user->can('read-orders') || $user->can('read-ie-technical') || $user->can('read-cad') || $user->can('read-samples');
    }

    /** The orders as a list of GlobalSearch (see GlobalSearch::run()). */
    public function list(User $user): array
    {
        return [
            'key' => 'orders',
            'label' => 'Orders',
            'url' => $this->listPage($user),
            'limit' => GlobalSearch::ORDER_LIMIT,
            'model' => Order::class,
            'criteria' => ['order', 'mine', 'date', 'status', ...array_map(fn (string $field) => "field:{$field}", array_keys(self::FIELDS))],
            'columns' => self::COLUMNS,
            'primary' => 'style',
            'fields' => self::FIELDS,
            'with' => [
                'customer:id,name',
                'buyingOffice:id,name',
                'creator:id,name,email',
                'fabricMill:id,name',
                'downSupplier:id,name',
                'zipperSupplier:id,name',
                'ieTechnical',
                'cadEntry',
                'sample',
            ],
            'constrain' => fn (Builder $orders, SearchQuery $query) => $this->constrain($orders, $query, $user),
            // A number may be the order's number or its quantity.
            'term' => function (Builder $where, string $term) {
                if (ctype_digit($term)) {
                    $where->orWhere('orders.id', (int) $term)->orWhere('orders.order_qty', (int) $term);
                }
            },
            'first' => function (Builder $orders, SearchQuery $query) {
                $number = $query->orderId ?? (ctype_digit($query->phrase()) ? (int) $query->phrase() : null);
                $number !== null && $orders->orderByRaw('case when orders.id = ? then 0 else 1 end', [$number]);
            },
            'rank' => fn (Order $order, SearchQuery $query) => $this->rank($order, $query),
            'item' => fn (Order $order) => $this->item($order, $user),
        ];
    }

    private function constrain(Builder $orders, SearchQuery $query, User $user): void
    {
        if ($query->orderId !== null) {
            $orders->whereKey($query->orderId);
        }
        if ($query->mine) {
            $orders->where('orders.created_by', $user->id);
        }
        if ($query->date !== null) {
            $orders->where(fn (Builder $where) => $this->onDates($where, $query->date));
        }
        foreach ($query->statuses as $status) {
            $this->standing($orders, $status);
        }
    }

    /** Orders with any of their dates in the range. */
    private function onDates(Builder $where, array $date): void
    {
        $utc = GlobalSearch::utcRange($date);
        $between = fn (string $column) => fn (Builder $query) => $query->whereDate($column, '>=', $date['from'])->whereDate($column, '<=', $date['to']);

        $where->where($between('orders.inquiry_date'))
            ->orWhere($between('orders.costing_requested_date'))
            ->orWhereBetween('orders.created_at', $utc)
            ->orWhereHas('ieTechnical', fn (Builder $ie) => $ie->where(fn (Builder $query) => $query->where($between('ie_receive_date'))->orWhere($between('authorized_on'))))
            ->orWhereHas('cadEntry', fn (Builder $cad) => $cad->whereBetween('completed_at', $utc))
            ->orWhereHas('sample', fn (Builder $sample) => $sample->where($between('submission_date')));
    }

    /** Orders standing where the status says (see SearchQuery::STATUSES). */
    private function standing(Builder $orders, string $status): void
    {
        match ($status) {
            'approved' => $orders->approved(),
            'unapproved' => $orders->unapproved(),
            'awaiting_approval' => $orders->awaitingApproval(),
            'in_progress' => $orders->unapproved()->whereNot(fn (Builder $query) => $query->readyForApproval()),
            'sourcing_incomplete' => $orders->sourcingIncomplete(),
            'sourcing_complete' => $orders->whereNot(fn (Builder $query) => $query->sourcingIncomplete()),
            'ie_pending' => $orders->whereDoesntHave('ieTechnical', fn (Builder $ie) => $ie->whereNotNull('authorized_on')),
            'ie_done' => $orders->ieAuthorized(),
            'cad_pending' => $orders->whereDoesntHave('cadEntry', fn (Builder $cad) => $cad->complete()),
            'cad_done' => $orders->cadComplete(),
            'sample_pending' => $orders->whereDoesntHave('sample', fn (Builder $sample) => $sample->whereNotNull('submission_date')),
            'sample_done' => $orders->sampleSubmitted(),
            default => null,
        };
    }

    /** What GlobalSearch's ranking cannot tell: the order's number, quantity and dates. */
    private function rank(Order $order, SearchQuery $query): array
    {
        $score = 0;
        $exact = false;
        $matched = [];

        if ($query->orderId === $order->id) {
            $score += 1000;
            $exact = true;
            $matched['Order'] = "#{$order->id}";
        }

        foreach ($query->terms as $term) {
            if (! ctype_digit($term)) {
                continue;
            }
            if ((int) $term === $order->id) {
                $score += 200;
                $exact = $exact || $query->phrase() === $term;
                $matched['Order'] = "#{$order->id}";
            }
            if ((int) $term === $order->order_qty) {
                $score += 20;
                $matched['Quantity'] = number_format($order->order_qty).' pcs';
            }
        }

        if ($query->date !== null) {
            foreach ($this->dates($order) as $label => $day) {
                if ($day !== null && $day >= $query->date['from'] && $day <= $query->date['to']) {
                    $score += 50;
                    $matched[$label] = Carbon::parse($day)->format('j M Y');
                }
            }
        }

        return ['score' => $score, 'exact' => $exact, 'matched' => $matched];
    }

    /** Its dates as local days (Y-m-d), by what each is. */
    private function dates(Order $order): array
    {
        $local = SearchQuery::timezone();
        $day = fn ($value) => match (true) {
            $value instanceof Carbon => $value->toDateString(),
            filled($value) => substr((string) $value, 0, 10),
            default => null,
        };

        return [
            'Inquiry' => $day($order->inquiry_date),
            'Buyer deadline' => $day($order->costing_requested_date),
            'Created' => $order->requestedOn(),
            'IE received' => $day($order->ieTechnical?->ie_receive_date),
            'IE authorized' => $day($order->ieTechnical?->authorized_on),
            'CAD complete' => $order->cadEntry?->completed_at?->copy()->setTimezone($local)->toDateString(),
            'Sample submitted' => $day($order->sample?->submission_date),
        ];
    }

    private function item(Order $order, User $user): array
    {
        $steps = [
            ['label' => 'IE', 'done' => $order->ieTechnical?->authorized_on !== null],
            ['label' => 'CAD', 'done' => (bool) $order->cadEntry?->isComplete()],
            ['label' => 'Sample', 'done' => $order->sample?->submission_date !== null],
        ];
        $missing = count($order->missingSourcing());
        $total = count(Order::SOURCING_COLUMNS);
        $steps[] = ['label' => 'Sourcing', 'done' => $missing === 0];

        if ($order->approval === Order::APPROVAL_APPROVED) {
            $standing = ['label' => 'Approved', 'tone' => 'emerald'];
        } elseif (collect($steps)->every('done')) {
            $standing = ['label' => 'Pending approval', 'tone' => 'amber'];
        } else {
            $standing = ['label' => 'In progress', 'tone' => 'blue'];
        }

        $actions = $this->actions($order, $user);

        return [
            'title' => "Style {$order->style}".($order->item_name ? " · {$order->item_name}" : ''),
            'subtitle' => GlobalSearch::join([
                "Order #{$order->id}",
                $order->customer?->name,
                $order->buyingOffice?->name,
                $order->order_qty ? number_format($order->order_qty).' pcs' : null,
                $order->inquiry_date ? 'Inquiry '.$order->inquiry_date->format('j M Y') : null,
            ]),
            'url' => $user->can('read-orders') ? "/order/{$order->id}" : ($actions[0]['url'] ?? $this->listPage($user)),
            'badges' => array_values(array_filter([
                $standing,
                $missing > 0 ? ['label' => 'Sourcing '.($total - $missing)."/{$total}", 'tone' => 'slate'] : null,
            ])),
            'steps' => $steps,
            'actions' => $actions,
        ];
    }

    /** The pages for this order the user may open, besides its details. */
    private function actions(Order $order, User $user): array
    {
        $actions = [];

        if ($user->can('update-orders')) {
            $actions[] = ['label' => 'Sourcing', 'url' => "/order/{$order->id}/sourcing"];
        }
        if ($user->can('update-ie-technical')) {
            $actions[] = ['label' => 'IE', 'url' => "/ie-technical/{$order->id}/edit"];
        }
        if ($order->cadEntry && $user->can('update-cad')) {
            $actions[] = ['label' => 'CAD', 'url' => "/cad/{$order->cadEntry->id}/edit"];
        } elseif (! $order->cadEntry && $user->can('create-cad')) {
            $actions[] = ['label' => 'Add CAD', 'url' => "/cad/add?order={$order->id}"];
        }
        if ($order->sample) {
            $order->sample->setRelation('order', $order);
            if ($order->sample->canBeChangedBy($user)) {
                $actions[] = ['label' => 'Sample', 'url' => "/sample/{$order->sample->id}/edit"];
            }
        } elseif ($user->can('create-samples')) {
            $actions[] = ['label' => 'Add sample', 'url' => "/sample/add?order={$order->id}"];
        }
        // Suppliers are emailed about approved orders.
        if ($order->approval === Order::APPROVAL_APPROVED && $user->can('update-orders')) {
            $actions[] = ['label' => 'Email suppliers', 'url' => "/order/{$order->id}/email-suppliers"];
        }

        return $actions;
    }

    private function listPage(User $user): string
    {
        return match (true) {
            $user->can('read-orders') => '/order',
            $user->can('read-ie-technical') => '/ie-technical',
            $user->can('read-cad') => '/cad',
            default => '/sample',
        };
    }
}
