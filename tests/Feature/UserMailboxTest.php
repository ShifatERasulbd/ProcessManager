<?php

namespace Tests\Feature;

use App\Mail\MailboxConnectedMail;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Models\Role;
use App\Models\User;
use App\Models\UserMailAccount;
use App\Services\SupplierMail\UserMailbox;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

/** A user's own mailbox: without Microsoft 365, their emails go out through it, from their own address. */
class UserMailboxTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** Stands in for signing in to a mail server: records the settings, answers $answer. */
    private UserMailbox $checker;

    /** The mailer settings the user's mailbox was built with, and what it sent. */
    private ?array $mailboxConfig = null;

    private ?ArrayTransport $mailboxTransport = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->withoutMicrosoft365();
        $this->user = User::factory()->create(['name' => 'Anik', 'email' => 'anik@newatlantic.test']);
        $this->user->roles()->attach(Role::superAdmin());

        $this->checker = new class extends UserMailbox
        {
            public array $seen = [];

            public ?string $answer = null;

            public function verify(array $settings): ?string
            {
                $this->seen[] = $settings;

                return $this->answer;
            }
        };
        $this->app->instance(UserMailbox::class, $this->checker);
    }

    private function connect(array $fields = []): UserMailAccount
    {
        // actingAs() keeps this same instance across requests: forget a mailbox it already looked up.
        $this->user->unsetRelation('mailAccount');

        return $this->user->mailAccount()->create([
            'host' => 'mail.newatlantic.test',
            'port' => 465,
            'security' => 'ssl',
            'username' => 'anik@newatlantic.test',
            'password' => 'saved-secret',
            'verified_at' => now(),
            ...$fields,
        ]);
    }

    /** Any SMTP mailer (the user's mailbox) sends into an array instead, recording its settings. */
    private function captureMailbox(?TransportInterface $transport = null): void
    {
        Mail::extend('smtp', function (array $config) use ($transport) {
            $this->mailboxConfig = $config;

            return $transport ?? ($this->mailboxTransport = new ArrayTransport);
        });
    }

    private function received(): OrderSupplierReply
    {
        return OrderSupplierReply::query()->create([
            'internet_message_id' => 'mail-1@alpha.test',
            'from_address' => 'sales@alpha.test',
            'from_name' => 'Alpha Sales',
            'to' => [['email' => 'supply@arbellagroup.com', 'name' => null]],
            'subject' => 'Price',
            'body' => 'Here is our price.',
            'attachments' => [],
            'received_at' => now(),
        ]);
    }

    private function reply(OrderSupplierReply $reply)
    {
        return $this->actingAs($this->user)->postJson("/api/mailbox/inbox/{$reply->id}/reply", [
            'to' => ['sales@alpha.test'],
            'subject' => 'RE: Price',
            'message' => 'Thanks.',
        ]);
    }

    public function test_connecting_signs_in_first_then_keeps_the_password_encrypted_and_never_shows_it(): void
    {
        $this->actingAs($this->user)->putJson('/api/profile/mail-account', [
            'host' => ' Mail.NewAtlantic.test ',
            'port' => 465,
            'security' => 'ssl',
            'username' => 'anik@newatlantic.test',
            'password' => 'my-secret',
        ])
            ->assertOk()
            ->assertJsonPath('account.host', 'mail.newatlantic.test')
            ->assertJsonPath('account.username', 'anik@newatlantic.test')
            ->assertJsonMissingPath('account.password');

        $this->assertSame('my-secret', $this->checker->seen[0]['password']);
        $stored = DB::table('user_mail_accounts')->where('user_id', $this->user->id)->value('password');
        $this->assertNotSame('my-secret', $stored);
        $this->assertSame('my-secret', $this->user->refresh()->mailAccount->password);

        $this->actingAs($this->user)->getJson('/api/profile/mail-account')
            ->assertOk()
            ->assertJsonPath('account.port', 465)
            ->assertJsonMissingPath('account.password');
        $this->actingAs($this->user)->getJson('/api/user')->assertJsonPath('mailbox_connected', true);
    }

    public function test_a_mailbox_that_refuses_the_login_is_not_saved(): void
    {
        $this->checker->answer = 'The mail server did not accept this username and password.';

        $this->actingAs($this->user)->putJson('/api/profile/mail-account', [
            'host' => 'mail.newatlantic.test',
            'port' => 587,
            'security' => 'starttls',
            'username' => 'anik@newatlantic.test',
            'password' => 'wrong',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.connection.0', 'The mail server did not accept this username and password.');

        $this->assertDatabaseCount('user_mail_accounts', 0);
    }

    public function test_the_saved_password_is_only_reused_for_the_same_server_and_username(): void
    {
        $this->connect();
        $same = ['host' => 'mail.newatlantic.test', 'port' => 587, 'security' => 'starttls', 'username' => 'anik@newatlantic.test'];

        // Same login, new port: the saved password is used to check it.
        $this->actingAs($this->user)->putJson('/api/profile/mail-account', $same)->assertOk()->assertJsonPath('account.port', 587);
        $this->assertSame('saved-secret', $this->checker->seen[0]['password']);

        // Another server: the password must be typed again, never sent to it unasked.
        $this->actingAs($this->user)->putJson('/api/profile/mail-account', [...$same, 'host' => 'smtp.elsewhere.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->assertCount(1, $this->checker->seen);
    }

    public function test_only_public_smtp_servers_and_ports_are_accepted(): void
    {
        $this->actingAs($this->user)->putJson('/api/profile/mail-account', [
            'host' => 'localhost',
            'port' => 22,
            'security' => 'none',
            'username' => '',
            'password' => 'x',
        ])->assertJsonValidationErrors(['host', 'port', 'security', 'username']);

        $this->assertSame([], $this->checker->seen);
        $this->assertNotNull(UserMailbox::blockedHost('127.0.0.1'));
        $this->assertNotNull(UserMailbox::blockedHost('192.168.1.10'));
        $this->assertNull(UserMailbox::blockedHost('93.184.216.34'));
    }

    public function test_supplier_emails_go_out_through_the_users_own_mailbox_from_their_address(): void
    {
        config([
            'mail.default' => 'array',
            'mail.from' => ['address' => 'supply@arbellagroup.com', 'name' => 'AVANT'],
            'mail.supplier_emails.always_bcc' => ['supply@arbellagroup.com'],
            'mail.supplier_emails.inbox' => ['host' => 'imap.test', 'username' => 'supply@arbellagroup.com'],
        ]);
        $this->connect();
        $this->captureMailbox();

        $this->reply($this->received())->assertOk()->assertJsonPath('email.status', 'sent');

        // Signed in to the user's own mail server...
        $this->assertSame('mail.newatlantic.test', $this->mailboxConfig['host']);
        $this->assertSame('smtps', $this->mailboxConfig['scheme']);
        $this->assertSame('anik@newatlantic.test', $this->mailboxConfig['username']);
        $this->assertSame('saved-secret', $this->mailboxConfig['password']);

        // ...from their address, with no company Sender; replies still reach the company Inbox.
        [$sent] = $this->mailboxTransport->messages()->map(fn (SentMessage $message) => $message->getOriginalMessage())->all();
        $this->assertInstanceOf(Email::class, $sent);
        $this->assertSame('anik@newatlantic.test', $sent->getFrom()[0]->getAddress());
        $this->assertNull($sent->getSender());
        $this->assertNull($sent->getReturnPath());
        $this->assertSame(['anik@newatlantic.test', 'supply@arbellagroup.com'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));
        $this->assertSame('supply@arbellagroup.com', $sent->getBcc()[0]->getAddress());

        $record = OrderSupplierEmail::query()->sole();
        $this->assertSame('anik@newatlantic.test', $record->from_address);
        $this->assertStringEndsWith('@newatlantic.test', $record->internet_message_id);

        // Nothing went through the company account.
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_without_a_mailbox_it_goes_out_through_the_company_account_from_the_users_address(): void
    {
        config([
            'mail.default' => 'array',
            'mail.from' => ['address' => 'supply@arbellagroup.com', 'name' => 'AVANT'],
            'mail.supplier_emails.inbox' => ['host' => 'imap.test', 'username' => 'supply@arbellagroup.com'],
        ]);

        $this->reply($this->received())->assertOk()->assertJsonPath('email.status', 'sent');

        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('anik@newatlantic.test', $sent->getFrom()[0]->getAddress());
        $this->assertSame('Anik', $sent->getFrom()[0]->getName());
        // Replies reach the user and the company Inbox.
        $this->assertSame(['anik@newatlantic.test', 'supply@arbellagroup.com'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));

        $record = OrderSupplierEmail::query()->sole();
        $this->assertSame('anik@newatlantic.test', $record->from_address);
        $this->assertNull($record->error);
    }

    public function test_the_test_email_needs_a_mailbox_of_ones_own(): void
    {
        $this->actingAs($this->user)->postJson('/api/profile/mail-account/test')
            ->assertStatus(422);
    }

    public function test_an_email_the_mailbox_refuses_is_saved_failed_and_not_sent_through_the_company_account(): void
    {
        config(['mail.default' => 'array']);
        $this->connect();
        $this->captureMailbox(new class implements TransportInterface
        {
            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                throw new TransportException('Expected response code "235" but got code "535", with message "535 Incorrect authentication data".');
            }

            public function __toString(): string
            {
                return 'refusing';
            }
        });

        $this->reply($this->received())->assertStatus(502)->assertJsonPath('email.status', 'failed');

        $this->assertSame(
            'Your mailbox (mail.newatlantic.test) did not send it. The mail server did not accept this username and password. Check it on your profile.',
            OrderSupplierEmail::query()->sole()->error,
        );
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_a_test_email_goes_to_the_user_through_their_mailbox(): void
    {
        Mail::fake();
        $this->actingAs($this->user)->postJson('/api/profile/mail-account/test')->assertUnprocessable();

        $this->connect();
        $this->actingAs($this->user)->postJson('/api/profile/mail-account/test')
            ->assertOk()
            ->assertJsonPath('to', 'anik@newatlantic.test');

        Mail::assertSent(MailboxConnectedMail::class, fn (MailboxConnectedMail $mail) => $mail->hasTo('anik@newatlantic.test')
            && $mail->mailer === "mailbox-{$this->user->id}");
    }

    public function test_disconnecting_or_deleting_the_user_removes_the_mailbox(): void
    {
        $this->connect();
        $this->actingAs($this->user)->deleteJson('/api/profile/mail-account')->assertOk()->assertJsonPath('account', null);
        $this->assertDatabaseCount('user_mail_accounts', 0);

        $this->connect();
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::superAdmin());
        $this->actingAs($admin)->deleteJson("/api/users/{$this->user->id}")->assertOk();
        $this->assertDatabaseCount('user_mail_accounts', 0);
    }
}
