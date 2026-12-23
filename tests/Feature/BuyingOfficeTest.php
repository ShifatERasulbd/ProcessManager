<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Buying Office page: each office's name, with its address and the person
 * to contact there; the order form adds names to the same list.
 */
class BuyingOfficeTest extends TestCase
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

    public function test_a_buying_office_is_added_with_its_address_and_contact_person(): void
    {
        $this->actingAs($this->admin)->postJson('/api/buying-offices', [
            'name' => '  Nordic   Sourcing ',
            'contact_person' => ' Rahim   Uddin ',
            'contact_designation' => ' Merchandising   Manager ',
            'email' => ' Rahim@NordicSourcing.com ',
            'phone' => '+880 1711-000000',
            'address' => "  House 12, Road 5\nGulshan, Dhaka  ",
        ])
            ->assertCreated()
            ->assertJsonPath('name', 'Nordic Sourcing')
            ->assertJsonPath('contact_person', 'Rahim Uddin')
            ->assertJsonPath('contact_designation', 'Merchandising Manager')
            ->assertJsonPath('email', 'rahim@nordicsourcing.com')
            ->assertJsonPath('phone', '+880 1711-000000')
            ->assertJsonPath('address', "House 12, Road 5\nGulshan, Dhaka");

        $listed = collect($this->actingAs($this->admin)->getJson('/api/buying-offices')->assertOk()->json())->firstWhere('name', 'Nordic Sourcing');
        $this->assertSame('Rahim Uddin', $listed['contact_person']);
        $this->assertSame('Merchandising Manager', $listed['contact_designation']);
        $this->assertSame("House 12, Road 5\nGulshan, Dhaka", $listed['address']);
    }

    public function test_the_order_form_adds_a_name_only_and_an_existing_name_keeps_its_details(): void
    {
        $id = $this->actingAs($this->admin)->postJson('/api/buying-offices', ['name' => 'Baltic Buying'])
            ->assertCreated()
            ->assertJsonPath('contact_person', null)
            ->assertJsonPath('address', null)
            ->json('id');

        $office = BuyingOffice::query()->findOrFail($id);
        $office->update(['contact_person' => 'Sadia Akter', 'address' => 'Banani, Dhaka']);

        // Adding the same name again returns the office as it is.
        $count = BuyingOffice::query()->count();
        $this->actingAs($this->admin)->postJson('/api/buying-offices', ['name' => 'Baltic Buying', 'contact_person' => 'Someone Else'])
            ->assertOk()
            ->assertJsonPath('id', $office->id)
            ->assertJsonPath('contact_person', 'Sadia Akter');
        $this->assertSame($count, BuyingOffice::query()->count());
    }

    public function test_the_details_are_changed_cleared_and_kept_when_left_out(): void
    {
        $office = BuyingOffice::query()->create([
            'name' => 'Delta Tex',
            'contact_person' => 'Rahim Uddin',
            'email' => 'rahim@deltatex.com',
            'phone' => '01711000000',
            'address' => 'Uttara, Dhaka',
        ]);

        $this->actingAs($this->admin)->putJson("/api/buying-offices/{$office->id}", [
            'name' => 'Delta Tex',
            'contact_person' => 'Karim Ahmed',
            'contact_designation' => 'Senior Merchandiser',
            'email' => '',
            'phone' => '  ',
            'address' => 'Mirpur, Dhaka',
        ])
            ->assertOk()
            ->assertJsonPath('contact_person', 'Karim Ahmed')
            ->assertJsonPath('contact_designation', 'Senior Merchandiser')
            ->assertJsonPath('email', null)
            ->assertJsonPath('phone', null)
            ->assertJsonPath('address', 'Mirpur, Dhaka');

        // A save that sends only the name keeps the rest.
        $this->actingAs($this->admin)->putJson("/api/buying-offices/{$office->id}", ['name' => 'Delta Tex Ltd'])
            ->assertOk()
            ->assertJsonPath('name', 'Delta Tex Ltd')
            ->assertJsonPath('contact_person', 'Karim Ahmed')
            ->assertJsonPath('contact_designation', 'Senior Merchandiser')
            ->assertJsonPath('address', 'Mirpur, Dhaka');
    }

    public function test_the_contact_details_are_checked(): void
    {
        $count = BuyingOffice::query()->count();
        $this->actingAs($this->admin)->postJson('/api/buying-offices', [
            'name' => '',
            'email' => 'not-an-email',
            'phone' => 'call me',
            'address' => str_repeat('a', 1001),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name' => 'The buying office name field is required.',
                'email' => 'The email address field must be a valid email address.',
                'phone' => 'Enter a valid phone number, using digits, spaces, +, -, ( and ) only.',
                'address',
            ]);

        $this->assertSame($count, BuyingOffice::query()->count());
    }
}
