<?php

namespace Tests\Feature;

use App\Mail\OrderSupplierMail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderSupplierEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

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
            'mail.supplier_emails.inbox' => ['host' => 'imap.test', 'username' => 'supply@arbellagroup.com', 'password' => 'secret'],
        ]);
    }

    private function makeOrder(string $approval = Order::APPROVAL_APPROVED): Order
    {
        $order = new Order([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '165',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 5000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => $this->admin->id,
        ]);
        $order->forceFill(['approval' => $approval])->save();

        return $order;
    }

    private function addFile(Order $order, string $name = 'techpack.pdf', int $size = 1024, bool $stored = true): OrderAttachment
    {
        $path = "orders/{$order->id}/".uniqid().'.pdf';

        if ($stored) {
            Storage::disk(OrderAttachment::DISK)->put($path, 'pdf');
        }

        return $order->attachments()->create([
            'type' => 'Techpack',
            'original_name' => $name,
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => $size,
            'uploaded_by' => $this->admin->id,
        ]);
    }

    private function supplier(string $name, ?string $email): Supplier
    {
        return Supplier::query()->create(['name' => $name, 'email' => $email, 'created_by' => $this->admin->id]);
    }

    private function send(Order $order, array $fields)
    {
        return $this->actingAs($this->admin)->postJson("/api/orders/{$order->id}/supplier-emails", [
            'subject' => 'Costing request: style 165',
            'message' => "Dear Sir,\n\nPlease quote.",
            ...$fields,
        ]);
    }

    /** A style saved with others in one Create Order: they share $batch. */
    private function makeStyle(string $style, ?string $batch, string $approval = Order::APPROVAL_APPROVED, ?string $composition = null): Order
    {
        $order = $this->makeOrder($approval);
        $order->forceFill(['style' => $style, 'batch_id' => $batch, 'composition' => $composition])->save();

        return $order;
    }

    public function test_the_compose_data_lists_the_styles_saved_with_the_order_this_one_first(): void
    {
        $first = $this->makeStyle('160', 'batch-1', composition: '100% Nylon');
        $second = $this->makeStyle('161', 'batch-1', Order::APPROVAL_PENDING, '65% Cotton, 35% Polyester');
        $third = $this->makeStyle('162', 'batch-1');
        $this->makeStyle('900', 'batch-2');
        $alone = $this->makeStyle('500', null);
        $file = $this->addFile($first, 'spec.pdf');

        $this->actingAs($this->admin)->getJson("/api/orders/{$third->id}/supplier-emails")
            ->assertOk()
            ->assertJsonCount(3, 'styles')
            ->assertJsonPath('styles.0.id', $third->id)
            ->assertJsonPath('styles.1.id', $first->id)
            ->assertJsonPath('styles.1.composition', '100% Nylon')
            ->assertJsonPath('styles.1.attachments.0.id', $file->id)
            ->assertJsonPath('styles.1.attachments.0.original_name', 'spec.pdf')
            ->assertJsonMissingPath('styles.1.attachments.0.path')
            ->assertJsonPath('styles.2.id', $second->id)
            ->assertJsonPath('styles.2.approval', Order::APPROVAL_PENDING)
            ->assertJsonPath('styles.2.order_qty', 5000);

        $this->getJson("/api/orders/{$alone->id}/supplier-emails")
            ->assertOk()
            ->assertJsonCount(1, 'styles')
            ->assertJsonPath('styles.0.style', '500');
    }

    public function test_one_email_can_cover_other_approved_styles_of_the_order_with_their_files(): void
    {
        Mail::fake();
        $first = $this->makeStyle('160', 'batch-1');
        $second = $this->makeStyle('161', 'batch-1');
        $firstFile = $this->addFile($first, 'first.pdf');
        $secondFile = $this->addFile($second, 'second.pdf');
        $this->supplier('Alpha Fabrics', 'alpha@example.com');

        $this->send($first, [
            'to' => ['alpha@example.com'],
            'order_ids' => [$second->id],
            'attachment_ids' => [$firstFile->id, $secondFile->id],
        ])
            ->assertOk()
            ->assertJsonPath('emails.0.status', 'sent')
            ->assertJsonPath('emails.0.attachments', ['first.pdf', 'second.pdf']);

        Mail::assertSentCount(1);
        $this->assertDatabaseHas('order_supplier_emails', ['order_id' => $first->id]);
        $this->assertDatabaseMissing('order_supplier_emails', ['order_id' => $second->id]);

        foreach ([$first, $second] as $style) {
            $this->assertDatabaseHas('activity_log', [
                'subject_type' => Order::class,
                'subject_id' => $style->id,
                'description' => 'Order emailed to suppliers',
            ]);
        }
    }

    public function test_other_styles_must_be_approved_styles_of_the_same_order(): void
    {
        Mail::fake();
        $first = $this->makeStyle('160', 'batch-1');
        $pending = $this->makeStyle('161', 'batch-1', Order::APPROVAL_PENDING);
        $elsewhere = $this->makeStyle('900', 'batch-2');
        $notIncluded = $this->makeStyle('162', 'batch-1');
        $notIncludedFile = $this->addFile($notIncluded, 'other.pdf');

        $this->send($first, ['to' => ['alpha@example.com'], 'order_ids' => [$elsewhere->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_ids' => 'One of the picked styles is not part of this order.']);

        $this->send($first, ['to' => ['alpha@example.com'], 'order_ids' => [$pending->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order_ids' => 'Style 161 is not approved yet, so it cannot be emailed to suppliers.']);

        // A style's files go only with that style.
        $this->send($first, ['to' => ['alpha@example.com'], 'attachment_ids' => [$notIncludedFile->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment_ids' => 'no longer on this order']);

        Mail::assertNothingSent();
    }

    public function test_one_email_goes_to_every_to_address_with_the_cc_and_picked_files(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $techpack = $this->addFile($order, 'techpack.pdf');
        $this->addFile($order, 'not-picked.pdf');
        $alpha = $this->supplier('Alpha Fabrics', 'alpha@example.com');

        $this->send($order, [
            'to' => ['alpha@example.com', ' Someone@Other.TEST '],
            'cc' => ['boss@example.com', 'alpha@example.com'],
            'attachment_ids' => [$techpack->id],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'emails')
            ->assertJsonPath('emails.0.status', 'sent')
            ->assertJsonPath('emails.0.recipients', [
                ['email' => 'alpha@example.com', 'name' => 'Alpha Fabrics', 'supplier_id' => $alpha->id],
                ['email' => 'someone@other.test', 'name' => null, 'supplier_id' => null],
            ])
            // alpha@ is already in To, so it is not copied as well.
            ->assertJsonPath('emails.0.cc', ['boss@example.com'])
            ->assertJsonPath('emails.0.bcc', ['supply@arbellagroup.com'])
            ->assertJsonPath('emails.0.from_address', 'merch@example.com')
            ->assertJsonPath('emails.0.attachments', ['techpack.pdf'])
            ->assertJsonPath('emails.0.sender.name', 'Merchandiser');

        Mail::assertSentCount(1);
        Mail::assertSent(OrderSupplierMail::class, fn (OrderSupplierMail $mail) => $mail->hasTo('alpha@example.com', 'Alpha Fabrics')
            && $mail->hasTo('someone@other.test')
            && count($mail->to) === 2
            && $mail->hasCc('boss@example.com')
            && count($mail->cc) === 1
            && $mail->hasBcc('supply@arbellagroup.com')
            && count($mail->bcc) === 1
            && $mail->hasFrom('merch@example.com', 'Merchandiser')
            && $mail->hasSubject('Costing request: style 165'));

        $mail = Mail::sent(OrderSupplierMail::class)->first();
        $mail->assertHasAttachment(
            Attachment::fromStorageDisk(OrderAttachment::DISK, $techpack->path)->as('techpack.pdf')->withMime('application/pdf')
        );
        $this->assertCount(1, $mail->attachments());

        $this->assertDatabaseHas('order_supplier_emails', [
            'order_id' => $order->id,
            'subject' => 'Costing request: style 165',
            'status' => 'sent',
            'sent_by' => $this->admin->id,
        ]);
    }

    public function test_separately_sends_each_to_address_its_own_email_with_the_same_cc(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $this->supplier('Alpha Fabrics', 'alpha@example.com');

        $this->send($order, [
            'to' => ['alpha@example.com', 'zip@example.com'],
            'cc' => ['boss@example.com'],
            'separately' => true,
        ])
            ->assertOk()
            ->assertJsonCount(2, 'emails')
            ->assertJsonPath('emails.0.recipients.0.name', 'Alpha Fabrics')
            ->assertJsonPath('emails.1.recipients.0.email', 'zip@example.com');

        Mail::assertSentCount(2);
        foreach (['alpha@example.com', 'zip@example.com'] as $recipient) {
            Mail::assertSent(OrderSupplierMail::class, fn (OrderSupplierMail $mail) => $mail->hasTo($recipient)
                && count($mail->to) === 1
                && $mail->hasCc('boss@example.com')
                && $mail->hasBcc('supply@arbellagroup.com'));
        }
        $this->assertSame(2, $order->supplierEmails()->count());
    }

    public function test_the_email_is_from_the_user_alone_through_their_own_mailbox_and_always_bccs_the_listed_addresses(): void
    {
        $order = $this->makeOrder();

        $this->send($order, ['to' => ['alpha@example.com'], 'bcc' => ['Audit@Example.com', 'alpha@example.com']])
            ->assertOk()
            // alpha@ is in To, so it is not blind-copied as well.
            ->assertJsonPath('emails.0.bcc', ['audit@example.com', 'supply@arbellagroup.com']);

        $sent = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

        $this->assertSame('merch@example.com', $sent->getFrom()[0]->getAddress());
        $this->assertSame('Merchandiser', $sent->getFrom()[0]->getName());
        // No other address is named as a Sender or a hidden envelope sender.
        $this->assertNull($sent->getSender());
        $this->assertNull($sent->getReturnPath());
        $this->assertSame(['audit@example.com', 'supply@arbellagroup.com'], array_map(fn ($address) => $address->getAddress(), $sent->getBcc()));
        // Replies go to the sender, and to the company mailbox the Inbox is read from.
        $this->assertSame(['merch@example.com', 'supply@arbellagroup.com'], array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()));
        // The Message-ID is saved, so replies naming it can be matched to the email.
        $this->assertSame($order->supplierEmails()->sole()->internet_message_id, $sent->getHeaders()->get('Message-ID')->getId());
        $this->assertStringEndsWith('@example.com', $sent->getHeaders()->get('Message-ID')->getId());
    }

    public function test_without_an_inbox_replies_go_only_to_the_sender(): void
    {
        config(['mail.default' => 'array', 'mail.supplier_emails.inbox.host' => null]);

        $this->send($this->makeOrder(), ['to' => ['alpha@example.com']])->assertOk();

        $sent = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame([], $sent->getReplyTo());
        $this->assertSame('merch@example.com', $sent->getFrom()[0]->getAddress());
    }

    public function test_the_company_mailbox_is_not_blind_copied_when_it_is_already_in_to_or_cc(): void
    {
        Mail::fake();
        $order = $this->makeOrder();

        $this->send($order, ['to' => ['alpha@example.com'], 'cc' => ['supply@arbellagroup.com']])
            ->assertOk()
            ->assertJsonPath('emails.0.cc', ['supply@arbellagroup.com'])
            ->assertJsonPath('emails.0.bcc', []);
    }

    public function test_uploaded_files_are_attached_with_the_order_files(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $techpack = $this->addFile($order, 'techpack.pdf');

        $this->actingAs($this->admin)->post("/api/orders/{$order->id}/supplier-emails", [
            'to' => ['alpha@example.com'],
            'subject' => 'Quote',
            'message' => 'Please quote.',
            'attachment_ids' => [$techpack->id],
            'files' => [
                UploadedFile::fake()->create('quote-sheet.xlsx', 200),
                UploadedFile::fake()->image('fabric.jpg'),
            ],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('emails.0.attachments', ['techpack.pdf', 'quote-sheet.xlsx', 'fabric.jpg']);

        Mail::assertSent(OrderSupplierMail::class, fn (OrderSupplierMail $mail) => $mail->fileNames === ['techpack.pdf', 'quote-sheet.xlsx', 'fabric.jpg']
            && count($mail->attachments()) === 3);
        Mail::sent(OrderSupplierMail::class)->first()->assertSeeInHtml('quote-sheet.xlsx');
    }

    public function test_uploaded_files_must_be_allowed_types_and_fit_with_the_order_files(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $big = $this->addFile($order, 'big.pdf', 9 * 1024 * 1024);
        $post = fn (array $fields) => $this->actingAs($this->admin)->post("/api/orders/{$order->id}/supplier-emails", [
            'to' => ['alpha@example.com'],
            'subject' => 'Quote',
            'message' => 'Please quote.',
            ...$fields,
        ], ['Accept' => 'application/json']);

        $post(['files' => [UploadedFile::fake()->create('setup.exe', 10)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['files.0' => 'files only']);

        $post(['files' => [UploadedFile::fake()->create('huge.pdf', 11 * 1024)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['files.0' => '10 MB or smaller']);

        // 9 MB of order files plus 7 MB uploaded is over the 15 MB an email can carry.
        $post(['attachment_ids' => [$big->id], 'files' => [UploadedFile::fake()->create('more.pdf', 7 * 1024)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment_ids' => 'add up to 16 MB']);

        Mail::assertNothingSent();
    }

    public function test_the_email_shows_the_message_as_written_and_who_sent_it(): void
    {
        $order = $this->makeOrder();
        $mail = new OrderSupplierMail($order, 'Quote please', "Dear Sir,\n<b>Style 165</b>", $this->admin, $order->attachments()->get());

        $mail->assertSeeInHtml('Dear Sir,<br />', false)
            ->assertSeeInHtml('&lt;b&gt;Style 165&lt;/b&gt;', false)
            ->assertSeeInHtml('Sent by Merchandiser')
            ->assertSeeInText("Dear Sir,\n<b>Style 165</b>")
            ->assertSeeInText('merch@example.com');
    }

    public function test_addresses_must_be_valid_and_to_subject_and_message_are_required(): void
    {
        Mail::fake();
        $order = $this->makeOrder();

        $this->send($order, ['to' => [], 'subject' => '  ', 'message' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to', 'subject', 'message']);

        $this->send($order, ['to' => ['alpha@example.com', 'not-an-email'], 'cc' => ['also bad']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to.1' => 'not-an-email is not a valid email address', 'cc.0']);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('order_supplier_emails', 0);
    }

    public function test_files_must_belong_to_the_order_and_fit_in_one_email(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $otherOrdersFile = $this->addFile($this->makeOrder());
        $big = $this->addFile($order, 'huge.pdf', 16 * 1024 * 1024);
        $missing = $this->addFile($order, 'gone.pdf', 1024, stored: false);
        $to = ['to' => ['alpha@example.com']];

        $this->send($order, [...$to, 'attachment_ids' => [$otherOrdersFile->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment_ids' => 'no longer on this order']);

        $this->send($order, [...$to, 'attachment_ids' => [$big->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment_ids' => 'at most 15 MB']);

        $this->send($order, [...$to, 'attachment_ids' => [$missing->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment_ids' => 'missing from storage: gone.pdf']);

        Mail::assertNothingSent();
    }

    public function test_an_unapproved_order_cannot_be_sent(): void
    {
        Mail::fake();
        $order = $this->makeOrder(Order::APPROVAL_PENDING);

        $this->send($order, ['to' => ['alpha@example.com']])->assertStatus(409);

        Mail::assertNothingSent();
    }

    public function test_a_mail_failure_is_saved_reported_and_logged(): void
    {
        $order = $this->makeOrder();
        $this->microsoft365Unreachable();
        Log::spy();

        $this->send($order, ['to' => ['alpha@example.com']])
            ->assertStatus(502)
            ->assertJsonPath('emails.0.status', 'failed')
            ->assertJsonPath('emails.0.recipients.0.email', 'alpha@example.com');

        // The failed attempt is kept, with the reason, so the Sent folder shows it.
        $record = $order->supplierEmails()->sole();
        $this->assertSame('failed', $record->status);
        $this->assertNotEmpty($record->error);

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => str_contains($message, 'could not be sent to alpha@example.com')
                && $context['to'] === ['alpha@example.com']
        );
    }

    public function test_sending_needs_the_update_orders_permission(): void
    {
        Mail::fake();
        $order = $this->makeOrder();
        $reader = User::factory()->create();
        $role = Role::query()->create(['name' => 'Reader', 'slug' => 'reader']);
        $role->permissions()->attach(Permission::query()->whereIn('slug', ['read-orders', 'read-suppliers'])->pluck('id'));
        $reader->roles()->attach($role);

        $this->actingAs($reader)->postJson("/api/orders/{$order->id}/supplier-emails", [
            'to' => ['alpha@example.com'],
            'subject' => 'Hi',
            'message' => 'Hi',
        ])->assertForbidden();

        Mail::assertNothingSent();
    }

    public function test_the_sent_folder_lists_this_orders_emails_newest_first(): void
    {
        $order = $this->makeOrder();
        $other = $this->makeOrder();
        $record = fn (Order $for, string $email, string $at) => $for->supplierEmails()->create([
            'recipients' => [['email' => $email, 'name' => null, 'supplier_id' => null]],
            'cc' => ['boss@example.com'],
            'subject' => 'Quote',
            'message' => 'Please quote.',
            'attachments' => ['techpack.pdf'],
            'status' => 'sent',
            'sent_by' => $this->admin->id,
        ])->forceFill(['created_at' => $at])->save();

        $record($order, 'older@example.com', '2026-12-01 10:00:00');
        $record($order, 'newer@example.com', '2026-12-02 10:00:00');
        $record($other, 'elsewhere@example.com', '2026-12-03 10:00:00');

        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/supplier-emails")
            ->assertOk()
            ->assertJsonCount(2, 'emails')
            ->assertJsonPath('emails.0.recipients.0.email', 'newer@example.com')
            ->assertJsonPath('emails.1.recipients.0.email', 'older@example.com')
            ->assertJsonPath('emails.0.cc', ['boss@example.com'])
            ->assertJsonPath('emails.0.attachments', ['techpack.pdf'])
            ->assertJsonPath('emails.0.sender.name', 'Merchandiser')
            // What the compose form shows: who a new email is from and how it goes out, and who is always blind-copied.
            ->assertJsonPath('from', ['name' => 'Merchandiser', 'email' => 'merch@example.com', 'via' => 'microsoft365'])
            ->assertJsonPath('always_bcc', ['supply@arbellagroup.com']);
    }

    public function test_order_editors_can_read_the_supplier_list_without_supplier_permissions(): void
    {
        $this->supplier('Alpha Fabrics', 'alpha@example.com');
        $editor = User::factory()->create();
        $role = Role::query()->create(['name' => 'Editor', 'slug' => 'editor']);
        $role->permissions()->attach(Permission::query()->where('slug', 'update-orders')->pluck('id'));
        $editor->roles()->attach($role);

        $this->actingAs($editor)->getJson('/api/suppliers')
            ->assertOk()
            ->assertJsonPath('0.name', 'Alpha Fabrics');
    }
}
