<?php

namespace Tests\Feature;

use App\Mail\OrderApprovedMail;
use App\Mail\OrderSupplierMail;
use App\Mail\PasswordResetMail;
use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The Super Admin's Email Templates page: the wording of every email the app sends. */
class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Boss', 'email' => 'boss@newatlantic.test']);
        $this->admin->roles()->attach(Role::superAdmin());
        $this->merchant = User::factory()->create(['name' => 'Rahim', 'email' => 'rahim@newatlantic.test']);
    }

    private function makeOrder(): Order
    {
        return Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '165',
            'item_name' => 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => 2400,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
            'created_by' => $this->merchant->id,
        ])->load(['customer', 'buyingOffice', 'creator']);
    }

    private function approvedText(array $text = []): array
    {
        return [
            'subject' => 'Approved: style {style} for {customer}',
            'heading' => 'Good news',
            'body' => "Dear {merchandiser},\n\n{approved_by} approved order #{order_id} ({quantity} pcs).",
            'button' => 'Open orders',
            'footer' => 'Thank you.',
            ...$text,
        ];
    }

    public function test_only_a_super_admin_sees_the_templates(): void
    {
        $this->actingAs($this->merchant)->getJson('/api/email-templates')->assertForbidden();
        $this->actingAs($this->merchant)->putJson('/api/email-templates/order_approved', $this->approvedText())->assertForbidden();

        $response = $this->actingAs($this->admin)->getJson('/api/email-templates')->assertOk();

        $keys = array_column($response->json('templates'), 'key');
        $this->assertSame(array_keys(app(EmailTemplates::class)->templates()), $keys);
        $this->assertCount(11, $keys);

        $approved = collect($response->json('templates'))->firstWhere('key', 'order_approved');
        $this->assertFalse($approved['customized']);
        $this->assertSame('Your order #{order_id} has been approved', $approved['text']['subject']);
        $this->assertSame($approved['defaults'], $approved['text']);
        $this->assertSame(['subject', 'heading', 'body', 'button', 'footer'], array_column($approved['fields'], 'key'));
        $this->assertContains('approved_by', array_column($approved['placeholders'], 'name'));
        $this->assertContains('app_name', array_column($approved['placeholders'], 'name'));
    }

    public function test_the_saved_text_is_what_the_email_says(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $this->approvedText())
            ->assertOk()
            ->assertJsonPath('template.customized', true)
            ->assertJsonPath('template.updated_by.name', 'Boss')
            ->assertJsonPath('template.text.heading', 'Good news');

        $order = $this->makeOrder();
        $mail = new OrderApprovedMail($order, $this->admin);

        $this->assertTrue($mail->hasSubject('Approved: style 165 for Shifat E Rasul'));
        $mail->assertSeeInHtml('Good news')
            ->assertSeeInHtml('Dear Rahim,')
            ->assertSeeInHtml("Boss approved order #{$order->id} (2,400 pcs).")
            ->assertSeeInHtml('Open orders')
            ->assertSeeInHtml('Thank you.')
            ->assertDontSeeInHtml('has been approved')
            // The order's details are still listed.
            ->assertSeeInHtml('Canary')
            ->assertSeeInText("Dear Rahim,\n\nBoss approved order #{$order->id} (2,400 pcs).")
            ->assertSeeInText('Open orders: '.url('/order'))
            ->assertSeeInText('Thank you.');

        $this->assertDatabaseHas('activity_log', ['log_name' => 'Setting', 'causer_id' => $this->admin->id]);
    }

    public function test_saving_the_standard_text_puts_the_email_back_to_it(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $this->approvedText())->assertOk();
        $this->assertDatabaseHas('settings', ['key' => 'email_templates.order_approved']);

        $defaults = app(EmailTemplates::class)->defaults('order_approved');
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $defaults)
            ->assertOk()
            ->assertJsonPath('template.customized', false)
            ->assertJsonPath('template.updated_by', null);

        $this->assertDatabaseMissing('settings', ['key' => 'email_templates.order_approved']);
        $order = $this->makeOrder();
        $this->assertTrue((new OrderApprovedMail($order, $this->admin))->hasSubject("Your order #{$order->id} has been approved"));
    }

    public function test_unknown_placeholders_missing_text_and_line_breaks_are_refused(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $this->approvedText([
            'subject' => "Approved\n{style}",
            'heading' => '',
            'body' => 'Hello {recipient_name}, {price} and {style}',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.subject.0', 'The subject is one line.')
            ->assertJsonPath('errors.heading.0', 'Enter the heading.')
            ->assertJsonPath('errors.body.0', '{recipient_name}, {price} are not placeholders of this email. Use ones from the list.');

        $this->actingAs($this->admin)->putJson('/api/email-templates/nope', $this->approvedText())->assertNotFound();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_the_closing_note_may_be_empty_and_is_then_left_out(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $this->approvedText(['footer' => '']))->assertOk();

        (new OrderApprovedMail($this->makeOrder(), $this->admin))
            ->assertDontSeeInHtml('Thank you.')
            ->assertDontSeeInHtml('Sign in to see the order details.');
    }

    public function test_text_is_escaped_and_web_addresses_become_links(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $this->approvedText([
            'body' => "<b>{style}</b> & co\nSee https://example.com/guide.",
        ]))->assertOk();

        (new OrderApprovedMail($this->makeOrder(), $this->admin))
            ->assertSeeInHtml('&lt;b&gt;165&lt;/b&gt; &amp; co<br />', false)
            ->assertSeeInHtml('<a href="https://example.com/guide" style="color:#2563eb; word-break:break-all;">https://example.com/guide</a>.', false)
            ->assertSeeInText("<b>165</b> & co\nSee https://example.com/guide.");
    }

    public function test_a_value_that_looks_like_a_placeholder_is_not_filled_in_again(): void
    {
        $text = app(EmailTemplates::class)->render('order_approved', ['style' => '{order_id}', 'order_id' => 9], [
            'subject' => 'Style {style}, order {order_id}',
        ]);

        $this->assertSame('Style {order_id}, order 9', $text->subject);
    }

    public function test_every_template_has_a_preview_and_nothing_is_saved(): void
    {
        $templates = app(EmailTemplates::class);

        foreach (array_keys($templates->templates()) as $key) {
            $response = $this->actingAs($this->admin)
                ->postJson("/api/email-templates/{$key}/preview", $templates->defaults($key))
                ->assertOk();

            $this->assertNotSame('', $response->json('subject'), $key);
            $this->assertStringContainsString('<html', $response->json('html'), $key);
        }

        $this->assertDatabaseCount('settings', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_the_preview_shows_the_text_being_written_not_the_saved_text(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/order_approved', $this->approvedText())->assertOk();

        $this->actingAs($this->admin)->postJson('/api/email-templates/order_approved/preview', $this->approvedText([
            'heading' => 'Trying this',
            'subject' => 'Draft for {customer}',
        ]))
            ->assertOk()
            ->assertJsonPath('subject', 'Draft for Northwind Outdoor')
            ->assertSee('Trying this');

        // The saved text is unchanged, and so are the emails.
        $this->assertTrue((new OrderApprovedMail($this->makeOrder(), $this->admin))->hasSubject('Approved: style 165 for Shifat E Rasul'));
    }

    public function test_the_new_supplier_email_starts_with_the_super_admins_text(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/supplier-emails")
            ->assertOk()
            ->assertJsonPath('starting_text.subject', 'Fabric inquiry: {styles}');

        $this->actingAs($this->admin)->putJson('/api/email-templates/supplier_inquiry', [
            'subject' => 'Price request {styles} from {app_name}',
            'body' => "Hi,\n\n{style_details}\n\nThanks,\n{sender_name}",
        ])->assertOk();

        $this->actingAs($this->admin)->getJson("/api/orders/{$order->id}/supplier-emails")
            ->assertOk()
            ->assertJsonPath('starting_text.subject', 'Price request {styles} from '.config('app.name'))
            ->assertJsonPath('starting_text.body', "Hi,\n\n{style_details}\n\nThanks,\n{sender_name}");
    }

    public function test_the_footer_of_supplier_emails_is_the_super_admins(): void
    {
        $this->actingAs($this->admin)->putJson('/api/email-templates/supplier_footer', [
            'footer' => 'From {sender_name} at {sender_email}.',
        ])->assertOk();

        $mail = new OrderSupplierMail($this->makeOrder(), 'Quote', 'Dear Sir,', $this->merchant, new Collection);
        $mail->assertSeeInHtml('From Rahim at rahim@newatlantic.test.')
            ->assertDontSeeInHtml('Reply to this email to answer them directly')
            ->assertSeeInText("--\nFrom Rahim at rahim@newatlantic.test.");

        $this->actingAs($this->admin)->putJson('/api/email-templates/supplier_footer', ['footer' => ''])->assertOk();
        (new OrderSupplierMail($this->makeOrder(), 'Quote', 'Dear Sir,', $this->merchant, new Collection))
            ->assertDontSeeInHtml('From Rahim')
            ->assertDontSeeInText('--');
    }

    public function test_the_password_reset_email_is_the_super_admins(): void
    {
        Notification::fake();
        Setting::write('email_templates.password_reset', [
            'subject' => 'New password for {user_name}',
            'heading' => 'Forgot it?',
            'body' => 'Hi {user_name}, choose a new password.',
            'button' => 'Choose a password',
            'footer' => 'Good for {expire_minutes} minutes.',
        ], $this->admin);

        $this->postJson('/api/forgot-password', ['email' => 'rahim@newatlantic.test'])->assertOk();

        Notification::assertSentTo($this->merchant, ResetPassword::class, function (ResetPassword $notification) {
            $mail = $notification->toMail($this->merchant);

            $this->assertInstanceOf(PasswordResetMail::class, $mail);
            $this->assertTrue($mail->hasTo('rahim@newatlantic.test'));
            $this->assertTrue($mail->hasSubject('New password for Rahim'));
            $mail->assertSeeInHtml('Forgot it?')
                ->assertSeeInHtml('Choose a password')
                ->assertSeeInHtml('Good for 60 minutes.')
                ->assertSeeInHtml(url('/reset-password/'.$notification->token))
                ->assertSeeInText('Choose a password: '.url('/reset-password/'.$notification->token));

            return true;
        });
    }
}
