<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Signatures;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The IE Technical page: SMV & CM from IE and their authorization, by order. */
class IeTechnicalTest extends TestCase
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

    /** An order created at 10:00 on $inquiry in Dhaka, so SMV & CM are requested from IE that day. */
    private function makeOrder(string $style = '123', string $inquiry = '2026-12-01'): Order
    {
        return Order::query()->forceCreate([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'dev_sample_qty' => 6,
            'inquiry_date' => $inquiry,
            'costing_requested_date' => $inquiry,
            'created_by' => $this->admin->id,
            'created_at' => "{$inquiry} 04:00:00",
        ]);
    }

    /** A real (1×1) PNG, as the signature pad sends. */
    private function signaturePng(string $name = 'signature.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='),
        );
    }

    /** Saves as the page does when a signature is attached: a form posted with _method=PUT. */
    private function saveForm(User $user, Order $order, array $fields)
    {
        return $this->actingAs($user)->post("/api/ie-technical/{$order->id}", [...$fields, '_method' => 'PUT'], ['Accept' => 'application/json']);
    }

    /** Saves $user's own signature to their account, as the IE page does the first time they sign. */
    private function saveSignature(User $user, string $name = 'signature.png'): void
    {
        $this->actingAs($user)->post('/api/profile/signature', ['signature' => $this->signaturePng($name)], ['Accept' => 'application/json'])->assertOk();
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_the_list_shows_every_order_with_its_procedure_and_the_deadlines(): void
    {
        $started = $this->makeOrder('123', '2026-12-02');
        $notStarted = $this->makeOrder('456', '2026-12-01');
        IeTechnical::query()->create([
            'order_id' => $started->id,
            'ie_request_date' => '2026-12-01',
            'ie_receive_date' => '2026-12-05',
            'smv' => 20,
            'cm' => 1.5,
        ]);

        $this->actingAs($this->admin)->getJson('/api/ie-technical')
            ->assertOk()
            ->assertJsonPath('default_deadline_days', 3)
            ->assertJsonPath('orders.*.id', [$started->id, $notStarted->id])
            ->assertJsonPath('orders.0.style', '123')
            ->assertJsonPath('orders.0.customer.name', 'Shifat E Rasul')
            ->assertJsonPath('orders.0.ie_technical.order_id', $started->id)
            ->assertJsonPath('orders.0.ie_technical.ie_request_date', '2026-12-01')
            ->assertJsonPath('orders.0.ie_technical.smv', '20.00')
            ->assertJsonPath('orders.0.ie_technical.cm', '1.50')
            // 1 Dec to 5 Dec is 4 days against a 3-day deadline: 1 day late.
            ->assertJsonPath('orders.0.ie_technical.ie_variance_days', 1)
            ->assertJsonMissingPath('orders.0.ie_technical.cad_receive_date')
            ->assertJsonPath('orders.1.ie_technical', null);
    }

    public function test_the_receive_and_authorization_dates_are_the_day_it_is_saved(): void
    {
        config(['app.local_timezone' => 'Asia/Dhaka']);
        $order = $this->makeOrder();
        // 20:00 UTC on the 2nd is already the 3rd in Dhaka.
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(20, 0));

        // An order saved before procedures were started with it gets one: requested the day it was created.
        // Dates sent anyway are not taken.
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", [
            'ie_receive_date' => '2026-11-20',
            'authorized_on' => '2026-11-21',
            'smv' => '12.35',
            'cm' => '1.5',
        ])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.ie_request_date', '2026-12-01')
            ->assertJsonPath('order.ie_technical.ie_receive_date', '2026-12-03')
            ->assertJsonPath('order.ie_technical.ie_deadline_days', null)
            ->assertJsonPath('order.ie_technical.smv', '12.35')
            // 1 Dec to 3 Dec is 2 days against a 3-day deadline.
            ->assertJsonPath('order.ie_technical.ie_variance_days', -1)
            ->assertJsonPath('order.ie_technical.authorized_on', null)
            ->assertJsonPath('order.ie_technical.editor.name', 'Boss');

        $this->assertSame(1, IeTechnical::query()->where('order_id', $order->id)->count());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'IE Technical', 'subject_id' => IeTechnical::query()->sole()->id]);

        $this->travelTo(now()->setDate(2026, 12, 4)->setTime(5, 0));
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['smv' => '12.35', 'cm' => '1.5', 'authorized' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.ie_receive_date', '2026-12-03')
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-04')
            ->assertJsonPath('order.ie_technical.authorizer.name', 'Boss');

        // Someone else corrects the CM later: the dates stay, and the authorization with whoever entered it.
        $this->travel(2)->days();
        $colleague = $this->userWith(['read-ie-technical', 'update-ie-technical']);
        $this->actingAs($colleague)->putJson("/api/ie-technical/{$order->id}", ['smv' => '12.35', 'cm' => '1.60', 'authorized' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.cm', '1.60')
            ->assertJsonPath('order.ie_technical.ie_receive_date', '2026-12-03')
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-04')
            ->assertJsonPath('order.ie_technical.authorizer.name', 'Boss')
            ->assertJsonPath('order.ie_technical.editor.id', $colleague->id);

        // Clearing the CM: not received until it is saved again, that day.
        $this->actingAs($colleague)->putJson("/api/ie-technical/{$order->id}", ['smv' => '12.35', 'cm' => null])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.ie_receive_date', null)
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-04');
        $this->actingAs($colleague)->putJson("/api/ie-technical/{$order->id}", ['smv' => '12.35', 'cm' => '1.70'])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.ie_receive_date', '2026-12-06');

        // Taking the authorization off.
        $this->actingAs($colleague)->putJson("/api/ie-technical/{$order->id}", ['authorized' => false])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.authorized_on', null)
            ->assertJsonPath('order.ie_technical.authorizer', null);

        // Authorized again: dated the day it is saved.
        $this->travel(1)->days();
        $this->actingAs($colleague)->putJson("/api/ie-technical/{$order->id}", ['authorized' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-07')
            ->assertJsonPath('order.ie_technical.authorizer.id', $colleague->id);

        $this->assertSame(1, IeTechnical::query()->count());
    }

    public function test_creating_an_order_requests_smv_and_cm_from_ie_that_day(): void
    {
        config(['app.local_timezone' => 'Asia/Dhaka']);
        // The standard IE deadline.
        config(['ie_technical.ie_deadline_days' => 4]);
        // 20:00 UTC on the 20th is already the 21st in Dhaka.
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(20, 0));

        $this->actingAs($this->admin)->postJson('/api/orders', $this->newOrderPayload([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '555',
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 32,
            'dev_sample_qty' => 6,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-20',
        ]))->assertCreated();

        $order = Order::query()->sole();
        $this->actingAs($this->admin)->getJson("/api/ie-technical/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.ie_technical.ie_request_date', '2026-12-21')
            ->assertJsonPath('order.ie_technical.ie_deadline_days', null)
            ->assertJsonPath('default_deadline_days', 4)
            ->assertJsonPath('order.ie_technical.ie_receive_date', null)
            ->assertJsonPath('order.ie_technical.updated_by', null);
    }

    public function test_the_request_date_and_deadline_cannot_be_changed(): void
    {
        $order = $this->makeOrder();
        IeTechnical::query()->create(['order_id' => $order->id, 'ie_request_date' => '2026-12-01', 'ie_deadline_days' => 2]);
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(4, 0));

        // Sent anyway, they are ignored: 1 Dec to 5 Dec is 4 days against its 2-day deadline.
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", [
            'ie_request_date' => '2026-11-20',
            'ie_deadline_days' => 10,
            'smv' => '20',
            'cm' => '1.5',
        ])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.ie_request_date', '2026-12-01')
            ->assertJsonPath('order.ie_technical.ie_deadline_days', 2)
            ->assertJsonPath('order.ie_technical.ie_variance_days', 2);
    }

    public function test_the_numbers_are_checked(): void
    {
        $order = $this->makeOrder('123', '2026-12-05');

        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", [
            'smv' => '-1',
            'cm' => '1.555',
            'authorized' => 'soon',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['smv', 'cm', 'authorized'])
            ->assertJsonPath('errors.cm.0', 'Enter the CM with at most 2 decimals.');

        $this->assertSame(0, IeTechnical::query()->count());
    }

    public function test_beside_the_form_are_the_order_its_files_and_what_was_saved_before(): void
    {
        Storage::fake(OrderAttachment::DISK);
        $order = $this->makeOrder();
        $order->forceFill(['composition' => '100% Nylon'])->save();
        $file = $order->attachments()->create([
            'type' => 'Techpack',
            'original_name' => 'techpack.pdf',
            'path' => "orders/{$order->id}/techpack.pdf",
            'mime_type' => 'application/pdf',
            'size' => 4,
            'uploaded_by' => $this->admin->id,
        ]);
        Storage::disk(OrderAttachment::DISK)->put($file->path, '%PDF');
        $other = $this->makeOrder('999');

        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(4, 0));
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['smv' => '20', 'cm' => '1.5'])->assertOk();
        $this->travelTo(now()->setDate(2026, 12, 3)->setTime(4, 0));
        $colleague = $this->userWith(['read-ie-technical', 'update-ie-technical']);
        $this->actingAs($colleague)->putJson("/api/ie-technical/{$order->id}", ['smv' => '22', 'cm' => '1.5', 'authorized' => true])->assertOk();

        // IE may see the order without being allowed to see orders.
        $reader = $this->userWith(['read-ie-technical']);
        $response = $this->actingAs($reader)->getJson("/api/ie-technical/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order_details.customer', 'Shifat E Rasul')
            ->assertJsonPath('order_details.style', '123')
            ->assertJsonPath('order_details.composition', '100% Nylon')
            ->assertJsonPath('order_details.item_received', ['Techpack'])
            ->assertJsonPath('order_details.creator', 'Boss')
            // Each department's part, for the page's status: IE authorized it; CAD and the sample have not done theirs.
            ->assertJsonPath('order_details.ie_authorized', true)
            ->assertJsonPath('order_details.cad_complete', false)
            ->assertJsonPath('order_details.sample_submitted', false)
            ->assertJsonPath('order_details.attachments.0.original_name', 'techpack.pdf')
            ->assertJsonPath('order_details.attachments.0.url', "/api/ie-technical/{$order->id}/attachments/{$file->id}")
            ->assertJsonPath('history.0.by', $colleague->name)
            ->assertJsonPath('history.1.by', 'Boss');

        $latest = collect($response->json('history.0.changes'))->keyBy('field');
        $this->assertSame(['field' => 'smv', 'old' => '20.00', 'new' => '22.00'], $latest['smv']);
        $this->assertNull($latest['authorized_on']['old']);
        $this->assertStringStartsWith('2026-12-03', $latest['authorized_on']['new']);
        $this->assertFalse($latest->has('cm'), 'Unchanged values are left out.');

        $this->actingAs($reader)->get("/api/ie-technical/{$order->id}/attachments/{$file->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($reader)->get("/api/orders/{$order->id}/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($reader)->get("/api/ie-technical/{$other->id}/attachments/{$file->id}")->assertNotFound();
        $this->actingAs($this->userWith(['read-orders']))->get("/api/ie-technical/{$order->id}/attachments/{$file->id}")->assertForbidden();
    }

    public function test_reading_and_saving_need_their_permissions(): void
    {
        $order = $this->makeOrder();
        $reader = $this->userWith(['read-ie-technical']);
        $nobody = $this->userWith(['read-orders']);

        $this->actingAs($reader)->getJson('/api/ie-technical')->assertOk();
        $this->actingAs($reader)->getJson("/api/ie-technical/{$order->id}")->assertOk();
        $this->actingAs($reader)->putJson("/api/ie-technical/{$order->id}", ['smv' => 10])->assertForbidden();
        $this->actingAs($nobody)->getJson('/api/ie-technical')->assertForbidden();

        $this->assertSame(0, IeTechnical::query()->count());
    }

    public function test_the_authorization_is_signed_with_the_account_signature_and_viewed(): void
    {
        Storage::fake(Signatures::DISK);
        $order = $this->makeOrder();
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['smv' => '20', 'authorized' => true])->assertOk();

        $signer = $this->userWith(['read-ie-technical', 'update-ie-technical']);
        $this->saveSignature($signer);
        $response = $this->actingAs($signer)->putJson("/api/ie-technical/{$order->id}", ['smv' => '20', 'authorized' => true, 'use_my_signature' => true])
            ->assertOk()
            // Signing is entering the authorization.
            ->assertJsonPath('order.ie_technical.authorizer.id', $signer->id)
            ->assertJsonMissingPath('order.ie_technical.signature_path');

        $record = IeTechnical::query()->sole();
        Storage::disk(Signatures::DISK)->assertExists($record->signature_path);
        $this->assertStringStartsWith("ie-technical/{$order->id}/", $record->signature_path);
        $this->assertStringStartsWith("/api/ie-technical/{$order->id}/signature?v=", $response->json('order.ie_technical.signature_url'));
        $this->assertTrue(
            $record->activities()->get()->contains(fn ($activity) => isset($activity->properties['attributes']['signature_path'])),
            'Signing is in the activity log.',
        );

        $reader = $this->userWith(['read-ie-technical']);
        $image = $this->actingAs($reader)->get($response->json('order.ie_technical.signature_url'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $image->headers->get('Content-Disposition'));

        $this->actingAs($this->userWith(['read-orders']))->get("/api/ie-technical/{$order->id}/signature")->assertForbidden();
        $this->actingAs($reader)->get('/api/ie-technical/'.$this->makeOrder('999')->id.'/signature')->assertNotFound();
    }

    public function test_signing_again_replaces_the_signature_and_removing_it_deletes_the_file(): void
    {
        Storage::fake(Signatures::DISK);
        $disk = Storage::disk(Signatures::DISK);
        $order = $this->makeOrder();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(4, 0));
        $sign = fn () => $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['use_my_signature' => true])->assertOk();

        $this->saveSignature($this->admin, 'first.png');
        $sign();
        $first = IeTechnical::query()->sole()->signature_path;

        // A new signature on the account, signed with again.
        $this->saveSignature($this->admin, 'second.png');
        $sign();
        $second = IeTechnical::query()->sole()->signature_path;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);
        $disk->assertExists($second);

        // Saving other fields keeps the signature.
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['authorized' => true, 'cm' => '1.50'])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.cm', '1.50');
        $disk->assertExists($second);

        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['authorized' => true, 'remove_signature' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.signature_url', null)
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-14');
        $disk->assertMissing($second);

        // Taking the authorization off takes the signature off too; the account keeps its own.
        $sign();
        $third = IeTechnical::query()->sole()->signature_path;
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['authorized' => false])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.signature_url', null)
            ->assertJsonPath('order.ie_technical.authorized_on', null)
            ->assertJsonPath('order.ie_technical.authorizer', null);
        $disk->assertMissing($third);
        $disk->assertExists($this->admin->refresh()->signature_path);
    }

    public function test_signing_needs_the_account_signature_and_authorizes(): void
    {
        Storage::fake(Signatures::DISK);
        $order = $this->makeOrder();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(4, 0));

        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['use_my_signature' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'You have no signature saved on your account. Save one first.']);
        $this->assertSame(0, IeTechnical::query()->count());

        $this->saveSignature($this->admin);
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['authorized' => false, 'use_my_signature' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'Authorize the SMV & CM to sign them.']);

        // Signing alone authorizes, that day.
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['use_my_signature' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-14')
            ->assertJsonPath('order.ie_technical.authorizer.name', 'Boss');

        // An image sent with the form is not taken: signatures come from the account.
        $this->actingAs($this->admin)->putJson("/api/ie-technical/{$order->id}", ['remove_signature' => true])->assertOk();
        $this->saveForm($this->admin, $order, ['authorized' => '1', 'signature' => $this->signaturePng('other.png')])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.signature_url', null);
        $this->assertSame([$this->admin->refresh()->signature_path], Storage::disk(Signatures::DISK)->allFiles());
    }
}
