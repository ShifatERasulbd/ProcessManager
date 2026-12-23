<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CompletesSourcing;
use Tests\TestCase;

/** The dashboard chart: how many orders are waiting at each stage. */
class DashboardPendingOrdersTest extends TestCase
{
    use CompletesSourcing;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function makeOrder(string $style, array $fields = []): Order
    {
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 1000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => $this->admin->id,
        ]);

        if (isset($fields['approval'])) {
            $order->forceFill(['approval' => $fields['approval']])->save();
        }

        return $order;
    }

    private function authorize(Order $order): void
    {
        IeTechnical::query()->create(['order_id' => $order->id, 'authorized_on' => '2026-12-10']);
    }

    /** The order's dev sample, submitted. */
    private function sample(Order $order): void
    {
        Sample::query()->forceCreate(['order_id' => $order->id, 'dev_sample_required' => true, 'dev_sample_qty' => 15, 'submission_date' => '2026-12-20']);
    }

    public function test_it_counts_the_orders_waiting_at_each_stage(): void
    {
        // New: waiting at every department at once (not at approval: none of them is done).
        $this->makeOrder('1');

        // Approved (before approval waited for the sourcing); IE has its SMV & CM but has not authorized them.
        $ieWorking = $this->makeOrder('2', ['approval' => 'approved']);
        IeTechnical::query()->create(['order_id' => $ieWorking->id, 'smv' => 20]);

        // Authorized by IE, with no CAD entry yet; its sample submitted.
        $atCad = $this->makeOrder('3', ['approval' => 'approved']);
        $this->authorize($atCad);
        $this->sample($atCad);

        // IE, CAD (its fabric consumption given) and sample done, approved.
        $done = $this->makeOrder('4', ['approval' => 'approved']);
        $this->completeSourcing($done);
        $this->authorize($done);
        CadEntry::query()->create(['order_id' => $done->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        $this->sample($done);

        // Through IE, CAD and sample and its sourcing complete, but not approved yet: the only one waiting for a superior.
        $awaiting = $this->makeOrder('6');
        $this->authorize($awaiting);
        CadEntry::query()->create(['order_id' => $awaiting->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        $this->sample($awaiting);
        $this->completeSourcing($awaiting);

        // Through IE, CAD and sample too, but its sourcing is not complete: still in progress.
        $unsourced = $this->makeOrder('7');
        $this->authorize($unsourced);
        CadEntry::query()->create(['order_id' => $unsourced->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        $this->sample($unsourced);

        // A deleted order counts nowhere.
        $this->makeOrder('5')->delete();

        $this->actingAs($this->admin)->getJson('/api/dashboard/pending-orders')
            ->assertOk()
            ->assertExactJson([
                'total' => 6,
                'pending' => [
                    // Every department done and the sourcing complete, not approved: 6 (3 has no fab cons yet, 7 no sourcing).
                    'approval' => 1,
                    // Sourcing not complete: 1, 2, 3 and 7.
                    'sourcing' => 4,
                    'ie_technical' => 2,
                    // No fabric consumption from CAD: 1, 2 and 3, whether IE has authorized them or not.
                    'cad' => 3,
                    // No sample submitted: 1 and 2.
                    'sample' => 2,
                ],
            ]);
    }

    public function test_it_needs_read_orders(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/dashboard/pending-orders')->assertForbidden();

        $role = Role::query()->create(['name' => 'Reader', 'slug' => 'reader']);
        $role->permissions()->attach(Permission::query()->where('slug', 'read-orders')->pluck('id'));
        $user->roles()->attach($role);

        $this->actingAs($user->fresh())->getJson('/api/dashboard/pending-orders')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }
}
