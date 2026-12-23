<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The fabric mill, down and zipper suppliers and their prices (the green
 * columns of the costing sheet), which the merchandiser fills in once the
 * order is created.
 */
class OrderSourcingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake(OrderAttachment::DISK);
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->roles()->attach(Role::superAdmin());
    }

    /** A new order with the styles, as the Create Order form saves it; returns its orders, one per style. */
    private function createOrder(array $styles = ['160']): array
    {
        $ids = $this->actingAs($this->admin)->postJson('/api/orders', [
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-20',
            'styles' => array_map(fn (string $style) => [
                'style' => $style,
                'item_name' => 'Jkt',
                'item_received' => ['Image'],
                'order_qty' => '5000',
                'dev_sample_qty' => 6,
                // Not on the Create Order form: filled in afterwards.
                'fabric_price' => '9.99',
            ], $styles),
        ])->assertCreated()->json('orders.*.id');

        return Order::query()->whereKey($ids)->orderBy('id')->get()->all();
    }

    private function supplier(string $name, ?string $category = null): Supplier
    {
        return Supplier::query()->create([
            'name' => $name,
            'supplier_category_id' => $category ? SupplierCategory::query()->firstOrCreate(['name' => $category])->id : null,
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

    public function test_a_new_order_starts_without_sourcing(): void
    {
        [$order] = $this->createOrder();

        foreach (Order::SOURCING_COLUMNS as $column) {
            $this->assertNull($order->{$column}, "{$column} is filled in after the order is created.");
        }
    }

    public function test_the_form_picks_from_the_mills_and_the_down_and_zipper_suppliers(): void
    {
        FabricMill::query()->create(['name' => 'Beta Mills']);
        FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $this->supplier('YKK', 'zipper');
        $this->supplier('Feather Co', 'Down');
        $this->supplier('Allied Down', 'DOWN');
        $this->supplier('Cotton Co', 'fabric');
        $this->supplier('No Category');

        $this->actingAs($this->admin)->getJson('/api/orders/sourcing-options')
            ->assertOk()
            ->assertJsonPath('fabric_mills.*.name', ['Alpha Fabrics', 'Beta Mills'])
            ->assertJsonPath('down_suppliers.*.name', ['Allied Down', 'Feather Co'])
            ->assertJsonPath('zipper_suppliers.*.name', ['YKK'])
            ->assertJsonPath('down_category_id', SupplierCategory::query()->named('Down')->value('id'))
            ->assertJsonPath('zipper_category_id', SupplierCategory::query()->named('zipper')->value('id'));
    }

    public function test_without_the_categories_the_supplier_lists_are_empty(): void
    {
        $this->supplier('YKK');

        $this->actingAs($this->admin)->getJson('/api/orders/sourcing-options')
            ->assertOk()
            ->assertJsonPath('down_suppliers', [])
            ->assertJsonPath('zipper_suppliers', [])
            ->assertJsonPath('down_category_id', null)
            ->assertJsonPath('zipper_category_id', null);
    }

    public function test_the_merchandiser_fills_in_the_sourcing_of_every_style(): void
    {
        [$first, $second] = $this->createOrder(['160', '161']);
        $mill = FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $down = $this->supplier('Feather Co', 'Down');
        $zipper = $this->supplier('YKK', 'Zipper');

        $this->actingAs($this->admin)->putJson("/api/orders/{$second->id}/sourcing", [
            'styles' => [
                [
                    'id' => $first->id,
                    'fabric_mill_id' => $mill->id,
                    'fabric_price' => '2.35',
                    'down_supplier_id' => $down->id,
                    'down_price' => '12',
                    'zipper_supplier_id' => $zipper->id,
                    'zipper_price' => '0.0125',
                    'fob_price' => '18.75',
                ],
                [
                    'id' => $second->id,
                    'fabric_mill_id' => $mill->id,
                    'fabric_price' => null,
                    'down_supplier_id' => null,
                    'down_price' => null,
                    'zipper_supplier_id' => null,
                    'zipper_price' => null,
                    'fob_price' => null,
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('styles.*.id', [$first->id, $second->id])
            ->assertJsonPath('styles.0.fabric_mill.name', 'Alpha Fabrics')
            ->assertJsonPath('styles.0.fabric_price', '2.3500')
            ->assertJsonPath('styles.0.down_supplier.name', 'Feather Co')
            ->assertJsonPath('styles.0.down_price', '12.0000')
            ->assertJsonPath('styles.0.zipper_supplier.name', 'YKK')
            ->assertJsonPath('styles.0.zipper_price', '0.0125')
            ->assertJsonPath('styles.0.fob_price', '18.7500')
            ->assertJsonPath('styles.1.fob_price', null)
            ->assertJsonPath('styles.1.fabric_mill.name', 'Alpha Fabrics')
            ->assertJsonPath('styles.1.fabric_price', null)
            ->assertJsonPath('styles.1.down_supplier', null);

        // Who changed it is in the order's history.
        $activity = $first->activities()->latest('id')->first();
        $this->assertSame($this->admin->id, $activity->causer_id);
        $this->assertSame('2.3500', $activity->properties['attributes']['fabric_price']);

        // The order list and its details show it.
        $this->actingAs($this->admin)->getJson("/api/orders/{$first->id}")
            ->assertJsonPath('zipper_supplier.name', 'YKK');
        $this->actingAs($this->admin)->getJson("/api/orders/{$first->id}/details")
            ->assertJsonPath('order.fabric_mill.name', 'Alpha Fabrics')
            ->assertJsonPath('order.down_price', '12.0000')
            ->assertJsonPath('order.fob_price', '18.7500');

        // Every value is in: the first style's sourcing is complete; the second's is not.
        $this->assertSame([], $first->fresh()->missingSourcing());
        $this->assertEqualsCanonicalizing([$second->id], Order::query()->sourcingIncomplete()->pluck('id')->all());
    }

    public function test_the_fob_price_is_part_of_the_sourcing(): void
    {
        [$order] = $this->createOrder();

        $this->assertContains('fob_price', Order::SOURCING_COLUMNS);
        $this->assertContains('Submitted FOB Price', $order->missingSourcing());

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", [
            'styles' => [['id' => $order->id, 'fob_price' => '-2']],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles.0.fob_price' => 'The price cannot be negative.']);

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", [
            'styles' => [['id' => $order->id, 'fob_price' => '21.5']],
        ])->assertOk();

        $order->refresh();
        $this->assertSame('21.5000', $order->fob_price);
        $this->assertNotContains('Submitted FOB Price', $order->missingSourcing());
    }

    public function test_a_value_left_out_is_kept_and_one_sent_empty_is_cleared(): void
    {
        [$order] = $this->createOrder();
        $order->forceFill(['fabric_price' => 2, 'down_price' => 3])->save();

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", [
            'styles' => [['id' => $order->id, 'down_price' => null, 'zipper_price' => '1.5']],
        ])->assertOk();

        $order->refresh();
        $this->assertSame('2.0000', $order->fabric_price);
        $this->assertNull($order->down_price);
        $this->assertSame('1.5000', $order->zipper_price);
    }

    public function test_only_styles_of_the_order_are_saved_and_then_none_is(): void
    {
        [$order] = $this->createOrder(['160']);
        [$other] = $this->createOrder(['900']);

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", [
            'styles' => [
                ['id' => $order->id, 'fabric_price' => '2'],
                ['id' => $other->id, 'fabric_price' => '3'],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles' => 'One of the styles is no longer part of this order. Reload the page and try again.']);

        $this->assertNull($order->fresh()->fabric_price);
        $this->assertNull($other->fresh()->fabric_price);
    }

    public function test_bad_values_are_refused(): void
    {
        [$order] = $this->createOrder();
        $gone = FabricMill::query()->create(['name' => 'Gone Mills']);
        $gone->delete();

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", [
            'styles' => [[
                'id' => $order->id,
                'fabric_mill_id' => $gone->id,
                'fabric_price' => '2.12345',
                'down_supplier_id' => 999999,
                'down_price' => '-1',
                'zipper_price' => 'cheap',
            ]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'styles.0.fabric_mill_id' => 'This fabric mill was deleted. Pick another one.',
                'styles.0.fabric_price' => 'Enter the price with at most 4 decimals.',
                'styles.0.down_supplier_id' => 'This supplier was deleted. Pick another one.',
                'styles.0.down_price' => 'The price cannot be negative.',
                'styles.0.zipper_price',
            ]);

        $this->actingAs($this->admin)->putJson("/api/orders/{$order->id}/sourcing", ['styles' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('styles');
    }

    public function test_filling_in_the_sourcing_needs_the_update_orders_permission(): void
    {
        [$order] = $this->createOrder();
        $body = ['styles' => [['id' => $order->id, 'fabric_price' => '2']]];

        $reader = $this->userWith(['read-orders']);
        $this->actingAs($reader)->getJson('/api/orders/sourcing-options')->assertForbidden();
        $this->actingAs($reader)->putJson("/api/orders/{$order->id}/sourcing", $body)->assertForbidden();

        $merchandiser = $this->userWith(['read-orders', 'update-orders']);
        $this->actingAs($merchandiser)->getJson('/api/orders/sourcing-options')->assertOk();
        $this->actingAs($merchandiser)->putJson("/api/orders/{$order->id}/sourcing", $body)->assertOk();
        $this->assertSame('2.0000', $order->fresh()->fabric_price);
    }

    public function test_a_supplier_named_on_an_order_cannot_be_deleted(): void
    {
        [$order] = $this->createOrder();
        $zipper = $this->supplier('YKK', 'Zipper');
        $unused = $this->supplier('Unused Co');
        $order->forceFill(['zipper_supplier_id' => $zipper->id])->save();

        $this->actingAs($this->admin)->deleteJson("/api/suppliers/{$zipper->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'YKK is named on 1 order. Change the sourcing of that order first.');
        $this->assertModelExists($zipper);

        $this->actingAs($this->admin)->deleteJson("/api/suppliers/{$unused->id}")->assertOk();
        $this->assertModelMissing($unused);
    }

    public function test_a_supplier_named_only_on_deleted_orders_can_be_deleted(): void
    {
        [$order] = $this->createOrder();
        $down = $this->supplier('Down Co', 'Down');
        $order->forceFill(['down_supplier_id' => $down->id, 'down_price' => 2])->save();
        $order->delete();

        $this->actingAs($this->admin)->deleteJson("/api/suppliers/{$down->id}")->assertOk();

        $order = Order::withTrashed()->find($order->id);
        $this->assertNull($order->down_supplier_id);
        $this->assertSame('2.0000', $order->down_price);
    }

    public function test_the_migration_moves_the_values_from_the_cad_entries_to_the_orders(): void
    {
        $migration = require database_path('migrations/2026_12_22_100000_move_sourcing_to_orders.php');
        [$order, $withoutValues] = $this->createOrder(['160', '161']);
        $mill = FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $down = $this->supplier('Feather Co', 'Down');

        $migration->down();
        DB::table('cad_entries')->insert([
            ['order_id' => $order->id, 'fabric_mill_id' => $mill->id, 'fabric_price' => 2.2, 'down_supplier_id' => $down->id, 'down_price' => null, 'created_at' => now(), 'updated_at' => now()],
            ['order_id' => $withoutValues->id, 'fabric_mill_id' => null, 'fabric_price' => null, 'down_supplier_id' => null, 'down_price' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $migration->up();

        $order->refresh();
        $this->assertSame($mill->id, $order->fabric_mill_id);
        $this->assertSame('2.2000', $order->fabric_price);
        $this->assertSame($down->id, $order->down_supplier_id);
        $this->assertNull($order->down_price);
        $this->assertNull($withoutValues->fresh()->fabric_mill_id);
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('cad_entries', 'fabric_price'));

        // And back again. (On SQLite, dropping the order columns rebuilds the orders table, which inside
        // the test's transaction takes the CAD entries with it, so only the columns are checked here.)
        $migration->down();
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('cad_entries', 'fabric_price'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('orders', 'fabric_price'));
        $migration->up();
    }
}
