<?php

namespace App\Mail;

use App\Mail\Concerns\UsesEmailTemplate;
use App\Models\Order;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * Reminds a merchandiser of the orders they created whose sourcing (fabric
 * mill, down and zipper suppliers and prices, submitted FOB price) is not complete: each with
 * what is still empty and a link to its Sourcing page. See SourcingReminders.
 * Its wording is the Super Admin's (see EmailTemplates).
 */
class SourcingReminderMail extends Mailable
{
    use UsesEmailTemplate;

    public const TEMPLATE = EmailTemplates::SOURCING_REMINDER;

    /**
     * @param  Collection<int, Order>  $orders  with their customer and buying office
     * @param  User|null  $sender  who it is from; null: the company address
     */
    public function __construct(
        public User $merchandiser,
        public Collection $orders,
        public ?User $sender = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->sender
                ? OrderSupplierMail::fromAddress($this->sender)
                : new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            subject: $this->emailText()->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.sourcing_reminder',
            text: 'emails.sourcing_reminder-text',
            with: [
                'text' => $this->emailText(),
                'lines' => $this->orders->map(fn (Order $order) => [
                    'order' => $order,
                    'missing' => $order->missingSourcing(),
                    'filled' => count(Order::SOURCING_COLUMNS) - count($order->missingSourcing()),
                    'url' => url("/order/{$order->id}/sourcing"),
                ])->values()->all(),
                'total' => count(Order::SOURCING_COLUMNS),
                'ordersUrl' => url('/order'),
            ],
        );
    }

    protected function placeholders(): array
    {
        $count = $this->orders->count();
        $orders = $count.' '.($count === 1 ? 'order' : 'orders');

        return [
            'recipient_name' => $this->merchandiser->name,
            'orders' => $orders,
            'order_count' => $count,
            'orders_label' => $count === 1 ? "style {$this->orders->first()->style}" : $orders,
            'orders_url' => url('/order'),
        ];
    }
}
