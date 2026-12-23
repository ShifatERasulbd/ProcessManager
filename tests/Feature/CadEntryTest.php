<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\OrderApprovalDetails;
use App\Support\Signatures;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The CAD page: orders are requested from CAD once IE authorizes them, and
 * CAD gives each one's fabric consumption per piece.
 */
class CadEntryTest extends TestCase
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

    /** An order; `authorizedOn` is when IE authorized its SMV & CM (null: not authorized; CAD need not wait for it). */
    private function makeOrder(string $style = '123', string $inquiry = '2026-12-01', ?string $authorizedOn = '2026-12-10'): Order
    {
        $order = $this->makeUnauthorizedOrder($style, $inquiry);

        if ($authorizedOn !== null) {
            $this->authorize($order, $authorizedOn);
        }

        return $order;
    }

    private function authorize(Order $order, ?string $on): void
    {
        $record = IeTechnical::query()->firstOrNew(['order_id' => $order->id]);
        $record->authorized_on = $on;
        $record->authorized_by = $on !== null ? $this->admin->id : null;
        $record->save();
    }

    private function makeUnauthorizedOrder(string $style, string $inquiry = '2026-12-01'): Order
    {
        return Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => $inquiry,
            'costing_requested_date' => $inquiry,
            'created_by' => $this->admin->id,
        ]);
    }

    /** What the form sends for `order`: 1.85 yards per piece unless overridden. */
    private function values(Order|int $order, array $overrides = []): array
    {
        return [
            'order_id' => $order instanceof Order ? $order->id : $order,
            'fabric_consumption' => '1.85',
            'fabric_consumption_unit' => 'yds',
            ...$overrides,
        ];
    }

    /** Saves a signature to `user`'s account, as the profile page does. */
    private function saveSignature(User $user, string $name = 'signature.png'): void
    {
        $png = UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='),
        );

        $this->actingAs($user)->post('/api/profile/signature', ['signature' => $png], ['Accept' => 'application/json'])->assertOk();
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_the_seeder_adds_the_cad_permissions(): void
    {
        foreach (['create-cad', 'read-cad', 'update-cad', 'delete-cad'] as $slug) {
            $this->assertDatabaseHas('permissions', ['slug' => $slug, 'category' => 'cad']);
        }
    }

    public function test_cad_gives_the_fabric_consumption_of_an_order(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order))
            ->assertCreated()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.style', '123')
            ->assertJsonPath('order.customer.name', 'Shifat E Rasul')
            ->assertJsonPath('order.ie_authorized_on', '2026-12-10')
            ->assertJsonPath('fabric_consumption', '1.8500')
            ->assertJsonPath('fabric_consumption_unit', 'yds')
            ->assertJsonPath('creator.name', 'Boss')
            ->assertJsonPath('editor.name', 'Boss')
            ->assertJsonMissingPath('fabric_mill')
            ->assertJsonMissingPath('down_price');

        $entry = $order->fresh()->cadEntry;
        $this->assertTrue($entry->isComplete());
        $this->assertNotNull($entry->completed_at, 'The day the consumption came in is the receive date.');
    }

    public function test_the_consumption_and_its_unit_are_required_and_checked(): void
    {
        $this->actingAs($this->admin)->postJson('/api/cad', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'order_id' => 'Choose the order this entry is for.',
                'fabric_consumption' => 'Enter the fabric consumption per piece.',
                'fabric_consumption_unit',
            ]);

        $order = $this->makeOrder();
        foreach ([
            ['1.23456', 'Enter the fabric consumption with at most 4 decimals.'],
            ['0', 'The fabric consumption must be more than 0.'],
            ['-1', 'The fabric consumption must be more than 0.'],
            ['lots', 'The fabric consumption field must be a number.'],
        ] as [$value, $message]) {
            $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order, ['fabric_consumption' => $value]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['fabric_consumption' => $message]);
        }

        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order, ['fabric_consumption_unit' => 'kg']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fabric_consumption_unit' => 'Choose yards or meters.']);

        $deleted = $this->makeOrder('999');
        $deleted->delete();
        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($deleted))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_id' => 'This order does not exist or was deleted.']);

        $this->assertSame(0, CadEntry::query()->count());

        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order, ['fabric_consumption' => '0.0005', 'fabric_consumption_unit' => 'm']))
            ->assertCreated()
            ->assertJsonPath('fabric_consumption', '0.0005')
            ->assertJsonPath('fabric_consumption_unit', 'm');
    }

    public function test_an_order_has_one_entry_at_most(): void
    {
        $order = $this->makeOrder();
        CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1, 'fabric_consumption_unit' => 'yds']);

        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_id' => 'This order already has a CAD entry. Edit that one instead.']);

        $this->assertSame(1, CadEntry::query()->count());
    }

    public function test_every_order_comes_to_the_sheet_the_day_it_is_created(): void
    {
        // Created in the evening UTC: already the next day in Dhaka, the day CAD is asked.
        $this->travelTo(Carbon::parse('2026-12-05 20:00:00', 'UTC'));
        $older = $this->makeOrder('1', authorizedOn: '2026-12-15');
        $entry = CadEntry::query()->create(['order_id' => $older->id, 'fabric_consumption' => 2, 'fabric_consumption_unit' => 'm']);
        $this->travelTo(Carbon::parse('2026-12-08 04:00:00', 'UTC'));
        // Not authorized by IE yet: CAD need not wait for it.
        $newer = $this->makeUnauthorizedOrder('2');
        IeTechnical::startFor($newer)->forceFill(['cad_deadline_days' => 5])->save();
        // An order that was deleted is hidden.
        $this->makeOrder('3')->delete();

        $this->actingAs($this->admin)->getJson('/api/cad')
            ->assertOk()
            ->assertJsonPath('orders.*.style', ['2', '1'])
            ->assertJsonPath('orders.0.id', $newer->id)
            ->assertJsonPath('orders.0.cad_requested_on', '2026-12-08')
            ->assertJsonPath('orders.0.cad_deadline_days', 5)
            ->assertJsonPath('orders.0.ie_authorized_on', null)
            ->assertJsonPath('orders.0.ie_authorized_by', null)
            ->assertJsonPath('orders.0.cad_entry', null)
            ->assertJsonPath('orders.1.cad_requested_on', '2026-12-06')
            ->assertJsonPath('orders.1.cad_deadline_days', 3)
            ->assertJsonPath('orders.1.ie_authorized_on', '2026-12-15')
            ->assertJsonPath('orders.1.ie_authorized_by.name', 'Boss')
            ->assertJsonPath('orders.1.cad_entry.id', $entry->id)
            ->assertJsonPath('orders.1.cad_entry.fabric_consumption', '2.0000')
            ->assertJsonPath('orders.1.cad_entry.fabric_consumption_unit', 'm');
    }

    public function test_cad_need_not_wait_for_ie(): void
    {
        $order = $this->makeUnauthorizedOrder('1');

        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order))
            ->assertCreated()
            ->assertJsonPath('order.ie_authorized_on', null)
            ->assertJsonPath('order.cad_requested_on', $order->requestedOn())
            ->assertJsonPath('fabric_consumption', '1.8500');

        $this->assertTrue($order->fresh()->cadEntry->isComplete());
    }

    public function test_an_entry_can_move_to_any_order_and_stays_editable(): void
    {
        $order = $this->makeOrder('1');
        $entry = CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1, 'fabric_consumption_unit' => 'yds']);
        $unauthorized = $this->makeUnauthorizedOrder('2');

        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($unauthorized))
            ->assertOk()
            ->assertJsonPath('order.id', $unauthorized->id);

        // IE takes its authorization off: CAD can still change the entry.
        $this->authorize($order, null);

        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($order, ['fabric_consumption' => '1.2']))
            ->assertOk()
            ->assertJsonPath('fabric_consumption', '1.2000');
    }

    public function test_an_entry_is_shown_changed_and_moved_to_another_order(): void
    {
        $order = $this->makeOrder('1');
        $other = $this->makeOrder('2');
        $editor = $this->userWith(['read-cad', 'update-cad']);
        $entry = CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 2, 'fabric_consumption_unit' => 'yds']);

        $this->actingAs($editor)->getJson("/api/cad/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('order.style', '1')
            ->assertJsonPath('fabric_consumption', '2.0000');

        $this->actingAs($editor)->putJson("/api/cad/{$entry->id}", $this->values($other, ['fabric_consumption' => '1.75', 'fabric_consumption_unit' => 'm']))
            ->assertOk()
            ->assertJsonPath('order.style', '2')
            ->assertJsonPath('fabric_consumption', '1.7500')
            ->assertJsonPath('fabric_consumption_unit', 'm')
            ->assertJsonPath('editor.id', $editor->id);

        $this->assertNull($order->fresh()->cadEntry);
        $this->assertSame($entry->id, $other->fresh()->cadEntry->id);
    }

    public function test_an_entry_cannot_move_to_an_order_that_has_one(): void
    {
        $entry = CadEntry::query()->create(['order_id' => $this->makeOrder('1')->id, 'fabric_consumption' => 1, 'fabric_consumption_unit' => 'yds']);
        $taken = CadEntry::query()->create(['order_id' => $this->makeOrder('2')->id, 'fabric_consumption' => 1, 'fabric_consumption_unit' => 'yds']);

        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($taken->order_id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('order_id');

        // Saving it against its own order is fine.
        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($entry->order_id, ['fabric_consumption' => '3']))
            ->assertOk()
            ->assertJsonPath('fabric_consumption', '3.0000');
    }

    public function test_cad_does_not_change_the_order_sourcing(): void
    {
        $order = $this->makeOrder();
        $mill = FabricMill::query()->create(['name' => 'Alpha Fabrics']);
        $order->forceFill(['fabric_mill_id' => $mill->id, 'fabric_price' => 2.2])->save();
        $entry = CadEntry::query()->create(['order_id' => $order->id]);
        $this->assertFalse($entry->isComplete(), 'An entry without its consumption is not complete.');

        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($order, ['fabric_mill_id' => null, 'fabric_price' => '9']))
            ->assertOk()
            ->assertJsonPath('fabric_consumption', '1.8500')
            ->assertJsonMissingPath('fabric_price');

        $order->refresh();
        $this->assertSame($mill->id, $order->fabric_mill_id);
        $this->assertSame('2.2000', $order->fabric_price);
        $this->assertTrue($entry->fresh()->isComplete());
    }

    public function test_an_entry_is_deleted(): void
    {
        $entry = CadEntry::query()->create(['order_id' => $this->makeOrder()->id]);

        $this->actingAs($this->admin)->deleteJson("/api/cad/{$entry->id}")->assertOk();

        $this->assertModelMissing($entry);
    }

    public function test_entries_of_deleted_orders_are_not_shown_changed_or_deleted(): void
    {
        $order = $this->makeOrder();
        $entry = CadEntry::query()->create(['order_id' => $order->id]);
        $order->delete();

        $this->actingAs($this->admin)->getJson("/api/cad/{$entry->id}")->assertNotFound();
        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($order))->assertNotFound();
        $this->actingAs($this->admin)->deleteJson("/api/cad/{$entry->id}")->assertNotFound();
        $this->assertModelExists($entry);
    }

    public function test_the_form_options_list_orders_with_their_entry_and_the_units(): void
    {
        $older = $this->makeOrder('1', '2026-11-01');
        $newer = $this->makeOrder('2', '2026-12-01');
        $entry = CadEntry::query()->create(['order_id' => $older->id]);
        // Not authorized by IE: offered too, as CAD need not wait for it.
        $notYet = $this->makeUnauthorizedOrder('3', '2026-12-05');

        $this->actingAs($this->userWith(['create-cad']))->getJson('/api/cad/options')
            ->assertOk()
            ->assertJsonPath('orders.*.id', [$notYet->id, $newer->id, $older->id])
            ->assertJsonPath('orders.0.ie_authorized_on', null)
            ->assertJsonPath('orders.0.cad_requested_on', $notYet->requestedOn())
            ->assertJsonPath('orders.0.cad_deadline_days', 3)
            ->assertJsonPath('orders.1.cad_entry_id', null)
            ->assertJsonPath('orders.2.cad_entry_id', $entry->id)
            ->assertJsonPath('orders.1.customer.name', 'Shifat E Rasul')
            ->assertJsonPath('orders.1.ie_authorized_on', '2026-12-10')
            ->assertJsonPath('orders.1.cad_deadline_days', 3)
            ->assertJsonPath('consumption_units', ['yds' => 'yards', 'm' => 'meters'])
            ->assertJsonMissingPath('fabric_mills')
            ->assertJsonMissingPath('suppliers');
    }

    public function test_each_action_needs_its_permission(): void
    {
        $order = $this->makeOrder();
        $entry = CadEntry::query()->create(['order_id' => $order->id]);
        $reader = $this->userWith(['read-cad']);
        $nobody = $this->userWith([]);

        $this->actingAs($nobody)->getJson('/api/cad')->assertForbidden();
        $this->actingAs($nobody)->getJson("/api/cad/{$entry->id}")->assertForbidden();

        $this->actingAs($reader)->getJson('/api/cad')->assertOk();
        $this->actingAs($reader)->getJson('/api/cad/options')->assertForbidden();
        $this->actingAs($reader)->postJson('/api/cad', $this->values($this->makeOrder('2')))->assertForbidden();
        $this->actingAs($reader)->putJson("/api/cad/{$entry->id}", $this->values($order))->assertForbidden();
        $this->actingAs($reader)->deleteJson("/api/cad/{$entry->id}")->assertForbidden();

        $this->actingAs($this->userWith(['delete-cad']))->deleteJson("/api/cad/{$entry->id}")->assertOk();
    }

    public function test_order_details_show_the_entry_to_those_who_may_read_it(): void
    {
        $order = $this->makeOrder();
        $order->ieTechnical->forceFill(['cad_deadline_days' => 4])->save();
        CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);

        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('can_read_cad', true)
            ->assertJsonPath('cad_requested_on', $order->requestedOn())
            ->assertJsonPath('cad_deadline_days', 4)
            ->assertJsonPath('cad_entry.fabric_consumption', '1.8500')
            ->assertJsonPath('cad_entry.fabric_consumption_unit', 'yds');

        $this->actingAs($this->userWith(['read-orders']))->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('can_read_cad', false)
            ->assertJsonPath('cad_requested_on', null)
            ->assertJsonPath('cad_deadline_days', null)
            ->assertJsonPath('cad_entry', null);

        // CAD is asked the day the order is created, whether IE has authorized it or not.
        $notYet = $this->makeUnauthorizedOrder('2');
        $this->actingAs($this->admin)->getJson("/api/orders/{$notYet->id}/details")
            ->assertOk()
            ->assertJsonPath('cad_requested_on', $notYet->requestedOn())
            ->assertJsonPath('cad_deadline_days', 3)
            ->assertJsonPath('cad_entry', null);
    }

    public function test_beside_the_form_are_the_order_what_ie_entered_its_files_and_what_cad_saved_before(): void
    {
        Storage::fake(OrderAttachment::DISK);
        $order = $this->makeOrder();
        $order->ieTechnical->forceFill([
            'ie_request_date' => '2026-12-01',
            'ie_receive_date' => '2026-12-03',
            'smv' => '20',
            'cm' => '1.5',
            'cad_deadline_days' => 5,
        ])->save();
        $file = $order->attachments()->create([
            'type' => 'Techpack',
            'original_name' => 'techpack.pdf',
            'path' => "orders/{$order->id}/techpack.pdf",
            'mime_type' => 'application/pdf',
            'size' => 4,
            'uploaded_by' => $this->admin->id,
        ]);
        Storage::disk(OrderAttachment::DISK)->put($file->path, '%PDF');
        $waiting = $this->makeOrder('999');

        // An entry from before CAD gave only the consumption: the supplier values it had are not shown.
        $this->actingAs($this->admin);
        $entry = CadEntry::query()->create(['order_id' => $order->id]);
        activity('CAD')->performedOn($entry)->event('updated')
            ->withProperties(['attributes' => ['fabric_price' => '2.2000', 'down_price' => '3.0000'], 'old' => ['fabric_price' => null, 'down_price' => null]])
            ->log('updated');
        $this->travelTo(now()->addMinute());
        $colleague = $this->userWith(['update-cad']);
        $this->actingAs($colleague)->putJson("/api/cad/{$entry->id}", $this->values($order, ['fabric_consumption' => '1.9']))->assertOk();
        $this->travelTo(now()->addMinute());
        $this->actingAs($this->admin)->putJson("/api/cad/{$entry->id}", $this->values($order, ['fabric_consumption' => '1.9', 'fabric_consumption_unit' => 'm']))->assertOk();

        // Whoever may add or change entries sees it, without being allowed to see orders.
        $response = $this->actingAs($this->userWith(['create-cad']))->getJson("/api/cad/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order_details.customer', 'Shifat E Rasul')
            ->assertJsonPath('order_details.style', '123')
            ->assertJsonPath('order_details.attachments.0.original_name', 'techpack.pdf')
            ->assertJsonPath('order_details.attachments.0.url', "/api/cad/orders/{$order->id}/attachments/{$file->id}")
            ->assertJsonPath('ie_technical.ie_receive_date', '2026-12-03')
            ->assertJsonPath('ie_technical.smv', '20.00')
            ->assertJsonPath('ie_technical.cm', '1.50')
            ->assertJsonPath('ie_technical.authorized_on', '2026-12-10')
            ->assertJsonPath('ie_technical.authorized_by', 'Boss')
            ->assertJsonPath('ie_technical.cad_deadline_days', 5)
            ->assertJsonPath('cad_entry.id', $entry->id)
            ->assertJsonPath('history.0.by', 'Boss')
            ->assertJsonPath('history.0.changes', [['field' => 'fabric_consumption_unit', 'old' => 'yds', 'new' => 'm']])
            ->assertJsonPath('history.1.by', $colleague->name)
            ->assertJsonCount(2, 'history');

        $this->assertNotNull($response->json('cad_entry.completed_at'));
        $consumption = collect($response->json('history.1.changes'))->keyBy('field');
        $this->assertSame(['field' => 'fabric_consumption', 'old' => null, 'new' => '1.9000'], $consumption['fabric_consumption']);

        // An order still waiting for CAD: nothing saved yet.
        $this->actingAs($this->admin)->getJson("/api/cad/orders/{$waiting->id}")
            ->assertOk()
            ->assertJsonPath('ie_technical.authorized_on', '2026-12-10')
            ->assertJsonPath('cad_entry', null)
            ->assertJsonPath('history', []);

        // An order IE has not authorized is on the sheet too: CAD need not wait for it.
        $notYet = $this->makeUnauthorizedOrder('2');
        $this->actingAs($this->admin)->getJson("/api/cad/orders/{$notYet->id}")
            ->assertOk()
            ->assertJsonPath('order_details.requested_on', $notYet->requestedOn())
            ->assertJsonPath('ie_technical', null)
            ->assertJsonPath('cad_entry', null);
        // Only for those working on the CAD sheet.
        $this->actingAs($this->userWith(['read-orders']))->getJson("/api/cad/orders/{$order->id}")->assertForbidden();

        // The files open through CAD's route; only the order's own.
        $reader = $this->userWith(['read-cad']);
        $this->actingAs($reader)->get("/api/cad/orders/{$order->id}/attachments/{$file->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($reader)->get("/api/orders/{$order->id}/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($reader)->get("/api/cad/orders/{$waiting->id}/attachments/{$file->id}")->assertNotFound();
        $this->actingAs($this->userWith(['read-orders']))->get("/api/cad/orders/{$order->id}/attachments/{$file->id}")->assertForbidden();
    }

    public function test_cad_signs_the_consumption_with_the_account_signature_and_it_is_viewed(): void
    {
        Storage::fake(Signatures::DISK);
        $order = $this->makeOrder();
        $this->travelTo(Carbon::parse('2026-12-14 04:00:00', 'UTC'));

        $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order, ['use_my_signature' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'You have no signature saved on your account. Save one first.']);
        $this->assertSame(0, CadEntry::query()->count());

        $this->saveSignature($this->admin);
        $this->actingAs($this->admin)->getJson('/api/cad/options')->assertOk()->assertJsonPath('my_signature_url', $this->admin->refresh()->signatureUrl());

        $response = $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order, ['use_my_signature' => true]))
            ->assertCreated()
            ->assertJsonPath('signer.name', 'Boss')
            ->assertJsonPath('signed_at', '2026-12-14T04:00:00.000000Z')
            ->assertJsonMissingPath('signature_path');

        $entry = CadEntry::query()->sole();
        Storage::disk(Signatures::DISK)->assertExists($entry->signature_path);
        $this->assertStringStartsWith("cad-entries/{$order->id}/", $entry->signature_path);
        $this->assertSame($this->admin->id, $entry->signed_by);
        $url = $response->json('signature_url');
        $this->assertStringStartsWith("/api/cad/{$entry->id}/signature?v=", $url);
        $this->assertTrue(
            $entry->activities()->get()->contains(fn ($activity) => isset($activity->properties['attributes']['signature_path'])),
            'Signing is in the activity log.',
        );

        $reader = $this->userWith(['read-cad']);
        $this->actingAs($reader)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->userWith(['read-orders']))->get($url)->assertForbidden();

        // An entry nobody signed has no signature to show.
        $unsigned = CadEntry::query()->create(['order_id' => $this->makeOrder('999')->id, 'fabric_consumption' => 1.2, 'fabric_consumption_unit' => 'm']);
        $this->actingAs($reader)->get("/api/cad/{$unsigned->id}/signature")->assertNotFound();
        $this->actingAs($reader)->getJson("/api/cad/{$unsigned->id}")
            ->assertOk()
            ->assertJsonPath('signature_url', null)
            ->assertJsonPath('signer', null);

        // The order details show it beside IE's.
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('cad_entry.signature_url', $url)
            ->assertJsonPath('cad_entry.signer.name', 'Boss');

        // So does the approval email, by name and date.
        $cad = collect(OrderApprovalDetails::for($order->fresh())['sections'])->firstWhere('title', 'CAD');
        $rows = collect($cad['rows'])->pluck('value', 'label');
        $this->assertSame('Boss', $rows['Authorized by']);
        $this->assertSame('Dec 14, 2026', $rows['Authorized on']);

        // What was saved before notes the signing, without the file's path.
        $changes = collect($this->actingAs($this->admin)->getJson("/api/cad/orders/{$order->id}")->assertOk()->json('history'))
            ->flatMap(fn ($saved) => $saved['changes']);
        $this->assertTrue($changes->contains(fn ($change) => $change['field'] === 'signature_path' && $change['new'] === true));
    }

    public function test_signing_again_replaces_the_signature_and_removing_it_deletes_the_file(): void
    {
        Storage::fake(Signatures::DISK);
        $disk = Storage::disk(Signatures::DISK);
        $order = $this->makeOrder();

        $this->saveSignature($this->admin, 'first.png');
        $id = $this->actingAs($this->admin)->postJson('/api/cad', $this->values($order, ['use_my_signature' => true]))->assertCreated()->json('id');
        $first = CadEntry::query()->sole()->signature_path;

        // A new signature on the account, signed with again.
        $this->saveSignature($this->admin, 'second.png');
        $this->actingAs($this->admin)->putJson("/api/cad/{$id}", $this->values($order, ['use_my_signature' => true]))->assertOk();
        $second = CadEntry::query()->sole()->signature_path;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);
        $disk->assertExists($second);

        // Saving the consumption again keeps the signature.
        $this->actingAs($this->admin)->putJson("/api/cad/{$id}", $this->values($order, ['fabric_consumption' => '1.9']))
            ->assertOk()
            ->assertJsonPath('fabric_consumption', '1.9000')
            ->assertJsonPath('signer.name', 'Boss');
        $disk->assertExists($second);

        $this->actingAs($this->admin)->putJson("/api/cad/{$id}", $this->values($order, ['remove_signature' => true]))
            ->assertOk()
            ->assertJsonPath('signature_url', null)
            ->assertJsonPath('signer', null)
            ->assertJsonPath('signed_at', null);
        $disk->assertMissing($second);
        $this->assertNull(CadEntry::query()->sole()->signed_by);
        // CAD's part stays done: the signature is only a stamp on top.
        $this->assertNotNull(CadEntry::query()->sole()->completed_at);

        // Deleting a signed entry deletes its signature; the account keeps its own.
        $this->actingAs($this->admin)->putJson("/api/cad/{$id}", $this->values($order, ['use_my_signature' => true]))->assertOk();
        $third = CadEntry::query()->sole()->signature_path;
        $this->actingAs($this->admin)->deleteJson("/api/cad/{$id}")->assertOk();
        $disk->assertMissing($third);
        $disk->assertExists($this->admin->refresh()->signature_path);
    }
}
