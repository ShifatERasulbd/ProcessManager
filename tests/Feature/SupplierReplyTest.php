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
use App\Services\SupplierReplies\ImapMailbox;
use App\Services\SupplierReplies\IncomingMail;
use App\Services\SupplierReplies\Mailbox;
use App\Services\SupplierReplies\ReplyImporter;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Fakes\FakeMailbox;
use Tests\TestCase;

class SupplierReplyTest extends TestCase
{
    use RefreshDatabase;

    private const SENT_ID = 'abc-123@arbellagroup.com';

    private User $admin;

    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Merchandiser', 'email' => 'merch@example.com']);
        $this->admin->roles()->attach(Role::superAdmin());
        Storage::fake(OrderAttachment::DISK);
        config([
            'mail.from' => ['address' => 'supply@arbellagroup.com', 'name' => 'Arbella'],
            'mail.supplier_emails.always_bcc' => ['supply@arbellagroup.com'],
            'mail.supplier_emails.inbox' => [
                'host' => 'imap.test',
                'port' => 993,
                'encryption' => 'ssl',
                'validate_cert' => true,
                'username' => 'supply@arbellagroup.com',
                'password' => 'secret',
                'folder' => 'INBOX',
            ],
        ]);

        $this->mailbox = new FakeMailbox;
        $this->app->instance(Mailbox::class, $this->mailbox);
    }

    private function makeOrder(string $style = '165'): Order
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
            'subject' => 'Costing request: Style 165 - Jkt',
            'message' => 'Please quote.',
            'attachments' => [],
            'status' => OrderSupplierEmail::STATUS_SENT,
            'internet_message_id' => self::SENT_ID,
            'sent_by' => $this->admin->id,
            ...$fields,
        ]);
    }

    /** A supplier's reply to the email, unless $fields say otherwise. */
    private function incoming(int $uid, array $fields = []): IncomingMail
    {
        return new IncomingMail(...[
            'uid' => $uid,
            'messageId' => "reply-{$uid}@alpha.test",
            'references' => [self::SENT_ID],
            'fromAddress' => 'sales@alpha.test',
            'fromName' => 'Alpha Sales',
            'to' => [['email' => 'merch@example.com', 'name' => 'Merchandiser'], ['email' => 'supply@arbellagroup.com', 'name' => null]],
            'cc' => [],
            'subject' => 'Re: Costing request: Style 165 - Jkt',
            'date' => CarbonImmutable::parse('2026-12-13 18:00:00+06:00'),
            'text' => "Our price is 4.20 USD, lead time 45 days.\r\n\r\nOn Sun, Merchandiser wrote:\r\n> Please quote.",
            ...$fields,
        ]);
    }

    private function import(): ?int
    {
        return app(ReplyImporter::class)->import();
    }

    public function test_a_reply_naming_the_email_is_saved_with_its_order_and_files_and_other_mail_without_one(): void
    {
        $order = $this->makeOrder();
        $email = $this->sentEmail($order);

        $this->mailbox->add(
            // The mailbox's Bcc copy of the email itself.
            $this->incoming(1, ['messageId' => self::SENT_ID, 'references' => [], 'fromAddress' => 'merch@example.com', 'subject' => $email->subject]),
            // Unrelated mail.
            $this->incoming(2, ['references' => [], 'subject' => 'Your hosting invoice', 'fromAddress' => 'billing@host.test']),
            $this->incoming(3, ['attachments' => [
                ['name' => 'quote.pdf', 'mime' => 'application/pdf', 'content' => '%PDF quote', 'inline' => false],
                ['name' => 'logo.png', 'mime' => 'image/png', 'content' => str_repeat('x', 2_000), 'inline' => true],
                ['name' => 'fabric/swatch?.jpg', 'mime' => 'image/jpeg', 'content' => str_repeat('y', 30_000), 'inline' => true],
            ]]),
        );

        $this->assertSame(2, $this->import());

        // The Bcc copy of the email itself is not saved, or downloaded.
        $this->assertSame([2, 3], $this->mailbox->fetched);
        $this->assertSame(1, $this->mailbox->closed);

        // Mail that answers no order email is kept without an order ("Other").
        $invoice = OrderSupplierReply::query()->where('internet_message_id', 'reply-2@alpha.test')->sole();
        $this->assertNull($invoice->order_id);
        $this->assertNull($invoice->order_supplier_email_id);
        $this->assertSame('Your hosting invoice', $invoice->subject);

        $reply = OrderSupplierReply::query()->where('internet_message_id', 'reply-3@alpha.test')->sole();
        $this->assertSame($order->id, $reply->order_id);
        $this->assertSame($email->id, $reply->order_supplier_email_id);
        $this->assertSame('reply-3@alpha.test', $reply->internet_message_id);
        $this->assertSame('sales@alpha.test', $reply->from_address);
        $this->assertSame('Alpha Sales', $reply->from_name);
        $this->assertSame('Re: Costing request: Style 165 - Jkt', $reply->subject);
        $this->assertSame("Our price is 4.20 USD, lead time 45 days.\n\nOn Sun, Merchandiser wrote:\n> Please quote.", $reply->body);
        $this->assertSame('2026-12-13 12:00:00', $reply->received_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($reply->read_at);

        // The signature logo is dropped; the other files are kept, with safe names.
        $this->assertSame(['quote.pdf', 'swatch_.jpg'], array_column($reply->attachments, 'name'));
        Storage::disk(OrderAttachment::DISK)->assertExists($reply->attachments[0]['path']);
        $this->assertSame('%PDF quote', Storage::disk(OrderAttachment::DISK)->get($reply->attachments[0]['path']));
        $this->assertStringStartsWith("supplier-replies/{$order->id}/{$reply->id}/", $reply->attachments[1]['path']);

        // The next run carries on after the last message and saves nothing twice.
        $this->assertSame(0, $this->import());
        $this->assertSame(['uidvalidity' => 1, 'uid' => 3], end($this->mailbox->cursors));
        $this->assertSame(2, OrderSupplierReply::query()->count());
    }

    public function test_an_email_sent_before_message_ids_were_kept_learns_its_own_from_its_copy_and_gets_its_replies(): void
    {
        $order = $this->makeOrder();
        $this->travelTo(CarbonImmutable::parse('2026-12-13 11:19:36', 'UTC'));
        $email = $this->sentEmail($order, ['internet_message_id' => null, 'from_address' => 'it1@arbellafashion.com']);
        $this->travelBack();

        $this->mailbox->add(
            // The mailbox's Bcc copy, a few seconds after the email was saved.
            $this->incoming(8, [
                'messageId' => '4b7616a8@arbellagroup.com',
                'references' => [],
                'fromAddress' => 'it1@arbellafashion.com',
                'subject' => 'Costing request: Style 165 - Jkt',
                'date' => CarbonImmutable::parse('2026-12-13 11:19:40', 'UTC'),
            ]),
            // A reply naming that copy's Message-ID.
            $this->incoming(9, ['references' => ['902a6a93@arbellagroup.com', '4b7616a8@arbellagroup.com']]),
        );

        $this->assertSame(1, $this->import());

        $this->assertSame('4b7616a8@arbellagroup.com', $email->fresh()->internet_message_id);
        $reply = OrderSupplierReply::query()->sole();
        $this->assertSame('reply-9@alpha.test', $reply->internet_message_id);
        $this->assertSame($email->id, $reply->order_supplier_email_id);
        $this->assertSame($order->id, $reply->order_id);
    }

    public function test_replies_in_the_thread_and_re_subjects_from_recipients_are_matched(): void
    {
        $order = $this->makeOrder();
        $email = $this->sentEmail($order);

        $this->mailbox->add(
            $this->incoming(1),
            // A reply to that reply names it, not the email.
            $this->incoming(2, ['references' => ['reply-1@alpha.test']]),
            // A mail program that drops the headers, but keeps a "RE:" subject.
            $this->incoming(3, ['references' => [], 'subject' => 'RE: Fwd: costing request:  style 165 - jkt']),
            // The same subject from someone the email did not go to.
            $this->incoming(4, ['references' => [], 'fromAddress' => 'stranger@other.test']),
            // The same subject without "Re:" is not a reply.
            $this->incoming(5, ['references' => [], 'subject' => 'Costing request: Style 165 - Jkt']),
        );

        $this->assertSame(5, $this->import());
        $this->assertSame(
            ['reply-1@alpha.test', 'reply-2@alpha.test', 'reply-3@alpha.test'],
            OrderSupplierReply::query()->where('order_supplier_email_id', $email->id)->orderBy('id')->pluck('internet_message_id')->all(),
        );
        // The others are kept too, without an order.
        $this->assertSame(
            ['reply-4@alpha.test', 'reply-5@alpha.test'],
            OrderSupplierReply::query()->whereNull('order_id')->orderBy('id')->pluck('internet_message_id')->all(),
        );
    }

    public function test_an_html_only_reply_is_saved_as_text(): void
    {
        $this->sentEmail($this->makeOrder());
        $this->mailbox->add($this->incoming(1, [
            'text' => '',
            'html' => '<html><head><style>p{color:red}</style></head><body><p>Price: <b>4.20</b> &amp; up</p><div>Lead&nbsp;time 45 days</div></body></html>',
        ]));

        $this->import();

        $this->assertSame("Price: 4.20 & up\nLead time 45 days", OrderSupplierReply::query()->sole()->body);
    }

    public function test_mail_is_kept_before_any_supplier_email_has_gone_out(): void
    {
        $this->mailbox->add($this->incoming(1, ['references' => [], 'subject' => 'Price list 2027']));

        $this->assertSame(1, $this->import());
        $this->assertNull(OrderSupplierReply::query()->sole()->order_id);
    }

    public function test_a_reply_that_cannot_be_saved_is_tried_again_then_skipped(): void
    {
        Log::spy();
        $this->sentEmail($this->makeOrder());
        $this->mailbox->add($this->incoming(1), $this->incoming(2), $this->incoming(3));
        $this->mailbox->brokenUids = [2 => true];

        foreach ([1, 2] as $try) {
            try {
                $this->import();
                $this->fail("Try {$try} should have failed.");
            } catch (RuntimeException $exception) {
                $this->assertSame('Message 2 could not be read.', $exception->getMessage());
            }
            // The cursor stops before the broken reply, so the next run tries it again.
            $this->assertSame(['uidvalidity' => 1, 'uid' => 1], Cache::get(ReplyImporter::CURSOR_KEY));
        }

        // The third failure skips it, so it cannot hold up the replies after it.
        $this->assertSame(1, $this->import());
        $this->assertSame(['reply-1@alpha.test', 'reply-3@alpha.test'], OrderSupplierReply::query()->orderBy('id')->pluck('internet_message_id')->all());
        $this->assertSame(['uidvalidity' => 1, 'uid' => 3], Cache::get(ReplyImporter::CURSOR_KEY));
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_contains($message, 'Gave up'))->once();
    }

    public function test_check_reads_the_mailbox_at_most_every_30_seconds_and_lists_the_orders_replies(): void
    {
        $order = $this->makeOrder();
        $this->sentEmail($order);
        $other = $this->makeOrder('999');
        $this->sentEmail($other, ['internet_message_id' => 'other@arbellagroup.com', 'subject' => 'Costing request: Style 999 - Jkt']);

        $this->mailbox->add(
            $this->incoming(1, ['attachments' => [['name' => 'quote.pdf', 'mime' => 'application/pdf', 'content' => '%PDF', 'inline' => false]]]),
            $this->incoming(2, ['references' => ['other@arbellagroup.com'], 'subject' => 'Re: Costing request: Style 999 - Jkt']),
            $this->incoming(4, ['references' => [], 'subject' => 'New fabric catalogue', 'fromAddress' => 'news@mill.test']),
        );

        $this->actingAs($this->admin)->postJson("/api/orders/{$order->id}/supplier-replies/check")
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonCount(1, 'replies')
            ->assertJsonPath('replies.0.from_address', 'sales@alpha.test')
            ->assertJsonPath('replies.0.from_name', 'Alpha Sales')
            ->assertJsonPath('replies.0.subject', 'Re: Costing request: Style 165 - Jkt')
            ->assertJsonPath('replies.0.attachments', [['index' => 0, 'name' => 'quote.pdf', 'size' => 4, 'mime' => 'application/pdf']])
            ->assertJsonPath('replies.0.read_at', null)
            ->assertJsonMissingPath('replies.0.attachments.0.path')
            // Mail answering no order email shows on every order's page.
            ->assertJsonCount(1, 'other')
            ->assertJsonPath('other.0.subject', 'New fabric catalogue')
            ->assertJsonPath('other.0.order_id', null);

        // A new reply arrives (new mail gets a higher UID), but the mailbox was read moments ago.
        $this->mailbox->add($this->incoming(5));
        $this->actingAs($this->admin)->postJson("/api/orders/{$order->id}/supplier-replies/check")
            ->assertOk()
            ->assertJsonCount(1, 'replies');
        $this->assertCount(1, $this->mailbox->cursors);

        $this->travel(31)->seconds();
        $this->actingAs($this->admin)->postJson("/api/orders/{$order->id}/supplier-replies/check")
            ->assertOk()
            ->assertJsonCount(2, 'replies');

        $this->actingAs($this->admin)->getJson("/api/orders/{$other->id}/supplier-replies")
            ->assertOk()
            ->assertJsonCount(1, 'other')
            ->assertJsonCount(1, 'replies')
            ->assertJsonPath('replies.0.subject', 'Re: Costing request: Style 999 - Jkt');
    }

    public function test_check_reports_a_mailbox_error_and_still_lists_saved_replies(): void
    {
        $order = $this->makeOrder();
        $this->sentEmail($order);
        $this->mailbox->add($this->incoming(1));
        $this->import();

        $this->mailbox->failWith = new RuntimeException('AUTHENTICATIONFAILED');
        Cache::flush();

        $this->actingAs($this->admin)->postJson("/api/orders/{$order->id}/supplier-replies/check")
            ->assertOk()
            ->assertJsonPath('error', 'Could not check the mailbox for new replies: AUTHENTICATIONFAILED')
            ->assertJsonCount(1, 'replies');

        $this->mailbox->configured = false;
        $this->actingAs($this->admin)->postJson("/api/orders/{$order->id}/supplier-replies/check")
            ->assertOk()
            ->assertJsonPath('error', 'No mailbox is set up to read replies from.');
    }

    public function test_opening_a_reply_marks_it_read_and_its_files_are_downloaded(): void
    {
        $order = $this->makeOrder();
        $this->sentEmail($order);
        $this->mailbox->add($this->incoming(1, ['attachments' => [
            ['name' => 'quote.html', 'mime' => 'text/html', 'content' => '<script>alert(1)</script>', 'inline' => false],
        ]]));
        $this->import();
        $reply = OrderSupplierReply::query()->sole();

        $this->actingAs($this->admin)->patchJson("/api/orders/{$order->id}/supplier-replies/{$reply->id}/read")
            ->assertOk()
            ->assertJsonPath('reply.id', $reply->id);
        $this->assertNotNull($reply->fresh()->read_at);

        // A file from outside is always downloaded, never shown as a page of the app.
        $response = $this->actingAs($this->admin)->get("/api/orders/{$order->id}/supplier-replies/{$reply->id}/attachments/0");
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('quote.html');
        $this->assertSame('<script>alert(1)</script>', $response->streamedContent());

        $this->actingAs($this->admin)->get("/api/orders/{$order->id}/supplier-replies/{$reply->id}/attachments/1")->assertNotFound();

        // A reply is only reachable through its own order.
        $other = $this->makeOrder('999');
        $this->actingAs($this->admin)->patchJson("/api/orders/{$other->id}/supplier-replies/{$reply->id}/read")->assertNotFound();
        $this->actingAs($this->admin)->get("/api/orders/{$other->id}/supplier-replies/{$reply->id}/attachments/0")->assertNotFound();

        // One with no order opens from any order's page.
        $loose = OrderSupplierReply::query()->create([
            'internet_message_id' => 'loose@mill.test',
            'from_address' => 'news@mill.test',
            'subject' => 'New fabric catalogue',
            'body' => 'Hello',
            'attachments' => [],
        ]);
        $this->actingAs($this->admin)->patchJson("/api/orders/{$other->id}/supplier-replies/{$loose->id}/read")
            ->assertOk()
            ->assertJsonPath('reply.order_id', null);
        $this->assertNotNull($loose->fresh()->read_at);
    }

    public function test_the_inbox_needs_the_read_orders_permission(): void
    {
        $order = $this->makeOrder();
        $nobody = User::factory()->create();

        $this->actingAs($nobody)->getJson("/api/orders/{$order->id}/supplier-replies")->assertForbidden();
        $this->actingAs($nobody)->postJson("/api/orders/{$order->id}/supplier-replies/check")->assertForbidden();
        $this->assertSame([], $this->mailbox->cursors);
    }

    public function test_the_fetch_command_saves_new_replies(): void
    {
        $this->sentEmail($this->makeOrder());
        $this->mailbox->add($this->incoming(1));

        $this->artisan('supplier-replies:fetch')->expectsOutput('Saved 1 new reply.')->assertSuccessful();

        $this->mailbox->failWith = new RuntimeException('Connection refused');
        $this->artisan('supplier-replies:fetch')->expectsOutput('Could not read the mailbox: Connection refused')->assertFailed();
    }

    public function test_raw_messages_are_read_with_their_headers_decoded(): void
    {
        $raw = implode("\r\n", [
            'From: "=?UTF-8?Q?Caf=C3=A9_Fabrics?=" <Sales@Alpha.test>',
            'To: Merchandiser <merch@example.com>, supply@arbellagroup.com',
            'Cc: boss@alpha.test',
            'Subject: =?UTF-8?B?UmU6IENvc3RpbmcgcmVxdWVzdA==?=',
            'Date: Sun, 13 Dec 2026 18:00:00 +0600',
            'Message-ID: <Reply-1@Alpha.test>',
            'In-Reply-To: <'.self::SENT_ID.'>',
            'References: <first@x.test>',
            ' <'.self::SENT_ID.'>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="b1"',
            '',
            '--b1',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Price 4.20 =E2=80=93 45 days.',
            '--b1',
            'Content-Type: application/pdf; name="quote.pdf"',
            'Content-Disposition: attachment; filename="quote.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('%PDF quote'),
            '--b1--',
            '',
        ]);

        $mail = ImapMailbox::fromRaw(7, $raw);

        $this->assertSame(7, $mail->uid);
        $this->assertSame('reply-1@alpha.test', $mail->messageId);
        $this->assertSame([self::SENT_ID, 'first@x.test'], $mail->references);
        $this->assertSame('sales@alpha.test', $mail->fromAddress);
        $this->assertSame('Café Fabrics', $mail->fromName);
        $this->assertSame([['email' => 'merch@example.com', 'name' => 'Merchandiser'], ['email' => 'supply@arbellagroup.com', 'name' => null]], $mail->to);
        $this->assertSame([['email' => 'boss@alpha.test', 'name' => null]], $mail->cc);
        $this->assertSame('Re: Costing request', $mail->subject);
        $this->assertSame('2026-12-13T12:00:00+00:00', $mail->date->utc()->toIso8601String());
        $this->assertSame('Price 4.20 – 45 days.', trim($mail->text));
        $this->assertSame([['name' => 'quote.pdf', 'mime' => 'application/pdf', 'content' => '%PDF quote', 'inline' => false]], $mail->attachments);

        // Listing reads the header block alone.
        $headers = ImapMailbox::fromHeader(7, substr($raw, 0, strpos($raw, "\r\n\r\n")));
        $this->assertSame($mail->references, $headers->references);
        $this->assertSame('Re: Costing request', $headers->subject);
        $this->assertSame('', $headers->text);
    }
}
