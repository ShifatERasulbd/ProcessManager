<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Models\Role;
use App\Models\User;
use App\Services\SupplierReplies\IncomingMail;
use App\Services\SupplierReplies\Mailbox;
use Carbon\CarbonImmutable;
use App\Models\Permission;
use App\Services\SupplierReplies\ReplyImporter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\Fakes\FakeMailbox;
use Tests\TestCase;

/** The Email page: every order's sent emails and the whole company mailbox. */
class MailboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Merchandiser', 'email' => 'merch@example.com']);
        $this->admin->roles()->attach(Role::superAdmin());
        Storage::fake(OrderAttachment::DISK);

        $this->mailbox = new FakeMailbox;
        $this->app->instance(Mailbox::class, $this->mailbox);
    }

    private function makeOrder(string $style): Order
    {
        $order = new Order([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => $style,
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => $this->admin->id,
        ]);
        $order->forceFill(['approval' => Order::APPROVAL_APPROVED])->save();

        return $order;
    }

    private function sentEmail(Order $order, array $fields = []): OrderSupplierEmail
    {
        return OrderSupplierEmail::query()->create([
            'order_id' => $order->id,
            'from_address' => 'merch@example.com',
            'recipients' => [['email' => 'sales@alpha.test', 'name' => 'Alpha Fabrics', 'supplier_id' => null]],
            'cc' => [],
            'bcc' => ['supply@arbellagroup.com'],
            'subject' => "Costing request: Style {$order->style} - Jkt",
            'message' => 'Please quote.',
            'attachments' => [],
            'status' => OrderSupplierEmail::STATUS_SENT,
            'sent_by' => $this->admin->id,
            ...$fields,
        ]);
    }

    private function received(array $fields = []): OrderSupplierReply
    {
        static $number = 0;
        $number++;

        return OrderSupplierReply::query()->create([
            'internet_message_id' => "mail-{$number}@test",
            'from_address' => 'sales@alpha.test',
            'from_name' => 'Alpha Sales',
            'to' => [['email' => 'supply@arbellagroup.com', 'name' => null]],
            'subject' => 'Hello',
            'body' => 'Hi there.',
            'attachments' => [],
            'received_at' => now(),
            ...$fields,
        ]);
    }

    public function test_sent_lists_every_orders_emails_newest_first_with_their_order_and_reply_count(): void
    {
        $colleague = User::factory()->create(['name' => 'Colleague']);
        $first = $this->makeOrder('165');
        $second = $this->makeOrder('999');

        $old = $this->sentEmail($first, ['created_at' => now()->subDay()]);
        $mine = $this->sentEmail($second);
        $theirs = $this->sentEmail($second, ['sent_by' => $colleague->id, 'from_address' => 'colleague@example.com']);
        $failed = $this->sentEmail($first, ['status' => OrderSupplierEmail::STATUS_FAILED, 'error' => 'Refused']);
        $this->received(['order_id' => $first->id, 'order_supplier_email_id' => $old->id]);
        $this->received(['order_id' => $first->id, 'order_supplier_email_id' => $old->id]);

        $this->actingAs($this->admin)->getJson('/api/mailbox/sent')
            ->assertOk()
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('emails.*.id', [$failed->id, $theirs->id, $mine->id, $old->id])
            ->assertJsonPath('emails.3.order', ['id' => $first->id, 'style' => '165', 'item_name' => 'Jkt'])
            ->assertJsonPath('emails.3.reply_count', 2)
            ->assertJsonPath('emails.3.sender', ['id' => $this->admin->id, 'name' => 'Merchandiser']);

        $this->actingAs($this->admin)->getJson('/api/mailbox/sent?filter=mine')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$failed->id, $mine->id, $old->id]);

        $this->actingAs($this->admin)->getJson('/api/mailbox/sent?filter=failed')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$failed->id]);

        // Search reaches the order's style and the addresses, which are JSON.
        $this->actingAs($this->admin)->getJson('/api/mailbox/sent?search=999')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$theirs->id, $mine->id]);

        $this->actingAs($this->admin)->getJson('/api/mailbox/sent?search=ALPHA%20fabrics')
            ->assertOk()
            ->assertJsonCount(4, 'emails');

        // "_" and "%" are searched as themselves, not as wildcards.
        $this->actingAs($this->admin)->getJson('/api/mailbox/sent?search=%25')
            ->assertOk()
            ->assertJsonCount(0, 'emails');

        $this->actingAs($this->admin)->getJson('/api/mailbox/sent?filter=everything')->assertUnprocessable();
    }

    public function test_one_sent_email_comes_with_its_replies(): void
    {
        $order = $this->makeOrder('165');
        $email = $this->sentEmail($order);
        $reply = $this->received(['order_id' => $order->id, 'order_supplier_email_id' => $email->id, 'subject' => 'Re: price']);
        $this->received(['subject' => 'Unrelated']);

        $this->actingAs($this->admin)->getJson("/api/mailbox/sent/{$email->id}")
            ->assertOk()
            ->assertJsonPath('email.id', $email->id)
            ->assertJsonPath('email.reply_count', 1)
            ->assertJsonCount(1, 'replies')
            ->assertJsonPath('replies.0.id', $reply->id)
            ->assertJsonPath('replies.0.in_reply_to.id', $email->id);
    }

    public function test_inbox_lists_the_whole_mailbox_a_page_at_a_time_with_the_unread_count(): void
    {
        $order = $this->makeOrder('165');
        $email = $this->sentEmail($order);

        $reply = $this->received([
            'order_id' => $order->id,
            'order_supplier_email_id' => $email->id,
            'subject' => 'Re: Costing request',
            'received_at' => now()->subHour(),
        ]);
        $other = $this->received(['subject' => 'Fabric catalogue', 'from_address' => 'news@mill.test', 'read_at' => now()]);

        $this->actingAs($this->admin)->getJson('/api/mailbox/inbox')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$other->id, $reply->id])
            ->assertJsonPath('emails.0.order', null)
            ->assertJsonPath('emails.1.order.style', '165')
            ->assertJsonPath('emails.1.in_reply_to.id', $email->id)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('has_more', false);

        $this->actingAs($this->admin)->getJson('/api/mailbox/inbox?filter=unread')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$reply->id]);

        $this->actingAs($this->admin)->getJson('/api/mailbox/inbox?search=mill')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$other->id]);

        // 50 to a page.
        foreach (range(1, 49) as $minutes) {
            $this->received(['received_at' => now()->subMinutes($minutes)]);
        }

        $this->actingAs($this->admin)->getJson('/api/mailbox/inbox')
            ->assertOk()
            ->assertJsonCount(50, 'emails')
            ->assertJsonPath('has_more', true);

        $this->actingAs($this->admin)->getJson('/api/mailbox/inbox?page=2')
            ->assertOk()
            ->assertJsonPath('emails.*.id', [$reply->id])
            ->assertJsonPath('has_more', false);
    }

    public function test_check_reads_the_mailbox_then_lists_the_inbox(): void
    {
        $this->mailbox->add(new IncomingMail(...[
            'uid' => 1,
            'messageId' => 'new@mill.test',
            'references' => [],
            'fromAddress' => 'news@mill.test',
            'fromName' => 'Mill',
            'to' => [['email' => 'supply@arbellagroup.com', 'name' => null]],
            'cc' => [],
            'subject' => 'New fabric catalogue',
            'date' => CarbonImmutable::parse('2026-12-13 18:00:00+06:00'),
            'text' => 'Have a look.',
        ]));

        $this->actingAs($this->admin)->postJson('/api/mailbox/inbox/check')
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonCount(1, 'emails')
            ->assertJsonPath('emails.0.subject', 'New fabric catalogue')
            ->assertJsonPath('unread_count', 1);

        $this->mailbox->configured = false;
        $this->actingAs($this->admin)->postJson('/api/mailbox/inbox/check')
            ->assertOk()
            ->assertJsonPath('error', 'No mailbox is set up to read replies from.')
            ->assertJsonCount(1, 'emails');
    }

    public function test_opening_an_inbox_email_marks_it_read_and_its_files_are_downloaded(): void
    {
        Storage::disk(OrderAttachment::DISK)->put('supplier-replies/other/1/1-quote.html', '<script>alert(1)</script>');
        $email = $this->received([
            'attachments' => [['name' => 'quote.html', 'path' => 'supplier-replies/other/1/1-quote.html', 'size' => 25, 'mime' => 'text/html']],
        ]);

        $this->actingAs($this->admin)->patchJson("/api/mailbox/inbox/{$email->id}/read")
            ->assertOk()
            ->assertJsonPath('email.id', $email->id)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonMissingPath('email.attachments.0.path');
        $this->assertNotNull($email->fresh()->read_at);

        $response = $this->actingAs($this->admin)->get("/api/mailbox/inbox/{$email->id}/attachments/0");
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('quote.html');

        $this->actingAs($this->admin)->get("/api/mailbox/inbox/{$email->id}/attachments/1")->assertNotFound();
    }

    public function test_the_email_page_needs_the_read_orders_permission(): void
    {
        $nobody = User::factory()->create();
        $email = $this->received();

        $this->actingAs($nobody)->getJson('/api/mailbox/inbox')->assertForbidden();
        $this->actingAs($nobody)->postJson('/api/mailbox/inbox/check')->assertForbidden();
        $this->actingAs($nobody)->getJson('/api/mailbox/sent')->assertForbidden();
        $this->actingAs($nobody)->patchJson("/api/mailbox/inbox/{$email->id}/read")->assertForbidden();
        $this->assertNull($email->fresh()->read_at);
        $this->assertSame([], $this->mailbox->cursors);
    }

    /** What the array mailer was handed, as sent. */
    private function sentMessages(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(fn (SentMessage $message) => $message->getOriginalMessage())
            ->all();
    }

    public function test_replying_answers_the_sender_threaded_and_quoted_and_keeps_it_with_the_order(): void
    {
        config([
            'mail.default' => 'array',
            'mail.from' => ['address' => 'supply@arbellagroup.com', 'name' => 'Arbella'],
            'mail.supplier_emails.always_bcc' => ['supply@arbellagroup.com'],
        ]);
        $order = $this->makeOrder('165');
        $email = $this->sentEmail($order, ['internet_message_id' => 'abc-123@arbellagroup.com']);
        $reply = $this->received([
            'order_id' => $order->id,
            'order_supplier_email_id' => $email->id,
            'internet_message_id' => 'reply-1@alpha.test',
            'subject' => 'RE: Costing request: Style 165 - Jkt',
            'body' => "Price is 4.20 USD.\n\nThanks",
            'received_at' => '2026-12-13 12:00:00',
        ]);

        $response = $this->actingAs($this->admin)->post("/api/mailbox/inbox/{$reply->id}/reply", [
            'to' => ['SALES@alpha.test'],
            'cc' => ['boss@alpha.test', 'sales@alpha.test'],
            'subject' => 'RE: Costing request: Style 165 - Jkt',
            'message' => "Thanks, we accept.\n\nMerchandiser",
            'files' => [UploadedFile::fake()->create('po.pdf', 20, 'application/pdf')],
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('email.status', 'sent')
            ->assertJsonPath('email.in_reply_to_id', $reply->id)
            ->assertJsonPath('email.order.id', $order->id)
            ->assertJsonPath('email.recipients.0.email', 'sales@alpha.test')
            ->assertJsonPath('email.cc', ['boss@alpha.test'])
            ->assertJsonPath('email.bcc', ['supply@arbellagroup.com'])
            ->assertJsonPath('email.attachments', ['po.pdf'])
            ->assertJsonPath('email.message', "Thanks, we accept.\n\nMerchandiser\n\nOn Sun, 13 Dec 2026, Alpha Sales <sales@alpha.test> wrote:\n> Price is 4.20 USD.\n>\n> Thanks");

        // It goes out from the user, in the same conversation as the email it answers.
        [$message] = $this->sentMessages();
        $this->assertInstanceOf(Email::class, $message);
        $this->assertSame('merch@example.com', $message->getFrom()[0]->getAddress());
        $this->assertSame('<reply-1@alpha.test>', $message->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertSame('<abc-123@arbellagroup.com> <reply-1@alpha.test>', $message->getHeaders()->get('References')->getBodyAsString());
        $this->assertSame('supply@arbellagroup.com', $message->getBcc()[0]->getAddress());

        $sent = OrderSupplierEmail::query()->latest('id')->first();
        $this->assertSame($order->id, $sent->order_id);

        // The Inbox shows it answered; the order's own email page lists it as sent.
        $this->actingAs($this->admin)->getJson('/api/mailbox/inbox')->assertJsonPath('emails.0.answered', true);
        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/supplier-emails")->assertJsonPath('emails.0.id', $sent->id);

        // The supplier's next answer is matched to the reply, and so to the order.
        $this->mailbox->add(new IncomingMail(...[
            'uid' => 7,
            'messageId' => 'reply-2@alpha.test',
            'references' => ['abc-123@arbellagroup.com', 'reply-1@alpha.test', $sent->internet_message_id],
            'fromAddress' => 'sales@alpha.test',
            'fromName' => 'Alpha Sales',
            'to' => [['email' => 'merch@example.com', 'name' => null]],
            'cc' => [],
            'subject' => 'RE: Costing request: Style 165 - Jkt',
            'date' => CarbonImmutable::parse('2026-12-14 10:00:00+06:00'),
            'text' => 'Great, we start production.',
        ]));
        config(['mail.supplier_emails.inbox' => ['host' => 'imap.test', 'username' => 'supply@arbellagroup.com']]);
        app(ReplyImporter::class)->import();

        $next = OrderSupplierReply::query()->where('internet_message_id', 'reply-2@alpha.test')->sole();
        $this->assertSame($sent->id, $next->order_supplier_email_id);
        $this->assertSame($order->id, $next->order_id);
    }

    public function test_mail_about_no_order_is_answered_without_one(): void
    {
        config(['mail.default' => 'array', 'mail.supplier_emails.always_bcc' => []]);
        // Mail with no Message-ID of its own cannot be named in the headers.
        $other = $this->received(['internet_message_id' => 'no-id-abc', 'from_address' => 'news@mill.test', 'from_name' => null, 'received_at' => null]);

        $this->actingAs($this->admin)->postJson("/api/mailbox/inbox/{$other->id}/reply", [
            'to' => ['news@mill.test'],
            'subject' => 'Re: Hello',
            'message' => 'Please send the catalogue.',
        ])
            ->assertOk()
            ->assertJsonPath('email.order', null)
            ->assertJsonPath('email.bcc', [])
            ->assertJsonPath('email.message', "Please send the catalogue.\n\nnews@mill.test wrote:\n> Hi there.");

        [$message] = $this->sentMessages();
        $this->assertNull($message->getHeaders()->get('In-Reply-To'));
        $this->assertNull(OrderSupplierEmail::query()->sole()->order_id);
    }

    public function test_a_reply_needs_an_address_a_subject_and_a_message(): void
    {
        $email = $this->received();

        $this->actingAs($this->admin)->postJson("/api/mailbox/inbox/{$email->id}/reply", ['to' => ['not-an-address'], 'subject' => ' ', 'message' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to.0', 'subject', 'message']);

        $this->assertSame(0, OrderSupplierEmail::query()->count());
    }

    public function test_replying_needs_the_update_orders_permission(): void
    {
        config(['mail.default' => 'array']);
        $email = $this->received();
        $reader = User::factory()->create();
        $role = Role::query()->create(['name' => 'Reader', 'slug' => 'reader']);
        $role->permissions()->attach(Permission::query()->where('slug', 'read-orders')->pluck('id'));
        $reader->roles()->attach($role);

        $this->actingAs($reader)->getJson('/api/mailbox/inbox')->assertOk();
        $this->actingAs($reader)->postJson("/api/mailbox/inbox/{$email->id}/reply", [
            'to' => ['sales@alpha.test'],
            'subject' => 'Re: Hello',
            'message' => 'Hi',
        ])->assertForbidden();

        $this->assertSame([], $this->sentMessages());
    }
}
