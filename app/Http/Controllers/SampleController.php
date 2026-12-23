<?php

namespace App\Http\Controllers;

use App\Mail\SampleSubmittedMail;
use App\Models\CadEntry;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Sample;
use App\Models\User;
use App\Services\OrderApprovalRequest;
use App\Services\SupplierMail\SendAsUser;
use App\Support\OrderSidePanel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The Sample page, the sample department's sheet: one entry per order with its
 * dev sample requirement (always needed: the sample department gives how many
 * pieces). The submission is requested the day the merchandiser creates the
 * order, side by side with IE and CAD (Order::requestedOn), and the sample
 * department enters the day it was submitted (today unless another day is
 * given; see submissionDate); the merchant who created the order is emailed
 * when the entry is saved. Every order is listed from the day it is created; the
 * sample department need not wait for IE or CAD. When the sample is the last
 * department's part to be done, the order then waits for a superior's
 * approval, and the Approval Email addresses are asked for it
 * (OrderApprovalRequest). Once submitted, only that merchant or a super admin
 * may change or delete it (Sample::canBeChangedBy), and it stays on its
 * order. Entries of deleted orders are hidden (and come back if the order is
 * restored).
 */
class SampleController extends Controller
{
    private const ORDER_RELATIONS = [
        'order.buyingOffice:id,name',
        'order.customer:id,name',
    ];

    private const TAKEN_MESSAGE = 'This order already has a sample entry. Edit that one instead.';

    private const LOCKED_MESSAGE = 'This sample is submitted: only the merchandiser who created the order or a super admin can change it.';

    /**
     * The sheet: every order, each with `cad` (where its CAD entry stands,
     * null without one; the sample need not wait for it) and `sample` (null
     * until the sample department enters it). The latest requested (created)
     * first. Each sample says whether the signed-in user may change it
     * (`can_edit`).
     */
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with([
                'buyingOffice:id,name',
                'customer:id,name',
                'cadEntry.editor:id,name',
                'sample' => fn ($query) => $query->with(Sample::SUMMARY_RELATIONS),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => [
                ...$this->presentOrder($order),
                'cad' => $this->presentCad($order->cadEntry),
                // The entry reads its requested date from this order.
                'sample' => $order->sample ? $this->presentSample($order->sample->setRelation('order', $order), $request->user()) : null,
            ]);

        return response()->json(['orders' => $orders]);
    }

