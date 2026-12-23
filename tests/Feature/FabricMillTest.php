<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Fabric Mill page: the list an order's "Fabric Mill Name" picks from. */
class FabricMillTest extends TestCase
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

    private function makeOrder(string $style = '123'): Order
    {
        return Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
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

    public function test_the_seeder_adds_the_fabric_mill_permissions(): void
    {
        foreach (['create-fabric-mills', 'read-fabric-mills', 'update-fabric-mills', 'delete-fabric-mills'] as $slug) {
            $this->assertDatabaseHas('permissions', ['slug' => $slug, 'category' => 'fabric-mills']);
        }
    }

    public function test_a_mill_is_created_shown_changed_and_deleted(): void
    {
        $id = $this->actingAs($this->admin)->postJson('/api/fabric-mills', [
            'name' => '  Alpha   Fabrics ',
            'contact_person' => 'Rahim',
            'email' => ' Sales@Alpha.COM ',
            'phone' => '+880 1711-000000',
            'address' => '',
        ])
            ->assertCreated()
            ->assertJsonPath('name', 'Alpha Fabrics')
            ->assertJsonPath('email', 'sales@alpha.com')
            ->assertJsonPath('address', null)
            ->assertJsonPath('orders_count', 0)
            ->assertJsonPath('creator.name', 'Boss')
            ->json('id');

        $this->actingAs($this->admin)->getJson("/api/fabric-mills/{$id}")
            ->assertOk()
            ->assertJsonPath('contact_person', 'Rahim');

        $this->actingAs($this->admin)->putJson("/api/fabric-mills/{$id}", ['name' => 'Alpha Mills', 'phone' => null])
            ->assertOk()
            ->assertJsonPath('name', 'Alpha Mills')
            ->assertJsonPath('phone', null);

        $this->actingAs($this->admin)->deleteJson("/api/fabric-mills/{$id}")->assertOk();
        $this->assertDatabaseMissing('fabric_mills', ['id' => $id]);
    }

    public function test_names_are_unique_ignoring_case_and_bad_values_are_refused(): void
    {
        FabricMill::query()->create(['name' => 'Alpha Fabrics']);

        $this->actingAs($this->admin)->postJson('/api/fabric-mills', ['name' => 'ALPHA fabrics'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'This fabric mill name has already been taken.']);

        $this->actingAs($this->admin)->postJson('/api/fabric-mills', ['name' => '', 'email' => 'nope', 'phone' => 'call me'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'phone']);
    }

    public function test_the_list_is_by_name_and_counts_the_orders_naming_each_mill(): void
    {
        $beta = FabricMill::query()->create(['name' => 'Beta Mills']);
        $alpha = FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $this->makeOrder('1')->forceFill(['fabric_mill_id' => $alpha->id])->save();
        // A deleted order is not counted.
        $gone = $this->makeOrder('2');
        $gone->forceFill(['fabric_mill_id' => $alpha->id])->save();
        $gone->delete();

        $this->actingAs($this->admin)->getJson('/api/fabric-mills')
            ->assertOk()
            ->assertJsonPath('*.id', [$alpha->id, $beta->id])
            ->assertJsonPath('0.orders_count', 1)
            ->assertJsonPath('1.orders_count', 0);
    }

    public function test_a_mill_named_on_an_order_cannot_be_deleted_but_one_named_only_on_deleted_orders_can(): void
    {
        $mill = FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $order = $this->makeOrder();
        $order->forceFill(['fabric_mill_id' => $mill->id, 'fabric_price' => 2.5])->save();

        $this->actingAs($this->admin)->deleteJson("/api/fabric-mills/{$mill->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Alpha Fabrics is the fabric mill of 1 order. Change the sourcing of that order first.');
        $this->assertModelExists($mill);

        $order->delete();
        $this->actingAs($this->admin)->deleteJson("/api/fabric-mills/{$mill->id}")->assertOk();

        $this->assertModelMissing($mill);
        $this->assertNull(Order::withTrashed()->find($order->id)->fabric_mill_id, 'The deleted order loses the mill.');
        $this->assertSame('2.5000', Order::withTrashed()->find($order->id)->fabric_price);
    }

    public function test_order_editors_may_read_the_list_but_each_action_needs_its_permission(): void
    {
        $mill = FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $nobody = $this->userWith([]);

        $this->actingAs($nobody)->getJson('/api/fabric-mills')->assertForbidden();
        $this->actingAs($this->userWith(['update-cad']))->getJson('/api/fabric-mills')->assertForbidden();
        $this->actingAs($this->userWith(['update-orders']))->getJson('/api/fabric-mills')->assertOk();
        $this->actingAs($this->userWith(['read-fabric-mills']))->getJson('/api/fabric-mills')->assertOk();

        $orderEditor = $this->userWith(['read-orders', 'update-orders']);
        $this->actingAs($orderEditor)->postJson('/api/fabric-mills', ['name' => 'New Mill'])->assertForbidden();
        $this->actingAs($orderEditor)->getJson("/api/fabric-mills/{$mill->id}")->assertForbidden();
        $this->actingAs($orderEditor)->putJson("/api/fabric-mills/{$mill->id}", ['name' => 'X'])->assertForbidden();
        $this->actingAs($orderEditor)->deleteJson("/api/fabric-mills/{$mill->id}")->assertForbidden();

        $this->actingAs($this->userWith(['create-fabric-mills']))->postJson('/api/fabric-mills', ['name' => 'New Mill'])->assertCreated();
    }

    public function test_the_migration_moves_mills_picked_from_the_supplier_list_into_the_mill_list(): void
    {
        // The mill column has since moved to the order: back to the CAD entries first.
        $moveToOrders = require database_path('migrations/2026_12_22_100000_move_sourcing_to_orders.php');
        $moveToOrders->down();
        $migration = require database_path('migrations/2026_12_19_140000_create_fabric_mills_table.php');
        $migration->down();

        $supplier = Supplier::query()->create(['name' => 'Alpha Fabrics', 'email' => 'sales@alpha.com']);
        $order = $this->makeOrder();
        DB::table('cad_entries')->insert([
            'order_id' => $order->id,
            'fabric_supplier_id' => $supplier->id,
            'fabric_price' => 2.5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();
        $moveToOrders->up();

        $mill = FabricMill::query()->sole();
        $this->assertSame('Alpha Fabrics', $mill->name);
        $this->assertSame('sales@alpha.com', $mill->email);
        $this->assertSame($mill->id, $order->fresh()->fabric_mill_id);
        $this->assertSame('2.5000', $order->fresh()->fabric_price);
        // The supplier itself stays on the supplier list.
        $this->assertModelExists($supplier);
    }
}
