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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A new order with several styles, each with its own composition. */
class OrderStylesTest extends TestCase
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
            ...$overrides,
        ];
    }

    private function createOrder(array $styles, array $header = [])
    {
        return $this->actingAs($this->user)->postJson('/api/orders', [...$this->header($header), 'styles' => $styles]);
    }

    public function test_each_style_is_saved_as_an_order_sharing_the_office_customer_and_dates(): void
    {
        $this->createOrder([
            $this->line('160', [
                'item_name' => 'Jkt',
                'order_qty' => '5000',
                'dev_sample_qty' => 6,
                'composition' => '  Shell: 100% Nylon, Filling: 90% duck down 10% feather ',
            ]),
            $this->line('161', [
                'item_name' => 'Vest',
                'item_received' => ['Image', 'Techpack'],
                'order_qty' => '1200',
                'dev_sample_qty' => 6,
                'composition' => '65% Cotton, 35% Polyester',
            ]),
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'orders')
            ->assertJsonPath('orders.0.style', '160')
            ->assertJsonPath('orders.1.style', '161')
            ->assertJsonPath('orders.1.buying_office.name', 'Canary');

        $orders = Order::query()->orderBy('id')->get();
        $this->assertCount(2, $orders);

        [$jacket, $vest] = $orders;
        foreach ($orders as $order) {
            $this->assertSame('Canary', $order->buyingOffice->name);
            $this->assertSame('Shifat E Rasul', $order->customer->name);
            $this->assertSame('2026-12-01', $order->inquiry_date->toDateString());
            $this->assertSame($this->user->id, $order->created_by);
            $this->assertSame(Order::APPROVAL_PENDING, $order->approval);
        }

        $this->assertSame(['Image'], $jacket->item_received);
        $this->assertSame(5000, $jacket->order_qty);
        $this->assertSame('Shell: 100% Nylon, Filling: 90% duck down 10% feather', $jacket->composition);

        $this->assertSame('Vest', $vest->item_name);
        $this->assertSame(['Image', 'Techpack'], $vest->item_received);
        $this->assertSame('65% Cotton, 35% Polyester', $vest->composition);
    }

    public function test_the_merchandiser_gives_each_styles_dev_sample_requirement(): void
    {
        $this->createOrder([
            $this->line('160', ['dev_sample_qty' => '12']),
            $this->line('161', ['dev_sample_qty' => '4']),
        ])->assertCreated()
            ->assertJsonPath('orders.0.dev_sample_qty', 12)
            ->assertJsonPath('orders.1.dev_sample_qty', 4);

        // It is required, in whole pieces.
        $this->createOrder([$this->line('170', ['dev_sample_qty' => ''])])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['styles.0.dev_sample_qty' => ['Enter how many pieces the dev sample needs.']]);
        $this->createOrder([$this->line('171', ['dev_sample_qty' => '0'])])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['styles.0.dev_sample_qty' => ['Enter a whole number of pieces, at least 1.']]);
    }

    public function test_each_style_has_its_own_colors_and_sizes(): void
    {
        $this->createOrder([
            $this->line('160', ['color' => '  Black, Navy ', 'size' => 'S, M, L, XL']),
            $this->line('161'),
        ])->assertCreated()
            ->assertJsonPath('orders.0.color', 'Black, Navy')
            ->assertJsonPath('orders.0.size', 'S, M, L, XL')
            ->assertJsonPath('orders.1.color', null)
            ->assertJsonPath('orders.1.size', null);

        $this->createOrder([$this->line('170', ['color' => str_repeat('a', 256)])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles.0.color']);
    }

    public function test_the_buyer_deadline_is_the_merchandisers_and_the_submission_date_is_gone(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(10, 0));

        // The day the buyer wants the costing by, as the merchandiser gives it: not the day the order is created.
        $this->createOrder(
            [$this->line('160'), $this->line('161')],
            ['costing_requested_date' => '2026-12-28', 'costing_submission_date' => '2026-12-22'],
        )->assertCreated()
            ->assertJsonPath('orders.0.costing_requested_date', '2026-12-28')
            ->assertJsonMissingPath('orders.0.costing_submission_date')
            ->assertJsonMissingPath('orders.0.submission_variance_days');

        $this->assertSame(['2026-12-28', '2026-12-28'], Order::query()->orderBy('id')->get()
            ->map(fn (Order $order) => $order->costing_requested_date->toDateString())->all());
        // No costing submission date is taken any more.
        $this->assertDatabaseMissing('orders', ['costing_submission_date' => '2026-12-22']);

        // It is required, and cannot be before the inquiry arrived.
        $header = $this->header();
        unset($header['costing_requested_date']);
        $this->actingAs($this->user)->postJson('/api/orders', [...$header, 'styles' => [$this->line('162')]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.costing_requested_date.0', 'Enter the buyer deadline.');
        $this->createOrder([$this->line('163')], ['inquiry_date' => '2026-12-10', 'costing_requested_date' => '2026-12-09'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.costing_requested_date.0', 'The buyer deadline cannot be before the inquiry receiving date.');
        $this->createOrder([$this->line('164')], ['inquiry_date' => '2026-12-10', 'costing_requested_date' => '2026-12-10'])->assertCreated();
    }

    public function test_the_styles_of_one_order_share_a_batch_that_links_them(): void
    {
        $this->createOrder([$this->line('160'), $this->line('161')])->assertCreated();
        $this->createOrder([$this->line('170')])->assertCreated();

        [$first, $second, $other] = Order::query()->orderBy('id')->get()->all();

        $this->assertNotNull($first->batch_id);
        $this->assertSame($first->batch_id, $second->batch_id);
        $this->assertNotSame($first->batch_id, $other->batch_id);
        $this->assertSame(['160', '161'], Order::query()->stylesOf($second)->orderBy('id')->pluck('style')->all());
    }

    public function test_composition_is_optional(): void
    {
        $this->createOrder([$this->line('160'), $this->line('161', ['composition' => ''])])->assertCreated();

        $this->assertSame([null, null], Order::query()->orderBy('id')->pluck('composition')->all());
    }

    public function test_each_style_keeps_its_own_files(): void
    {
        $this->actingAs($this->user)->post('/api/orders', [
            ...$this->header(),
            'styles' => [
                $this->line('160', ['attachments' => ['image' => [UploadedFile::fake()->image('front.jpg')]]]),
                $this->line('161', [
                    'item_received' => ['Techpack'],
                    'attachments' => ['techpack' => [UploadedFile::fake()->create('spec.pdf', 100, 'application/pdf')]],
                ]),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $jacket = Order::query()->where('style', '160')->sole();
        $vest = Order::query()->where('style', '161')->sole();

        $this->assertSame(['front.jpg'], $jacket->attachments->pluck('original_name')->all());
        $this->assertSame(['spec.pdf'], $vest->attachments->pluck('original_name')->all());
        Storage::disk(OrderAttachment::DISK)->assertExists($vest->attachments->first()->path);
    }

    public function test_one_bad_style_saves_none_of_them(): void
    {
        $this->actingAs($this->user)->post('/api/orders', [
            ...$this->header(),
            'styles' => [
                $this->line('160', ['attachments' => ['image' => [UploadedFile::fake()->image('front.jpg')]]]),
                $this->line('', ['order_qty' => '0']),
            ],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles.1.style', 'styles.1.order_qty'])
            ->assertJsonMissingValidationErrors(['styles.0.style']);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame([], Storage::disk(OrderAttachment::DISK)->allFiles());
    }

    public function test_a_style_number_can_be_on_only_one_line(): void
    {
        $this->createOrder([$this->line('JK-160'), $this->line('jk-160')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles.1.style' => 'This style number is on another line too.']);
    }

    public function test_styles_may_tick_the_same_item_types(): void
    {
        $this->createOrder([
            $this->line('160', ['item_received' => ['Image', 'Techpack', 'Image']]),
            $this->line('161', ['item_received' => ['Image', 'Techpack']]),
        ])->assertCreated();

        $this->assertSame(['Image', 'Techpack'], Order::query()->where('style', '160')->sole()->item_received);
    }

    public function test_an_order_needs_at_least_one_style(): void
    {
        $this->createOrder([])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles' => 'Add at least one style.']);
    }

    public function test_a_composition_can_be_up_to_500_characters(): void
    {
        $this->createOrder([$this->line('160', ['composition' => str_repeat('a', 501)])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['styles.0.composition' => 'The composition field must not be greater than 500 characters.']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_updating_an_order_sets_keeps_or_clears_its_composition(): void
    {
        $this->createOrder([$this->line('160')])->assertCreated();
        $order = Order::query()->sole();

        $fields = [
            ...$this->header(),
            ...$this->line('160'),
        ];

        $this->putJson("/api/orders/{$order->id}", [...$fields, 'composition' => '100% Nylon'])
            ->assertOk()
            ->assertJsonPath('composition', '100% Nylon');

        // Left out: kept.
        $this->putJson("/api/orders/{$order->id}", [...$fields, 'order_qty' => '6000'])->assertOk();
        $this->assertSame('100% Nylon', $order->fresh()->composition);

        // Sent empty: cleared.
        $this->putJson("/api/orders/{$order->id}", [...$fields, 'composition' => ''])->assertOk();
        $this->assertNull($order->fresh()->composition);
    }
}
