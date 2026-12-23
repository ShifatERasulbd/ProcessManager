<?php

namespace Tests\Feature;

use App\Mail\SourcingReminderMail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\Order;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SourcingReminders\SourcingReminderSchedule;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The scheduled reminders to merchandisers to fill in their orders'
 * sourcing, at the days and times the Super Admin sets.
 */
class SourcingReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        config(['app.local_timezone' => 'Asia/Dhaka']);

        $this->admin = User::factory()->create(['name' => 'Boss', 'email' => 'boss@newatlantic.test']);
        $this->admin->roles()->attach(Role::superAdmin());
        $this->merchant = User::factory()->create(['name' => 'Rahim', 'email' => 'rahim@newatlantic.test']);
    }

    private function makeOrder(User $creator, string $style, array $sourcing = []): Order
    {
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 1000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
            'created_by' => $creator->id,
        ]);
        $order->forceFill($sourcing)->save();

        return $order;
    }

    /** Every sourcing value filled in. */
    private function fullSourcing(): array
    {
        $supplier = Supplier::query()->firstOrCreate(['name' => 'YKK']);

        return [
            'fabric_mill_id' => FabricMill::query()->firstOrCreate(['name' => 'Alpha'])->id,
            'fabric_price' => 2,
            'down_supplier_id' => $supplier->id,
            'down_price' => 3,
            'zipper_supplier_id' => $supplier->id,
            'zipper_price' => 0.5,
            'fob_price' => 18,
        ];
    }

    private function schedule(array $values = []): void
    {
        $this->actingAs($this->admin)->putJson('/api/sourcing-reminders', [
            'enabled' => true,
            'times' => ['10:00'],
            'days' => [0, 1, 2, 3, 4, 5, 6],
            ...$values,
        ])->assertOk();
    }

    public function test_reminders_are_off_until_the_super_admin_sets_them(): void
    {
        $this->actingAs($this->admin)->getJson('/api/sourcing-reminders')
            ->assertOk()
            ->assertJsonPath('schedule', ['enabled' => false, 'times' => ['10:00'], 'days' => [6, 0, 1, 2, 3, 4]])
            ->assertJsonPath('timezone', 'Asia/Dhaka')
            ->assertJsonPath('next_run_at', null)
            ->assertJsonPath('last_run', null)
            ->assertJsonPath('saved_by', null);

        $this->assertFalse(app(SourcingReminderSchedule::class)->isDue(Carbon::parse('2026-12-22 10:00', 'Asia/Dhaka')));
    }

    public function test_the_super_admin_sets_the_days_and_times(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Asia/Dhaka')); // a Tuesday

        $this->actingAs($this->admin)->putJson('/api/sourcing-reminders', [
            'enabled' => true,
            'times' => ['16:30', '09:30'],
            'days' => [2, 4],
        ])
            ->assertOk()
            ->assertJsonPath('schedule', ['enabled' => true, 'times' => ['09:30', '16:30'], 'days' => [2, 4]])
            ->assertJsonPath('saved_by.name', 'Boss')
            ->assertJsonPath('next_run_at', Carbon::parse('2026-12-22 09:30', 'Asia/Dhaka')->toIso8601String());

        $schedule = app(SourcingReminderSchedule::class);
        $this->assertTrue($schedule->isDue(Carbon::parse('2026-12-22 09:30', 'Asia/Dhaka')));
        $this->assertTrue($schedule->isDue(Carbon::parse('2026-12-24 16:30', 'Asia/Dhaka'))); // Thursday
        // The time is local: 09:30 in Dhaka is 03:30 UTC.
        $this->assertTrue($schedule->isDue(Carbon::parse('2026-12-22 03:30', 'UTC')));
        $this->assertFalse($schedule->isDue(Carbon::parse('2026-12-22 09:31', 'Asia/Dhaka')));
        $this->assertFalse($schedule->isDue(Carbon::parse('2026-12-23 09:30', 'Asia/Dhaka'))); // Wednesday
        $this->assertSame(
            Carbon::parse('2026-12-24 09:30', 'Asia/Dhaka')->toIso8601String(),
            $schedule->nextRunAt(Carbon::parse('2026-12-22 17:00', 'Asia/Dhaka'))->toIso8601String(),
        );

        // Who changed it is in the activity log.
        $this->assertSame($this->admin->id, Setting::query()->where('key', SourcingReminderSchedule::KEY)->first()->activities()->latest('id')->first()->causer_id);

        // Turned off, it is never due.
        $this->schedule(['enabled' => false, 'times' => ['09:30'], 'days' => [2]]);
        $this->assertFalse($schedule->isDue(Carbon::parse('2026-12-22 09:30', 'Asia/Dhaka')));
    }

    public function test_bad_schedules_are_refused(): void
    {
        $this->actingAs($this->admin)->putJson('/api/sourcing-reminders', [
            'enabled' => true,
            'times' => ['25:00', '10:00', '10:00'],
            'days' => [7],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'times.0' => 'Enter the time as hours and minutes, such as 10:00.',
                'times.1' => 'This time is in the list twice.',
                'days.0',
            ]);

        $this->actingAs($this->admin)->putJson('/api/sourcing-reminders', ['enabled' => true, 'times' => [], 'days' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['times' => 'Add at least one time.', 'days' => 'Choose at least one day.']);

        $this->actingAs($this->admin)->putJson('/api/sourcing-reminders', [
            'enabled' => true,
            'times' => ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00'],
            'days' => [1],
        ])->assertUnprocessable()->assertJsonValidationErrors(['times' => 'Add at most 6 times.']);
    }

    public function test_only_a_super_admin_may_see_or_change_it(): void
    {
        $this->actingAs($this->merchant)->getJson('/api/sourcing-reminders')->assertForbidden();
        $this->actingAs($this->merchant)->putJson('/api/sourcing-reminders', ['enabled' => true, 'times' => ['10:00'], 'days' => [1]])->assertForbidden();
        $this->actingAs($this->merchant)->postJson('/api/sourcing-reminders/send')->assertForbidden();
    }

    public function test_each_merchandiser_gets_one_email_with_their_orders_still_missing_sourcing(): void
    {
        Mail::fake();
        $other = User::factory()->create(['name' => 'Karim', 'email' => 'karim@newatlantic.test']);
        $first = $this->makeOrder($this->merchant, '160');
        $second = $this->makeOrder($this->merchant, '161', ['fabric_price' => 2.5]);
        $this->makeOrder($this->merchant, '162', $this->fullSourcing());
        $deleted = $this->makeOrder($this->merchant, '163');
        $deleted->delete();
        $karims = $this->makeOrder($other, '900');

        $this->artisan('sourcing:remind')
            ->expectsOutput('Reminded 2 of 2 merchandisers about 3 orders.')
            ->assertSuccessful();

        Mail::assertSent(SourcingReminderMail::class, 2);
        Mail::assertSent(SourcingReminderMail::class, fn (SourcingReminderMail $mail) => $mail->hasTo('rahim@newatlantic.test')
            && $mail->orders->modelKeys() === [$first->id, $second->id]
            && $mail->hasSubject('Reminder: fill in the sourcing of 2 orders'));
        Mail::assertSent(SourcingReminderMail::class, fn (SourcingReminderMail $mail) => $mail->hasTo('karim@newatlantic.test')
            && $mail->orders->modelKeys() === [$karims->id]
            && $mail->hasSubject('Reminder: fill in the sourcing of style 900'));
    }

    public function test_the_email_lists_what_is_missing_with_a_link_to_fill_it_in(): void
    {
        $order = $this->makeOrder($this->merchant, '160', ['fabric_price' => 2.5, 'down_price' => 3])->load(['customer', 'buyingOffice']);

        $mail = new SourcingReminderMail($this->merchant, collect([$order]), $this->admin);

        $mail->assertSeeInHtml('Hello Rahim')
            ->assertSeeInHtml('Style 160 · Jkt')
            ->assertSeeInHtml('2 of 7 filled')
            ->assertSeeInHtml('Missing: Fabric Mill Name, Down Supplier Name, Zipper Supplier Name, Zipper Price, Submitted FOB Price')
            ->assertSeeInHtml(url("/order/{$order->id}/sourcing"))
            ->assertSeeInText('Missing: Fabric Mill Name, Down Supplier Name, Zipper Supplier Name, Zipper Price, Submitted FOB Price')
            ->assertSeeInText("Fill in sourcing: ".url("/order/{$order->id}/sourcing"));
        $this->assertTrue($mail->hasFrom('boss@newatlantic.test', 'Boss'));
    }

    public function test_nothing_is_sent_when_every_order_has_its_sourcing(): void
    {
        Mail::fake();
        $this->makeOrder($this->merchant, '160', $this->fullSourcing());

        $this->artisan('sourcing:remind')
            ->expectsOutput('Every order has its sourcing: no reminder to send.')
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_the_scheduler_sends_as_the_super_admin_who_set_the_schedule_and_once_per_minute(): void
    {
        Mail::fake();
        $this->schedule();
        $this->makeOrder($this->merchant, '160');
        $this->travelTo(Carbon::parse('2026-12-22 10:00:05', 'Asia/Dhaka'));

        $this->artisan('sourcing:remind --scheduled')->assertSuccessful();
        // A second scheduler running the same minute sends nothing more.
        $this->artisan('sourcing:remind --scheduled')
            ->expectsOutput('The reminders for 2026-12-22 10:00 have already gone out.')
            ->assertSuccessful();

        Mail::assertSent(SourcingReminderMail::class, 1);
        Mail::assertSent(SourcingReminderMail::class, fn (SourcingReminderMail $mail) => $mail->sender?->is($this->admin));

        $this->actingAs($this->admin)->getJson('/api/sourcing-reminders')
            ->assertJsonPath('last_run.trigger', 'schedule')
            ->assertJsonPath('last_run.by.name', 'Boss')
            ->assertJsonPath('last_run.sent', 1)
            ->assertJsonPath('last_run.orders', 1);
    }

    public function test_the_task_is_scheduled_every_minute_but_runs_only_when_due(): void
    {
        $this->schedule(['times' => ['10:00'], 'days' => [2]]);
        $this->artisan('schedule:list')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, 'sourcing:remind --scheduled'));
        $this->assertSame('* * * * *', $event->expression);

        $this->travelTo(Carbon::parse('2026-12-22 10:00', 'Asia/Dhaka')); // Tuesday
        $this->assertTrue($event->filtersPass($this->app));

        $this->travelTo(Carbon::parse('2026-12-22 10:01', 'Asia/Dhaka'));
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_send_now_sends_from_the_super_admin_and_shows_who_was_reminded(): void
    {
        Mail::fake();
        $first = $this->makeOrder($this->merchant, '160');
        $second = $this->makeOrder($this->merchant, '161');

        $this->actingAs($this->admin)->getJson('/api/sourcing-reminders')
            ->assertJsonPath('pending.0.merchandiser', ['id' => $this->merchant->id, 'name' => 'Rahim', 'email' => 'rahim@newatlantic.test'])
            ->assertJsonPath('pending.0.orders', 2)
            ->assertJsonCount(2, 'pending.0.order_list')
            ->assertJsonCount(1, 'pending');

        $this->actingAs($this->admin)->postJson('/api/sourcing-reminders/send')
            ->assertOk()
            ->assertJsonPath('run.trigger', 'manual')
            ->assertJsonPath('run.by.name', 'Boss')
            ->assertJsonPath('run.merchandisers', 1)
            ->assertJsonPath('run.orders', 2)
            ->assertJsonPath('run.sent', 1)
            ->assertJsonPath('run.failed', 0)
            ->assertJsonPath('run.results.0', [
                'to' => 'Rahim',
                'email' => 'rahim@newatlantic.test',
                'orders' => 2,
                'order_list' => [['id' => $first->id, 'style' => '160'], ['id' => $second->id, 'style' => '161']],
                'sent' => true,
            ])
            ->assertJsonPath('last_run.trigger', 'manual')
            ->assertJsonPath('last_run.results.0.order_list.1.style', '161');

        Mail::assertSent(SourcingReminderMail::class, fn (SourcingReminderMail $mail) => $mail->sender->is($this->admin));
    }

    public function test_the_page_lists_each_order_to_remind_of_and_what_it_is_missing(): void
    {
        $supplier = Supplier::query()->firstOrCreate(['name' => 'YKK']);
        $partial = $this->makeOrder($this->merchant, '170', [
            'fabric_mill_id' => FabricMill::query()->firstOrCreate(['name' => 'Alpha'])->id,
            'fabric_price' => 2,
            'zipper_supplier_id' => $supplier->id,
        ]);
        $this->makeOrder($this->merchant, '171', $this->fullSourcing());
        $other = User::factory()->create(['name' => 'Karim', 'email' => 'karim@newatlantic.test']);
        $empty = $this->makeOrder($other, '172');

        $this->actingAs($this->admin)->getJson('/api/sourcing-reminders')
            ->assertOk()
            ->assertJsonCount(2, 'pending')
            // Karim, then Rahim; style 171 is complete, so not listed.
            ->assertJsonPath('pending.0.merchandiser.name', 'Karim')
            ->assertJsonPath('pending.0.order_list.0.id', $empty->id)
            ->assertJsonPath('pending.0.order_list.0.filled', 0)
            ->assertJsonPath('pending.0.order_list.0.missing', array_values(Order::SOURCING_LABELS))
            ->assertJsonPath('pending.1.merchandiser.name', 'Rahim')
            ->assertJsonPath('pending.1.orders', 1)
            ->assertJsonPath('pending.1.order_list', [[
                'id' => $partial->id,
                'style' => '170',
                'item_name' => 'Jkt',
                'customer' => 'Shifat E Rasul',
                'buying_office' => 'Canary',
                'inquiry_date' => '2026-12-01',
                'filled' => 3,
                'total' => 7,
                'missing' => ['Down Supplier Name', 'Down Price', 'Zipper Price', 'Submitted FOB Price'],
            ]]);
    }

    public function test_a_failure_is_logged_and_counted_without_stopping_the_others(): void
    {
        $this->makeOrder($this->merchant, '160');
        $noEmail = User::factory()->create(['name' => 'No Mail']);
        $noEmail->forceFill(['email' => ''])->saveQuietly();
        $this->makeOrder($noEmail, '161');
        Log::spy();

        $this->actingAs($this->admin)->postJson('/api/sourcing-reminders/send')
            ->assertOk()
            ->assertJsonPath('run.sent', 1)
            ->assertJsonPath('run.failed', 1);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'No Mail: they have no email address'))->once();
    }
}
