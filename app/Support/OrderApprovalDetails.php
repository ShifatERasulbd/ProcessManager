<?php

namespace App\Support;

use App\Models\CadEntry;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Sample;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Everything a superior needs to approve an order, for the approval email
 * (OrderApprovalMail): its key figures, then one section per part of the
 * process: the order, its costing, its sourcing, IE & Technical, CAD, the
 * sample and the files the buyer sent. Every value is ready to show ("—"
 * where nothing is given); a delay or advance carries a tone (late, early,
 * on_time) for its colour, the FOB price `strong`.
 *
 * @phpstan-type Row array{label: string, value: string, aside?: string, tone?: string|null}
 * @phpstan-type Section array{title: string, columns?: list<string>, rows: list<Row>}
 */
final class OrderApprovalDetails
{
    /** What the details are read from; loaded when missing. */
    public const RELATIONS = [
        'buyingOffice:id,name',
        'customer:id,name',
        'creator:id,name',
        'fabricMill:id,name',
        'downSupplier:id,name',
        'zipperSupplier:id,name',
        'attachments:id,order_id,type,original_name',
        'ieTechnical.authorizer:id,name',
        'cadEntry.creator:id,name',
        'cadEntry.signer:id,name',
        'sample.creator:id,name',
    ];

    private const NONE = '—';

    /** @return array{figures: list<array{label: string, value: string}>, sections: list<Section>} */
    public static function for(Order $order): array
    {
        $order->loadMissing(self::RELATIONS);
        $ie = $order->ieTechnical;

        return [
            'figures' => [
                ['label' => 'Quantity', 'value' => $order->order_qty !== null ? number_format($order->order_qty).' pcs' : self::NONE],
                ['label' => 'SMV', 'value' => self::smv($ie?->smv)],
                ['label' => 'CM', 'value' => self::cm($ie?->cm)],
                ['label' => 'FOB price', 'value' => self::price($order->fob_price)],
            ],
            'sections' => [
                self::order($order),
                self::costing($order),
                self::sourcing($order),
                self::ieTechnical($order, $ie),
                self::cad($order, $order->cadEntry, $ie),
                self::sample($order, $order->sample),
                self::files($order),
            ],
        ];
    }

    private static function order(Order $order): array
    {
        return ['title' => 'Order', 'rows' => [
            self::row('Order', "#{$order->id}"),
            self::row('Style', $order->style),
            self::row('Item', $order->item_name),
            self::row('Quantity', $order->order_qty !== null ? number_format($order->order_qty).' pcs' : null),
            self::row('Dev sample requirement', $order->dev_sample_qty !== null ? number_format($order->dev_sample_qty).' pcs' : null),
            self::row('Color', $order->color),
            self::row('Size', $order->size),
            self::row('Composition', $order->composition),
            self::row('Customer', $order->customer?->name),
            self::row('Buying office', $order->buyingOffice?->name),
            self::row('Merchandiser', $order->creator?->name),
            self::row('Inquiry date', self::date($order->inquiry_date)),
            self::row('Item received', implode(', ', (array) $order->item_received)),
            self::row('Created', self::date($order->requestedOn())),
        ]];
    }

    /**
     * The FOB cost for the buyer and the buyer deadline, the day the buyer
     * wants the costing by (costing_requested_date): how many days are left
     * when the email is sent, or how far past it is.
     */
    private static function costing(Order $order): array
    {
        $deadline = $order->costing_requested_date;
        $daysLeft = $deadline !== null
            ? (int) round(Carbon::parse(now(config('app.local_timezone'))->toDateString())->diffInDays($deadline->toDateString(), false))
            : null;

        $total = $order->costingTotal();

        return ['title' => 'Costing', 'rows' => [
            ['label' => 'FOB price', 'value' => self::price($order->fob_price), 'tone' => 'strong'],
            self::row('Freight cost', self::price($order->freight_cost)),
            self::row('Duty cost', self::price($order->duty_cost)),
            // The other costs the merchandiser listed, each under its own name.
            ...array_map(fn (array $cost) => self::row((string) ($cost['label'] ?? 'Other cost'), self::price($cost['amount'] ?? null)), $order->other_costs ?? []),
            ...($total !== null ? [['label' => 'Total cost', 'value' => self::price($total), 'tone' => 'strong']] : []),
            self::row('Buyer deadline', self::date($deadline)),
            match (true) {
                $daysLeft === null => self::row('Time left', null),
                $daysLeft > 0 => ['label' => 'Time left', 'value' => self::plural($daysLeft, 'day').' left', 'tone' => 'on_time'],
                $daysLeft === 0 => ['label' => 'Time left', 'value' => 'Due today', 'tone' => 'late'],
                default => ['label' => 'Time left', 'value' => self::plural(-$daysLeft, 'day').' past the deadline', 'tone' => 'late'],
            },
        ]];
    }

    private static function sourcing(Order $order): array
    {
        return ['title' => 'Sourcing', 'columns' => ['', 'Mill / supplier', 'Price'], 'rows' => [
            self::row('Fabric', $order->fabricMill?->name, self::price($order->fabric_price)),
            self::row('Down', $order->downSupplier?->name, self::price($order->down_price)),
            self::row('Zipper', $order->zipperSupplier?->name, self::price($order->zipper_price)),
        ]];
    }

