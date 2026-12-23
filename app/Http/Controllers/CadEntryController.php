<?php

namespace App\Http\Controllers;

use App\Mail\CadEntryAddedMail;
use App\Models\CadEntry;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\User;
use App\Services\OrderApprovalRequest;
use App\Services\SupplierMail\SendAsUser;
use App\Support\OrderSidePanel;
use App\Support\Signatures;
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
 * The CAD page, the CAD department's sheet. An order is requested from CAD
 * (Fab Cons) the day the merchandiser creates it, side by side with IE and
 * the sample department (Order::requestedOn): from then on it is listed, and
 * CAD gives its fabric consumption per piece, one entry per order, without
 * waiting for IE. The day the consumption comes in is the "Receive From CAD"
 * date (CadEntry::completed_at), measured against the order's CAD deadline.
 * Entries of deleted orders are hidden (and come back if the order is
 * restored). A new entry is emailed to the merchant who created the order,
 * and to the IE who authorized it once IE has. When CAD is the last
 * department to finish, the order is sent for approval (OrderApprovalRequest).
 * CAD authorizes its consumption by signing it with the signature saved on
 * the user's account (`use_my_signature`, see applySignature).
 */
class CadEntryController extends Controller
{
    private const ORDER_RELATIONS = [
        'order.buyingOffice:id,name',
        'order.customer:id,name',
        'order.ieTechnical.authorizer:id,name',
    ];

    private const TAKEN_MESSAGE = 'This order already has a CAD entry. Edit that one instead.';

