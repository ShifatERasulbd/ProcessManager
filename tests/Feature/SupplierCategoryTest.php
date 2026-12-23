<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierCategoryTest extends TestCase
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

    private function category(string $name): SupplierCategory
    {
        return SupplierCategory::query()->create(['name' => $name, 'created_by' => $this->admin->id]);
    }

    private function userWith(array $permissions): User
    {
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    public function test_the_seeder_adds_the_supplier_category_permissions(): void
    {
        foreach (['create', 'read', 'update', 'delete'] as $action) {
            $this->assertDatabaseHas('permissions', ['slug' => "{$action}-supplier-categories", 'category' => 'supplier-categories']);
        }
    }

    public function test_index_lists_categories_by_name_with_their_supplier_count_and_creator(): void
    {
        $trims = $this->category('Trims');
        $this->category('Fabric');
        Supplier::query()->create(['name' => 'Zip Co', 'supplier_category_id' => $trims->id]);

        $this->actingAs($this->admin)->getJson('/api/supplier-categories')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Fabric')
            ->assertJsonPath('0.suppliers_count', 0)
            ->assertJsonPath('1.id', $trims->id)
            ->assertJsonPath('1.name', 'Trims')
            ->assertJsonPath('1.suppliers_count', 1)
            ->assertJsonPath('1.creator', ['id' => $this->admin->id, 'name' => $this->admin->name]);
    }

    public function test_show_returns_one_category(): void
    {
        $trims = $this->category('Trims');
        Supplier::query()->create(['name' => 'Zip Co', 'supplier_category_id' => $trims->id]);

        $this->actingAs($this->admin)->getJson("/api/supplier-categories/{$trims->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Trims')
            ->assertJsonPath('suppliers_count', 1)
            ->assertJsonPath('creator.id', $this->admin->id);
    }

    public function test_update_renames_the_category_for_its_suppliers(): void
    {
        $trims = $this->category('Trims');
        $supplier = Supplier::query()->create(['name' => 'Zip Co', 'supplier_category_id' => $trims->id]);

        $this->actingAs($this->admin)->putJson("/api/supplier-categories/{$trims->id}", ['name' => '  Trims   & Zippers '])
            ->assertOk()
            ->assertJsonPath('name', 'Trims & Zippers')
            ->assertJsonPath('suppliers_count', 1);

        $this->actingAs($this->admin)->getJson("/api/suppliers/{$supplier->id}")
            ->assertJsonPath('category.name', 'Trims & Zippers');
    }

    public function test_update_may_change_the_case_of_its_own_name_but_not_take_another(): void
    {
        $trims = $this->category('Trims');
        $this->category('Fabric');

        $this->actingAs($this->admin)->putJson("/api/supplier-categories/{$trims->id}", ['name' => 'TRIMS'])
            ->assertOk()
            ->assertJsonPath('name', 'TRIMS');

        $this->actingAs($this->admin)->putJson("/api/supplier-categories/{$trims->id}", ['name' => 'fabric'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'This category name has already been taken.']);

        $this->actingAs($this->admin)->putJson("/api/supplier-categories/{$trims->id}", ['name' => ' '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertSame('TRIMS', $trims->fresh()->name);
    }

    public function test_destroy_deletes_an_unused_category(): void
    {
        $trims = $this->category('Trims');

        $this->actingAs($this->admin)->deleteJson("/api/supplier-categories/{$trims->id}")
            ->assertOk();

        $this->assertDatabaseMissing('supplier_categories', ['id' => $trims->id]);
    }

    public function test_destroy_refuses_a_category_suppliers_are_in(): void
    {
        $trims = $this->category('Trims');
        $supplier = Supplier::query()->create(['name' => 'Zip Co', 'supplier_category_id' => $trims->id]);

        $this->actingAs($this->admin)->deleteJson("/api/supplier-categories/{$trims->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Trims is used by 1 supplier and cannot be deleted. Move that supplier to another category first.');

        $this->assertDatabaseHas('supplier_categories', ['id' => $trims->id]);
        $this->assertSame($trims->id, $supplier->fresh()->supplier_category_id);
    }

    public function test_show_update_and_destroy_need_their_permission(): void
    {
        $trims = $this->category('Trims');
        $user = $this->userWith(['read-suppliers', 'create-suppliers', 'update-suppliers', 'delete-suppliers']);

        $this->actingAs($user)->getJson("/api/supplier-categories/{$trims->id}")->assertForbidden();
        $this->actingAs($user)->putJson("/api/supplier-categories/{$trims->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/supplier-categories/{$trims->id}")->assertForbidden();

        $manager = $this->userWith(['read-supplier-categories', 'update-supplier-categories', 'delete-supplier-categories']);

        $this->actingAs($manager)->getJson("/api/supplier-categories/{$trims->id}")->assertOk();
        $this->actingAs($manager)->putJson("/api/supplier-categories/{$trims->id}", ['name' => 'Renamed'])->assertOk();
        $this->actingAs($manager)->deleteJson("/api/supplier-categories/{$trims->id}")->assertOk();
    }

    public function test_store_adds_a_cleaned_up_category(): void
    {
        $this->actingAs($this->admin)->postJson('/api/supplier-categories', ['name' => '  Down   & Feather '])
            ->assertCreated()
            ->assertJsonPath('name', 'Down & Feather');

        $this->assertDatabaseHas('supplier_categories', ['name' => 'Down & Feather', 'created_by' => $this->admin->id]);
    }

    public function test_store_returns_the_existing_category_of_that_name_ignoring_case(): void
    {
        $trims = $this->category('Trims');

        $this->actingAs($this->admin)->postJson('/api/supplier-categories', ['name' => ' TRIMS '])
            ->assertOk()
            ->assertJsonPath('id', $trims->id)
            ->assertJsonPath('name', 'Trims');

        $this->assertSame(1, SupplierCategory::query()->count());
    }

    public function test_store_needs_a_name_of_at_most_100_characters(): void
    {
        $this->actingAs($this->admin)->postJson('/api/supplier-categories', ['name' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->actingAs($this->admin)->postJson('/api/supplier-categories', ['name' => str_repeat('a', 101)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertSame(0, SupplierCategory::query()->count());
    }

    public function test_adding_or_editing_suppliers_allows_reading_and_adding_categories(): void
    {
        foreach (['create-suppliers', 'update-suppliers'] as $permission) {
            $user = $this->userWith([$permission]);

            $this->actingAs($user)->getJson('/api/supplier-categories')->assertOk();
            $this->actingAs($user)->postJson('/api/supplier-categories', ['name' => "Made by {$permission}"])->assertCreated();
        }

        // The Supplier Category page's own permission adds without reading.
        $this->actingAs($this->userWith(['create-supplier-categories']))
            ->postJson('/api/supplier-categories', ['name' => 'Made on the category page'])
            ->assertCreated();

        foreach (['read-suppliers', 'read-supplier-categories'] as $permission) {
            $reader = $this->userWith([$permission]);
            $this->actingAs($reader)->getJson('/api/supplier-categories')->assertOk();
            $this->actingAs($reader)->postJson('/api/supplier-categories', ['name' => 'Nope'])->assertForbidden();
        }

        $nobody = User::factory()->create();
        $this->actingAs($nobody)->getJson('/api/supplier-categories')->assertForbidden();
        $this->actingAs($nobody)->postJson('/api/supplier-categories', ['name' => 'Nope'])->assertForbidden();

        $this->assertDatabaseMissing('supplier_categories', ['name' => 'Nope']);
    }

    public function test_guests_are_rejected(): void
    {
        $trims = $this->category('Trims');

        $this->getJson('/api/supplier-categories')->assertUnauthorized();
        $this->postJson('/api/supplier-categories', ['name' => 'Fabric'])->assertUnauthorized();
        $this->getJson("/api/supplier-categories/{$trims->id}")->assertUnauthorized();
        $this->putJson("/api/supplier-categories/{$trims->id}", ['name' => 'Renamed'])->assertUnauthorized();
        $this->deleteJson("/api/supplier-categories/{$trims->id}")->assertUnauthorized();

        $this->assertSame('Trims', $trims->fresh()->name);
    }

    public function test_a_supplier_is_saved_with_its_category(): void
    {
        $trims = $this->category('Trims');

        $response = $this->actingAs($this->admin)->postJson('/api/suppliers', [
            'name' => 'Zip Co',
            'supplier_category_id' => $trims->id,
        ])
            ->assertCreated()
            ->assertJsonPath('supplier_category_id', $trims->id)
            ->assertJsonPath('category', ['id' => $trims->id, 'name' => 'Trims']);

        $id = $response->json('id');

        $this->actingAs($this->admin)->getJson('/api/suppliers')
            ->assertJsonPath('0.category.name', 'Trims');

        $this->actingAs($this->admin)->getJson("/api/suppliers/{$id}")
            ->assertJsonPath('category.name', 'Trims');
    }

    public function test_the_category_is_optional(): void
    {
        $this->actingAs($this->admin)->postJson('/api/suppliers', ['name' => 'Zip Co'])
            ->assertCreated()
            ->assertJsonPath('supplier_category_id', null)
            ->assertJsonPath('category', null);

        $this->actingAs($this->admin)->postJson('/api/suppliers', ['name' => 'Alpha', 'supplier_category_id' => null])
            ->assertCreated()
            ->assertJsonPath('category', null);
    }

    public function test_an_unknown_category_is_rejected(): void
    {
        $this->actingAs($this->admin)->postJson('/api/suppliers', ['name' => 'Zip Co', 'supplier_category_id' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_category_id' => 'This category no longer exists. Pick another one.']);

        $this->assertDatabaseMissing('suppliers', ['name' => 'Zip Co']);
    }

    public function test_update_changes_or_clears_the_category_and_keeps_it_when_left_out(): void
    {
        $trims = $this->category('Trims');
        $fabric = $this->category('Fabric');
        $supplier = Supplier::query()->create(['name' => 'Zip Co', 'supplier_category_id' => $trims->id]);

        $this->actingAs($this->admin)->putJson("/api/suppliers/{$supplier->id}", [
            'name' => 'Zip Co',
            'supplier_category_id' => $fabric->id,
        ])->assertOk()->assertJsonPath('category.name', 'Fabric');

        // The CAD sheet adds suppliers by name only; that must not drop a category.
        $this->actingAs($this->admin)->putJson("/api/suppliers/{$supplier->id}", ['name' => 'Zip Company'])
            ->assertOk()
            ->assertJsonPath('category.name', 'Fabric');

        $this->actingAs($this->admin)->putJson("/api/suppliers/{$supplier->id}", [
            'name' => 'Zip Company',
            'supplier_category_id' => null,
        ])->assertOk()->assertJsonPath('category', null);

        $this->assertNull($supplier->fresh()->supplier_category_id);
    }
}
