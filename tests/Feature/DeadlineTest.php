<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The Deadline page: each order's IE and CAD deadline. */
class DeadlineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['ie_technical.ie_deadline_days' => 3, 'cad.deadline_days' => 3]);
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function createOrder(string $style = '160'): Order
    {
        $this->actingAs($this->admin)->postJson('/api/orders', $this->newOrderPayload([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 100,
            'dev_sample_qty' => 6,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-20',
        ]))->assertCreated();

        return Order::query()->where('style', $style)->sole();
    }

    /** Authorized by IE & Technical on $on, in Dhaka. */
    private function authorize(Order $order, string $on = '2026-12-10'): void
    {
        $this->travelTo(now()->parse("{$on} 04:00:00"));
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['authorized' => true])->assertOk();
    }

    /** SMV & CM saved on $on, in Dhaka: the day IE sent them back. */
    private function receive(Order $order, string $on): void
    {
        $this->travelTo(now()->parse("{$on} 04:00:00"));
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['smv' => '20', 'cm' => '1.5'])->assertOk();
    }

    public function test_the_seeder_adds_the_deadline_permissions(): void
    {
        foreach (['create-deadlines', 'read-deadlines', 'update-deadlines', 'delete-deadlines'] as $slug) {
            $this->assertDatabaseHas('permissions', ['slug' => $slug, 'category' => 'deadlines']);
        }
    }

    public function test_every_order_has_the_standard_days_until_it_gets_its_own(): void
    {
        config(['ie_technical.ie_deadline_days' => 4, 'cad.deadline_days' => 2]);
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(4, 0));
        $order = $this->createOrder('160');
        $this->createOrder('161');

        $this->assertNull($order->ieTechnical->ie_deadline_days);
        $this->assertNull($order->ieTechnical->cad_deadline_days);

        $this->actingAs($this->admin)->getJson('/api/deadlines')
            ->assertOk()
            ->assertJsonPath('standard', ['ie_days' => 4, 'cad_days' => 2])
            ->assertJsonCount(2, 'orders')
            ->assertJsonPath('orders.1.style', '160')
            ->assertJsonPath('orders.1.customer.name', 'Shifat E Rasul')
            ->assertJsonPath('orders.1.ie_days', null)
            ->assertJsonPath('orders.1.cad_days', null)
            ->assertJsonPath('orders.1.ie_request_date', '2026-12-20')
            ->assertJsonPath('orders.1.ie_authorized_on', null)
            ->assertJsonPath('orders.1.cad_completed_at', null);

        // The IE page measures against the standard days: 20 Dec to 25 Dec is 5 days.
        $this->receive($order, '2026-12-25');
        $this->assertSame(1, $order->ieTechnical()->sole()->ie_variance_days);
    }

    public function test_adding_gives_an_order_its_own_deadline(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(4, 0));
        $order = $this->createOrder('160');
        $other = $this->createOrder('161');

        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'ie_days' => 5, 'cad_days' => null])
            ->assertCreated()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.ie_days', 5)
            ->assertJsonPath('order.cad_days', null)
            ->assertJsonPath('standard.cad_days', 3);

        $record = $order->ieTechnical()->sole();
        $this->assertSame(5, $record->ie_deadline_days);
        $this->assertSame(5, $record->ieDeadlineDays());
        $this->assertSame(3, $record->cadDeadlineDays());
        $this->assertNull($other->ieTechnical()->sole()->ie_deadline_days);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'IE Technical', 'subject_id' => $record->id, 'causer_id' => $this->admin->id, 'description' => 'updated']);

        // 20 Dec to 26 Dec is 6 days against its 5-day deadline.
        $this->receive($order, '2026-12-26');
        $this->assertSame(1, $order->ieTechnical()->sole()->ie_variance_days);

        // It has one already: it is edited instead.
        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'cad_days' => 9])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_id' => 'This order already has its own deadline. Edit it instead.']);
        $this->assertNull($record->fresh()->cad_deadline_days);
    }

    public function test_an_order_without_a_procedure_gets_one_with_its_deadline(): void
    {
        $order = $this->createOrder('160');
        IeTechnical::query()->delete();

        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'cad_days' => 7])
            ->assertCreated()
            ->assertJsonPath('order.ie_days', null)
            ->assertJsonPath('order.cad_days', 7);

        $record = IeTechnical::query()->sole();
        $this->assertSame($order->id, $record->order_id);
        $this->assertSame(IeTechnical::requestDateFor($order), $record->ie_request_date->toDateString());
    }

    public function test_editing_changes_the_days_and_a_blank_one_is_the_standard(): void
    {
        $order = $this->createOrder('160');
        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'ie_days' => 5, 'cad_days' => 1])->assertCreated();

        $this->actingAs($this->admin)->getJson("/api/deadlines/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.ie_days', 5)
            ->assertJsonPath('order.cad_days', 1);

        $this->actingAs($this->admin)->putJson("/api/deadlines/{$order->id}", ['ie_days' => null, 'cad_days' => 4])
            ->assertOk()
            ->assertJsonPath('order.ie_days', null)
            ->assertJsonPath('order.cad_days', 4);

        $record = $order->ieTechnical()->sole();
        $this->assertNull($record->ie_deadline_days);
        $this->assertSame(4, $record->cad_deadline_days);
    }

    public function test_deleting_takes_the_order_back_to_the_standard_days(): void
    {
        config(['ie_technical.ie_deadline_days' => 4, 'cad.deadline_days' => 1]);
        $order = $this->createOrder('160');
        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'ie_days' => 5, 'cad_days' => 6])->assertCreated();

        $this->actingAs($this->admin)->deleteJson("/api/deadlines/{$order->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Style 160 now has the standard deadlines: IE 4 days, CAD 1 day.');

        $record = $order->ieTechnical()->sole();
        $this->assertNull($record->ie_deadline_days);
        $this->assertNull($record->cad_deadline_days);
        $this->assertSame(4, $record->ieDeadlineDays());

        // It can be added again.
        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'ie_days' => 2])
            ->assertCreated()
            ->assertJsonPath('order.ie_days', 2);
    }

    public function test_the_order_and_days_are_checked(): void
    {
        $order = $this->createOrder('160');
        $deleted = $this->createOrder('161');
        $deleted->delete();

        $this->actingAs($this->admin)->postJson('/api/deadlines', ['ie_days' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_id' => 'Pick the order.']);

        foreach ([999, $deleted->id] as $orderId) {
            $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $orderId, 'ie_days' => 2])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['order_id' => 'This order does not exist or was deleted.']);
        }

        // One of the two is needed: both blank is the standard days, which deleting gives.
        foreach (['postJson', 'putJson'] as $method) {
            $url = $method === 'postJson' ? '/api/deadlines' : "/api/deadlines/{$order->id}";
            $this->actingAs($this->admin)->{$method}($url, ['order_id' => $order->id, 'ie_days' => null, 'cad_days' => ''])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['ie_days'])
                ->assertJsonMissingValidationErrors(['cad_days']);
        }

        foreach ([-1, 366, '1.5', 'x'] as $days) {
            $this->actingAs($this->admin)->putJson("/api/deadlines/{$order->id}", ['ie_days' => $days, 'cad_days' => $days])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['ie_days', 'cad_days']);
        }

        $this->actingAs($this->admin)->putJson("/api/deadlines/{$deleted->id}", ['ie_days' => 2])->assertNotFound();
        $this->assertFalse($order->ieTechnical()->sole()->hasOwnDeadline());
    }

    public function test_each_action_needs_its_permission(): void
    {
        $order = $this->createOrder();
        $reader = $this->userWith(['read-deadlines']);
        $nobody = $this->userWith(['read-orders']);

        $this->actingAs($nobody)->getJson('/api/deadlines')->assertForbidden();
        $this->actingAs($nobody)->getJson("/api/deadlines/{$order->id}")->assertForbidden();
        $this->actingAs($reader)->getJson('/api/deadlines')->assertOk();
        $this->actingAs($reader)->getJson("/api/deadlines/{$order->id}")->assertOk();
        $this->actingAs($reader)->postJson('/api/deadlines', ['order_id' => $order->id, 'ie_days' => 9])->assertForbidden();
        $this->actingAs($reader)->putJson("/api/deadlines/{$order->id}", ['ie_days' => 9])->assertForbidden();
        $this->actingAs($reader)->deleteJson("/api/deadlines/{$order->id}")->assertForbidden();

        $this->assertFalse($order->ieTechnical()->sole()->hasOwnDeadline());
    }

    public function test_cad_has_the_orders_cad_deadline_from_the_day_the_order_is_created(): void
    {
        // CAD need not wait for IE's authorization.
        $order = $this->createOrder('160');
        $this->createOrder('161');

        $cadDays = fn () => collect($this->actingAs($this->admin)->getJson('/api/cad')->assertOk()->json('orders'))
            ->pluck('cad_deadline_days', 'style')
            ->sortKeys()
            ->all();

        $this->assertSame(['160' => 3, '161' => 3], $cadDays());
        $this->assertNull(IeTechnical::query()->where('order_id', $order->id)->value('cad_deadline_days'));

        $this->actingAs($this->admin)->postJson('/api/deadlines', ['order_id' => $order->id, 'cad_days' => 6])->assertCreated();
        // The standard days change for the orders without their own.
        config(['cad.deadline_days' => 5]);

        $this->assertSame(['160' => 6, '161' => 5], $cadDays());

        $this->actingAs($this->admin)->getJson("/api/deadlines/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.cad_request_date', $order->requestedOn())
            ->assertJsonPath('order.ie_request_date', $order->requestedOn())
            ->assertJsonPath('order.ie_authorized_on', null);

        $this->authorize($order);
        $this->actingAs($this->admin)->getJson("/api/deadlines/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.ie_authorized_on', '2026-12-10')
            ->assertJsonPath('order.cad_request_date', $order->requestedOn());
    }

    public function test_cad_is_received_the_day_the_fabric_consumption_comes_in(): void
    {
        $order = $this->createOrder();

        // An entry without its consumption (from before CAD gave only that) is not received.
        $entry = CadEntry::query()->create(['order_id' => $order->id]);
        $this->assertNull($entry->completed_at);

        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(5, 0));
        $entry->update(['fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        $this->assertSame('2026-12-22 05:00:00', $entry->fresh()->completed_at->toDateTimeString());

        $this->actingAs($this->admin)->getJson("/api/deadlines/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.cad_completed_at', '2026-12-22T05:00:00.000000Z');

        // Changing the consumption later keeps the day it came in.
        $this->travel(1)->days();
        $entry->update(['fabric_consumption' => 1.9]);
        $this->assertSame('2026-12-22 05:00:00', $entry->fresh()->completed_at->toDateTimeString());

        $entry->update(['fabric_consumption' => null]);
        $this->assertNull($entry->fresh()->completed_at);
    }
}