    /**
     * The sheet: every order, each with its entry (null until CAD enters it).
     * The latest requested (created) first.
     */
    public function index(): JsonResponse
    {
        $orders = Order::query()
            ->with([
                'buyingOffice:id,name',
                'customer:id,name',
                'ieTechnical.authorizer:id,name',
                'cadEntry' => fn ($query) => $query->with(CadEntry::SUMMARY_RELATIONS),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => [
                ...$this->presentOrder($order),
                'cad_entry' => $order->cadEntry?->summary(),
            ]);

        return response()->json(['orders' => $orders]);
    }

    /**
     * What the add and edit forms pick from: every order, newest inquiry
     * first, each with the id of its entry (null without one), the units
     * of the fabric consumption, and the signed-in user's own signature to
     * sign with (`my_signature_url`, null without one).
     */
    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['create-cad', 'update-cad']), 403);

        $orders = Order::query()
            ->with(['buyingOffice:id,name', 'customer:id,name', 'ieTechnical.authorizer:id,name', 'cadEntry:id,order_id'])
            ->orderByDesc('inquiry_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => [
                ...$this->presentOrder($order),
                'cad_entry_id' => $order->cadEntry?->id,
            ]);

        return response()->json([
            'orders' => $orders,
            'consumption_units' => CadEntry::CONSUMPTION_UNITS,
            'my_signature_url' => $request->user()->signatureUrl(),
        ]);
    }

    /**
     * Beside the add and edit forms, for the order picked in them: the order
     * as the merchandiser entered it with its files (`order_details`), what
     * IE & Technical entered for it (`ie_technical`, null without a record)
     * so far (CAD need not wait for it), CAD's request date and deadline
     * (`cad_entry`), and what was saved on its CAD entry before (`history`,
     * [] without one; only what CAD gives).
     */
    public function orderContext(Request $request, Order $order): JsonResponse
    {
        $this->ensureOnSheet($request, $order);

        return response()->json([
            'order_details' => OrderSidePanel::details($order, "/api/cad/orders/{$order->id}/attachments"),
            'ie_technical' => OrderSidePanel::ieTechnical($order),
            'cad_entry' => OrderSidePanel::cad($order),
            // The signature's file is not shown, only whether there was one.
            'history' => OrderSidePanel::history(
                $order->cadEntry,
                ['order_id', ...CadEntry::FORMER_COLUMNS],
                fn (string $field, mixed $value) => $field === 'signature_path' ? $value !== null : $value,
            ),
        ]);
    }

    /** One of the order's files, for CAD to work from (the same as the order's own file route). */
    public function attachment(Request $request, Order $order, OrderAttachment $attachment): StreamedResponse
    {
        $this->ensureOnSheet($request, $order);

        return app(OrderController::class)->attachment($request, $order, $attachment);
    }

    public function show(CadEntry $cadEntry): JsonResponse
    {
        $this->ensureOrderExists($cadEntry);

        return response()->json($this->present($cadEntry));
    }

    /** The signature on CAD's authorization of the entry, as an image. */
    public function signature(CadEntry $cadEntry): StreamedResponse
    {
        $this->ensureOrderExists($cadEntry);

        return Signatures::response($cadEntry->signature_path);
    }

    /**
     * Also emails the merchant and the IE of the order, and asks for the
     * approval when CAD is the last department to finish; `notifications`
     * says who was emailed (see notifyOrderTeam, OrderApprovalRequest).
     */
    public function store(Request $request): JsonResponse
    {
        $entry = new CadEntry($this->validated($request));
        $entry->created_by = $entry->updated_by = $request->user()->id;
        [, $newPath] = $this->applySignature($request, $entry);

        try {
            $entry->save();
        } catch (UniqueConstraintViolationException) {
            Signatures::delete($newPath);
            // Someone entered the same order a moment ago.
            throw ValidationException::withMessages(['order_id' => self::TAKEN_MESSAGE]);
        } catch (Throwable $exception) {
            Signatures::delete($newPath);
            throw $exception;
        }

        $entry = $entry->fresh();
        $notifications = [
            ...$this->notifyOrderTeam($entry, $request->user()),
            ...$this->requestApproval($entry, $request->user()),
        ];

        return response()->json([...$this->present($entry), 'notifications' => $notifications], 201);
    }

    /**
     * When this save completes CAD's part of an order (an entry from before
     * the consumption was required, or one moved to another order) and CAD
     * is the last department to finish, the order is sent for approval;
     * `notifications` then says who was emailed.
     */
    public function update(Request $request, CadEntry $cadEntry): JsonResponse
    {
        $this->ensureOrderExists($cadEntry);

        $cadEntry->fill($this->validated($request, $cadEntry));
        $cadEntry->updated_by = $request->user()->id;
        [$oldPath, $newPath] = $this->applySignature($request, $cadEntry);

        try {
            $cadEntry->save();
        } catch (UniqueConstraintViolationException) {
            Signatures::delete($newPath);
            throw ValidationException::withMessages(['order_id' => self::TAKEN_MESSAGE]);
        } catch (Throwable $exception) {
            Signatures::delete($newPath);
            throw $exception;
        }

        if ($oldPath !== $cadEntry->signature_path) {
            Signatures::delete($oldPath);
        }

        $justCompleted = $cadEntry->isComplete() && $cadEntry->wasChanged(['order_id', 'completed_at']);
        $entry = $cadEntry->fresh();

        return response()->json([
            ...$this->present($entry),
            ...($justCompleted ? ['notifications' => $this->requestApproval($entry, $request->user())] : []),
        ]);
    }

    public function destroy(CadEntry $cadEntry): JsonResponse
    {
        $this->ensureOrderExists($cadEntry);

        $path = $cadEntry->signature_path;
        $cadEntry->delete();
        Signatures::delete($path);

        return response()->json(['message' => 'CAD entry deleted']);
    }

    /**
     * The order and its fabric consumption per piece (more than 0, up to 4
     * decimals) with its unit. Any order may get one, whether IE has
     * authorized it or not.
     */
    private function validated(Request $request, ?CadEntry $entry = null): array
    {
        return $request->validate(
            [
                'order_id' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('orders', 'id')->whereNull('deleted_at'),
                    Rule::unique('cad_entries', 'order_id')->ignore($entry?->id),
                ],
                'fabric_consumption' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999.9999'],
                'fabric_consumption_unit' => ['required', 'string', Rule::in(array_keys(CadEntry::CONSUMPTION_UNITS))],
                'use_my_signature' => ['sometimes', 'boolean'],
                'remove_signature' => ['sometimes', 'boolean'],
            ],
            [
                'order_id.required' => 'Choose the order this entry is for.',
                'order_id.exists' => 'This order does not exist or was deleted.',
                'order_id.unique' => self::TAKEN_MESSAGE,
                'fabric_consumption.required' => 'Enter the fabric consumption per piece.',
                'fabric_consumption.decimal' => 'Enter the fabric consumption with at most 4 decimals.',
                'fabric_consumption.gt' => 'The fabric consumption must be more than 0.',
                'fabric_consumption_unit.in' => 'Choose yards or meters.',
            ],
            [
                'order_id' => 'order',
                'fabric_consumption' => 'fabric consumption',
                'fabric_consumption_unit' => 'unit',
            ],
        );
    }

    /**
     * CAD's authorization: `use_my_signature` signs the entry (replacing any
     * signature) with a copy of the signature saved on the user's account, and
     * records them as the signer, now; `remove_signature` takes the signature
     * off. Neither leaves it as it was. Sets the entry's columns without
     * saving and returns [the path it had, the new copy (null without one)]:
     * the caller deletes the copy when the save fails, and the old file once
     * it is replaced.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function applySignature(Request $request, CadEntry $entry): array
    {
        $user = $request->user();
        $useMine = $request->boolean('use_my_signature');
        $oldPath = $entry->signature_path;

        if ($useMine && ! Signatures::exists($user->signature_path)) {
            throw ValidationException::withMessages(['signature' => 'You have no signature saved on your account. Save one first.']);
        }

        if (! $useMine && ! $request->boolean('remove_signature')) {
            return [$oldPath, null];
        }

        // A copy: the authorization keeps this signature if the account's changes.
        $newPath = $useMine ? Signatures::copy($user->signature_path, "cad-entries/{$entry->order_id}") : null;

        $entry->signature_path = $newPath;
        $entry->signed_by = $newPath !== null ? $user->id : null;
        $entry->signed_at = $newPath !== null ? now() : null;

        return [$oldPath, $newPath];
    }

    /**
     * Emails the new entry to the merchant who created the order and, once IE
     * has authorized it, the IE who did (one email when that is the same
     * person; CAD may well finish before IE, and IE is then left out), from the
     * CAD user through their own mailbox (see SendAsUser). A mail failure, or
     * a recipient without an email address, is logged
     * (storage/logs/laravel.log) and reported back instead of failing the
     * save: one { to, roles, sent } per recipient, `to` null when the order
     * has no such person.
     *
     * @return list<array{to: ?string, roles: list<string>, sent: bool}>
     */
    private function notifyOrderTeam(CadEntry $entry, User $enteredBy): array
    {
        // Loaded afresh: the recipients' email addresses are needed.
        $order = $entry->order->load(['creator', 'ieTechnical.authorizer', 'buyingOffice:id,name', 'customer:id,name']);
        $people = [CadEntryAddedMail::ROLE_MERCHANT => $order->creator];
        if ($order->ieTechnical?->authorized_on !== null) {
            $people[CadEntryAddedMail::ROLE_IE] = $order->ieTechnical->authorizer;
        }

        // Each person once, with every reason they get it.
        $recipients = [];
        foreach ($people as $role => $person) {
            $key = $person ? "user-{$person->id}" : "none-{$role}";
            $recipients[$key] ??= ['user' => $person, 'roles' => []];
            $recipients[$key]['roles'][] = $role;
        }

        $sendAs = app(SendAsUser::class);
        $mailer = $sendAs->mailer($enteredBy);
        $server = $sendAs->server($enteredBy);
        $results = [];

        foreach ($recipients as ['user' => $person, 'roles' => $roles]) {
            $address = $person?->email;
            $context = ['order_id' => $order->id, 'cad_entry_id' => $entry->id, 'roles' => $roles];

            if (blank($address)) {
                Log::warning("CAD entry notice for order #{$order->id} was not sent to the ".implode(' and ', $roles).': '
                    .($person ? "{$person->name} has no email address." : 'the order has no such person.'), $context);
                $results[] = ['to' => $person?->name, 'roles' => $roles, 'sent' => false];

                continue;
            }

            try {
                $sent = Mail::mailer($mailer)
                    ->to($address, $person->name)
                    ->send(new CadEntryAddedMail($order, $entry, $enteredBy, $person, $roles));

                Log::info("CAD entry notice for order #{$order->id} accepted by the mail server for {$address}.", [
                    ...$context,
                    'recipient' => $address,
                    'message_id' => $sent?->getMessageId(),
                    'from' => $enteredBy->email,
                    ...$server,
                ]);
                $results[] = ['to' => $person->name, 'roles' => $roles, 'sent' => true];
            } catch (Throwable $exception) {
                Log::error("CAD entry notice for order #{$order->id} could not be sent to {$address}: {$sendAs->describe($exception, $enteredBy)}", [
                    ...$context,
                    'recipient' => $address,
                    'from' => $enteredBy->email,
                    ...$server,
                    'exception' => $exception,
                ]);
                $results[] = ['to' => $person->name, 'roles' => $roles, 'sent' => false];
            }
        }

        return $results;
    }

    /**
     * CAD's part is done: asks for the approval if the other departments are
     * done too (see OrderApprovalRequest::sendIfReady).
     *
     * @return list<array{to: string, roles: list<string>, sent: bool}>
     */
    private function requestApproval(CadEntry $entry, User $enteredBy): array
    {
        return app(OrderApprovalRequest::class)->sendIfReady($entry->order, $enteredBy);
    }

    /** The side panel is for anyone working on the CAD sheet, which lists every order. */
    private function ensureOnSheet(Request $request, Order $order): void
    {
        abort_unless($request->user()->canAny(['read-cad', 'create-cad', 'update-cad']), 403);
    }

    /** An entry whose order was deleted is not shown, changed or deleted. */
    private function ensureOrderExists(CadEntry $entry): void
    {
        abort_if($entry->order === null, 404);
    }

    private function present(CadEntry $entry): array
    {
        $entry->loadMissing(self::ORDER_RELATIONS);

        return [
            ...$entry->summary(),
            'order' => $entry->order ? $this->presentOrder($entry->order) : null,
        ];
    }

    /**
     * The order, with the day CAD was asked for its fabric consumption (the
     * day the order was created) and the days CAD has from then, and where
     * IE stands: when and by whom it authorized the SMV & CM (null while not
     * authorized; CAD need not wait for it).
     */
    private function presentOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'style' => $order->style,
            'item_name' => $order->item_name,
            'order_qty' => $order->order_qty,
            'inquiry_date' => $order->inquiry_date?->format('Y-m-d'),
            'approval' => $order->approval,
            'buying_office' => $order->buyingOffice?->only(['id', 'name']),
            'customer' => $order->customer?->only(['id', 'name']),
            'cad_requested_on' => $order->requestedOn(),
            'cad_deadline_days' => $order->ieTechnical?->cadDeadlineDays() ?? IeTechnical::defaultCadDeadlineDays(),
            'ie_authorized_on' => $order->ieTechnical?->authorized_on?->format('Y-m-d'),
            'ie_authorized_by' => $order->ieTechnical?->authorized_on ? $order->ieTechnical->authorizer?->only(['id', 'name']) : null,
        ];
    }
}
