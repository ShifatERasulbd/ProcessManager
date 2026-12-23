<?php

namespace Tests\Feature;

use App\Mail\OrderApprovalMail;
use App\Models\ApprovalEmail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Editing every style of an order together: GET and PUT /api/orders/{order}/styles. */
class OrderEditStylesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake(OrderAttachment::DISK);
        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create();
        $this->user->roles()->attach(Role::superAdmin());
    }

    private function header(array $overrides = []): array
    {
        return [
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            ...$overrides,
        ];
    }

    private function line(string $style, array $overrides = []): array
    {
        return [
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => '5000',
            'dev_sample_qty' => 6,
            'composition' => '',
            ...$overrides,
        ];
    }

    /** Creates an order with these styles and returns them, in order. */
    private function createOrder(array $styles): array
    {
        $this->actingAs($this->user)->post('/api/orders', [...$this->header(), 'styles' => $styles], ['Accept' => 'application/json'])
            ->assertCreated();

        return Order::query()->orderBy('id')->get()->all();
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_it_lists_every_style_of_the_order_in_the_order_they_were_entered(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161', ['composition' => '100% Nylon'])]);
        $this->createOrder([$this->line('170')]);

        $this->getJson("/api/orders/{$vest->id}/styles")
            ->assertOk()
            ->assertJsonCount(2, 'styles')
            ->assertJsonPath('styles.0.id', $jacket->id)
            ->assertJsonPath('styles.1.composition', '100% Nylon')
            ->assertJsonPath('styles.1.customer.name', 'Shifat E Rasul');
    }

    public function test_an_order_saved_before_batches_lists_only_itself(): void
    {
        [$order] = $this->createOrder([$this->line('160')]);
        $order->forceFill(['batch_id' => null])->save();

        $this->getJson("/api/orders/{$order->id}/styles")->assertOk()->assertJsonCount(1, 'styles');
    }

    public function test_it_saves_the_shared_fields_on_every_style_and_each_style_its_own(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161')]);
        $office = BuyingOffice::query()->create(['name' => 'Kiabi']);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(['buying_office_id' => $office->id, 'costing_requested_date' => '2026-12-05']),
            'styles' => [
                ['id' => $jacket->id, ...$this->line('160A', ['composition' => 'Shell: 100% Nylon'])],
                ['id' => $vest->id, ...$this->line('161', ['item_name' => 'Vest', 'order_qty' => '1200'])],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(2, 'styles')
            ->assertJsonPath('styles.0.style', '160A')
            ->assertJsonPath('styles.1.buying_office.name', 'Kiabi');

        $jacket->refresh();
        $vest->refresh();
        $this->assertSame('160A', $jacket->style);
        $this->assertSame('Shell: 100% Nylon', $jacket->composition);
        $this->assertSame('Vest', $vest->item_name);
        $this->assertSame(1200, $vest->order_qty);
        foreach ([$jacket, $vest] as $style) {
            $this->assertSame($office->id, $style->buying_office_id);
            $this->assertSame('2026-12-05', $style->costing_requested_date->toDateString());
        }
    }

    public function test_a_line_without_an_id_is_added_to_the_order_pending_approval(): void
    {
        ApprovalEmail::query()->create(['email' => 'approver@example.com']);
        [$jacket] = $this->createOrder([$this->line('160')]);
        $jacket->forceFill(['approval' => Order::APPROVAL_APPROVED])->save();
        Mail::fake();

        $this->actingAs($this->user)->post("/api/orders/{$jacket->id}/styles", [
            '_method' => 'PUT',
            ...$this->header(),
            'styles' => [
                ['id' => $jacket->id, ...$this->line('160')],
                $this->line('162', [
                    'item_name' => 'Vest',
                    'composition' => '65% Cotton',
                    'attachments' => ['image' => [UploadedFile::fake()->image('vest.jpg')]],
                ]),
            ],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(2, 'styles')
            ->assertJsonPath('styles.1.style', '162')
            ->assertJsonPath('styles.1.attachments.0.original_name', 'vest.jpg');

        $added = Order::query()->where('style', '162')->sole();
        $this->assertSame($jacket->fresh()->batch_id, $added->batch_id);
        $this->assertSame(Order::APPROVAL_PENDING, $added->approval);
        $this->assertSame('65% Cotton', $added->composition);
        $this->assertSame($this->user->id, $added->created_by);
        $this->assertSame(Order::APPROVAL_APPROVED, $jacket->fresh()->approval);
        // Requested from IE as any new order is; the style it was added to keeps its own request.
        $this->assertNull($added->ieTechnical->ie_deadline_days);
        $this->assertNotNull($added->ieTechnical->ie_request_date);
        $this->assertSame(1, $jacket->ieTechnical()->count());

        // Approval is asked for at the end of the process (the sample), not when a style is added.
        Mail::assertNotSent(OrderApprovalMail::class);
    }

    public function test_an_order_saved_before_batches_gets_one_when_a_style_is_added(): void
    {
        [$order] = $this->createOrder([$this->line('160')]);
        $order->forceFill(['batch_id' => null])->save();

        $this->putJson("/api/orders/{$order->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $order->id, ...$this->line('160')], $this->line('161')],
        ])->assertOk()->assertJsonCount(2, 'styles');

        $batchId = $order->fresh()->batch_id;
        $this->assertNotNull($batchId);
        $this->assertSame($batchId, Order::query()->where('style', '161')->sole()->batch_id);
    }

    public function test_it_adds_and_removes_files_per_style(): void
    {
        $this->actingAs($this->user)->post('/api/orders', [
            ...$this->header(),
            'styles' => [
                $this->line('160', ['attachments' => ['image' => [UploadedFile::fake()->image('front.jpg')]]]),
                $this->line('161', ['attachments' => ['image' => [UploadedFile::fake()->image('back.jpg')]]]),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();
        [$jacket, $vest] = Order::query()->orderBy('id')->get()->all();
        $front = $jacket->attachments->sole();
        $back = $vest->attachments->sole();

        $this->post("/api/orders/{$jacket->id}/styles", [
            '_method' => 'PUT',
            ...$this->header(),
            'styles' => [
                // Removing the vest's file through the jacket's line does nothing.
                ['id' => $jacket->id, ...$this->line('160'), 'remove_attachment_ids' => [$front->id, $back->id]],
                ['id' => $vest->id, ...$this->line('161', ['attachments' => ['image' => [UploadedFile::fake()->image('side.jpg')]]])],
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame([], $jacket->attachments()->pluck('original_name')->all());
        $this->assertSame(['back.jpg', 'side.jpg'], $vest->attachments()->orderBy('id')->pluck('original_name')->all());
        Storage::disk(OrderAttachment::DISK)->assertMissing($front->path);
        Storage::disk(OrderAttachment::DISK)->assertExists($back->path);
    }

    public function test_it_deletes_the_styles_listed_in_remove_ids(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161')]);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $vest->id, ...$this->line('161')]],
            'remove_ids' => [$jacket->id],
        ])->assertOk()->assertJsonCount(1, 'styles')->assertJsonPath('styles.0.id', $vest->id);

        $this->assertSoftDeleted($jacket);
        $this->assertNotSoftDeleted($vest);
    }

    public function test_deleting_a_style_needs_the_delete_orders_permission(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161')]);
        $editor = $this->userWith(['read-orders', 'update-orders']);

        $this->actingAs($editor)->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $jacket->id, ...$this->line('160', ['item_name' => 'Changed'])]],
            'remove_ids' => [$vest->id],
        ])->assertForbidden();

        $this->assertNotSoftDeleted($vest);
        $this->assertSame('Jkt', $jacket->fresh()->item_name);

        // Without deleting anything, they may save.
        $this->actingAs($editor)->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $jacket->id, ...$this->line('160')], ['id' => $vest->id, ...$this->line('161')], $this->line('162')],
        ])->assertOk()->assertJsonCount(3, 'styles');
    }

    public function test_saving_styles_needs_the_update_orders_permission(): void
    {
        [$jacket] = $this->createOrder([$this->line('160')]);
        $reader = $this->userWith(['read-orders']);

        $this->actingAs($reader)->getJson("/api/orders/{$jacket->id}/styles")->assertOk();
        $this->actingAs($reader)->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $jacket->id, ...$this->line('160')]],
        ])->assertForbidden();
    }

    public function test_a_style_of_another_order_cannot_be_saved_or_deleted_through_this_one(): void
    {
        [$jacket] = $this->createOrder([$this->line('160')]);
        [, $other] = $this->createOrder([$this->line('170')]);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $jacket->id, ...$this->line('160')], ['id' => $other->id, ...$this->line('170', ['item_name' => 'Taken'])]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['styles' => 'One of the styles is no longer part of this order. Reload the page and try again.']);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $jacket->id, ...$this->line('160')]],
            'remove_ids' => [$other->id],
        ])->assertUnprocessable();

        $this->assertSame('Jkt', $other->fresh()->item_name);
        $this->assertNotSoftDeleted($other);
    }

    public function test_a_style_cannot_be_both_kept_and_deleted(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161')]);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [['id' => $jacket->id, ...$this->line('160')], ['id' => $vest->id, ...$this->line('161')]],
            'remove_ids' => [$vest->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['remove_ids']);

        $this->assertNotSoftDeleted($vest);
    }

    public function test_one_bad_style_saves_none_of_them(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161')]);

        $this->post("/api/orders/{$jacket->id}/styles", [
            '_method' => 'PUT',
            ...$this->header(),
            'styles' => [
                ['id' => $jacket->id, ...$this->line('160', ['item_name' => 'Changed'])],
                ['id' => $vest->id, ...$this->line('160')],
                $this->line('162', ['attachments' => ['image' => [UploadedFile::fake()->image('new.jpg')]]]),
            ],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles.1.style' => 'This style number is on another line too.']);

        $this->assertSame('Jkt', $jacket->fresh()->item_name);
        $this->assertSame(2, Order::query()->count());
        $this->assertSame([], Storage::disk(OrderAttachment::DISK)->allFiles());
    }

    public function test_an_order_keeps_at_least_one_style(): void
    {
        [$jacket] = $this->createOrder([$this->line('160')]);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            ...$this->header(),
            'styles' => [],
            'remove_ids' => [$jacket->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['styles' => 'An order needs at least one style. Delete the order instead.']);

        $this->assertNotSoftDeleted($jacket);
    }

    public function test_a_style_not_on_the_form_keeps_its_fields_but_gets_the_shared_ones(): void
    {
        [$jacket, $vest] = $this->createOrder([$this->line('160'), $this->line('161', ['item_name' => 'Vest'])]);

        $this->putJson("/api/orders/{$jacket->id}/styles", [
            // The buyer deadline cannot be before the inquiry arrived.
            ...$this->header(['inquiry_date' => '2026-12-03', 'costing_requested_date' => '2026-12-10']),
            'styles' => [['id' => $jacket->id, ...$this->line('160')]],
        ])->assertOk()->assertJsonCount(2, 'styles');

        $vest->refresh();
        $this->assertSame('Vest', $vest->item_name);
        $this->assertSame('2026-12-03', $vest->inquiry_date->toDateString());
    }
}
