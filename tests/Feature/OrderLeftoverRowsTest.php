<?php

namespace Tests\Feature;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Emptying the orders table by hand with foreign key checks off leaves each
 * order's IE, CAD and sample rows behind, and the ids start over. A new
 * order with such an id must still be created, and start with nothing of
 * the old order's.
 */
class OrderLeftoverRowsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function payload(string $style): array
    {
        return $this->newOrderPayload([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 100,
            'dev_sample_qty' => 6,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-20',
        ]);
    }

    /**
     * What an order emptied by hand (phpMyAdmin's "Empty" with foreign key
     * checks off) leaves behind under its id, with the orders table starting
     * over: its IE procedure, CAD entry, sample and a supplier's reply. The
     * checks are deferred to the end of the test's transaction, which is
     * rolled back, so the rows can name an order that does not exist.
     */
    private function leaveRowsBehindFor(int $orderId): void
    {
        DB::statement('PRAGMA defer_foreign_keys = ON');

        IeTechnical::query()->forceCreate(['order_id' => $orderId, 'ie_request_date' => '2026-12-01', 'smv' => 20, 'cm' => 1.5, 'authorized_on' => '2026-12-10']);
        CadEntry::query()->create(['order_id' => $orderId, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        Sample::query()->forceCreate(['order_id' => $orderId, 'dev_sample_required' => true, 'dev_sample_qty' => 6, 'submission_date' => '2026-12-12']);
        DB::table('order_supplier_replies')->insert([
            'order_id' => $orderId,
            'internet_message_id' => '<reply@supplier.test>',
            'from_address' => 'supplier@example.com',
            'subject' => 'Re: style OLD',
            'body' => 'Our price.',
        ]);
    }

    public function test_a_new_order_reusing_a_gone_orders_id_is_created_with_nothing_of_it(): void
    {
        // The orders table is empty, so the next order is #1.
        $this->leaveRowsBehindFor(1);
        Log::spy();

        $this->actingAs($this->admin)->postJson('/api/orders', $this->payload('NEW'))
            ->assertCreated()
            ->assertJsonPath('orders.0.id', 1)
            ->assertJsonPath('orders.0.ie_authorized', false)
            ->assertJsonPath('orders.0.cad_complete', false)
            ->assertJsonPath('orders.0.sample_submitted', false);

        $new = Order::query()->sole();
        $this->assertSame('NEW', $new->style);
        // A fresh IE procedure, requested today; none of the old one's values.
        $this->assertSame(1, IeTechnical::query()->count());
        $this->assertNull($new->ieTechnical->smv);
        $this->assertNull($new->ieTechnical->authorized_on);
        $this->assertSame($new->requestedOn(), $new->ieTechnical->ie_request_date->format('Y-m-d'));
        $this->assertNull($new->cadEntry);
        $this->assertNull($new->sample);
        // The supplier's reply stays in the mailbox, answering no order.
        $this->assertDatabaseHas('order_supplier_replies', ['internet_message_id' => '<reply@supplier.test>', 'order_id' => null]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => str_contains($message, "New order #{$new->id} reused the id")
            && $context['cleared'] === ['ie_technicals' => 1, 'cad_entries' => 1, 'samples' => 1, 'order_supplier_replies' => 1])->once();
    }

    public function test_an_ordinary_new_order_clears_nothing(): void
    {
        Log::spy();

        $this->actingAs($this->admin)->postJson('/api/orders', $this->payload('A'))->assertCreated();

        $this->assertSame(1, IeTechnical::query()->count());
        Log::shouldNotHaveReceived('warning');
    }
}
