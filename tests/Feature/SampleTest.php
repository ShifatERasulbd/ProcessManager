<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sample;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The Sample page: each order's dev sample (how many pieces) and its set submission dates. */
class SampleTest extends TestCase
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

    private function makeOrder(string $style = '123', string $inquiry = '2026-12-01'): Order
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

    /** forceCreate: the submission date is set by the controller, not mass assigned. */
    private function makeSample(Order $order, array $values = []): Sample
    {
        return Sample::query()->forceCreate(['order_id' => $order->id, 'dev_sample_required' => false, ...$values]);
    }

    /** A CAD entry for the order: with its fabric consumption, or without it (from before CAD gave only that) when `$complete` is false. */
    private function makeCadEntry(Order $order, bool $complete = true): CadEntry
    {
        // forceCreate: updated_by is set by the controller, not mass assigned.
        return CadEntry::query()->forceCreate([
            'order_id' => $order->id,
            'fabric_consumption' => $complete ? 1.85 : null,
            'fabric_consumption_unit' => $complete ? 'yds' : null,
            'updated_by' => $this->admin->id,
        ]);
    }

    private function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_the_seeder_adds_the_sample_permissions(): void
    {
        foreach (['create-samples', 'read-samples', 'update-samples', 'delete-samples'] as $slug) {
            $this->assertDatabaseHas('permissions', ['slug' => $slug, 'category' => 'samples']);
        }
    }

    public function test_an_entry_is_created_against_an_order(): void
    {
        $this->travelTo('2026-11-05 10:00');
        $order = $this->makeOrder();
        $this->travelTo('2026-11-10 10:00');

        $this->actingAs($this->admin)->postJson('/api/samples', [
            'order_id' => $order->id,
            'dev_sample_required' => true,
            'dev_sample_qty' => 15,
            // Set, not entered: ignored.
            'requested_date' => '2026-01-01',
            // No longer taken: ignored.
            'approval_status' => 'returned',
            'approval_note' => '5 styles running (approx. delivery 10/12)',
            'support_required' => 'Support required for 9 styles. (Mr. Bipu & Mr Rajib)',
        ])
            ->assertCreated()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.customer.name', 'Shifat E Rasul')
            ->assertJsonPath('order.buying_office.name', 'Canary')
            ->assertJsonPath('dev_sample_required', true)
            ->assertJsonPath('dev_sample_qty', 15)
            // Requested the day the order was created (no need to wait for IE or CAD), submitted the day it was saved.
            ->assertJsonPath('requested_date', '2026-11-05')
            ->assertJsonPath('deadline_days', 3)
            ->assertJsonPath('submission_date', '2026-11-10')
            ->assertJsonPath('order.sample_requested_date', '2026-11-05')
            ->assertJsonPath('order.sample_deadline_days', 3)
            // 5 days after the request, 3 allowed: a 2-day delay.
            ->assertJsonPath('variance_days', 2)
            ->assertJsonMissingPath('approval_status')
            ->assertJsonMissingPath('approval_note')
            ->assertJsonMissingPath('support_required')
            ->assertJsonPath('creator.name', 'Boss')
            ->assertJsonPath('editor.name', 'Boss');

        $this->assertSame($order->id, $order->fresh()->sample->order_id);
        $this->assertDatabaseHas('samples', ['order_id' => $order->id, 'approval_status' => null, 'approval_note' => null, 'support_required' => null]);
    }

    public function test_an_early_submission_is_an_advance_and_the_deadline_is_configured(): void
    {
        $this->travelTo('2026-11-10 10:00');
        $order = $this->makeOrder();
        $this->makeCadEntry($order);
        $sample = $this->makeSample($order, ['submission_date' => '2026-11-11']);

        $this->assertSame('2026-11-10', $sample->fresh()->requestedDate());
        // A day in, 3 allowed: 2 days early.
        $this->assertSame(-2, $sample->fresh()->variance_days);
        $this->assertSame(0, $this->makeSample($this->sampledOrder('on time'), ['submission_date' => '2026-11-13'])->fresh()->variance_days);

        config(['sample.deadline_days' => 1]);
        $this->assertSame(0, $sample->fresh()->variance_days);
        $this->assertSame(1, $sample->fresh()->summary()['deadline_days']);

        // The sample need not wait for CAD: an order without a CAD entry was requested the day it was created too.
        $withoutCad = $this->makeSample($this->makeOrder('without CAD'), ['submission_date' => '2026-11-11'])->fresh();
        $this->assertSame('2026-11-10', $withoutCad->requestedDate());
        $this->assertSame(0, $withoutCad->variance_days);
    }

    public function test_the_dates_are_the_local_days(): void
    {
        // 20:00 UTC is 02:00 the next day in Dhaka.
        $this->travelTo('2026-11-10 20:00');
        $order = $this->makeOrder();
        $this->travelTo('2026-11-13 19:00');

        $this->actingAs($this->admin)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 5])
            ->assertCreated()
            ->assertJsonPath('requested_date', '2026-11-11')
            ->assertJsonPath('submission_date', '2026-11-14')
            ->assertJsonPath('variance_days', 0);
    }

    public function test_the_submission_date_is_kept_when_the_entry_is_changed_without_one(): void
    {
        $this->travelTo('2026-11-05 10:00');
        $order = $this->makeOrder();
        $this->travelTo('2026-11-10 10:00');
        $id = $this->actingAs($this->admin)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 5])
            ->assertCreated()
            ->assertJsonPath('submission_date', '2026-11-10')
            ->json('id');

        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->putJson("/api/samples/{$id}", ['order_id' => $order->id, 'dev_sample_qty' => 8])
            ->assertOk()
            ->assertJsonPath('submission_date', '2026-11-10');

        // One saved before it was set gets it the next time it is saved.
        $old = $this->makeSample($this->makeOrder('old'));
        $this->actingAs($this->admin)->putJson("/api/samples/{$old->id}", ['order_id' => $old->order_id, 'dev_sample_qty' => 5])
            ->assertOk()
            ->assertJsonPath('submission_date', '2026-11-20');
    }

    public function test_the_submission_date_is_entered_and_checked(): void
    {
        $this->travelTo('2026-11-05 10:00');
        $order = $this->makeOrder();
        $this->travelTo('2026-11-12 10:00');

        // Not a day before today.
        $this->actingAs($this->admin)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 5, 'submission_date' => '2026-11-11'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['submission_date' => 'The submission date cannot be before today.']);
        $this->actingAs($this->admin)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 5, 'submission_date' => 'soon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['submission_date' => 'Enter the submission date as a date.']);
        $this->assertSame(0, Sample::query()->count());

        // A later day is taken, and the delay or advance is measured from it.
        $id = $this->actingAs($this->admin)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 5, 'submission_date' => '2026-11-15'])
            ->assertCreated()
            ->assertJsonPath('submission_date', '2026-11-15')
            ->assertJsonPath('variance_days', 7)
            ->json('id');

        // Days later, the entry keeps its day though it is past, or moves to today or later; not to another past day.
        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->putJson("/api/samples/{$id}", ['order_id' => $order->id, 'dev_sample_qty' => 6, 'submission_date' => '2026-11-15'])
            ->assertOk()
            ->assertJsonPath('submission_date', '2026-11-15');
        $this->actingAs($this->admin)->putJson("/api/samples/{$id}", ['order_id' => $order->id, 'dev_sample_qty' => 6, 'submission_date' => '2026-11-16'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['submission_date' => 'The submission date cannot be before today.']);
        $this->actingAs($this->admin)->putJson("/api/samples/{$id}", ['order_id' => $order->id, 'dev_sample_qty' => 6, 'submission_date' => '2026-11-22'])
            ->assertOk()
            ->assertJsonPath('submission_date', '2026-11-22');
    }

    /** An order whose CAD entry is complete now. */
    private function sampledOrder(string $style): Order
    {
        $order = $this->makeOrder($style);
        $this->makeCadEntry($order);

        return $order;
    }

    public function test_every_order_needs_a_dev_sample_and_only_its_quantity_is_given(): void
    {
        $order = $this->makeOrder();

        // "No" is not an answer any more: the entry is saved as needing one.
        $id = $this->actingAs($this->admin)->postJson('/api/samples', [
            'order_id' => $order->id,
            'dev_sample_required' => false,
            'dev_sample_qty' => 6,
        ])
            ->assertCreated()
            ->assertJsonPath('dev_sample_required', true)
            ->assertJsonPath('dev_sample_qty', 6)
            ->assertJsonPath('requested_date', $order->requestedOn())
            ->json('id');

        // One saved as not needing a sample, from before, needs it when it is next saved.
        $old = $this->makeSample($this->makeOrder('old'));
        $this->actingAs($this->admin)->putJson("/api/samples/{$old->id}", ['order_id' => $old->order_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dev_sample_qty' => 'Enter how many pieces the dev sample needs.']);
        $this->actingAs($this->admin)->putJson("/api/samples/{$old->id}", ['order_id' => $old->order_id, 'dev_sample_qty' => 3])
            ->assertOk()
            ->assertJsonPath('dev_sample_required', true);

        foreach ([0, 2.5, 'many'] as $qty) {
            $this->actingAs($this->admin)->putJson("/api/samples/{$id}", ['order_id' => $order->id, 'dev_sample_qty' => $qty])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['dev_sample_qty' => 'Enter a whole number of pieces, at least 1.']);
        }
    }

    public function test_required_values_and_bad_values_are_refused(): void
    {
        $this->actingAs($this->admin)->postJson('/api/samples', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'order_id' => 'Choose the order this entry is for.',
                'dev_sample_qty' => 'Enter how many pieces the dev sample needs.',
            ])
            // Blank until the buyer decides; whether a dev sample is needed is not asked.
            ->assertJsonMissingValidationErrors('dev_sample_required');

        $deleted = $this->makeOrder('9');
        $deleted->delete();

        $this->actingAs($this->admin)->postJson('/api/samples', [
            'order_id' => $deleted->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'order_id' => 'This order does not exist or was deleted.',
                'dev_sample_qty' => 'Enter how many pieces the dev sample needs.',
            ]);

        $this->assertSame(0, Sample::query()->count());
    }

    public function test_an_order_has_one_entry_at_most(): void
    {
        $order = $this->makeOrder();
        $this->makeSample($order);

        $this->actingAs($this->admin)->postJson('/api/samples', [
            'order_id' => $order->id,
            'dev_sample_qty' => 5,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_id' => 'This order already has a sample entry. Edit that one instead.']);
    }

    public function test_the_list_shows_every_order_newest_first_with_its_entry(): void
    {
        $first = $this->makeSample($this->makeOrder('1'), ['dev_sample_required' => true, 'dev_sample_qty' => 6]);
        $second = $this->makeSample($this->makeOrder('2'));
        $this->makeOrder('3');
        // An entry whose order was deleted is hidden.
        $gone = $this->makeOrder('4');
        $this->makeSample($gone);
        $gone->delete();

        $this->actingAs($this->admin)->getJson('/api/samples')
            ->assertOk()
            ->assertJsonPath('orders.*.style', ['3', '2', '1'])
            ->assertJsonPath('orders.0.sample', null)
            ->assertJsonPath('orders.1.sample.id', $second->id)
            ->assertJsonPath('orders.1.sample.dev_sample_qty', null)
            ->assertJsonPath('orders.1.cad', null)
            ->assertJsonPath('orders.2.sample.id', $first->id)
            ->assertJsonPath('orders.2.sample.dev_sample_qty', 6);
    }

    public function test_every_order_comes_to_the_sheet_the_day_it_is_created(): void
    {
        $this->travelTo('2026-12-18 10:00');
        $earlier = $this->makeOrder('earlier');
        $this->makeCadEntry($earlier);

        // The sample need not wait for IE or CAD.
        $this->travelTo('2026-12-20 10:00');
        $latest = $this->makeOrder('latest');
        $sample = $this->makeSample($latest, ['submission_date' => '2026-12-20']);

        $this->travelTo('2026-12-21 10:00');
        $this->makeCadEntry($this->makeOrder('in progress'), complete: false);

        $this->travelTo('2026-12-22 10:00');
        $this->makeOrder('no CAD');
        // A deleted order is hidden.
        $gone = $this->makeOrder('gone');
        $this->makeCadEntry($gone);
        $gone->delete();

        $this->actingAs($this->admin)->getJson('/api/samples')
            ->assertOk()
            ->assertJsonPath('orders.*.style', ['no CAD', 'in progress', 'latest', 'earlier'])
            ->assertJsonPath('orders.0.sample_requested_date', '2026-12-22')
            ->assertJsonPath('orders.0.cad', null)
            ->assertJsonPath('orders.0.sample', null)
            ->assertJsonPath('orders.1.sample_requested_date', '2026-12-21')
            ->assertJsonPath('orders.1.cad.complete', false)
            ->assertJsonPath('orders.2.sample.id', $sample->id)
            ->assertJsonPath('orders.2.sample_requested_date', '2026-12-20')
            ->assertJsonPath('orders.2.sample_deadline_days', 3)
            ->assertJsonPath('orders.2.sample.requested_date', '2026-12-20')
            ->assertJsonPath('orders.2.sample.variance_days', -3)
            ->assertJsonPath('orders.2.cad', null)
            ->assertJsonPath('orders.3.sample_requested_date', '2026-12-18')
            ->assertJsonPath('orders.3.sample', null)
            ->assertJsonPath('orders.3.cad.complete', true)
            ->assertJsonPath('orders.3.cad.editor.name', 'Boss')
            ->assertJsonPath('orders.3.customer.name', 'Shifat E Rasul');
    }

    public function test_an_order_stays_on_the_sheet_whatever_happens_to_its_cad_entry(): void
    {
        $order = $this->makeOrder();
        $entry = $this->makeCadEntry($order);

        $this->actingAs($this->admin)->getJson('/api/samples')
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.cad.complete', true);

        $entry->update(['fabric_consumption' => null]);

        $this->actingAs($this->admin)->getJson('/api/samples')
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.cad.complete', false);
    }

    public function test_once_submitted_only_the_orders_merchandiser_or_a_super_admin_may_change_or_delete_it(): void
    {
        // The merchandiser needs no sample permission: the order is theirs.
        $merchant = $this->userWith(['read-orders'], ['name' => 'Merchandiser']);
        // Made first, so the merchandiser's order is the newest, first on the sheet.
        $other = $this->makeOrder('2');
        $order = $this->ownedBy($this->makeOrder('1'), $merchant);
        $sampler = $this->userWith(['read-samples', 'create-samples', 'update-samples', 'delete-samples']);

        $id = $this->actingAs($sampler)->postJson('/api/samples', ['order_id' => $order->id, 'dev_sample_qty' => 15])
            ->assertCreated()
            ->assertJsonPath('can_edit', false)
            ->json('id');

        // The sample department can see it, but not change or delete it.
        $this->actingAs($sampler)->getJson("/api/samples/{$id}")->assertOk()->assertJsonPath('can_edit', false);
        $this->actingAs($sampler)->getJson('/api/samples')->assertJsonPath('orders.0.sample.can_edit', false);
        $this->actingAs($sampler)->putJson("/api/samples/{$id}", ['order_id' => $order->id, 'dev_sample_qty' => 20])
            ->assertForbidden()
            ->assertJsonPath('message', 'This sample is submitted: only the merchandiser who created the order or a super admin can change it.');
        $this->actingAs($sampler)->deleteJson("/api/samples/{$id}")->assertForbidden();
        // Nor can another merchandiser.
        $this->actingAs($this->userWith(['read-orders']))->getJson("/api/samples/{$id}")->assertForbidden();

        // The order's merchandiser can, beside the order's details; the sample stays on its order.
        $this->actingAs($merchant)->getJson("/api/samples/{$id}")->assertOk()->assertJsonPath('can_edit', true);
        $this->actingAs($merchant)->getJson("/api/samples/orders/{$order->id}")->assertOk();
        $this->actingAs($merchant)->getJson("/api/samples/orders/{$other->id}")->assertForbidden();
        $this->actingAs($merchant)->putJson("/api/samples/{$id}", ['order_id' => $other->id, 'dev_sample_qty' => 20])
            ->assertOk()
            ->assertJsonPath('order.style', '1')
            ->assertJsonPath('dev_sample_qty', 20)
            ->assertJsonPath('submission_date', Sample::today())
            ->assertJsonPath('editor.id', $merchant->id);
        $this->assertNull($other->fresh()->sample);

        // So can a super admin.
        $this->actingAs($this->admin)->getJson('/api/samples')->assertJsonPath('orders.0.sample.can_edit', true);
        $this->actingAs($this->admin)->putJson("/api/samples/{$id}", ['dev_sample_qty' => 25])
            ->assertOk()
            ->assertJsonPath('dev_sample_qty', 25);

        $this->actingAs($merchant)->deleteJson("/api/samples/{$id}")->assertOk();
        $this->assertNull($order->fresh()->sample);
    }

    /** The order, as created by `$user`. */
    private function ownedBy(Order $order, User $user): Order
    {
        $order->update(['created_by' => $user->id]);

        return $order;
    }

    public function test_the_approval_status_and_support_are_no_longer_taken_but_what_was_entered_is_kept(): void
    {
        $order = $this->makeOrder();
        // From before they were taken off the page.
        $sample = $this->makeSample($order, ['dev_sample_qty' => 5, 'approval_status' => 'approved', 'approval_note' => 'Fine', 'support_required' => 'Help']);

        $this->actingAs($this->admin)->putJson("/api/samples/{$sample->id}", [
            'order_id' => $order->id,
            'dev_sample_qty' => 6,
            'approval_status' => 'lost',
            'approval_note' => null,
            'support_required' => str_repeat('x', 2001),
        ])
            ->assertOk()
            ->assertJsonPath('dev_sample_qty', 6)
            ->assertJsonMissingPath('approval_status')
            ->assertJsonMissingPath('support_required');

        $this->assertDatabaseHas('samples', ['id' => $sample->id, 'approval_status' => 'approved', 'approval_note' => 'Fine', 'support_required' => 'Help']);
    }

    public function test_the_migration_blanks_pending_and_running(): void
    {
        $migration = require database_path('migrations/2026_12_19_160000_limit_sample_approval_statuses.php');
        $migration->down();

        $rows = [];
        foreach (['pending', 'running', 'approved', 'rejected'] as $index => $status) {
            $rows[$status] = DB::table('samples')->insertGetId([
                'order_id' => $this->makeOrder((string) ($index + 1))->id,
                'dev_sample_required' => false,
                'approval_status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $migration->up();

        $saved = DB::table('samples')->pluck('approval_status', 'id');
        $this->assertNull($saved[$rows['pending']]);
        $this->assertNull($saved[$rows['running']]);
        $this->assertSame('approved', $saved[$rows['approved']]);
        $this->assertSame('rejected', $saved[$rows['rejected']]);
    }

    public function test_the_migration_dates_entries_from_the_day_they_were_added_and_drops_the_requested_date(): void
    {
        $migration = require database_path('migrations/2026_12_21_150000_automate_sample_dates.php');
        $migration->down();
        $this->assertTrue(Schema::hasColumn('samples', 'requested_date'));

        $row = fn (string $style, array $values) => DB::table('samples')->insertGetId([
            'order_id' => $this->makeOrder($style)->id,
            'dev_sample_required' => false,
            'requested_date' => '2026-11-01',
            'created_at' => '2026-11-30 20:00:00',
            'updated_at' => '2026-11-30 20:00:00',
            ...$values,
        ]);
        // Added 20:00 UTC: 1 December in Dhaka.
        $undated = $row('1', ['submission_date' => null]);
        $dated = $row('2', ['submission_date' => '2026-11-25']);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('samples', 'requested_date'));
        $saved = DB::table('samples')->pluck('submission_date', 'id');
        $this->assertSame('2026-12-01', substr($saved[$undated], 0, 10));
        $this->assertSame('2026-11-25', substr($saved[$dated], 0, 10));
    }

    public function test_an_entry_is_deleted(): void
    {
        $sample = $this->makeSample($this->makeOrder());

        $this->actingAs($this->admin)->deleteJson("/api/samples/{$sample->id}")->assertOk();

        $this->assertModelMissing($sample);
    }

    public function test_entries_of_deleted_orders_are_not_shown_changed_or_deleted(): void
    {
        $order = $this->makeOrder();
        $sample = $this->makeSample($order);
        $order->delete();

        $this->actingAs($this->admin)->getJson("/api/samples/{$sample->id}")->assertNotFound();
        $this->actingAs($this->admin)->putJson("/api/samples/{$sample->id}", ['order_id' => $order->id])->assertNotFound();
        $this->actingAs($this->admin)->deleteJson("/api/samples/{$sample->id}")->assertNotFound();
        $this->assertModelExists($sample);
    }

    public function test_the_form_options_list_orders_with_their_entry(): void
    {
        $this->travelTo('2026-12-05 10:00');
        $older = $this->makeOrder('1', '2026-11-01');
        $this->makeCadEntry($older);
        $newer = $this->makeOrder('2', '2026-12-01');
        $sample = $this->makeSample($older);
        // The pieces the merchandiser asked for: the sample form starts from them.
        $newer->forceFill(['dev_sample_qty' => 12])->save();

        $this->actingAs($this->userWith(['create-samples']))->getJson('/api/samples/options')
            ->assertOk()
            ->assertJsonPath('orders.*.id', [$newer->id, $older->id])
            ->assertJsonPath('orders.0.sample_id', null)
            ->assertJsonPath('orders.1.sample_id', $sample->id)
            ->assertJsonPath('orders.0.sample_requested_date', '2026-12-05')
            ->assertJsonPath('orders.1.sample_requested_date', '2026-12-05')
            ->assertJsonPath('orders.1.sample_deadline_days', 3)
            ->assertJsonPath('orders.0.dev_sample_qty', 12)
            ->assertJsonPath('orders.0.customer.name', 'Shifat E Rasul');
    }

    public function test_each_action_needs_its_permission(): void
    {
        $order = $this->makeOrder();
        $sample = $this->makeSample($order);
        $reader = $this->userWith(['read-samples']);
        $nobody = $this->userWith([]);
        $values = ['dev_sample_qty' => 5];

        $this->actingAs($nobody)->getJson('/api/samples')->assertForbidden();
        $this->actingAs($nobody)->getJson("/api/samples/{$sample->id}")->assertForbidden();

        $this->actingAs($reader)->getJson('/api/samples')->assertOk();
        $this->actingAs($reader)->getJson('/api/samples/options')->assertForbidden();
        $this->actingAs($reader)->postJson('/api/samples', ['order_id' => $this->makeOrder('2')->id, ...$values])->assertForbidden();
        $this->actingAs($reader)->putJson("/api/samples/{$sample->id}", ['order_id' => $order->id, ...$values])->assertForbidden();
        $this->actingAs($reader)->deleteJson("/api/samples/{$sample->id}")->assertForbidden();

        // A submitted sample: the update and delete permissions do not open it.
        $this->actingAs($this->userWith(['update-samples']))->putJson("/api/samples/{$sample->id}", $values)->assertForbidden();
        $this->actingAs($this->userWith(['delete-samples']))->deleteJson("/api/samples/{$sample->id}")->assertForbidden();
        $this->actingAs($this->userWith(['update-samples']))->getJson('/api/samples/options')->assertForbidden();
        $this->actingAs($this->admin)->deleteJson("/api/samples/{$sample->id}")->assertOk();
    }

    public function test_order_details_show_the_entry_to_those_who_may_read_it(): void
    {
        $order = $this->makeOrder();
        $this->makeSample($order, ['dev_sample_required' => true, 'dev_sample_qty' => 15]);

        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('can_read_samples', true)
            ->assertJsonPath('sample.dev_sample_qty', 15)
            ->assertJsonPath('sample.can_edit', true);

        $this->actingAs($this->userWith(['read-orders', 'read-samples']))->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('sample.dev_sample_qty', 15)
            ->assertJsonPath('sample.can_edit', false);

        $this->actingAs($this->userWith(['read-orders']))->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('can_read_samples', false)
            ->assertJsonPath('sample', null);

        // The merchandiser who created the order sees its sample, and may change it.
        $merchant = $this->userWith(['read-orders']);
        $this->ownedBy($order, $merchant);
        $this->actingAs($merchant)->getJson("/api/orders/{$order->id}/details")
            ->assertOk()
            ->assertJsonPath('can_read_samples', true)
            ->assertJsonPath('sample.dev_sample_qty', 15)
            ->assertJsonPath('sample.can_edit', true);
    }

    public function test_beside_the_form_are_the_order_what_ie_and_cad_gave_its_files_and_what_was_saved_before(): void
    {
        Storage::fake(OrderAttachment::DISK);
        $order = $this->makeOrder();
        // forceCreate: who authorized is set by the IE page, not mass assigned.
        IeTechnical::query()->forceCreate([
            'order_id' => $order->id,
            'ie_request_date' => '2026-12-01',
            'ie_receive_date' => '2026-12-03',
            'smv' => '20',
            'cm' => '1.5',
            'authorized_on' => '2026-12-10',
            'authorized_by' => $this->admin->id,
            'cad_deadline_days' => 4,
        ]);
        $cad = $this->makeCadEntry($order);
        $file = $order->attachments()->create([
            'type' => 'Techpack',
            'original_name' => 'techpack.pdf',
            'path' => "orders/{$order->id}/techpack.pdf",
            'mime_type' => 'application/pdf',
            'size' => 4,
            'uploaded_by' => $this->admin->id,
        ]);
        Storage::disk(OrderAttachment::DISK)->put($file->path, '%PDF');
        // Any order can get a sample entry: this one has not been to IE or CAD.
        $fresh = $this->makeOrder('999');

        $id = $this->actingAs($this->admin)->postJson('/api/samples', [
            'order_id' => $order->id,
            'dev_sample_required' => true,
            'dev_sample_qty' => 15,
        ])->assertCreated()->json('id');
        $this->travelTo(now()->addMinute());
        $colleague = $this->userWith(['read-orders']);
        $this->ownedBy($order, $colleague);
        $this->actingAs($colleague)->putJson("/api/samples/{$id}", [
            'order_id' => $order->id,
            'dev_sample_required' => true,
            'dev_sample_qty' => 20,
        ])->assertOk();

        // Whoever may add or change entries sees it, without being allowed to see orders, IE or CAD.
        $response = $this->actingAs($this->userWith(['create-samples']))->getJson("/api/samples/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order_details.style', '123')
            ->assertJsonPath('order_details.customer', 'Shifat E Rasul')
            ->assertJsonPath('order_details.attachments.0.url', "/api/samples/orders/{$order->id}/attachments/{$file->id}")
            ->assertJsonPath('ie_technical.smv', '20.00')
            ->assertJsonPath('ie_technical.authorized_on', '2026-12-10')
            ->assertJsonPath('ie_technical.authorized_by', 'Boss')
            ->assertJsonPath('ie_technical.cad_deadline_days', 4)
            ->assertJsonPath('cad_entry.id', $cad->id)
            ->assertJsonPath('cad_entry.fabric_consumption', '1.8500')
            ->assertJsonPath('cad_entry.fabric_consumption_unit', 'yds')
            ->assertJsonPath('history.0.by', $colleague->name)
            ->assertJsonPath('history.1.by', 'Boss')
            ->assertJsonPath('history.1.event', 'created');

        $latest = collect($response->json('history.0.changes'))->keyBy('field');
        $this->assertSame(['field' => 'dev_sample_qty', 'old' => 15, 'new' => 20], $latest['dev_sample_qty']);
        $this->assertFalse($latest->has('submission_date'), 'Unchanged values are left out.');
        $this->assertSame(
            ['field' => 'submission_date', 'old' => null, 'new' => Sample::today()],
            collect($response->json('history.1.changes'))->firstWhere('field', 'submission_date'),
        );
        $this->assertFalse(collect($response->json('history.1.changes'))->contains('field', 'order_id'));

        $this->actingAs($this->admin)->getJson("/api/samples/orders/{$fresh->id}")
            ->assertOk()
            ->assertJsonPath('ie_technical', null)
            ->assertJsonPath('cad_entry', null)
            ->assertJsonPath('history', []);

        $deleted = $this->makeOrder('gone');
        $deleted->delete();
        $this->actingAs($this->admin)->getJson("/api/samples/orders/{$deleted->id}")->assertNotFound();
        $this->actingAs($this->userWith(['read-orders']))->getJson("/api/samples/orders/{$order->id}")->assertForbidden();

        // The files open through the sample route; only the order's own.
        $reader = $this->userWith(['read-samples']);
        $this->actingAs($reader)->get("/api/samples/orders/{$order->id}/attachments/{$file->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($reader)->get("/api/samples/orders/{$fresh->id}/attachments/{$file->id}")->assertNotFound();
        $this->actingAs($this->userWith(['read-orders']))->get("/api/samples/orders/{$order->id}/attachments/{$file->id}")->assertForbidden();
    }
}
