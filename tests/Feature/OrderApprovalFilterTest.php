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

class OrderApprovalFilterTest extends TestCase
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

    private function makeOrder(string $style, ?string $approval = null): Order
    {
        $order = new Order([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 1000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => $this->admin->id,
        ]);

        if ($approval !== null) {
            $order->forceFill(['approval' => $approval]);
        }

        $order->save();

        return $order;
    }

    /**
     * The end of the process: IE has authorized, CAD has given the fabric
     * consumption, the sample is submitted and the sourcing is complete.
     */
    private function finishDepartments(Order $order): Order
    {
        $this->authorizeAtIe($order);
        $this->completeAtCad($order);
        $this->completeSourcing($order);

        return $this->submitSample($order);
    }

    private function authorizeAtIe(Order $order): Order
    {
        IeTechnical::query()->create(['order_id' => $order->id, 'smv' => 18.5, 'cm' => 1.45, 'authorized_on' => '2026-12-10']);

        return $order;
    }

    private function completeAtCad(Order $order): Order
    {
        CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);

        return $order;
    }

    private function submitSample(Order $order): Order
    {
        Sample::query()->forceCreate([
            'order_id' => $order->id,
            'dev_sample_required' => true,
            'dev_sample_qty' => 6,
            'submission_date' => '2026-12-20',
        ]);

        return $order;
    }

    public function test_approved_list_shows_only_approved_orders(): void
    {
        $approved = $this->makeOrder('A1', Order::APPROVAL_APPROVED);
        $this->makeOrder('P1');

        $this->actingAs($this->admin)->getJson('/api/orders?approval=approved')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $approved->id);
    }

    public function test_unapproved_list_shows_every_order_not_yet_approved(): void
    {
        $this->makeOrder('A1', Order::APPROVAL_APPROVED);
        $pending = $this->makeOrder('P1');

        $this->actingAs($this->admin)->getJson('/api/orders?approval=unapproved')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $pending->id)
            ->assertJsonPath('0.approval', Order::APPROVAL_PENDING);
    }

    public function test_without_a_filter_every_order_is_listed(): void
    {
        $this->makeOrder('A1', Order::APPROVAL_APPROVED);
        $this->makeOrder('P1');

        $this->actingAs($this->admin)->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(2);
    }

    public function test_each_order_says_which_departments_are_done(): void
    {
        $inProgress = $this->submitSample($this->makeOrder('P1'));
        $done = $this->finishDepartments($this->makeOrder('P2'));

        $this->actingAs($this->admin)->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('0.id', $done->id)
            ->assertJsonPath('0.ie_authorized', true)
            ->assertJsonPath('0.cad_complete', true)
            ->assertJsonPath('0.sample_submitted', true)
            ->assertJsonPath('0.sourcing_complete', true)
            ->assertJsonPath('1.id', $inProgress->id)
            ->assertJsonPath('1.ie_authorized', false)
            ->assertJsonPath('1.cad_complete', false)
            ->assertJsonPath('1.sample_submitted', true)
            ->assertJsonPath('1.sourcing_complete', false);

        $this->getJson("/api/orders/{$done->id}")->assertJsonPath('cad_complete', true);
        $this->getJson("/api/orders/{$inProgress->id}/styles")->assertJsonPath('styles.0.ie_authorized', false);
        $this->getJson("/api/orders/{$done->id}/details")->assertJsonPath('order.ie_authorized', true);
    }

    public function test_an_order_is_approved_only_once_every_department_is_done_and_its_sourcing_is_complete(): void
    {
        $order = $this->makeOrder('P1');
        $this->admin->roles()->attach(Role::query()->create(['name' => 'Supirior', 'slug' => 'supirior']));
        $refused = fn () => $this->actingAs($this->admin)->patchJson("/api/orders/{$order->id}/approve")
            ->assertStatus(409)
            ->assertJsonPath('message', 'This order can be approved once IE, CAD and the sample department have all done their part and its sourcing is filled in. It is still in progress.');

        $refused();

        // They work side by side, in any order: each one alone is not enough.
        $this->submitSample($order);
        $refused();
        $this->authorizeAtIe($order);
        $refused();
        $this->completeAtCad($order);

        // Every department is done, but the sourcing is the last step: part of it is not enough.
        $refused();
        $order->forceFill([...$this->sourcingValues(), 'fob_price' => null])->save();
        $refused();
        $this->assertSame(Order::APPROVAL_PENDING, $order->fresh()->approval);

        $this->completeSourcing($order);
        $this->actingAs($this->admin)->patchJson("/api/orders/{$order->id}/approve")->assertOk();
        $this->assertSame(Order::APPROVAL_APPROVED, $order->fresh()->approval);
    }

    public function test_approving_moves_the_order_to_the_approved_list(): void
    {
        $order = $this->finishDepartments($this->makeOrder('P1'));
        $this->admin->roles()->attach(Role::query()->create(['name' => 'Supirior', 'slug' => 'supirior']));

        $this->actingAs($this->admin)->patchJson("/api/orders/{$order->id}/approve")
            ->assertOk()
            ->assertJsonPath('id', $order->id)
            ->assertJsonPath('approval', Order::APPROVAL_APPROVED);

        $this->getJson('/api/orders?approval=unapproved')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/orders?approval=approved')->assertOk()->assertJsonPath('0.id', $order->id);
    }

    public function test_only_a_superior_may_approve(): void
    {
        $order = $this->finishDepartments($this->makeOrder('P1'));

        // A Super Admin without a superior role may not.
        $this->actingAs($this->admin)->patchJson("/api/orders/{$order->id}/approve")
            ->assertForbidden()
            ->assertJsonPath('message', 'Only a superior can approve orders.');

        // Nor may a user who can edit orders.
        $editor = User::factory()->create();
        $editorRole = Role::query()->create(['name' => 'Editor', 'slug' => 'editor']);
        $editorRole->permissions()->attach(Permission::query()->where('slug', 'update-orders')->pluck('id'));
        $editor->roles()->attach($editorRole);

        $this->actingAs($editor)->patchJson("/api/orders/{$order->id}/approve")->assertForbidden();
        $this->actingAs(User::factory()->create())->patchJson("/api/orders/{$order->id}/approve")->assertForbidden();

        $this->assertSame(Order::APPROVAL_PENDING, $order->fresh()->approval);

        // Either spelling of the superior role may.
        foreach (['superior', 'supirior'] as $slug) {
            $superior = User::factory()->create();
            $superior->roles()->attach(Role::query()->create(['name' => ucfirst($slug), 'slug' => $slug]));

            $pending = $this->finishDepartments($this->makeOrder("S-{$slug}"));
            $this->actingAs($superior)->patchJson("/api/orders/{$pending->id}/approve")->assertOk();
            $this->assertSame(Order::APPROVAL_APPROVED, $pending->fresh()->approval);
        }
    }

    public function test_the_signed_in_user_says_whether_they_are_a_superior(): void
    {
        $this->actingAs($this->admin)->getJson('/api/user')->assertOk()->assertJsonPath('is_superior', false);

        $superior = User::factory()->create();
        $superior->roles()->attach(Role::query()->create(['name' => 'Supirior', 'slug' => 'supirior']));

        $this->actingAs($superior)->getJson('/api/user')->assertOk()->assertJsonPath('is_superior', true);
    }

    public function test_an_unknown_filter_is_rejected(): void
    {
        $this->actingAs($this->admin)->getJson('/api/orders?approval=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('approval');
    }
}
