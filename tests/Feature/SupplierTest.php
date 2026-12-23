<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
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

    private function addSupplier(string $name, array $fields = []): Supplier
    {
        return Supplier::query()->create(['name' => $name, 'created_by' => $this->admin->id, ...$fields]);
    }

    public function test_index_lists_suppliers_by_name_with_their_creator(): void
    {
        $this->addSupplier('Zip Trims');
        $this->addSupplier('Alpha Fabrics', ['email' => 'sales@alpha.test']);

        $this->actingAs($this->admin)->getJson('/api/suppliers')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Alpha Fabrics')
            ->assertJsonPath('0.email', 'sales@alpha.test')
            ->assertJsonPath('1.name', 'Zip Trims')
            ->assertJsonPath('0.creator.name', $this->admin->name);
    }

    public function test_store_saves_cleaned_up_fields(): void
    {
        $this->actingAs($this->admin)->postJson('/api/suppliers', [
            'name' => '  Alpha   Fabrics ',
            'contact_person' => ' Rahim  Uddin ',
            'email' => ' Sales@Alpha.TEST ',
            'phone' => ' +880 1711-000000 ',
            'address' => "  House 1, Road 2\nDhaka  ",
        ])
            ->assertCreated()
            ->assertJsonPath('name', 'Alpha Fabrics')
            ->assertJsonPath('contact_person', 'Rahim Uddin')
            ->assertJsonPath('email', 'sales@alpha.test')
            ->assertJsonPath('phone', '+880 1711-000000')
            ->assertJsonPath('address', "House 1, Road 2\nDhaka")
            ->assertJsonPath('creator.id', $this->admin->id);

        $this->assertDatabaseHas('suppliers', ['name' => 'Alpha Fabrics', 'created_by' => $this->admin->id]);
    }

    public function test_only_the_name_is_required_and_blank_fields_are_saved_as_null(): void
    {
        $this->actingAs($this->admin)->postJson('/api/suppliers', [
            'name' => 'Alpha Fabrics',
            'contact_person' => '',
            'email' => '   ',
            'phone' => '',
        ])
            ->assertCreated()
            ->assertJsonPath('email', null)
            ->assertJsonPath('phone', null)
            ->assertJsonPath('address', null);

        $this->actingAs($this->admin)->postJson('/api/suppliers', ['name' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_store_rejects_an_invalid_email_and_phone(): void
    {
        $this->actingAs($this->admin)->postJson('/api/suppliers', [
            'name' => 'Alpha Fabrics',
            'email' => 'not-an-email',
            'phone' => 'call me',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone' => 'valid phone number']);

        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_store_rejects_a_duplicate_name_ignoring_case(): void
    {
        $this->addSupplier('Alpha Fabrics');

        $this->actingAs($this->admin)->postJson('/api/suppliers', ['name' => 'ALPHA fabrics'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'already been taken']);

        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_show_returns_one_supplier(): void
    {
        $supplier = $this->addSupplier('Alpha Fabrics', ['phone' => '01711000000']);

        $this->actingAs($this->admin)->getJson("/api/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('id', $supplier->id)
            ->assertJsonPath('phone', '01711000000');
    }

    public function test_update_changes_the_fields_and_may_keep_its_own_name(): void
    {
        $supplier = $this->addSupplier('Alpha Fabrics', ['email' => 'old@alpha.test']);

        $this->actingAs($this->admin)->putJson("/api/suppliers/{$supplier->id}", [
            'name' => 'Alpha Fabrics',
            'email' => 'new@alpha.test',
            'address' => 'Gazipur',
        ])
            ->assertOk()
            ->assertJsonPath('email', 'new@alpha.test')
            ->assertJsonPath('address', 'Gazipur');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'email' => 'new@alpha.test']);
    }

    public function test_update_rejects_another_suppliers_name(): void
    {
        $this->addSupplier('Alpha Fabrics');
        $supplier = $this->addSupplier('Zip Trims');

        $this->actingAs($this->admin)->putJson("/api/suppliers/{$supplier->id}", ['name' => 'alpha fabrics'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertSame('Zip Trims', $supplier->fresh()->name);
    }

    public function test_destroy_deletes_the_supplier(): void
    {
        $supplier = $this->addSupplier('Alpha Fabrics');

        $this->actingAs($this->admin)->deleteJson("/api/suppliers/{$supplier->id}")
            ->assertOk();

        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    }

    public function test_every_action_needs_its_permission(): void
    {
        $supplier = $this->addSupplier('Alpha Fabrics');
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/suppliers')->assertForbidden();
        $this->actingAs($user)->getJson("/api/suppliers/{$supplier->id}")->assertForbidden();
        $this->actingAs($user)->postJson('/api/suppliers', ['name' => 'New'])->assertForbidden();
        $this->actingAs($user)->putJson("/api/suppliers/{$supplier->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/suppliers/{$supplier->id}")->assertForbidden();

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'name' => 'Alpha Fabrics']);
    }
}
