<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Sample;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/** What the dashboard shows. */
class DashboardController extends Controller
{
    /**
     * The cards at the top of the dashboard, each only for those who may see
     * its list: `users` (read-users), `buyers` (the customers, who send the
     * orders; read-customers) and `suppliers` (read-suppliers): { total,
     * by_category: [{ id, name, count }] in name order, uncategorized }.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $summary = [];

        if ($user->can('read-users')) {
            $summary['users'] = User::query()->count();
        }

        if ($user->can('read-customers')) {
            $summary['buyers'] = Customer::query()->count();
        }

        if ($user->can('read-suppliers')) {
            $summary['suppliers'] = [
                'total' => Supplier::query()->count(),
                'by_category' => SupplierCategory::query()
                    ->withCount('suppliers')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (SupplierCategory $category) => [
                        'id' => $category->id,
                        'name' => $category->name,
                        'count' => $category->suppliers_count,
                    ]),
                'uncategorized' => Supplier::query()->whereNull('supplier_category_id')->count(),
            ];
        }

        return response()->json($summary);
    }

    /**
     * How many orders are waiting at each stage (deleted orders left out).
     * The departments work side by side from the day the order is created,
     * so one order can wait at several:
     * - approval: IE, CAD, the sample and the sourcing are all done (the end of the process), but a superior has not approved it yet;
     * - sourcing: the merchandiser has not filled in all of its sourcing yet;
     * - ie_technical: IE & Technical have not authorized its SMV & CM yet;
     * - cad: without CAD's fabric consumption yet;
     * - sample: its dev sample is not submitted yet (no sample entry).
     */
    public function pendingOrders(): JsonResponse
    {
        return response()->json([
            'total' => Order::query()->count(),
            'pending' => [
                'approval' => Order::query()->awaitingApproval()->count(),
                'sourcing' => Order::query()->sourcingIncomplete()->count(),
                'ie_technical' => Order::query()
                    ->whereDoesntHave('ieTechnical', fn (Builder $query) => $query->whereNotNull('authorized_on'))
                    ->count(),
                'cad' => Order::query()->whereDoesntHave('cadEntry', fn (Builder $query) => $query->complete())->count(),
                'sample' => Order::query()->whereDoesntHave('sample')->count(),
            ],
        ]);
    }

    /**
     * The dashboard's order tracker: where every order stands (deleted orders
     * left out), the latest update first. { can: { ie, cad, samples }, orders }.
     * Each order has:
     * - `ie_authorized`, `cad_complete`, `sample_submitted`,
     *   `sourcing_complete`: whether each department and the sourcing are
     *   done, as the Orders page gets them (all four: ready for approval);
     * - `buyer_deadline`: the day the buyer wants the costing by (Y-m-d), as
     *   the merchandiser gave it;
     * - `sourcing`: { filled, total }, of the merchandiser's sourcing columns;
     * - `ie`, `cad`, `sample`: for those who may see that department (else
     *   null), when it was asked (`requested`, the day the order was
     *   created), its `deadline_days`, and when it delivered: IE's SMV & CM
     *   `received` and `authorized_on`, CAD's fabric consumption `received`,
     *   the sample `submitted` (local dates, null until then). The merchant
     *   who created an order sees its sample, as on the order's page;
     * - `last_update`: the latest change to the order, or to a department's
     *   part of it the user may see: { at, by, what }.
     */
    public function orderProgress(Request $request): JsonResponse
    {
        $user = $request->user();
        $can = [
            'ie' => $user->can('read-ie-technical'),
            'cad' => $user->can('read-cad'),
            'samples' => $user->can('read-samples'),
        ];

        $orderChanges = $this->latestOrderChanges();

        $orders = Order::query()
            ->with([
                'buyingOffice:id,name',
                'customer:id,name',
                'creator:id,name',
                'ieTechnical.authorizer:id,name',
                'ieTechnical.editor:id,name',
                'cadEntry.editor:id,name',
                'sample.editor:id,name',
            ])
            ->get()
            ->map(fn (Order $order) => $this->progress($order, $user, $can, $orderChanges->get($order->id)))
            ->sort(fn (array $a, array $b) => [$b['last_update']['at']?->getTimestamp() ?? 0, $b['id']]
                <=> [$a['last_update']['at']?->getTimestamp() ?? 0, $a['id']])
            ->values();

        return response()->json(['can' => $can, 'orders' => $orders]);
    }

