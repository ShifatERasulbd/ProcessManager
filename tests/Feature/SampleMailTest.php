<?php

namespace Tests\Feature;

use App\Mail\SampleSubmittedMail;
use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\TestCase;

/** When the sample department submits an order's dev sample, the merchant who created the order is emailed. */
class SampleMailTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private User $sampler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->merchant = $this->userWith(['read-orders', 'create-orders'], ['name' => 'Merchandiser', 'email' => 'merch@example.com']);
        $this->sampler = $this->userWith(['read-samples', 'create-samples', 'update-samples'], ['name' => 'Sample Maker', 'email' => 'sample@example.com']);
    }

    private function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    /** An order created by the merchant on 2026-12-18 (the day its sample is requested), whose fabric consumption CAD gave the same day. */
    private function makeOrder(): Order
    {
        $this->travelTo('2026-12-18 10:00');
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '123',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
            'created_by' => $this->merchant->id,
        ]);

        CadEntry::query()->forceCreate(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        $this->travelTo('2026-12-20 10:00');

        return $order;
    }

    private function entry(Order $order, array $values = []): array
    {
        return ['order_id' => $order->id, 'dev_sample_qty' => 15, ...$values];
    }

    public function test_submitting_a_sample_emails_the_merchant_who_created_the_order(): void
    {
        Mail::fake();
        $order = $this->makeOrder();

        $this->actingAs($this->sampler)->postJson('/api/samples', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Merchandiser', 'roles' => ['merchant'], 'sent' => true],
            ]);

        Mail::assertSentCount(1);
        Mail::assertSent(SampleSubmittedMail::class, fn (SampleSubmittedMail $mail) => $mail->hasTo('merch@example.com')
            && $mail->hasFrom('sample@example.com', 'Sample Maker')
            && $mail->hasSubject("Sample submitted: style 123 (order #{$order->id})")
            && $mail->order->is($order)
            && $mail->recipient->is($this->merchant));
    }

    public function test_changing_the_entry_sends_nothing_more(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $id = $this->actingAs($this->sampler)->postJson('/api/samples', $this->entry($order))->assertCreated()->json('id');
        Mail::assertSentCount(1);

        // Changed by the merchant (the sample department cannot once it is submitted).
        $this->actingAs($this->merchant)->putJson("/api/samples/{$id}", $this->entry($order, ['dev_sample_qty' => 20]))
            ->assertOk()
            ->assertJsonMissingPath('notifications');

        Mail::assertSentCount(1);
    }

    public function test_the_email_has_the_order_and_what_was_submitted(): void
    {
        $order = $this->makeOrder();
        $this->actingAs($this->sampler)->postJson('/api/samples', $this->entry($order))->assertCreated();

        $sample = Sample::query()->sole();
        $order->load(['buyingOffice', 'customer', 'cadEntry']);

        $html = (new SampleSubmittedMail($order, $sample, $this->sampler, $this->merchant))->render();
        $this->assertStringContainsString('Hello Merchandiser,', $html);
        $this->assertStringContainsString('Sample Maker from the sample department has submitted the dev sample for the order you created.', $html);
        $this->assertStringContainsString('15 pcs', $html);
        $this->assertStringContainsString('Dec 18, 2026', $html);
        $this->assertStringContainsString('Dec 20, 2026', $html);
        // 2 days after the request, 3 allowed.
        $this->assertStringContainsString('1 day advance (3-day deadline)', $html);
        // No longer on the sample page, so not in the email.
        $this->assertStringNotContainsString('Approval Status', $html);
        $this->assertStringNotContainsString('Support Required', $html);
        $this->assertStringContainsString('Canary', $html);
        $this->assertStringContainsString("/order/{$order->id}", $html);
        $this->assertStringContainsString('only you or a super admin can change this sample', $html);

        (new SampleSubmittedMail($order, $sample, $this->sampler, $this->merchant))
            ->assertSeeInText('Hello Merchandiser,')
            ->assertSeeInText('Dev Sample Requirement: 15 pcs')
            ->assertSeeInText('Sample Submitted: Dec 20, 2026')
            ->assertSeeInText('Submitted by: Sample Maker');
    }

    public function test_a_sample_before_cad_was_requested_the_day_the_order_was_created(): void
    {
        $this->travelTo('2026-12-01 10:00');
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '9',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 1,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
            'created_by' => $this->merchant->id,
        ]);
        // The sample need not wait for CAD.
        $this->travelTo('2026-12-03 10:00');
        $this->actingAs($this->sampler)->postJson('/api/samples', $this->entry($order, ['dev_sample_qty' => 1]))->assertCreated();

        $html = (new SampleSubmittedMail($order->load(['buyingOffice', 'customer']), Sample::query()->sole(), $this->sampler, $this->merchant))->render();
        $this->assertStringContainsString('1 pc<', $html);
        $this->assertStringContainsString('Dec 01, 2026', $html);
        $this->assertStringContainsString('1 day advance (3-day deadline)', $html);
        $this->assertStringNotContainsString('Not yet', $html);
    }

    public function test_a_mail_failure_is_logged_and_the_sample_is_still_saved(): void
    {
        $this->microsoft365Unreachable();
        Log::spy();
        $order = $this->makeOrder();

        $this->actingAs($this->sampler)->postJson('/api/samples', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Merchandiser', 'roles' => ['merchant'], 'sent' => false],
            ]);

        $this->assertSame(1, Sample::query()->count());
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'could not be sent to merch@example.com')
            && $context['order_id'] === $order->id
            && $context['exception'] instanceof TransportExceptionInterface);
    }

    public function test_an_order_without_its_merchant_is_reported(): void
    {
        Mail::fake();
        Log::spy();
        $order = $this->makeOrder();
        $this->merchant->delete();

        $this->actingAs($this->sampler)->postJson('/api/samples', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => null, 'roles' => ['merchant'], 'sent' => false],
            ]);

        Mail::assertNothingSent();
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'the order has no creator'));
    }
}
