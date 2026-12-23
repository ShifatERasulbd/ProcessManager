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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CompletesSourcing;
use Tests\TestCase;

/**
 * The dashboard's order tracker: where each order stands at every
 * department (requested, delivered, delay or advance), and its latest update.
 */
class DashboardOrderProgressTest extends TestCase
{
    use CompletesSourcing;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->roles()->attach(Role::superAdmin());
        Mail::fake();
    }

    /** At 10:00 in Dhaka on $day. */
    private function at(string $day): void
    {
        $this->travelTo(Carbon::parse("{$day} 04:00:00", 'UTC'));
    }

    private function makeOrder(string $style, ?User $creator = null, array $fields = []): Order
    {
        $this->actingAs($creator ?? $this->admin);
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 1000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-12',
            'created_by' => ($creator ?? $this->admin)->id,
            ...$fields,
        ]);
        IeTechnical::startFor($order);

        return $order;
    }

    private function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_each_order_shows_where_it_stands_at_every_department(): void
    {
        $this->at('2026-12-10');
        $done = $this->makeOrder('A', fields: ['costing_requested_date' => '2026-12-14']);

        // Each department does its part on its own day.
        $this->at('2026-12-12');
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$done->id}", ['smv' => '18.5', 'cm' => '1.45', 'authorized' => true])->assertOk();
        $this->at('2026-12-13');
        $this->actingAs($this->admin)->postJson('/api/cad', ['order_id' => $done->id, 'fabric_consumption' => '1.85', 'fabric_consumption_unit' => 'yds'])->assertCreated();
        $this->at('2026-12-14');
        $this->actingAs($this->admin)->postJson('/api/samples', ['order_id' => $done->id, 'dev_sample_qty' => 6])->assertCreated();

        // A newer order nobody has worked on yet, and a deleted one.
        $this->at('2026-12-15');
        $new = $this->makeOrder('B');
        $this->makeOrder('C')->delete();

        $this->at('2026-12-16');
        $this->actingAs($this->admin)->getJson('/api/dashboard/order-progress')
            ->assertOk()
            ->assertJsonPath('can', ['ie' => true, 'cad' => true, 'samples' => true])
            // The latest update first.
            ->assertJsonPath('orders.*.style', ['B', 'A'])
            ->assertJsonPath('orders.0.id', $new->id)
            ->assertJsonPath('orders.0.customer', 'Shifat E Rasul')
            ->assertJsonPath('orders.0.merchandiser', 'Boss')
            ->assertJsonPath('orders.0.ie_authorized', false)
            ->assertJsonPath('orders.0.cad_complete', false)
            ->assertJsonPath('orders.0.sample_submitted', false)
            ->assertJsonPath('orders.0.sourcing_complete', false)
            ->assertJsonPath('orders.0.buyer_deadline', '2026-12-12')
            ->assertJsonMissingPath('orders.0.costing')
            ->assertJsonPath('orders.0.ie.requested', '2026-12-15')
            ->assertJsonPath('orders.0.ie.received', null)
            ->assertJsonPath('orders.0.cad.requested', '2026-12-15')
            ->assertJsonPath('orders.0.cad.received', null)
            ->assertJsonPath('orders.0.sample.requested', '2026-12-15')
            ->assertJsonPath('orders.0.sample.submitted', null)
            ->assertJsonPath('orders.0.last_update.what', 'Order created')
            ->assertJsonPath('orders.0.last_update.by', 'Boss')
            ->assertJsonPath('orders.1.id', $done->id)
            ->assertJsonPath('orders.1.ie_authorized', true)
            ->assertJsonPath('orders.1.cad_complete', true)
            ->assertJsonPath('orders.1.sample_submitted', true)
            // Without its sourcing it is not ready for approval yet.
            ->assertJsonPath('orders.1.sourcing_complete', false)
            ->assertJsonPath('orders.1.buyer_deadline', '2026-12-14')
            ->assertJsonPath('orders.1.sourcing', ['filled' => 0, 'total' => 7])
            ->assertJsonPath('orders.1.ie.requested', '2026-12-10')
            ->assertJsonPath('orders.1.ie.deadline_days', 3)
            ->assertJsonPath('orders.1.ie.received', '2026-12-12')
            ->assertJsonPath('orders.1.ie.authorized_on', '2026-12-12')
            ->assertJsonPath('orders.1.ie.authorized_by', 'Boss')
            ->assertJsonPath('orders.1.cad.requested', '2026-12-10')
            ->assertJsonPath('orders.1.cad.deadline_days', 3)
            ->assertJsonPath('orders.1.cad.received', '2026-12-13')
            ->assertJsonPath('orders.1.cad.fabric_consumption', '1.8500')
            ->assertJsonPath('orders.1.sample.requested', '2026-12-10')
            ->assertJsonPath('orders.1.sample.deadline_days', 3)
            ->assertJsonPath('orders.1.sample.submitted', '2026-12-14')
            ->assertJsonPath('orders.1.sample.dev_sample_qty', 6)
            ->assertJsonPath('orders.1.last_update.what', 'Sample saved')
            ->assertJsonPath('orders.1.last_update.by', 'Boss');

        // Approving it is its latest update: it comes first.
        $this->admin->roles()->attach(Role::query()->create(['name' => 'Supirior', 'slug' => 'supirior']));
        $this->admin = $this->admin->fresh();
        $this->at('2026-12-17');
        $this->completeSourcing($done);
        $this->actingAs($this->admin)->patchJson("/api/orders/{$done->id}/approve")->assertOk();

        $this->actingAs($this->admin)->getJson('/api/dashboard/order-progress')
            ->assertJsonPath('orders.*.style', ['A', 'B'])
            ->assertJsonPath('orders.0.approval', Order::APPROVAL_APPROVED)
            ->assertJsonPath('orders.0.last_update.what', 'Order approved');
    }

    public function test_a_department_is_shown_only_to_those_who_may_see_it(): void
    {
        $merchant = $this->userWith(['read-orders'], ['name' => 'Merchandiser']);
        $this->at('2026-12-10');
        $others = $this->makeOrder('others');
        $this->at('2026-12-11');
        $theirs = $this->makeOrder('theirs', $merchant);
        // CAD saves the other order later: its latest update, for those who may see CAD.
        $this->at('2026-12-12');
        $this->actingAs($this->admin);
        CadEntry::query()->create(['order_id' => $others->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);

        $this->actingAs($merchant)->getJson('/api/dashboard/order-progress')
            ->assertOk()
            ->assertJsonPath('can', ['ie' => false, 'cad' => false, 'samples' => false])
            ->assertJsonPath('orders.*.style', ['theirs', 'others'])
            // Whether each department is done, as on the Orders page; not its details.
            ->assertJsonPath('orders.1.cad_complete', true)
            ->assertJsonPath('orders.1.ie', null)
            ->assertJsonPath('orders.1.cad', null)
            ->assertJsonPath('orders.1.sample', null)
            ->assertJsonPath('orders.1.last_update.what', 'Order created')
            // Their own order's sample, as on the order's page.
            ->assertJsonPath('orders.0.id', $theirs->id)
            ->assertJsonPath('orders.0.sample.requested', '2026-12-11')
            ->assertJsonPath('orders.0.last_update.by', 'Merchandiser');

        $this->actingAs($this->admin)->getJson('/api/dashboard/order-progress')
            ->assertJsonPath('orders.*.style', ['others', 'theirs'])
            ->assertJsonPath('orders.0.last_update.what', 'CAD entry saved');
    }

    public function test_it_needs_read_orders(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/dashboard/order-progress')->assertForbidden();

        $this->actingAs($this->userWith(['read-orders']))->getJson('/api/dashboard/order-progress')
            ->assertOk()
            ->assertJsonPath('orders', []);
    }
}