    /** One order's row of the tracker (see orderProgress). */
    private function progress(Order $order, User $user, array $can, ?Activity $orderChange): array
    {
        $ie = $order->ieTechnical;
        $cad = $order->cadEntry;
        $sample = $order->sample;
        $requestedOn = $order->requestedOn();
        $canSample = $can['samples'] || (int) $order->created_by === (int) $user->id;
        $sourcingTotal = count(Order::SOURCING_COLUMNS);

        return [
            'id' => $order->id,
            'style' => $order->style,
            'item_name' => $order->item_name,
            'order_qty' => $order->order_qty,
            'inquiry_date' => $order->inquiry_date?->format('Y-m-d'),
            'approval' => $order->approval,
            'buying_office' => $order->buyingOffice?->name,
            'customer' => $order->customer?->name,
            'merchandiser' => $order->creator?->name,
            'requested_on' => $requestedOn,
            'ie_authorized' => $ie?->authorized_on !== null,
            'cad_complete' => (bool) $cad?->isComplete(),
            'sample_submitted' => $sample?->submission_date !== null,
            'sourcing_complete' => $order->sourcing_complete,
            'buyer_deadline' => $order->costing_requested_date?->format('Y-m-d'),
            'sourcing' => [
                'filled' => $sourcingTotal - count($order->missingSourcing()),
                'total' => $sourcingTotal,
            ],
            'ie' => $can['ie'] ? [
                'requested' => $ie?->ie_request_date?->format('Y-m-d') ?? $requestedOn,
                'deadline_days' => $ie?->ieDeadlineDays() ?? IeTechnical::defaultDeadlineDays(),
                'received' => $ie?->ie_receive_date?->format('Y-m-d'),
                'smv' => $ie?->smv,
                'cm' => $ie?->cm,
                'authorized_on' => $ie?->authorized_on?->format('Y-m-d'),
                'authorized_by' => $ie?->authorized_on !== null ? $ie->authorizer?->name : null,
            ] : null,
            'cad' => $can['cad'] ? [
                'requested' => $requestedOn,
                'deadline_days' => $ie?->cadDeadlineDays() ?? IeTechnical::defaultCadDeadlineDays(),
                'received' => $cad?->completed_at?->copy()->setTimezone(config('app.local_timezone'))->toDateString(),
                'fabric_consumption' => $cad?->fabric_consumption,
                'fabric_consumption_unit' => $cad?->fabric_consumption_unit,
            ] : null,
            'sample' => $canSample ? [
                'requested' => $requestedOn,
                'deadline_days' => Sample::deadlineDays(),
                'submitted' => $sample?->submission_date?->format('Y-m-d'),
                'dev_sample_qty' => $sample?->dev_sample_qty,
            ] : null,
            'last_update' => $this->lastUpdate($order, $orderChange, $can['ie'], $can['cad'], $canSample),
        ];
    }

    /**
     * The latest of: the order's last change in the activity log (its
     * creation without one), and each department's last save the user may
     * see. IE's record is made with the order, so it counts once someone
     * has saved it.
     *
     * @return array{at: ?\Illuminate\Support\Carbon, by: ?string, what: string}
     */
    private function lastUpdate(Order $order, ?Activity $orderChange, bool $ie, bool $cad, bool $sample): array
    {
        $updates = [[
            'at' => $orderChange?->created_at ?? $order->created_at,
            'by' => $orderChange ? $orderChange->causer?->name : $order->creator?->name,
            'what' => self::describeOrderChange($orderChange),
        ]];

        if ($ie && $order->ieTechnical?->updated_by !== null) {
            $updates[] = ['at' => $order->ieTechnical->updated_at, 'by' => $order->ieTechnical->editor?->name, 'what' => 'IE Technical saved'];
        }
        if ($cad && $order->cadEntry !== null) {
            $updates[] = ['at' => $order->cadEntry->updated_at, 'by' => $order->cadEntry->editor?->name, 'what' => 'CAD entry saved'];
        }
        if ($sample && $order->sample !== null) {
            $updates[] = ['at' => $order->sample->updated_at, 'by' => $order->sample->editor?->name, 'what' => 'Sample saved'];
        }

        return collect($updates)->sortByDesc(fn (array $update) => $update['at']?->getTimestamp() ?? 0)->first();
    }

    /** "Order created", "Order updated", or what the log calls it ("Order approved", "Order files changed"...). */
    private static function describeOrderChange(?Activity $change): string
    {
        return match ($change?->description) {
            null, 'created' => 'Order created',
            'updated' => 'Order updated',
            default => $change->description,
        };
    }

    /**
     * Each order's latest entry in the activity log, with who made it, by
     * order id: one query for every order.
     *
     * @return Collection<int, Activity>
     */
    private function latestOrderChanges(): Collection
    {
        $latestIds = Activity::query()
            ->selectRaw('max(id)')
            ->where('subject_type', (new Order)->getMorphClass())
            ->groupBy('subject_id');

        return Activity::query()
            ->whereIn('id', $latestIds)
            ->with('causer')
            ->get()
            ->keyBy('subject_id');
    }
}