    private static function ieTechnical(Order $order, ?IeTechnical $ie): array
    {
        return ['title' => 'IE & Technical', 'rows' => [
            self::row('SMV', self::smv($ie?->smv)),
            self::row('CM', self::cm($ie?->cm)),
            self::row('Requested', self::date($ie?->ie_request_date ?? $order->requestedOn())),
            self::row('Deadline', self::days($ie?->ieDeadlineDays() ?? IeTechnical::defaultDeadlineDays())),
            self::row('Received', self::date($ie?->ie_receive_date)),
            self::variance($ie?->ie_variance_days),
            self::row('Authorized on', self::date($ie?->authorized_on)),
            self::row('Authorized by', $ie?->authorizer?->name),
        ]];
    }

    /** CAD is asked the day the order is created and has its deadline days from then. */
    private static function cad(Order $order, ?CadEntry $cad, ?IeTechnical $ie): array
    {
        $requested = $order->requestedOn();
        $deadline = $ie?->cadDeadlineDays() ?? IeTechnical::defaultCadDeadlineDays();
        $completed = $cad?->completed_at?->copy()->setTimezone(config('app.local_timezone'))->startOfDay();
        $variance = $completed !== null
            ? (int) round(Carbon::parse($requested)->diffInDays($completed->toDateString(), false)) - $deadline
            : null;

        return ['title' => 'CAD', 'rows' => [
            self::row('Fabric consumption', $cad !== null ? CadEntry::formatConsumption($cad->fabric_consumption, $cad->fabric_consumption_unit) : null),
            self::row('Requested', self::date($requested)),
            self::row('Deadline', self::days($deadline)),
            self::row('Completed', self::date($completed)),
            self::variance($variance),
            self::row('Entered by', $cad?->creator?->name),
            // CAD's authorization: signed with the signer's signature (not shown in the email).
            self::row('Authorized on', self::date($cad?->signed_at?->copy()->setTimezone(config('app.local_timezone')))),
            self::row('Authorized by', $cad?->signed_at !== null ? $cad->signer?->name : null),
        ]];
    }

    private static function sample(Order $order, ?Sample $sample): array
    {
        $sample?->setRelation('order', $order);

        $devSample = match (true) {
            $sample === null => null,
            $sample->dev_sample_required === false => 'Not required',
            $sample->dev_sample_qty !== null => number_format($sample->dev_sample_qty).' pcs',
            default => 'Required',
        };

        return ['title' => 'Sample', 'rows' => [
            self::row('Dev sample', $devSample),
            self::row('Requested', self::date($sample?->requestedDate() ?? $order->requestedOn())),
            self::row('Deadline', self::days(Sample::deadlineDays())),
            self::row('Submitted', self::date($sample?->submission_date)),
            self::variance($sample?->variance_days),
            self::row('Submitted by', $sample?->creator?->name),
        ]];
    }

    /** The files' names, by what the buyer sent (Order::ITEM_TYPES). */
    private static function files(Order $order): array
    {
        $byType = $order->attachments->groupBy('type');
        $rows = [];

        foreach ([...Order::ITEM_TYPES, ...$byType->keys()->diff(Order::ITEM_TYPES)->all()] as $type) {
            if ($byType->has($type)) {
                $rows[] = self::row($type, $byType[$type]->pluck('original_name')->implode(', '));
            }
        }

        return ['title' => 'Files from the buyer', 'rows' => $rows !== [] ? $rows : [self::row('Files', 'None attached')]];
    }

    private static function row(string $label, mixed $value, ?string $aside = null): array
    {
        $row = ['label' => $label, 'value' => filled($value) ? (string) $value : self::NONE];

        if ($aside !== null) {
            $row['aside'] = $aside;
        }

        return $row;
    }

    /**
     * "2 days delay", "1 day advance" or "On time", as the order pages say
     * it (positive days late, negative early); "—" until it is done.
     */
    private static function variance(?int $days): array
    {
        return match (true) {
            $days === null => ['label' => 'Delay / advance', 'value' => self::NONE, 'tone' => null],
            $days > 0 => ['label' => 'Delay / advance', 'value' => self::plural($days, 'day').' delay', 'tone' => 'late'],
            $days < 0 => ['label' => 'Delay / advance', 'value' => self::plural(-$days, 'day').' advance', 'tone' => 'early'],
            default => ['label' => 'Delay / advance', 'value' => 'On time', 'tone' => 'on_time'],
        };
    }

    private static function date(CarbonInterface|string|null $date): ?string
    {
        if (blank($date)) {
            return null;
        }

        return ($date instanceof CarbonInterface ? $date : Carbon::parse($date))->format('M d, Y');
    }

    private static function days(int $days): string
    {
        return self::plural($days, 'day');
    }

    /** "$2.35", "$4.10", "$0.125": US dollars with 2 to 4 decimals, as the sourcing page shows them. */
    public static function price(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::NONE;
        }

        [$whole, $decimals] = explode('.', number_format((float) $value, 4, '.', ','));

        return '$'.$whole.'.'.str_pad(rtrim($decimals, '0'), 2, '0');
    }

    /** "18.5": up to 2 decimals. */
    private static function smv(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::NONE;
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.');
    }

    /** "$1.45". */
    private static function cm(mixed $value): string
    {
        return $value === null || $value === '' ? self::NONE : '$'.number_format((float) $value, 2, '.', ',');
    }

    /** "1 day", "3 days" (Str::plural needs the intl extension for counts). */
    private static function plural(int $count, string $noun): string
    {
        return $count.' '.($count === 1 ? $noun : "{$noun}s");
    }
}
