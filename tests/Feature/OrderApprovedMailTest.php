<?php

namespace Tests\Feature;

use App\Mail\OrderApprovedMail;
use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\Concerns\CompletesSourcing;
use Tests\TestCase;

class OrderApprovedMailTest extends TestCase
{
    use CompletesSourcing;
    use RefreshDatabase;

    private User $approver;

    private User $creator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        // Only superiors may approve orders.
        $this->approver = User::factory()->create(['name' => 'The Approver']);
        $this->approver->roles()->attach(Role::query()->create(['name' => 'Supirior', 'slug' => 'supirior']));

        $this->creator = User::factory()->create(['name' => 'Order Creator', 'email' => 'creator@example.com']);
    }

    private function makeOrder(?int $createdBy, ?string $approval = null): Order
    {
        $order = new Order([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '165',
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => $createdBy,
        ]);

        if ($approval !== null) {
            $order->forceFill(['approval' => $approval]);
        }

        $order->save();

        // Approval is the end of the process: IE, CAD and the sample are all done and the sourcing is complete.
        $this->completeSourcing($order);
        IeTechnical::query()->create(['order_id' => $order->id, 'smv' => 18.5, 'cm' => 1.45, 'authorized_on' => '2026-12-10']);
        CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        Sample::query()->forceCreate(['order_id' => $order->id, 'dev_sample_required' => true, 'dev_sample_qty' => 6, 'submission_date' => '2026-12-20']);

        return $order;
    }

    public function test_approving_an_order_emails_the_person_who_created_it(): void
    {
        Mail::fake();
        $order = $this->makeOrder($this->creator->id);

        $this->actingAs($this->approver)->patchJson("/api/orders/{$order->id}/approve")
            ->assertOk()
            ->assertJsonPath('approval', Order::APPROVAL_APPROVED);

        Mail::assertSent(OrderApprovedMail::class, function (OrderApprovedMail $mail) use ($order) {
            return $mail->hasTo('creator@example.com')
                && count($mail->to) === 1
                && $mail->hasFrom($this->approver->email, 'The Approver')
                && $mail->hasSubject("Your order #{$order->id} has been approved")
                && $mail->order->is($order)
                && $mail->approvedBy->is($this->approver);
        });
        Mail::assertSentCount(1);
    }

    public function test_approving_an_already_approved_order_sends_nothing(): void
    {
        Mail::fake();
        $order = $this->makeOrder($this->creator->id, Order::APPROVAL_APPROVED);

        $this->actingAs($this->approver)->patchJson("/api/orders/{$order->id}/approve")
            ->assertOk();

        Mail::assertNothingSent();
    }

    public function test_no_email_is_sent_when_the_creator_account_is_gone(): void
    {
        Mail::fake();
        $orphan = $this->makeOrder(null);
        $this->creator->delete();
        $deletedCreator = $this->makeOrder($this->creator->id);

        foreach ([$orphan, $deletedCreator] as $order) {
            $this->actingAs($this->approver)->patchJson("/api/orders/{$order->id}/approve")
                ->assertOk()
                ->assertJsonPath('approval', Order::APPROVAL_APPROVED);
        }

        Mail::assertNothingSent();
    }

    public function test_the_email_shows_the_order_details_and_who_approved_it(): void
    {
        $order = $this->makeOrder($this->creator->id)->load(['buyingOffice', 'customer', 'creator']);

        $mail = new OrderApprovedMail($order, $this->approver);

        $mail->assertSeeInHtml('Your order has been approved')
            ->assertSeeInHtml('Hello Order Creator,')
            ->assertSeeInHtml('The Approver has approved the order you created')
            ->assertSeeInHtml('165')
            ->assertSeeInHtml('Jkt')
            ->assertSeeInHtml('Canary')
            ->assertSeeInHtml('Shifat E Rasul')
            ->assertSeeInHtml(url('/order'))
            ->assertSeeInText('The Approver has approved the order you created.')
            ->assertSeeInText('Style: 165')
            ->assertSeeInText('Customer: Shifat E Rasul');
    }

    public function test_mail_failure_is_logged_but_the_order_stays_approved(): void
    {
        $order = $this->makeOrder($this->creator->id);
        $this->microsoft365Unreachable();
        Log::spy();

        $this->actingAs($this->approver)->patchJson("/api/orders/{$order->id}/approve")
            ->assertOk()
            ->assertJsonPath('approval', Order::APPROVAL_APPROVED);

        $this->assertSame(Order::APPROVAL_APPROVED, $order->fresh()->approval);
        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            return str_contains($message, 'could not be sent to creator@example.com')
                && $context['approved_by'] === $this->approver->id
                && $context['recipient'] === 'creator@example.com'
                && $context['exception'] instanceof TransportExceptionInterface;
        });
    }
}
