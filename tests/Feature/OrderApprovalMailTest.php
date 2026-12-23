<?php

namespace Tests\Feature;

use App\Mail\OrderApprovalMail;
use App\Models\ApprovalEmail;
use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\Concerns\CompletesSourcing;
use Tests\TestCase;

/**
 * Approval is the end of the process: the Approval Email addresses are asked
 * to approve an order when IE, CAD and the sample department have all done
 * their part and the merchandiser has completed its sourcing, not when it is
 * created. The sourcing usually comes last; otherwise whichever department
 * finishes last asks. The email carries everything about the order.
 */
class OrderApprovalMailTest extends TestCase
{
    use CompletesSourcing;
    use RefreshDatabase;

    private User $admin;

    private User $sampler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Order Creator', 'email' => 'creator@newatlantic.test']);
        $this->admin->roles()->attach(Role::superAdmin());

        $this->sampler = User::factory()->create(['name' => 'Sample Maker', 'email' => 'sample@newatlantic.test']);
        $role = Role::query()->create(['name' => 'Sample', 'slug' => 'sample']);
        $role->permissions()->attach(Permission::query()->whereIn('slug', ['read-samples', 'create-samples'])->pluck('id'));
        $this->sampler->roles()->attach($role);
    }

    private function orderFields(array $overrides = []): array
    {
        return [
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '165',
            'item_name' => 'Jkt',
            'item_received' => ['Image', 'Techpack'],
            'order_qty' => '5000',
            'dev_sample_qty' => 6,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            ...$overrides,
        ];
    }

    /**
     * A new order of the admin's, which no department has done its part of
     * yet; its sourcing filled in unless `$sourced` is false.
     */
    private function newOrder(bool $sourced = true): Order
    {
        $order = Order::query()->create([...$this->orderFields(), 'created_by' => $this->admin->id]);
        IeTechnical::startFor($order);

        return $sourced ? $this->completeSourcing($order) : $order;
    }

    /** An order of the admin's with its sourcing that IE and CAD are done with, so submitting its sample finishes it. */
    private function makeOrder(array $attributes = []): Order
    {
        $order = $this->newOrder();
        $order->forceFill($attributes)->save();
        $this->authorizeAtIe($order);
        $this->completeAtCad($order);

        return $order;
    }

    private function authorizeAtIe(Order $order, ?User $by = null): void
    {
        $order->ieTechnical()->firstOrFail()->forceFill(['smv' => 18.5, 'cm' => 1.45, 'authorized_on' => '2026-12-10', 'authorized_by' => $by?->id])->save();
    }

    private function completeAtCad(Order $order): void
    {
        CadEntry::query()->forceCreate(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds', 'completed_at' => now()]);
    }

    /** A user whose only role has $permissions. */
    private function userWith(string $name, string $email, array $permissions): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $role = Role::query()->create(['name' => "Test {$name}", 'slug' => 'test-'.str($name)->slug()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function submitSample(Order $order)
    {
        return $this->actingAs($this->sampler)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 6]);
    }

    private function approvalEmails(string ...$emails): void
    {
        foreach ($emails as $email) {
            ApprovalEmail::query()->create(['email' => $email, 'created_by' => $this->admin->id]);
        }
    }

    public function test_creating_an_order_does_not_ask_for_approval_yet(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');

        $order = $this->actingAs($this->admin)->postJson('/api/orders', $this->newOrderPayload($this->orderFields()))
            ->assertCreated()
            ->assertJsonPath('orders.0.approval', Order::APPROVAL_PENDING)
            ->assertJsonPath('orders.0.ie_authorized', false)
            ->assertJsonPath('orders.0.cad_complete', false)
            ->assertJsonPath('orders.0.sample_submitted', false);

        Mail::assertNotSent(OrderApprovalMail::class);
    }

    public function test_a_sample_submitted_before_ie_and_cad_are_done_does_not_ask_yet(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $order = $this->newOrder();

        $this->submitSample($order)
            ->assertCreated()
            ->assertJsonPath('notifications', [['to' => 'Order Creator', 'roles' => ['merchant'], 'sent' => true]]);

        Mail::assertNotSent(OrderApprovalMail::class);
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}")
            ->assertJsonPath('sample_submitted', true)
            ->assertJsonPath('ie_authorized', false)
            ->assertJsonPath('cad_complete', false);
    }

    public function test_cad_finishing_last_asks_for_the_approval(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $ie = $this->userWith('IE Lead', 'ie@newatlantic.test', ['read-ie-technical', 'update-ie-technical']);
        $cad = $this->userWith('CAD Maker', 'cad@newatlantic.test', ['read-cad', 'create-cad']);
        $order = $this->newOrder();
        $this->authorizeAtIe($order, $ie);
        $this->submitSample($order)->assertCreated();
        Mail::assertNotSent(OrderApprovalMail::class);

        $this->actingAs($cad)->postJson('/api/cad', ['order_id' => $order->id, 'fabric_consumption' => '1.85', 'fabric_consumption_unit' => 'yds'])
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Order Creator', 'roles' => ['merchant'], 'sent' => true],
                ['to' => 'IE Lead', 'roles' => ['ie'], 'sent' => true],
                ['to' => 'boss@example.com', 'roles' => ['approver'], 'sent' => true],
            ]);

        Mail::assertSent(OrderApprovalMail::class, fn (OrderApprovalMail $mail) => $mail->hasTo('boss@example.com')
            && $mail->hasFrom('cad@newatlantic.test', 'CAD Maker')
            && $mail->order->is($order)
            && $mail->requestedBy->is($cad));
        Mail::assertSent(OrderApprovalMail::class, 1);
    }

    public function test_ie_authorizing_last_asks_for_the_approval(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $ie = $this->userWith('IE Lead', 'ie@newatlantic.test', ['read-ie-technical', 'update-ie-technical']);
        $order = $this->newOrder();
        $this->completeAtCad($order);
        $this->submitSample($order)->assertCreated();

        // Saving the SMV & CM alone finishes nothing.
        $this->actingAs($ie)->putJson("/api/ie-technical/{$order->id}", ['smv' => '18.5', 'cm' => '1.45'])
            ->assertOk()
            ->assertJsonPath('notifications', []);
        Mail::assertNotSent(OrderApprovalMail::class);

        $this->actingAs($ie)->putJson("/api/ie-technical/{$order->id}", ['smv' => '18.5', 'cm' => '1.45', 'authorized' => true])
            ->assertOk()
            ->assertJsonPath('notifications', [['to' => 'boss@example.com', 'roles' => ['approver'], 'sent' => true]]);

        Mail::assertSent(OrderApprovalMail::class, fn (OrderApprovalMail $mail) => $mail->hasFrom('ie@newatlantic.test', 'IE Lead')
            && $mail->order->is($order)
            && $mail->requestedBy->is($ie));
        Mail::assertSent(OrderApprovalMail::class, 1);

        // Saving it again asks no more.
        $this->actingAs($ie)->putJson("/api/ie-technical/{$order->id}", ['smv' => '19', 'cm' => '1.45', 'authorized' => true])
            ->assertOk()
            ->assertJsonPath('notifications', []);
        Mail::assertSent(OrderApprovalMail::class, 1);
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}")
            ->assertJsonPath('ie_authorized', true)
            ->assertJsonPath('cad_complete', true)
            ->assertJsonPath('sample_submitted', true);
    }

    public function test_submitting_the_sample_asks_every_approval_email(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com', 'second@example.com');
        $order = $this->makeOrder();

        $this->submitSample($order)
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Order Creator', 'roles' => ['merchant'], 'sent' => true],
                ['to' => 'boss@example.com', 'roles' => ['approver'], 'sent' => true],
                ['to' => 'second@example.com', 'roles' => ['approver'], 'sent' => true],
            ]);

        // One message per approver, so they do not see each other's addresses; from whoever submitted the sample.
        foreach (['boss@example.com', 'second@example.com'] as $recipient) {
            Mail::assertSent(OrderApprovalMail::class, function (OrderApprovalMail $mail) use ($recipient, $order) {
                return $mail->hasTo($recipient)
                    && count($mail->to) === 1
                    && $mail->hasFrom('sample@newatlantic.test', 'Sample Maker')
                    && $mail->hasSubject("Order #{$order->id} is ready for approval")
                    && $mail->order->is($order)
                    && $mail->requestedBy->is($this->sampler);
            });
        }
        Mail::assertSent(OrderApprovalMail::class, 2);

        // Now a superior may approve it.
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}")->assertJsonPath('sample_submitted', true);
    }

    public function test_an_order_approved_already_is_not_sent_for_approval_again(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $order = $this->makeOrder(['approval' => Order::APPROVAL_APPROVED]);

        $this->submitSample($order)
            ->assertCreated()
            ->assertJsonPath('notifications', [['to' => 'Order Creator', 'roles' => ['merchant'], 'sent' => true]]);

        Mail::assertNotSent(OrderApprovalMail::class);
    }

    public function test_an_entry_from_before_the_submission_date_asks_for_approval_when_it_is_saved(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $order = $this->makeOrder();
        $sample = Sample::query()->forceCreate(['order_id' => $order->id, 'dev_sample_required' => true, 'dev_sample_qty' => 6]);

        // The order's merchant may change it.
        $this->actingAs($this->admin)->putJson("/api/samples/{$sample->id}", ['dev_sample_qty' => 8])
            ->assertOk()
            ->assertJsonPath('notifications', [['to' => 'boss@example.com', 'roles' => ['approver'], 'sent' => true]]);
        Mail::assertSent(OrderApprovalMail::class, 1);

        // Saving it again asks no more.
        $this->actingAs($this->admin)->putJson("/api/samples/{$sample->id}", ['dev_sample_qty' => 9])
            ->assertOk()
            ->assertJsonMissingPath('notifications');
        Mail::assertSent(OrderApprovalMail::class, 1);
    }

    public function test_each_accepted_notification_is_logged_with_its_message_id(): void
    {
        $this->approvalEmails('boss@example.com');
        $order = $this->makeOrder();
        Log::spy();

        $this->submitSample($order)->assertCreated();

        // Counted among the approval notices only: the merchant's sample notice is logged too.
        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) {
            return str_contains($message, 'Approval notification')
                && str_contains($message, 'accepted by the mail server for boss@example.com')
                && $context['recipient'] === 'boss@example.com'
                && is_string($context['message_id']) && $context['message_id'] !== ''
                && $context['from'] === 'sample@newatlantic.test'
                && $context['via'] === 'microsoft365';
        })->once();

        // Sent from the sample user, through their own mailbox.
        $sent = collect(Mail::mailer('array')->getSymfonyTransport()->messages())
            ->map->getOriginalMessage()
            ->sole(fn ($message) => $message->getTo()[0]->getAddress() === 'boss@example.com');
        $this->assertSame('sample@newatlantic.test', $sent->getFrom()[0]->getAddress());
        $this->assertNull($sent->getSender());
        $this->assertNull($sent->getReturnPath());
    }

    public function test_without_a_mailbox_of_the_sender_it_goes_out_through_the_company_mail_server_from_their_address(): void
    {
        $this->approvalEmails('boss@example.com');
        $this->withoutMicrosoft365();
        config(['mail.default' => 'array', 'mail.from' => ['address' => 'supply@arbellagroup.com', 'name' => 'Arbella']]);
        $order = $this->makeOrder();

        $this->submitSample($order)->assertCreated();

        $sent = collect(Mail::mailer('array')->getSymfonyTransport()->messages())
            ->map->getOriginalMessage()
            ->sole(fn ($message) => $message->getTo()[0]->getAddress() === 'boss@example.com');
        $this->assertSame('sample@newatlantic.test', $sent->getFrom()[0]->getAddress());
        $this->assertSame('Sample Maker', $sent->getFrom()[0]->getName());
    }

    public function test_completing_the_sourcing_last_asks_for_the_approval(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $order = $this->newOrder(sourced: false);
        $this->authorizeAtIe($order);
        $this->completeAtCad($order);

        // Every department is done, but without the sourcing the order is not ready yet.
        $this->submitSample($order)
            ->assertCreated()
            ->assertJsonPath('notifications', [['to' => 'Order Creator', 'roles' => ['merchant'], 'sent' => true]]);
        Mail::assertNotSent(OrderApprovalMail::class);
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}")
            ->assertJsonPath('sample_submitted', true)
            ->assertJsonPath('sourcing_complete', false);

        // Part of the sourcing asks nothing.
        $values = $this->sourcingValues();
        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", ['styles' => [['id' => $order->id, ...$values, 'fob_price' => null]]])
            ->assertOk()
            ->assertJsonPath('styles.0.sourcing_complete', false)
            ->assertJsonPath('notifications', []);
        Mail::assertNotSent(OrderApprovalMail::class);

        // Its last value completes it: the approvers are asked, by the merchandiser who filled it in.
        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", ['styles' => [['id' => $order->id, ...$values]]])
            ->assertOk()
            ->assertJsonPath('styles.0.sourcing_complete', true)
            ->assertJsonPath('notifications', [['to' => 'boss@example.com', 'roles' => ['approver'], 'sent' => true]]);

        Mail::assertSent(OrderApprovalMail::class, fn (OrderApprovalMail $mail) => $mail->hasTo('boss@example.com')
            && $mail->hasFrom('creator@newatlantic.test', 'Order Creator')
            && $mail->order->is($order)
            && $mail->requestedBy->is($this->admin));
        Mail::assertSent(OrderApprovalMail::class, 1);

        // Changing the complete sourcing asks no more.
        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", ['styles' => [['id' => $order->id, ...$values, 'fob_price' => '19.10']]])
            ->assertOk()
            ->assertJsonPath('notifications', []);
        Mail::assertSent(OrderApprovalMail::class, 1);
    }

    public function test_completing_the_sourcing_before_the_departments_are_done_does_not_ask_yet(): void
    {
        Mail::fake();
        $this->approvalEmails('boss@example.com');
        $order = $this->newOrder(sourced: false);
        $this->authorizeAtIe($order);
        $this->submitSample($order)->assertCreated();

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", ['styles' => [['id' => $order->id, ...$this->sourcingValues()]]])
            ->assertOk()
            ->assertJsonPath('styles.0.sourcing_complete', true)
            ->assertJsonPath('notifications', []);

        Mail::assertNotSent(OrderApprovalMail::class);
    }

    public function test_notification_has_everything_about_the_order(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 06:00:00', 'UTC'));
        $order = $this->makeOrder(['composition' => '100% Nylon', 'costing_requested_date' => '2026-12-30']);
        Sample::query()->forceCreate([
            'order_id' => $order->id,
            'dev_sample_required' => true,
            'dev_sample_qty' => 6,
            'submission_date' => '2026-12-12',
            'created_by' => $this->sampler->id,
        ]);
        foreach (['Image' => 'style-165-front.jpg', 'Techpack' => 'style-165-techpack.pdf'] as $type => $name) {
            OrderAttachment::query()->forceCreate(['order_id' => $order->id, 'type' => $type, 'original_name' => $name, 'path' => "orders/{$name}", 'mime_type' => 'application/octet-stream', 'size' => 1024]);
        }

        $mail = new OrderApprovalMail($order->fresh(), $this->admin);

        $mail->assertSeeInHtml('An order is ready for your approval')
            ->assertSeeInHtml('The sourcing of this order is complete and IE & Technical, CAD and the sample department have all finished their part; Order Creator finished the last one.')
            // The order
            ->assertSeeInHtml('Style 165 · Jkt')
            ->assertSeeInHtml('5,000 pcs')
            ->assertSeeInHtml('100% Nylon')
            ->assertSeeInHtml('Canary')
            ->assertSeeInHtml('Shifat E Rasul')
            ->assertSeeInHtml('Image, Techpack')
            // Sourcing
            ->assertSeeInHtml('Blue River Textiles')
            ->assertSeeInHtml('Allied Feather')
            ->assertSeeInHtml('YKK Bangladesh')
            ->assertSeeInHtml('$2.35')
            ->assertSeeInHtml('$4.10')
            ->assertSeeInHtml('$0.0125')
            ->assertSeeInHtml('$18.75')
            // IE, CAD and sample
            ->assertSeeInHtml('$1.45')
            ->assertSeeInHtml('1.85 yds per piece')
            ->assertSeeInHtml('6 pcs')
            ->assertSeeInHtml('Sample Maker')
            // Files from the buyer
            ->assertSeeInHtml('style-165-techpack.pdf')
            ->assertSeeInHtml(url("/order/{$order->id}"))
            ->assertDontSeeInHtml(url("/order/{$order->id}/edit"));

        $mail->assertSeeInText('Quantity: 5,000 pcs | SMV: 18.5 | CM: $1.45 | FOB price: $18.75')
            ->assertSeeInText('Buying office: Canary')
            ->assertSeeInText('Customer: Shifat E Rasul')
            ->assertSeeInText('Merchandiser: Order Creator')
            ->assertSeeInText('Composition: 100% Nylon')
            // The costing shows the FOB cost, the freight and duty costs (none yet) and the buyer deadline, with the days left when it is sent.
            ->assertSeeInText("COSTING\nFOB price: $18.75\nFreight cost: —\nDuty cost: —\nBuyer deadline: Dec 30, 2026\nTime left: 6 days left")
            ->assertSeeInText('Fabric: Blue River Textiles — $2.35')
            ->assertSeeInText('Down: Allied Feather — $4.10')
            ->assertSeeInText('Zipper: YKK Bangladesh — $0.0125')
            ->assertDontSeeInText('Submitted FOB price')
            ->assertSeeInText('Authorized on: Dec 10, 2026')
            ->assertSeeInText('Fabric consumption: 1.85 yds per piece')
            ->assertSeeInText('Dev sample: 6 pcs')
            ->assertSeeInText('Submitted by: Sample Maker')
            ->assertSeeInText('Techpack: style-165-techpack.pdf')
            ->assertSeeInText('Image: style-165-front.jpg');
    }

    public function test_the_approval_email_template_says_what_it_shows(): void
    {
        $template = app(\App\Services\EmailTemplates\EmailTemplates::class)->template(\App\Services\EmailTemplates\EmailTemplates::ORDER_APPROVAL);

        $this->assertStringContainsString('completes its sourcing', $template['when']);
        $this->assertContains('Costing: the FOB price, the freight, duty and other costs with their total, and the buyer deadline with the days left', $template['includes']);
    }

    public function test_no_approval_is_asked_when_the_module_has_no_recipients(): void
    {
        Mail::fake();
        $order = $this->makeOrder();

        $this->submitSample($order)
            ->assertCreated()
            ->assertJsonPath('notifications', [['to' => 'Order Creator', 'roles' => ['merchant'], 'sent' => true]]);

        Mail::assertNotSent(OrderApprovalMail::class);
    }

    public function test_mail_failure_is_logged_but_the_sample_is_still_submitted(): void
    {
        $this->approvalEmails('boss@example.com');
        $this->microsoft365Unreachable();
        $order = $this->makeOrder();
        Log::spy();

        $this->submitSample($order)
            ->assertCreated()
            ->assertJsonPath('notifications.1', ['to' => 'boss@example.com', 'roles' => ['approver'], 'sent' => false]);

        $this->assertDatabaseHas('samples', ['order_id' => $order->id]);
        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context) {
            return str_starts_with($message, 'Approval notification for order #')
                && str_contains($message, 'could not be sent')
                && $context['sent_by'] === $this->sampler->id
                && $context['recipient'] === 'boss@example.com'
                && $context['via'] === 'microsoft365'
                && $context['host'] === '127.0.0.1'
                && $context['port'] === 1
                && $context['exception'] instanceof TransportExceptionInterface;
        })->once();
    }
}
