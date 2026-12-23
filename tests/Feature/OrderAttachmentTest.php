<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderAttachment::DISK);
        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create();
        $this->user->roles()->attach(Role::superAdmin());
    }

    private function orderFields(array $overrides = []): array
    {
        return [
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '165',
            'item_name' => 'Jkt',
            'item_received' => ['Image', 'Techpack'],
            'order_qty' => '5000',
            'dev_sample_qty' => 6,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            ...$overrides,
        ];
    }

    /** An order saved directly, without files. */
    private function createOrder(array $overrides = []): Order
    {
        $fields = array_map(fn ($value) => $value === '' ? null : $value, $this->orderFields($overrides));

        return Order::query()->create([...$fields, 'created_by' => $this->user->id]);
    }

    private function techpack(string $name = 'techpack.pdf', string $mime = 'application/pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 200, $mime);
    }

    public function test_creating_an_order_stores_the_files_of_ticked_types(): void
    {
        $response = $this->actingAs($this->user)->post('/api/orders', $this->newOrderPayload($this->orderFields([
            'attachments' => [
                'image' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.png')],
                'techpack' => [
                    $this->techpack(),
                    $this->techpack('measurements.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
                ],
                // Physical Sample is not ticked, so this file is ignored.
                'physical_sample' => [UploadedFile::fake()->image('sample.jpg')],
            ],
        ])), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonCount(4, 'orders.0.attachments')
            ->assertJsonPath('orders.0.attachments.0.type', 'Image')
            ->assertJsonPath('orders.0.attachments.0.original_name', 'front.jpg')
            ->assertJsonPath('orders.0.attachments.0.is_image', true)
            ->assertJsonPath('orders.0.attachments.3.original_name', 'measurements.xlsx')
            ->assertJsonMissingPath('orders.0.attachments.0.path');

        $order = Order::query()->sole();
        $this->assertSame(0, $order->attachments()->where('type', 'Physical Sample')->count());
        foreach ($order->attachments as $attachment) {
            Storage::disk(OrderAttachment::DISK)->assertExists($attachment->path);
        }
    }

    public function test_techpacks_must_be_pdf_or_excel_and_images_must_be_images(): void
    {
        $this->actingAs($this->user)->postJson('/api/orders', $this->newOrderPayload($this->orderFields([
            'attachments' => [
                'image' => [$this->techpack('notes.pdf')],
                'techpack' => [UploadedFile::fake()->create('notes.txt', 5, 'text/plain')],
            ],
        ])))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'styles.0.attachments.image.0' => 'Images must be JPG, PNG, WEBP or GIF files.',
                'styles.0.attachments.techpack.0' => 'Techpacks must be PDF or Excel (.xls, .xlsx) files.',
            ]);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame([], Storage::disk(OrderAttachment::DISK)->allFiles());
    }

    public function test_updating_adds_and_removes_files_and_drops_files_of_unticked_types(): void
    {
        $order = $this->createOrder();
        $this->actingAs($this->user)->put("/api/orders/{$order->id}", $this->orderFields([
            'attachments' => [
                'image' => [UploadedFile::fake()->image('keep.jpg'), UploadedFile::fake()->image('drop.jpg')],
                'techpack' => [$this->techpack()],
            ],
        ]), ['Accept' => 'application/json'])->assertOk();

        [$keep, $drop, $techpack] = $order->attachments()->get()->all();

        // Multipart updates arrive as POST with _method=PUT. Techpack is unticked.
        $this->actingAs($this->user)->post("/api/orders/{$order->id}", $this->orderFields([
            '_method' => 'PUT',
            'item_received' => ['Image', 'Physical Sample'],
            'remove_attachment_ids' => [$drop->id],
            'attachments' => ['physical_sample' => [UploadedFile::fake()->image('sample.jpg')]],
        ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.id', $keep->id)
            ->assertJsonPath('attachments.1.original_name', 'sample.jpg');

        Storage::disk(OrderAttachment::DISK)->assertExists($keep->path);
        Storage::disk(OrderAttachment::DISK)->assertMissing($drop->path);
        Storage::disk(OrderAttachment::DISK)->assertMissing($techpack->path);
        $this->assertDatabaseMissing('order_attachments', ['id' => $techpack->id]);
    }

    public function test_a_file_is_served_only_under_its_own_order_and_with_read_access(): void
    {
        $order = $this->createOrder();
        $other = $this->createOrder(['style' => '999']);
        $this->actingAs($this->user)->put("/api/orders/{$order->id}", $this->orderFields([
            'attachments' => ['techpack' => [$this->techpack('spec sheet.pdf')]],
        ]), ['Accept' => 'application/json'])->assertOk();
        $attachment = $order->attachments()->sole();

        $this->actingAs($this->user)->get($attachment->url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename="spec sheet.pdf"');

        $this->actingAs($this->user)->get("{$attachment->url}?download=1")
            ->assertHeader('Content-Disposition', 'attachment; filename="spec sheet.pdf"');

        $this->actingAs($this->user)->getJson("/api/orders/{$other->id}/attachments/{$attachment->id}")->assertNotFound();

        $this->actingAs(User::factory()->create())->getJson($attachment->url)->assertForbidden();
    }
}
