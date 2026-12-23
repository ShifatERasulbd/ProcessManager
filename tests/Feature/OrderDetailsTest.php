<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderSupplierEmail;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CompletesSourcing;
use Tests\TestCase;

/** The order details page: everything about one order in one response. */
class OrderDetailsTest extends TestCase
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
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function makeOrder(): Order
    {
        return Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Lefties'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '123',
            'item_name' => 'Jkt',
            'item_received' => ['Image', 'Techpack'],
            'order_qty' => 2000,
            'inquiry_date' => '2026-12-13',
            'costing_requested_date' => '2026-12-17',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_the_details_have_everything_about_the_order(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $order->attachments()->create([
            'type' => 'Image',
            'original_name' => 'front.jpg',
            'path' => "orders/{$order->id}/front.jpg",
            'mime_type' => 'image/jpeg',
            'size' => 2048,
            'uploaded_by' => $this->admin->id,
        ]);
        // Only superiors may approve orders, once IE, CAD and the sample are all done and the sourcing is complete.
        $this->completeSourcing($order);
        $this->admin->roles()->attach(Role::query()->create(['name' => 'Supirior', 'slug' => 'supirior']));
        IeTechnical::query()->create([
            'order_id' => $order->id,
            'ie_request_date' => '2026-12-15',
            'ie_deadline_days' => 2,
            'ie_receive_date' => '2026-12-18',
            'smv' => 20,
            'cm' => 1.5,
            'authorized_on' => '2026-12-18',
        ]);
        CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
        Sample::query()->forceCreate(['order_id' => $order->id, 'dev_sample_required' => true, 'dev_sample_qty' => 6, 'submission_date' => '2026-12-20']);
        $this->actingAs($this->admin)->patchJson("/api/orders/{$order->id}/approve")->assertOk();
        // Emails with suppliers are not part of the details.
        OrderSupplierEmail::query()->create([
            'order_id' => $order->id,
            'from_address' => 'boss@example.com',
            'recipients' => ['supplier@example.com'],
            'subject' => 'Fabric for style 123',
            'message' => 'Please quote.',
            'attachments' => [['name' => 'techpack.pdf']],
            'status' => OrderSupplierEmail::STATUS_SENT,
            'sent_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('order.style', '123')
            ->assertJsonPath('order.buying_office.name', 'Lefties')
            ->assertJsonPath('order.customer.name', 'Shifat E Rasul')
            ->assertJsonPath('order.creator.name', 'Boss')
            ->assertJsonPath('order.costing_requested_date', '2026-12-17')
            ->assertJsonMissingPath('order.costing_submission_date')
            ->assertJsonPath('order.attachments.0.original_name', 'front.jpg')
            ->assertJsonPath('order.attachments.0.is_image', true)
            ->assertJsonMissingPath('order.attachments.0.path')
            ->assertJsonPath('approved.by.name', 'Boss')
            ->assertJsonPath('can_read_ie_technical', true)
            ->assertJsonPath('ie_technical.smv', '20.00')
            ->assertJsonPath('ie_technical.ie_variance_days', 1)
            ->assertJsonPath('ie_default_deadline_days', 3)
            ->assertJsonPath('order.ie_authorized', true)
            ->assertJsonPath('order.cad_complete', true)
            ->assertJsonPath('order.sample_submitted', true)
            // Every department was asked the day the order was created.
            ->assertJsonPath('cad_requested_on', $order->requestedOn())
            ->assertJsonPath('sample_requested_on', $order->requestedOn())
            ->assertJsonPath('sample_deadline_days', 3)
            ->assertJsonMissingPath('supplier_emails')
            ->assertJsonMissingPath('supplier_replies');
    }

    public function test_ie_technical_is_left_out_for_those_who_may_not_see_it(): void
    {
        $order = $this->makeOrder();
        IeTechnical::query()->create(['order_id' => $order->id, 'smv' => 20]);

        $this->actingAs($this->userWith(['read-orders']))->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('approved', null)
            ->assertJsonPath('can_read_ie_technical', false)
            ->assertJsonPath('ie_technical', null);

        $this->actingAs($this->userWith(['read-ie-technical']))->getJson("/api/orders/{$order->id}/details")->assertForbidden();
    }
}
