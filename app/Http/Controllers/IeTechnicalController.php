<?php

namespace App\Http\Controllers;

use App\Mail\IeTechnicalAuthorizedMail;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderApprovalRequest;
use App\Services\SupplierMail\SendAsUser;
use App\Support\OrderSidePanel;
use App\Support\Signatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The IE Technical page: for every order, SMV & CM requested from and received
 * back from IE within a deadline, and their authorization by IE & Technical.
 * The procedure is kept in ie_technicals by order id, and made when the order
 * is created. The request date is set then and cannot be changed; the
 * deadline is the order's, set on the Deadline page. CAD and the sample
 * department are asked the same day and work side by side with IE: when
 * IE's authorization is the last part to be done, the order is sent for
 * approval (OrderApprovalRequest).
 */
class IeTechnicalController extends Controller
{
    private const RELATIONS = [
        'buyingOffice:id,name',
        'customer:id,name',
        'ieTechnical.authorizer:id,name',
        'ieTechnical.editor:id,name',
    ];

    /** Every order with its procedure (null until started), newest inquiry first, and the standard deadline. */
    public function index(): JsonResponse
    {
        $orders = Order::query()
            ->with(self::RELATIONS)
            ->orderByDesc('inquiry_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order) => $this->present($order));

        return response()->json(['orders' => $orders, 'default_deadline_days' => IeTechnical::defaultDeadlineDays()]);
    }

    /**
     * The order with its procedure, the signed-in user's own signature to
     * sign with (null without one), and beside the form: what the order was
     * made with (`order_details`) and what was saved before (`history`).
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        return response()->json([
            ...$this->details($request, $order),
            'order_details' => OrderSidePanel::details($order, "/api/ie-technical/{$order->id}/attachments"),
            // The signature's file is not shown, only whether there was one.
            'history' => OrderSidePanel::history(
                $order->ieTechnical,
                ['order_id'],
                fn (string $field, mixed $value) => $field === 'signature_path' ? $value !== null : $value,
            ),
        ]);
    }

    private function details(Request $request, Order $order): array
    {
        return [
            'order' => $this->present($order->load(self::RELATIONS)),
            'default_deadline_days' => IeTechnical::defaultDeadlineDays(),
            'my_signature_url' => $request->user()->signatureUrl(),
        ];
    }

    /**
     * Saves the order's procedure: the SMV & CM, and `authorized` (true to
     * authorize them, false to take the authorization off). No date is taken: the request date is set
     * when the order is created (an order without one gets the day it was
     * created) and the deadline on the Deadline page; the receive date is
     * the day the SMV & CM are both saved (cleared when one is cleared), the
     * authorization date the day they are authorized, in
     * config app.local_timezone. `use_my_signature` signs the authorization
     * (replacing any signature) with a copy of the signature saved on the
     * user's account (see UserController::storeOwnSignature); signing
     * authorizes. `remove_signature` takes the signature off; taking the authorization
     * off takes it off too. Whoever authorizes or changes the signature is
     * recorded as the one who entered the authorization. When the report is
     * first authorized, the person who created the order is emailed;
     * `notification` in the response says whether that worked (null when no
     * email was due). If CAD and the sample are done too, the order is then
     * sent for approval; `notifications` says who was asked ([] when no one).
     */
    public function update(Request $request, Order $order): JsonResponse
    {
        $record = $order->ieTechnical ?? new IeTechnical(['order_id' => $order->id]);
        $record->ie_request_date ??= IeTechnical::requestDateFor($order);

        $validated = $request->validate(
            [
                'smv' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
                'cm' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
                'authorized' => ['sometimes', 'boolean'],
                'use_my_signature' => ['sometimes', 'boolean'],
                'remove_signature' => ['sometimes', 'boolean'],
            ],
            [
                'smv.decimal' => 'Enter the SMV with at most 2 decimals.',
                'cm.decimal' => 'Enter the CM with at most 2 decimals.',
            ],
            [
                'smv' => 'SMV',
                'cm' => 'CM',
            ],
        );

        $record->fill(Arr::only($validated, ['smv', 'cm']));

        // Received the day SMV & CM are both in; a later correction keeps the day.
        if (Arr::hasAny($validated, ['smv', 'cm'])) {
            $record->ie_receive_date = $record->smv !== null && $record->cm !== null
                ? $record->ie_receive_date ?? IeTechnical::today()
                : null;
        }

        $user = $request->user();
        $useMine = $request->boolean('use_my_signature');

        if ($useMine && $request->has('authorized') && ! $request->boolean('authorized')) {
            throw ValidationException::withMessages(['signature' => 'Authorize the SMV & CM to sign them.']);
        }

        // Authorized the day it is saved; signing authorizes.
        if ($useMine || $request->boolean('authorized')) {
            $record->authorized_on ??= IeTechnical::today();
        } elseif ($request->has('authorized')) {
            $record->authorized_on = null;
        }
        if ($useMine && ! Signatures::exists($user->signature_path)) {
            throw ValidationException::withMessages(['signature' => 'You have no signature saved on your account. Save one first.']);
        }

        $oldPath = $record->signature_path;
        if ($useMine || $record->authorized_on === null || $request->boolean('remove_signature')) {
            $record->signature_path = null;
        }

        // A copy: the authorization keeps this signature if the account's changes.
        $newPath = $useMine ? Signatures::copy($user->signature_path, "ie-technical/{$order->id}") : null;
        if ($newPath !== null) {
            $record->signature_path = $newPath;
        }

        if ($record->isDirty(['authorized_on', 'signature_path'])) {
            $record->authorized_by = $record->authorized_on !== null ? $user->id : null;
        }

        $record->updated_by = $user->id;

        // Authorized now and not before: the report is submitted.
        $justAuthorized = $record->authorized_on !== null && $record->getOriginal('authorized_on') === null;

        try {
            $record->save();
        } catch (Throwable $exception) {
            Signatures::delete($newPath);
            throw $exception;
        }

        if ($oldPath !== $record->signature_path) {
            Signatures::delete($oldPath);
        }

        $notification = $justAuthorized ? $this->notifyCreator($order, $record, $user) : null;
        // IE's part is done: the last one, when CAD and the sample are done too.
        $approvalNotifications = $justAuthorized
            ? app(OrderApprovalRequest::class)->sendIfReady($order->unsetRelation('ieTechnical'), $user)
            : [];

        return response()->json([
            ...$this->details($request, $order->unsetRelation('ieTechnical')),
            'notification' => $notification,
            'notifications' => $approvalNotifications,
        ]);
    }

    /**
     * Emails the person who created the order that the report is authorized.
     * A mail failure is logged (storage/logs/laravel.log) and reported back
     * instead of failing the save: { sent, to }. It is from the user who
     * authorized it, through their own mailbox (see SendAsUser).
     */
    private function notifyCreator(Order $order, IeTechnical $report, User $authorizedBy): array
    {
        $order->loadMissing(['creator', 'buyingOffice:id,name', 'customer:id,name']);
        $creator = $order->creator;
        $recipient = $creator?->email;
        $sendAs = app(SendAsUser::class);
        $server = $sendAs->server($authorizedBy);

        if (blank($recipient)) {
            Log::warning("IE Technical authorized notice for order #{$order->id} was not sent: the order has no creator with an email address.", [
                'order_id' => $order->id,
                'created_by' => $order->created_by,
            ]);

            return ['sent' => false, 'to' => $creator?->name];
        }

        try {
            $sent = Mail::mailer($sendAs->mailer($authorizedBy))
                ->to($recipient, $creator->name)
                ->send(new IeTechnicalAuthorizedMail($order, $report->loadMissing('authorizer'), $authorizedBy));

            Log::info("IE Technical authorized notice for order #{$order->id} accepted by the mail server for {$recipient}.", [
                'order_id' => $order->id,
                'recipient' => $recipient,
                'message_id' => $sent?->getMessageId(),
                'from' => $authorizedBy->email,
                ...$server,
            ]);

            return ['sent' => true, 'to' => $creator->name];
        } catch (Throwable $exception) {
            Log::error("IE Technical authorized notice for order #{$order->id} could not be sent to {$recipient}: {$sendAs->describe($exception, $authorizedBy)}", [
                'order_id' => $order->id,
                'authorized_by' => $authorizedBy->id,
                'recipient' => $recipient,
                'from' => $authorizedBy->email,
                ...$server,
                'exception' => $exception,
            ]);

            return ['sent' => false, 'to' => $creator->name];
        }
    }

    /** The signature on the order's authorization, as an image. */
    public function signature(Order $order): StreamedResponse
    {
        return Signatures::response($order->ieTechnical?->signature_path);
    }

    private function present(Order $order): array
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
            'ie_technical' => $order->ieTechnical?->toArray(),
        ];
    }
}
