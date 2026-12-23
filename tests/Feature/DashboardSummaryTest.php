<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The dashboard's cards: users, buyers, and suppliers by category. */
class DashboardSummaryTest extends TestCase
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

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_it_counts_the_users_buyers_and_suppliers_of_each_category(): void
    {
        Customer::query()->create(['name' => 'Next']);
        Customer::query()->create(['name' => 'Lefties']);
        Customer::query()->create(['name' => 'PFD']);

        $zipper = SupplierCategory::query()->create(['name' => 'Zipper']);
        $down = SupplierCategory::query()->create(['name' => 'Down']);
        SupplierCategory::query()->create(['name' => 'Trims']);
        Supplier::query()->create(['name' => 'YKK', 'supplier_category_id' => $zipper->id]);
        Supplier::query()->create(['name' => 'Feather Co', 'supplier_category_id' => $down->id]);
        Supplier::query()->create(['name' => 'Allied Down', 'supplier_category_id' => $down->id]);
        Supplier::query()->create(['name' => 'No Category']);

        User::factory()->create()->delete(); // A deleted user is not counted.

        $this->actingAs($this->admin)->getJson('/api/dashboard/summary')
            ->assertOk()
            ->assertExactJson([
                'users' => 1,
                'buyers' => 3,
                'suppliers' => [
                    'total' => 4,
                    'by_category' => [
                        ['id' => $down->id, 'name' => 'Down', 'count' => 2],
                        ['id' => SupplierCategory::query()->named('Trims')->value('id'), 'name' => 'Trims', 'count' => 0],
                        ['id' => $zipper->id, 'name' => 'Zipper', 'count' => 1],
                    ],
                    'uncategorized' => 1,
                ],
            ]);
    }

    public function test_each_card_is_only_for_those_who_may_see_its_list(): void
    {
        $this->actingAs($this->userWith(['read-customers']))->getJson('/api/dashboard/summary')
            ->assertOk()
            ->assertExactJson(['buyers' => 0]);

        $this->actingAs($this->userWith(['read-suppliers', 'read-users']))->getJson('/api/dashboard/summary')
            ->assertOk()
            ->assertJsonMissingPath('buyers')
            ->assertJsonPath('suppliers.total', 0)
            ->assertJsonPath('users', 3);

        $this->actingAs($this->userWith([]))->getJson('/api/dashboard/summary')
            ->assertOk()
            ->assertExactJson([]);
    }
}
