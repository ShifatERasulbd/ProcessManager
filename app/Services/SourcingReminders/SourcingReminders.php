<?php

namespace App\Services\SourcingReminders;

use App\Mail\SourcingReminderMail;
use App\Models\Order;
use App\Models\User;
use App\Services\SupplierMail\SendAsUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reminds each merchandiser of the orders they created whose sourcing (the
 * fabric mill, down and zipper suppliers and their prices, the submitted FOB
 * price) is not complete: one email each, listing every such order with what is still empty and a
 * link to fill it in. Deleted orders are left out, and so are orders whose
 * merchandiser's account is gone.
 *
 * The scheduler sends them at the times the Super Admin set (see
 * SourcingReminderSchedule and routes/console.php), from the Super Admin who
 * last saved that schedule; the Super Admin's "Send now" sends them from
 * themself. Either way through that person's own mailbox (see SendAsUser),
 * or, when the schedule's Super Admin is gone, through the company mail
 * server from the company address. A failure is logged and counted; it does
 * not stop the other emails.
 */
class SourcingReminders
{
    public const TRIGGER_SCHEDULE = 'schedule';

    public const TRIGGER_MANUAL = 'manual';

    public function __construct(
        private readonly SendAsUser $sendAs,
        private readonly SourcingReminderSchedule $schedule,
    ) {}

    /**
     * The orders to remind of, by merchandiser: [userId => Collection<Order>],
     * oldest inquiry first.
     *
     * @return Collection<int, Collection<int, Order>>
     */
    public function pending(): Collection
    {
        return Order::query()
            ->sourcingIncomplete()
            ->whereNotNull('created_by')
            ->whereHas('creator')
            ->with(['creator', 'customer:id,name', 'buyingOffice:id,name', 'fabricMill:id,name', 'downSupplier:id,name', 'zipperSupplier:id,name'])
            ->orderBy('inquiry_date')
            ->orderBy('id')
            ->get()
            ->groupBy('created_by');
    }

    /**
     * Who would be reminded now, by name, and of which orders, as their email
     * lists them: [{ merchandiser: { id, name, email }, orders (how many),
     * order_list: [{ id, style, item_name, customer, buying_office,
     * inquiry_date, filled, total, missing (labels) }] }].
     */
    public function preview(): array
    {
        return $this->pending()
            ->map(fn (Collection $orders) => [
                'merchandiser' => $orders->first()->creator->only(['id', 'name', 'email']),
                'orders' => $orders->count(),
                'order_list' => $orders->map(fn (Order $order) => self::orderLine($order))->values()->all(),
            ])
            ->sortBy(fn (array $row) => mb_strtolower($row['merchandiser']['name']))
            ->values()
            ->all();
    }

    /**
     * Emails every merchandiser with orders to remind of, and records the run
     * (SourcingReminderSchedule::lastRun). `$sender`: the person sending now;
     * null for the scheduler, which sends as the Super Admin who saved the
     * schedule. Returns the run: { at, trigger, by, merchandisers, orders,
     * sent, failed, results: [{ to, email, orders, order_list: [{ id, style }],
     * sent }] }.
     */
    public function send(?User $sender, string $trigger): array
    {
        $from = $sender ?? $this->scheduleOwner();
        $results = [];

        foreach ($this->pending() as $orders) {
            $merchandiser = $orders->first()->creator;
            $results[] = [
                'to' => $merchandiser->name,
                'email' => $merchandiser->email,
                'orders' => $orders->count(),
                'order_list' => $orders->map(fn (Order $order) => $order->only(['id', 'style']))->values()->all(),
                'sent' => $this->remind($merchandiser, $orders, $from),
            ];
        }

        $sent = collect($results)->where('sent', true);
        $run = [
            'at' => now()->toIso8601String(),
            'trigger' => $trigger,
            'by' => $from?->only(['id', 'name']),
            'merchandisers' => count($results),
            'orders' => (int) collect($results)->sum('orders'),
            'sent' => $sent->count(),
            'failed' => count($results) - $sent->count(),
            'results' => $results,
        ];

        $this->schedule->recordRun($run);

        return $run;
    }

    /** One order as the page lists it: which it is, and what of its sourcing is still empty. */
    private static function orderLine(Order $order): array
    {
        $missing = $order->missingSourcing();

        return [
            'id' => $order->id,
            'style' => $order->style,
            'item_name' => $order->item_name,
            'customer' => $order->customer?->name,
            'buying_office' => $order->buyingOffice?->name,
            'inquiry_date' => $order->inquiry_date?->toDateString(),
            'filled' => count(Order::SOURCING_COLUMNS) - count($missing),
            'total' => count(Order::SOURCING_COLUMNS),
            'missing' => $missing,
        ];
    }

    /** Emails one merchandiser their orders; whether the mail server took it. */
    private function remind(User $merchandiser, Collection $orders, ?User $from): bool
    {
        $context = ['merchandiser_id' => $merchandiser->id, 'order_ids' => $orders->modelKeys()];

        if (blank($merchandiser->email)) {
            Log::warning("Sourcing reminder not sent to {$merchandiser->name}: they have no email address.", $context);

            return false;
        }

        $server = $from ? $this->sendAs->server($from) : ['via' => SendAsUser::VIA_COMPANY, 'mailer' => config('mail.default')];

        try {
            $message = Mail::mailer($from ? $this->sendAs->mailer($from) : (string) config('mail.default'))
                ->to($merchandiser->email, $merchandiser->name)
                ->send(new SourcingReminderMail($merchandiser, $orders, $from));

            Log::info("Sourcing reminder for {$orders->count()} ".Str::plural('order', $orders->count())." accepted by the mail server for {$merchandiser->email}.", [
                ...$context,
                'recipient' => $merchandiser->email,
                'message_id' => $message?->getMessageId(),
                'from' => $from?->email ?? config('mail.from.address'),
                ...$server,
            ]);

            return true;
        } catch (Throwable $exception) {
            $reason = $from ? $this->sendAs->describe($exception, $from) : $exception->getMessage();
            Log::error("Sourcing reminder could not be sent to {$merchandiser->email}: {$reason}", [
                ...$context,
                'recipient' => $merchandiser->email,
                'from' => $from?->email ?? config('mail.from.address'),
                ...$server,
                'exception' => $exception,
            ]);

            return false;
        }
    }

    /** The Super Admin who last saved the schedule; null when nobody has, or their account is gone. */
    private function scheduleOwner(): ?User
    {
        $userId = $this->schedule->record()?->updated_by;

        return $userId ? User::query()->find($userId) : null;
    }
}
