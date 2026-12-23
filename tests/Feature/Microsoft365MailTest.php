<?php

namespace Tests\Feature;

use App\Mail\MailboxConnectedMail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Models\Role;
use App\Models\User;
use App\Services\SupplierMail\Microsoft365;
use App\Services\SupplierMail\Microsoft365SignInFailed;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use ReflectionProperty;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

/** Users' emails go out through the company's Microsoft 365, from their own mailbox, with no password of theirs. */
class Microsoft365MailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** The mailer settings the Microsoft 365 mailbox was built with, and what it sent. */
    private ?array $microsoftConfig = null;

    private ?ArrayTransport $microsoftTransport = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->user = User::factory()->create(['name' => 'Anik', 'email' => 'Anik@NewAtlantic.test']);
        $this->user->roles()->attach(Role::superAdmin());

        config([
            'mail.default' => 'array',
            'mail.from' => ['address' => 'supply@arbellagroup.com', 'name' => 'Arbella'],
            'mail.microsoft' => [
                'tenant_id' => 'tenant-1',
                'client_id' => 'client-1',
                'client_secret' => 'secret-1',
                'host' => 'smtp.office365.com',
                'port' => 587,
                'domains' => [],
            ],
        ]);
    }

    /** The real Microsoft 365 connection (tests otherwise send into the "array" mailer: see TestCase). */
    private function realMicrosoftConnection(): void
    {
        Mail::extend(Microsoft365::TRANSPORT, fn (array $config) => app(Microsoft365::class)->transport($config));
    }

    /** The Microsoft 365 mailer sends into its own array instead, recording its settings. */
    private function captureMicrosoft(?TransportInterface $transport = null): void
    {
        Mail::extend(Microsoft365::TRANSPORT, function (array $config) use ($transport) {
            $this->microsoftConfig = $config;

            return $transport ?? ($this->microsoftTransport = new ArrayTransport);
        });
    }

    private function refusing(string $answer): TransportInterface
    {
        return new class($answer) implements TransportInterface
        {
            public function __construct(private string $answer) {}

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                throw new TransportException($this->answer);
            }

            public function __toString(): string
            {
                return 'refusing';
            }
        };
    }

    private function sentByMicrosoft(): Email
    {
        $messages = $this->microsoftTransport->messages()->map(fn (SentMessage $message) => $message->getOriginalMessage())->all();
        $this->assertCount(1, $messages);

        return $messages[0];
    }

    /** Emails sent any other way than through Microsoft 365 (there should be none). */
    private function sentAnotherWay(): int
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->count();
    }

    private function received(): OrderSupplierReply
    {
        return OrderSupplierReply::query()->create([
            'internet_message_id' => uniqid('mail-').'@alpha.test',
            'from_address' => 'sales@alpha.test',
            'from_name' => 'Alpha Sales',
            'to' => [['email' => 'anik@newatlantic.test', 'name' => null]],
            'subject' => 'Price',
            'body' => 'Here is our price.',
            'attachments' => [],
            'received_at' => now(),
        ]);
    }

    private function reply()
    {
        return $this->actingAs($this->user)->postJson("/api/mailbox/inbox/{$this->received()->id}/reply", [
            'to' => ['sales@alpha.test'],
            'subject' => 'RE: Price',
            'message' => 'Thanks.',
        ]);
    }

    private function approvedOrder(): Order
    {
        $order = new Order([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '121',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => $this->user->id,
        ]);
        $order->forceFill(['approval' => Order::APPROVAL_APPROVED])->save();

        return $order;
    }

    public function test_an_order_email_goes_out_through_microsoft_365_from_the_signed_in_users_address(): void
    {
        Storage::fake(OrderAttachment::DISK);
        $this->captureMicrosoft();
        $order = $this->approvedOrder();
        Storage::disk(OrderAttachment::DISK)->put('orders/slide.png', 'png');
        $file = $order->attachments()->create([
            'type' => 'Techpack', 'original_name' => 'slide.png', 'path' => 'orders/slide.png',
            'mime_type' => 'image/png', 'size' => 3, 'uploaded_by' => $this->user->id,
        ]);

        // The compose form says how it will go.
        $this->actingAs($this->user)->getJson("/api/orders/{$order->id}/supplier-emails")
            ->assertOk()
            ->assertJsonPath('from.email', 'anik@newatlantic.test')
            ->assertJsonPath('from.via', 'microsoft365');

        $this->actingAs($this->user)->postJson("/api/orders/{$order->id}/supplier-emails", [
            'to' => ['shifat@example.com'],
            'subject' => 'Costing request: Style 121 - jkt',
            'message' => 'Please quote.',
            'attachment_ids' => [$file->id],
        ])->assertOk()->assertJsonPath('emails.0.status', 'sent');

        // Signed in to Microsoft 365 as the user's own mailbox...
        $this->assertSame('anik@newatlantic.test', $this->microsoftConfig['username']);
        $this->assertSame('smtp.office365.com', $this->microsoftConfig['host']);
        $this->assertSame(587, $this->microsoftConfig['port']);

        // ...so it is from them alone: no company Sender or envelope sender for Microsoft to refuse.
        $sent = $this->sentByMicrosoft();
        $this->assertSame('anik@newatlantic.test', $sent->getFrom()[0]->getAddress());
        $this->assertSame('Anik', $sent->getFrom()[0]->getName());
        $this->assertNull($sent->getSender());
        $this->assertNull($sent->getReturnPath());
        $this->assertSame(['slide.png'], array_map(fn ($part) => $part->getFilename(), $sent->getAttachments()));

        $record = OrderSupplierEmail::query()->sole();
        $this->assertSame('anik@newatlantic.test', $record->from_address);
        $this->assertStringEndsWith('@newatlantic.test', $record->internet_message_id);
        $this->assertSame(0, $this->sentAnotherWay());
    }

    public function test_microsoft_365_is_used_even_when_the_user_connected_a_mailbox(): void
    {
        $this->captureMicrosoft();
        $this->user->mailAccount()->create([
            'host' => 'mail.newatlantic.test', 'port' => 465, 'security' => 'ssl',
            'username' => 'anik@newatlantic.test', 'password' => 'saved-secret', 'verified_at' => now(),
        ]);

        $this->reply()->assertOk()->assertJsonPath('email.status', 'sent');

        $this->assertSame('anik@newatlantic.test', $this->sentByMicrosoft()->getFrom()[0]->getAddress());
        $this->assertSame(0, $this->sentAnotherWay());
    }

    public function test_users_outside_the_microsoft_365_domains_or_without_the_app_send_through_the_company_mail_server(): void
    {
        $this->captureMicrosoft();

        config(['mail.microsoft.domains' => ['arbellafashion.test']]);
        $this->reply()->assertOk()->assertJsonPath('email.status', 'sent');

        config(['mail.microsoft.domains' => [], 'mail.microsoft.client_secret' => '']);
        $this->reply()->assertOk()->assertJsonPath('email.status', 'sent');

        $this->assertNull($this->microsoftConfig);

        // Still from the address the user signs in with.
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn (SentMessage $message) => $message->getOriginalMessage())->all();
        $this->assertCount(2, $sent);
        foreach ($sent as $message) {
            $this->assertSame('anik@newatlantic.test', $message->getFrom()[0]->getAddress());
            $this->assertSame('Anik', $message->getFrom()[0]->getName());
        }

        $record = OrderSupplierEmail::query()->latest('id')->first();
        $this->assertSame('anik@newatlantic.test', $record->from_address);
        $this->assertStringEndsWith('@newatlantic.test', $record->internet_message_id);
    }

    public function test_the_connection_signs_in_as_the_app_with_xoauth2_only_and_keeps_its_token(): void
    {
        $this->realMicrosoftConnection();
        Http::fake(['login.microsoftonline.com/*' => Http::response(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'token-abc'])]);

        $transport = Mail::createSymfonyTransport(['transport' => Microsoft365::TRANSPORT, 'username' => 'anik@newatlantic.test']);

        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame('anik@newatlantic.test', $transport->getUsername());
        $this->assertSame('token-abc', $transport->getPassword());
        $this->assertTrue($transport->isTlsRequired());
        $this->assertSame('smtp.office365.com', $transport->getStream()->getHost());
        $this->assertSame(587, $transport->getStream()->getPort());
        $authenticators = (new ReflectionProperty(EsmtpTransport::class, 'authenticators'))->getValue($transport);
        $this->assertCount(1, $authenticators);
        $this->assertInstanceOf(XOAuth2Authenticator::class, $authenticators[0]);

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://login.microsoftonline.com/tenant-1/oauth2/v2.0/token'
            && $request['grant_type'] === 'client_credentials'
            && $request['client_id'] === 'client-1'
            && $request['client_secret'] === 'secret-1'
            && $request['scope'] === 'https://outlook.office365.com/.default');

        // The next email reuses the token; a new client secret gets its own.
        Mail::createSymfonyTransport(['transport' => Microsoft365::TRANSPORT, 'username' => 'other@newatlantic.test']);
        Http::assertSentCount(1);
        config(['mail.microsoft.client_secret' => 'secret-2']);
        Mail::createSymfonyTransport(['transport' => Microsoft365::TRANSPORT, 'username' => 'anik@newatlantic.test']);
        Http::assertSentCount(2);
    }

    public function test_a_refused_app_sign_in_saves_the_email_failed_and_sends_nothing_another_way(): void
    {
        $this->realMicrosoftConnection();
        Http::fake(['login.microsoftonline.com/*' => Http::response([
            'error' => 'invalid_client',
            'error_description' => "AADSTS7000215: Invalid client secret provided.\r\nTrace ID: 1234\r\nTimestamp: 2026-12-14",
        ], 401)]);

        $this->reply()->assertStatus(502)->assertJsonPath('email.status', 'failed');

        $this->assertSame(
            "The system could not sign in to Microsoft 365. Microsoft refused the app's sign-in: AADSTS7000215: Invalid client secret provided. "
                .'Ask your Microsoft 365 administrator to check the MAIL_MICROSOFT_ settings.',
            OrderSupplierEmail::query()->sole()->error,
        );
        $this->assertSame(0, $this->sentAnotherWay());
    }

    public function test_a_mailbox_microsoft_365_will_not_send_for_is_explained_and_not_sent_another_way(): void
    {
        $this->captureMicrosoft($this->refusing('Expected response code "235" but got code "535", with message "535 5.7.3 Authentication unsuccessful".'));

        $this->reply()->assertStatus(502)->assertJsonPath('email.status', 'failed');

        $this->assertSame(
            'Microsoft 365 did not let the system send as anik@newatlantic.test. Ask your Microsoft 365 administrator to give the app access to this mailbox.',
            OrderSupplierEmail::query()->sole()->error,
        );
        $this->assertSame(0, $this->sentAnotherWay());

        $this->assertSame(
            'Microsoft 365 has Authenticated SMTP turned off for anik@newatlantic.test. Ask your Microsoft 365 administrator to turn it on for this mailbox.',
            Microsoft365::describe(new TransportException('535 5.7.139 Authentication unsuccessful, SmtpClientAuthentication is disabled for the Mailbox.'), 'anik@newatlantic.test'),
        );
        $this->assertStringStartsWith(
            'The system could not sign in to Microsoft 365.',
            Microsoft365::describe(new Microsoft365SignInFailed('x'), 'anik@newatlantic.test'),
        );
    }

    public function test_the_profile_says_microsoft_365_sends_for_the_user_and_its_test_email_goes_through_it(): void
    {
        $this->actingAs($this->user)->getJson('/api/profile/mail-account')
            ->assertOk()
            ->assertJsonPath('microsoft365', true)
            ->assertJsonPath('account', null);

        Mail::fake();
        $this->actingAs($this->user)->postJson('/api/profile/mail-account/test')
            ->assertOk()
            ->assertJsonPath('to', 'Anik@NewAtlantic.test');

        Mail::assertSent(MailboxConnectedMail::class, fn (MailboxConnectedMail $mail) => $mail->mailer === "microsoft365-{$this->user->id}");
    }
}
