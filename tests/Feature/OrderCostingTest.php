<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\OrderApprovalDetails;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An order's costing, filled in by the merchandiser: the freight and duty
 * costs, and any other costs, each with its own name.
 */
class OrderCostingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function makeOrder(): Order
    {
        return Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '123',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-20',
            'created_by' => $this->admin->id,
        ]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_the_merchandiser_saves_the_freight_duty_and_other_costs(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/costing", [
            'freight_cost' => '1.2',
            'duty_cost' => '0.85',
            'other_costs' => [
                ['label' => '  Lab   testing ', 'amount' => '0.3'],
                ['label' => 'Inspection', 'amount' => '0.15'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('id', $order->id)
            ->assertJsonPath('freight_cost', '1.2000')
            ->assertJsonPath('duty_cost', '0.8500')
            ->assertJsonPath('other_costs', [
                ['label' => 'Lab testing', 'amount' => '0.3000'],
                ['label' => 'Inspection', 'amount' => '0.1500'],
            ]);

        $order->refresh();
        $this->assertSame(2.5, $order->costingTotal());

        // The order details send it, and the approval email lists each cost with the total.
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('order.other_costs.1.label', 'Inspection');
        $costing = collect(OrderApprovalDetails::for($order)['sections'])->firstWhere('title', 'Costing');
        $rows = collect($costing['rows'])->pluck('value', 'label');
        $this->assertSame('$1.20', $rows['Freight cost']);
        $this->assertSame('$0.85', $rows['Duty cost']);
        $this->assertSame('$0.30', $rows['Lab testing']);
        $this->assertSame('$0.15', $rows['Inspection']);
        $this->assertSame('$2.50', $rows['Total cost']);
    }

    public function test_costs_can_be_cleared_and_none_is_no_total(): void
    {
        $order = $this->makeOrder();
        $order->update(['freight_cost' => 3, 'other_costs' => [['label' => 'Testing', 'amount' => '1.0000']]]);

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/costing", ['freight_cost' => null, 'duty_cost' => '', 'other_costs' => []])
            ->assertOk()
            ->assertJsonPath('freight_cost', null)
            ->assertJsonPath('duty_cost', null)
            ->assertJsonPath('other_costs', null);

        $this->assertNull($order->refresh()->costingTotal());
        $costing = collect(OrderApprovalDetails::for($order)['sections'])->firstWhere('title', 'Costing');
        $this->assertNotContains('Total cost', collect($costing['rows'])->pluck('label'));
    }

    public function test_the_costs_are_checked(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/costing", [
            'freight_cost' => '-1',
            'duty_cost' => '1.23456',
            'other_costs' => [
                ['label' => '', 'amount' => '2'],
                ['label' => 'Testing', 'amount' => ''],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'freight_cost' => 'The cost cannot be negative.',
                'duty_cost' => 'Enter the cost with at most 4 decimals.',
                'other_costs.0.label' => 'Name this cost.',
                'other_costs.1.amount' => 'Enter the amount.',
            ]);

        $this->assertNull($order->refresh()->freight_cost);
    }

    public function test_saving_the_costing_needs_the_order_update_permission(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->userWith(['read-orders']))->putJson("/api/orders/{$order->id}/costing", ['freight_cost' => '1'])->assertForbidden();
        $this->actingAs($this->userWith(['read-orders', 'update-orders']))->putJson("/api/orders/{$order->id}/costing", ['freight_cost' => '1'])
            ->assertOk()
            ->assertJsonPath('freight_cost', '1.0000');
    }
}
