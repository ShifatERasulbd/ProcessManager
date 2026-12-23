<?php

namespace App\Http\Controllers;

use App\Models\IeTechnical;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Deadline page: each order's IE and CAD deadline, in days. Both run from
 * the day the order is created, when the departments are asked side by side
 * (Order::requestedOn): IE's to the day IE sends SMV & CM back, CAD's to the
 * day CAD gives the fabric consumption. They are kept with the order's IE Technical procedure
 * (ie_technicals.ie_deadline_days, cad_deadline_days); an order without one
 * of its own has the standard days in config (see IeTechnical). Adding a
 * deadline gives an order its own, deleting it takes the order back to the
 * standard days.
 */
class DeadlineController extends Controller
{
    private const MAX_DAYS = 365;

    private const RELATIONS = [
        'buyingOffice:id,name',
        'customer:id,name',
        'ieTechnical',
        'cadEntry:id,order_id,completed_at',
    ];

    /** Every order with its deadlines, newest inquiry first, and the standard days: { orders, standard }. */
    public function index(): JsonResponse
    {
        $orders = Order::query()
            ->with(self::RELATIONS)
            ->orderByDesc('inquiry_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => $this->present($order));

        return response()->json(['orders' => $orders, 'standard' => $this->standard()]);
    }

    /** { order, standard }. */
    public function show(Order $order): JsonResponse
    {
        return response()->json($this->details($order));
    }

    /** Gives an order that has the standard days a deadline of its own. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(
            ['order_id' => ['required', 'integer'], ...$this->rules()],
            ['order_id.required' => 'Pick the order.', ...$this->messages()],
            $this->attributeNames(),
        );

        $order = Order::query()->find($validated['order_id']);
        if ($order === null) {
            throw ValidationException::withMessages(['order_id' => 'This order does not exist or was deleted.']);
        }

        DB::transaction(function () use ($order, $validated) {
            $record = $this->lockedRecord($order);

            if ($record->hasOwnDeadline()) {
                throw ValidationException::withMessages(['order_id' => 'This order already has its own deadline. Edit it instead.']);
            }

            $this->save($record, $validated);
        });

        return response()->json($this->details($order), 201);
    }

    /** Changes the order's deadlines; a blank one is the standard days. */
    public function update(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate($this->rules(), $this->messages(), $this->attributeNames());

        DB::transaction(fn () => $this->save($this->lockedRecord($order), $validated));

        return response()->json($this->details($order));
    }

    /** Takes the order back to the standard days. */
    public function destroy(Order $order): JsonResponse
    {
        DB::transaction(fn () => $this->save($this->lockedRecord($order), ['ie_days' => null, 'cad_days' => null]));

        $ie = IeTechnical::defaultDeadlineDays();
        $cad = IeTechnical::defaultCadDeadlineDays();

        return response()->json([
            'message' => "Style {$order->style} now has the standard deadlines: IE {$ie} ".Str::plural('day', $ie).", CAD {$cad} ".Str::plural('day', $cad).'.',
        ]);
    }

    /** Blank days are the standard days; one of the two must be the order's own. */
    private function rules(): array
    {
        $days = ['nullable', 'integer', 'min:0', 'max:'.self::MAX_DAYS];

        return [
            'ie_days' => ['required_without:cad_days', ...$days],
            'cad_days' => $days,
        ];
    }

    private function messages(): array
    {
        return [
            'ie_days.required_without' => 'Enter the IE deadline, the CAD deadline or both. To use the standard days for both, delete the order\'s deadline.',
        ];
    }

    private function attributeNames(): array
    {
        return ['order_id' => 'order', 'ie_days' => 'IE deadline', 'cad_days' => 'CAD deadline'];
    }

    /** The order's procedure, locked until the transaction ends; started now if it has none. */
    private function lockedRecord(Order $order): IeTechnical
    {
        return IeTechnical::query()->where('order_id', $order->id)->lockForUpdate()->first()
            ?? IeTechnical::startFor($order);
    }

    private function save(IeTechnical $record, array $days): void
    {
        $record->ie_deadline_days = $days['ie_days'] ?? null;
        $record->cad_deadline_days = $days['cad_days'] ?? null;
        $record->save();
    }

    private function details(Order $order): array
    {
        return [
            'order' => $this->present($order->load(self::RELATIONS)),
            'standard' => $this->standard(),
        ];
    }

    /** The days an order has without a deadline of its own. */
    private function standard(): array
    {
        return [
            'ie_days' => IeTechnical::defaultDeadlineDays(),
            'cad_days' => IeTechnical::defaultCadDeadlineDays(),
        ];
    }

    /**
     * The order, its own deadlines (null: the standard days), and when each
     * clock starts and stops: IE's from the request date to the receive
     * date, CAD's from the day the order was created to the entry being
     * complete. When IE authorized the SMV & CM is shown too.
     */
    private function present(Order $order): array
    {
        $record = $order->ieTechnical;

        return [
            'id' => $order->id,
            'style' => $order->style,
            'item_name' => $order->item_name,
            'inquiry_date' => $order->inquiry_date?->format('Y-m-d'),
            'approval' => $order->approval,
            'buying_office' => $order->buyingOffice?->only(['id', 'name']),
            'customer' => $order->customer?->only(['id', 'name']),
            'ie_days' => $record?->ie_deadline_days,
            'cad_days' => $record?->cad_deadline_days,
            'ie_request_date' => $record?->ie_request_date?->format('Y-m-d') ?? IeTechnical::requestDateFor($order),
            'ie_receive_date' => $record?->ie_receive_date?->format('Y-m-d'),
            'ie_authorized_on' => $record?->authorized_on?->format('Y-m-d'),
            'cad_request_date' => $order->requestedOn(),
            'cad_completed_at' => $order->cadEntry?->completed_at,
        ];
    }
}
