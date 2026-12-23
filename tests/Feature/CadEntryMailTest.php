<?php

namespace Tests\Feature;

use App\Mail\CadEntryAddedMail;
use App\Models\BuyingOffice;
use App\Models\CadEntry;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\TestCase;

/** When CAD enters an order, the merchant who created it and the IE who authorized it are emailed. */
class CadEntryMailTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private User $ie;

    private User $cad;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->merchant = $this->userWith(['read-orders', 'create-orders'], ['name' => 'Merchandiser', 'email' => 'merch@example.com']);
        $this->ie = $this->userWith(['read-ie-technical', 'update-ie-technical'], ['name' => 'IE Lead', 'email' => 'ie@example.com']);
        $this->cad = $this->userWith(['read-cad', 'create-cad', 'update-cad'], ['name' => 'CAD Maker', 'email' => 'cad@example.com']);
    }

    private function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    /** An order created by `creator` and authorized at IE by `authorizer`. */
    private function makeOrder(?User $creator = null, ?User $authorizer = null): Order
    {
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '123',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
            'created_by' => ($creator ?? $this->merchant)->id,
        ]);

        $record = new IeTechnical(['order_id' => $order->id, 'authorized_on' => '2026-12-10']);
        $record->authorized_by = ($authorizer ?? $this->ie)->id;
        $record->save();

        return $order;
    }

    private function entry(Order $order): array
    {
        return [
            'order_id' => $order->id,
            'fabric_consumption' => '1.85',
            'fabric_consumption_unit' => 'yds',
        ];
    }

    public function test_a_new_entry_emails_the_merchant_and_the_ie(): void
    {
        Mail::fake();
        $order = $this->makeOrder();

        $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Merchandiser', 'roles' => ['merchant'], 'sent' => true],
                ['to' => 'IE Lead', 'roles' => ['ie'], 'sent' => true],
            ]);

        Mail::assertSentCount(2);
        Mail::assertSent(CadEntryAddedMail::class, fn (CadEntryAddedMail $mail) => $mail->hasTo('merch@example.com')
            && $mail->hasFrom('cad@example.com', 'CAD Maker')
            && $mail->hasSubject("Fabric consumption from CAD: style 123 (order #{$order->id})")
            && $mail->order->is($order)
            && $mail->roles === ['merchant']);
        Mail::assertSent(CadEntryAddedMail::class, fn (CadEntryAddedMail $mail) => $mail->hasTo('ie@example.com')
            && $mail->hasFrom('cad@example.com', 'CAD Maker')
            && $mail->roles === ['ie']);
    }

    public function test_before_ie_authorizes_only_the_merchant_is_emailed(): void
    {
        Mail::fake();
        Log::spy();
        $order = $this->makeOrder();
        $order->ieTechnical->forceFill(['authorized_on' => null, 'authorized_by' => null])->save();

        // CAD need not wait for IE: there is no IE to tell yet, and that is not a failure.
        $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Merchandiser', 'roles' => ['merchant'], 'sent' => true],
            ]);

        Mail::assertSentCount(1);
        Mail::assertSent(CadEntryAddedMail::class, fn (CadEntryAddedMail $mail) => $mail->hasTo('merch@example.com')
            && $mail->roles === ['merchant']);
        Log::shouldNotHaveReceived('warning');
    }

    public function test_changing_an_entry_sends_nothing_more(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $id = $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))->assertCreated()->json('id');
        Mail::assertSentCount(2);

        $this->actingAs($this->cad)->putJson("/api/cad/{$id}", [...$this->entry($order), 'fabric_consumption' => '2'])
            ->assertOk()
            ->assertJsonMissingPath('notifications');

        Mail::assertSentCount(2);
    }

    public function test_one_person_who_is_merchant_and_ie_gets_one_email(): void
    {
        Mail::fake();
        $order = $this->makeOrder($this->merchant, $this->merchant);

        $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Merchandiser', 'roles' => ['merchant', 'ie'], 'sent' => true],
            ]);

        Mail::assertSentCount(1);
        Mail::assertSent(CadEntryAddedMail::class, fn (CadEntryAddedMail $mail) => $mail->hasTo('merch@example.com')
            && $mail->roles === ['merchant', 'ie']);
    }

    public function test_the_email_has_the_order_and_the_cad_values(): void
    {
        $order = $this->makeOrder();
        $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))->assertCreated();

        $entry = CadEntry::query()->sole();
        $order->load(['buyingOffice', 'customer']);

        $html = (new CadEntryAddedMail($order, $entry, $this->cad, $this->ie, ['ie']))->render();
        $this->assertStringContainsString('Hello IE Lead,', $html);
        $this->assertStringContainsString('CAD Maker from CAD has given the fabric consumption', $html);
        $this->assertStringContainsString('for the order you authorized at IE.', $html);
        $this->assertStringContainsString('Fabric Consumption', $html);
        $this->assertStringContainsString('1.85 yds per piece', $html);
        $this->assertStringNotContainsString('Fabric Mill', $html);
        $this->assertStringContainsString('Canary', $html);
        $this->assertStringContainsString("/order/{$order->id}", $html);

        $merchantHtml = (new CadEntryAddedMail($order, $entry, $this->cad, $this->merchant, ['merchant', 'ie']))->render();
        $this->assertStringContainsString('for the order you created and authorized at IE.', $merchantHtml);

        (new CadEntryAddedMail($order, $entry, $this->cad, $this->merchant, ['merchant']))
            ->assertSeeInText('Hello Merchandiser,')
            ->assertSeeInText('has given the fabric consumption for the order you created.')
            ->assertSeeInText('Fabric Consumption: 1.85 yds per piece');
    }

    public function test_a_mail_failure_is_logged_and_the_entry_is_still_saved(): void
    {
        $this->microsoft365Unreachable();
        Log::spy();
        $order = $this->makeOrder();

        $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => 'Merchandiser', 'roles' => ['merchant'], 'sent' => false],
                ['to' => 'IE Lead', 'roles' => ['ie'], 'sent' => false],
            ]);

        $this->assertSame(1, CadEntry::query()->count());
        Log::shouldHaveReceived('error')->twice()->withArgs(fn (string $message, array $context) => str_contains($message, 'could not be sent to')
            && $context['order_id'] === $order->id
            && $context['exception'] instanceof TransportExceptionInterface);
    }

    public function test_someone_missing_is_reported_and_the_rest_are_emailed(): void
    {
        Mail::fake();
        Log::spy();
        $order = $this->makeOrder();
        $this->merchant->delete();

        $this->actingAs($this->cad)->postJson('/api/cad', $this->entry($order))
            ->assertCreated()
            ->assertJsonPath('notifications', [
                ['to' => null, 'roles' => ['merchant'], 'sent' => false],
                ['to' => 'IE Lead', 'roles' => ['ie'], 'sent' => true],
            ]);

        Mail::assertSentCount(1);
        Mail::assertSent(CadEntryAddedMail::class, fn (CadEntryAddedMail $mail) => $mail->hasTo('ie@example.com'));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_consumption_reads_as_on_the_sheet(): void
    {
        $this->assertSame('—', CadEntry::formatConsumption(null, 'yds'));
        $this->assertSame('1.85 yds per piece', CadEntry::formatConsumption('1.8500', 'yds'));
        $this->assertSame('2 m per piece', CadEntry::formatConsumption('2.0000', 'm'));
        $this->assertSame('0.0005 yds per piece', CadEntry::formatConsumption('0.0005', 'yds'));
        $this->assertSame('1,234.5 m per piece', CadEntry::formatConsumption('1234.5000', 'm'));
    }
}