    /**
     * What the add form picks from: every order, newest inquiry first, with
     * the id of its sample entry (null without one).
     */
    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('create-samples'), 403);

        $orders = Order::query()
            ->with(['buyingOffice:id,name', 'customer:id,name', 'sample:id,order_id'])
            ->orderByDesc('inquiry_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => [
                ...$this->presentOrder($order),
                'sample_id' => $order->sample?->id,
            ]);

        return response()->json(['orders' => $orders]);
    }

    /**
     * Beside the add and edit forms, for the order picked in them: the order
     * as the merchandiser entered it with its files (`order_details`), what IE
     * & Technical (`ie_technical`) and CAD (`cad_entry`) have given for it so
     * far (null without; the sample need not wait for them), and what was
     * saved on its sample entry before (`history`, [] without one).
     */
    public function orderContext(Request $request, Order $order): JsonResponse
    {
        $this->ensureCanWork($request, $order);

        return response()->json([
            'order_details' => OrderSidePanel::details($order, "/api/samples/orders/{$order->id}/attachments"),
            'ie_technical' => OrderSidePanel::ieTechnical($order),
            'cad_entry' => OrderSidePanel::cad($order),
            'history' => OrderSidePanel::history($order->sample, ['order_id', ...Sample::RETIRED_COLUMNS]),
        ]);
    }

    /** One of the order's files, for the sample department to work from (the same as the order's own file route). */
    public function attachment(Request $request, Order $order, OrderAttachment $attachment): StreamedResponse
    {
        $this->ensureCanWork($request, $order);

        return app(OrderController::class)->attachment($request, $order, $attachment);
    }

    /** For the sample sheet's readers, and for whoever may change it (the order's merchant, who need not see the sheet). */
    public function show(Request $request, Sample $sample): JsonResponse
    {
        $this->ensureOrderExists($sample);
        abort_unless($request->user()->can('read-samples') || $sample->canBeChangedBy($request->user()), 403);

        return response()->json($this->present($sample, $request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $sample = new Sample($this->validated($request));
        $sample->created_by = $sample->updated_by = $request->user()->id;
        // Submitted the day entered, else the day the entry is saved.
        $sample->submission_date = $this->submissionDate($request) ?? Sample::today();

        try {
            $sample->save();
        } catch (UniqueConstraintViolationException) {
            // Someone entered the same order a moment ago.
            throw ValidationException::withMessages(['order_id' => self::TAKEN_MESSAGE]);
        }

        $sample = $sample->fresh();
        $notifications = [
            ...$this->notifyMerchant($sample, $request->user()),
            ...$this->requestApproval($sample, $request->user()),
        ];

        return response()->json([...$this->present($sample, $request->user()), 'notifications' => $notifications], 201);
    }

    /** Its dev sample quantity and submission date; it stays on its order (an order_id sent is ignored). */
    public function update(Request $request, Sample $sample): JsonResponse
    {
        $this->ensureOrderExists($sample);
        $this->ensureCanChange($request, $sample);

        $sample->fill($this->validated($request, withOrder: false));
        $sample->updated_by = $request->user()->id;
        // An entry saved before the dates were set for it is submitted now (or the day entered).
        $justSubmitted = $sample->submission_date === null;
        $sample->submission_date = $this->submissionDate($request, $sample->submission_date?->format('Y-m-d')) ?? $sample->submission_date ?? Sample::today();
        $sample->save();

        $sample = $sample->fresh();

        return response()->json([
            ...$this->present($sample, $request->user()),
            // Who was asked for the approval, when this save submitted it.
            ...($justSubmitted ? ['notifications' => $this->requestApproval($sample, $request->user())] : []),
        ]);
    }

    public function destroy(Request $request, Sample $sample): JsonResponse
    {
        $this->ensureOrderExists($sample);
        $this->ensureCanChange($request, $sample);

        $sample->delete();

        return response()->json(['message' => 'Sample entry deleted']);
    }

    /**
     * How many pieces its dev sample needs, and for a new entry its order.
     * Every order needs a dev sample, so that is not asked.
     */
    private function validated(Request $request, bool $withOrder = true): array
    {
        $data = $request->validate(
            [
                ...($withOrder ? ['order_id' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('orders', 'id')->whereNull('deleted_at'),
                    Rule::unique('samples', 'order_id'),
                ]] : []),
                'dev_sample_qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            ],
            [
                'order_id.required' => 'Choose the order this entry is for.',
                'order_id.exists' => 'This order does not exist or was deleted.',
                'order_id.unique' => self::TAKEN_MESSAGE,
                'dev_sample_qty.required' => 'Enter how many pieces the dev sample needs.',
                'dev_sample_qty.integer' => 'Enter a whole number of pieces, at least 1.',
                'dev_sample_qty.min' => 'Enter a whole number of pieces, at least 1.',
            ],
            [
                'order_id' => 'order',
                'dev_sample_qty' => 'dev sample quantity',
            ],
        );

        return [...$data, 'dev_sample_required' => true];
    }

    /**
     * The day the sample was submitted, as entered (Y-m-d): today or later, or
     * the day it already has (`$kept`, when changing an entry). Null when none
     * is given, for the caller's default.
     */
    private function submissionDate(Request $request, ?string $kept = null): ?string
    {
        if (! $request->filled('submission_date')) {
            return null;
        }

        $date = $request->validate(
            ['submission_date' => ['date_format:Y-m-d']],
            ['submission_date.date_format' => 'Enter the submission date as a date.'],
        )['submission_date'];

        if ($date !== $kept && $date < Sample::today()) {
            throw ValidationException::withMessages(['submission_date' => 'The submission date cannot be before today.']);
        }

        return $date;
    }

    /**
     * Emails the submitted sample to the merchant who created the order, from
     * the sample user through their own mailbox (see SendAsUser). A mail
     * failure, or an order without a merchant email address, is logged
     * (storage/logs/laravel.log) and reported back instead of failing the
     * save: { to, roles, sent }, `to` null when the order has no creator.
     *
     * @return list<array{to: ?string, roles: list<string>, sent: bool}>
     */
    private function notifyMerchant(Sample $sample, User $submittedBy): array
    {
        // Loaded afresh: the merchant's email address is needed.
        $order = $sample->order->load(['creator', 'buyingOffice:id,name', 'customer:id,name']);
        $merchant = $order->creator;
        $roles = [SampleSubmittedMail::ROLE_MERCHANT];
        $context = ['order_id' => $order->id, 'sample_id' => $sample->id];
        $address = $merchant?->email;

        if (blank($address)) {
            Log::warning("Sample notice for order #{$order->id} was not sent to the merchant: "
                .($merchant ? "{$merchant->name} has no email address." : 'the order has no creator.'), $context);

            return [['to' => $merchant?->name, 'roles' => $roles, 'sent' => false]];
        }

        $sendAs = app(SendAsUser::class);
        $server = $sendAs->server($submittedBy);

        try {
            $sent = Mail::mailer($sendAs->mailer($submittedBy))
                ->to($address, $merchant->name)
                ->send(new SampleSubmittedMail($order, $sample->setRelation('order', $order), $submittedBy, $merchant));

            Log::info("Sample notice for order #{$order->id} accepted by the mail server for {$address}.", [
                ...$context,
                'recipient' => $address,
                'message_id' => $sent?->getMessageId(),
                'from' => $submittedBy->email,
                ...$server,
            ]);

            return [['to' => $merchant->name, 'roles' => $roles, 'sent' => true]];
        } catch (Throwable $exception) {
            Log::error("Sample notice for order #{$order->id} could not be sent to {$address}: {$sendAs->describe($exception, $submittedBy)}", [
                ...$context,
                'recipient' => $address,
                'from' => $submittedBy->email,
                ...$server,
                'exception' => $exception,
            ]);

            return [['to' => $merchant->name, 'roles' => $roles, 'sent' => false]];
        }
    }

    /**
     * The sample is submitted: the sample department's part is done. Asks the
     * superiors to approve the order when IE and CAD are done too and it is
     * not approved yet (see OrderApprovalRequest::sendIfReady). Who was
     * emailed, as notifyMerchant reports it.
     *
     * @return list<array{to: ?string, roles: list<string>, sent: bool}>
     */
    private function requestApproval(Sample $sample, User $submittedBy): array
    {
        return app(OrderApprovalRequest::class)->sendIfReady($sample->order, $submittedBy);
    }

    /** Where the order's CAD entry stands: complete or not, and who saved it last, when. */
    private function presentCad(?CadEntry $entry): ?array
    {
        if ($entry === null) {
            return null;
        }

        return [
            'id' => $entry->id,
            'complete' => $entry->isComplete(),
            'updated_at' => $entry->updated_at,
            'editor' => $entry->editor?->only(['id', 'name']),
        ];
    }

    /** The side panel is for anyone working on the sample sheet, and for the merchant who created the order (who may change its sample). */
    private function ensureCanWork(Request $request, Order $order): void
    {
        abort_unless(
            $request->user()->canAny(['read-samples', 'create-samples', 'update-samples'])
                || (int) $order->created_by === (int) $request->user()->id,
            403,
        );
    }

    /** A submitted sample is changed or deleted only by the order's merchant or a super admin. */
    private function ensureCanChange(Request $request, Sample $sample): void
    {
        abort_unless($sample->canBeChangedBy($request->user()), 403, self::LOCKED_MESSAGE);
    }

    /** An entry whose order was deleted is not shown, changed or deleted. */
    private function ensureOrderExists(Sample $sample): void
    {
        abort_if($sample->order === null, 404);
    }

    private function present(Sample $sample, User $user): array
    {
        $sample->loadMissing(self::ORDER_RELATIONS);

        return [
            ...$this->presentSample($sample, $user),
            'order' => $sample->order ? $this->presentOrder($sample->order) : null,
        ];
    }

    /** Its summary, and whether `$user` may change it. */
    private function presentSample(Sample $sample, User $user): array
    {
        return [...$sample->summary(), 'can_edit' => $sample->canBeChangedBy($user)];
    }

    /**
     * The order, with the day its sample submission is requested (the day the
     * order was created), the days the sample department has from then, and
     * how many pieces the merchandiser asked for (`dev_sample_qty`).
     */
    private function presentOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'style' => $order->style,
            'item_name' => $order->item_name,
            'order_qty' => $order->order_qty,
            'dev_sample_qty' => $order->dev_sample_qty,
            'inquiry_date' => $order->inquiry_date?->format('Y-m-d'),
            'approval' => $order->approval,
            'buying_office' => $order->buyingOffice?->only(['id', 'name']),
            'customer' => $order->customer?->only(['id', 'name']),
            'sample_requested_date' => Sample::requestDateFor($order),
            'sample_deadline_days' => Sample::deadlineDays(),
        ];
    }
}
