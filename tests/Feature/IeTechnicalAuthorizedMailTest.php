<?php

namespace Tests\Feature;

use App\Mail\IeTechnicalAuthorizedMail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Signatures;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\TestCase;

/** When IE & Technical authorize an order's report, the person who created the order is emailed. */
class IeTechnicalAuthorizedMailTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private User $ie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->creator = $this->userWith(['read-orders', 'create-orders'], ['name' => 'Merchandiser', 'email' => 'merch@example.com']);
        $this->ie = $this->userWith(['read-ie-technical', 'update-ie-technical'], ['name' => 'IE Lead']);
    }

    private function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    /** Created on 15 Dec in Dhaka, so SMV & CM are requested from IE that day. */
    private function makeOrder(): Order
    {
        return Order::query()->forceCreate([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Lefties'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '123',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 2000,
            'inquiry_date' => '2026-12-13',
            'costing_requested_date' => '2026-12-17',
            'created_by' => $this->creator->id,
            'created_at' => '2026-12-15 04:00:00',
        ]);
    }

    /** SMV & CM saved on 19 Dec in Dhaka, so that is the day they were received. */
    private function report(array $fields = []): array
    {
        $this->travelTo(now()->setDate(2026, 12, 19)->setTime(4, 0));

        return [
            'smv' => '20',
            'cm' => '1.5',
            ...$fields,
        ];
    }

    public function test_authorizing_the_report_emails_the_order_creator_once(): void
    {
        Mail::fake();
        $order = $this->makeOrder();

        // Entered without authorization: nothing to tell yet.
        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", $this->report())
            ->assertOk()
            ->assertJsonPath('notification', null);
        Mail::assertNothingSent();

        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", $this->report(['authorized' => true]))
            ->assertOk()
            ->assertJsonPath('notification', ['sent' => true, 'to' => 'Merchandiser']);

        Mail::assertSent(IeTechnicalAuthorizedMail::class, function (IeTechnicalAuthorizedMail $mail) use ($order) {
            return $mail->hasTo('merch@example.com')
                && $mail->hasFrom($this->ie->email, 'IE Lead')
                && $mail->order->is($order)
                && $mail->authorizedBy->is($this->ie)
                && $mail->hasSubject("IE Technical report authorized: style 123 (order #{$order->id})");
        });

        // Later saves of an authorized report send nothing more.
        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", $this->report(['authorized' => true, 'cm' => '1.6']))
            ->assertOk()
            ->assertJsonPath('notification', null);
        Mail::assertSentCount(1);

        // Taken back and authorized again: a new email.
        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", ['authorized' => false])->assertOk();
        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", ['authorized' => true])
            ->assertJsonPath('notification.sent', true);
        Mail::assertSentCount(2);
    }

    public function test_the_email_has_the_report_and_the_signature(): void
    {
        Storage::fake(Signatures::DISK);
        $order = $this->makeOrder();
        $this->actingAs($this->ie)->post('/api/profile/signature', [
            'signature' => UploadedFile::fake()->createWithContent(
                'signature.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='),
            ),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", $this->report(['use_my_signature' => true]))->assertOk();

        $report = IeTechnical::query()->sole();
        $order->load(['creator', 'buyingOffice', 'customer']);
        $mail = new IeTechnicalAuthorizedMail($order, $report, $this->ie);

        $html = $mail->render();
        $this->assertStringContainsString('Hello Merchandiser,', $html);
        $this->assertStringContainsString('IE Lead has authorized the IE Technical report', $html);
        $this->assertStringContainsString('20.00', $html);
        $this->assertStringContainsString('$1.50', $html);
        // 15 Dec to 19 Dec is 4 days against a 3-day deadline.
        $this->assertStringContainsString('1 day delay', $html);
        $this->assertStringContainsString("/order/{$order->id}", $html);
        $this->assertStringContainsString('alt="Signature of IE Lead"', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        $mail->assertSeeInText('Hello Merchandiser,')
            ->assertSeeInText('SMV received: 20.00')
            ->assertSeeInText('Delay or advance: 1 day delay (3-day deadline)')
            ->assertSeeInText('Authorized by: IE Lead (signed)');
    }

    public function test_a_mail_failure_is_logged_and_the_report_is_still_saved(): void
    {
        $this->microsoft365Unreachable();
        Log::spy();
        $order = $this->makeOrder();

        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", $this->report(['authorized' => true]))
            ->assertOk()
            ->assertJsonPath('order.ie_technical.authorized_on', '2026-12-19')
            ->assertJsonPath('notification', ['sent' => false, 'to' => 'Merchandiser']);

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'could not be sent to merch@example.com')
            && $context['order_id'] === $order->id
            && $context['exception'] instanceof TransportExceptionInterface);
    }

    public function test_nothing_is_sent_when_the_creator_is_gone(): void
    {
        Mail::fake();
        Log::spy();
        $order = $this->makeOrder();
        $this->creator->delete();

        $this->actingAs($this->ie)->putJson("/api/ie-technical/{$order->id}", $this->report(['authorized' => true]))
            ->assertOk()
            ->assertJsonPath('notification', ['sent' => false, 'to' => null]);

        Mail::assertNothingSent();
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_variance_reads_as_in_the_sheet(): void
    {
        $this->assertSame('—', IeTechnicalAuthorizedMail::describeVariance(null));
        $this->assertSame('On time', IeTechnicalAuthorizedMail::describeVariance(0));
        $this->assertSame('1 day delay', IeTechnicalAuthorizedMail::describeVariance(1));
        $this->assertSame('2 days advance', IeTechnicalAuthorizedMail::describeVariance(-2));
    }
}
