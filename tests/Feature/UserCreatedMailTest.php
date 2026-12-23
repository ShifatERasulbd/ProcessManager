<?php

namespace Tests\Feature;

use App\Mail\UserCreatedMail;
use App\Models\Role;
use App\Models\User;
use App\Services\SupplierMail\Microsoft365;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Tests\TestCase;

class UserCreatedMailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin Person', 'email' => 'admin@arbellafashion.test']);
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function newUserFields(array $overrides = []): array
    {
        return [
            'name' => 'New Person',
            'company_name' => 'Arbella',
            'phone_number' => '01700000000',
            'email' => 'new.person@example.com',
            'password' => 'secret123',
            'c_password' => 'secret123',
            ...$overrides,
        ];
    }

    public function test_creating_a_user_emails_them_their_sign_in_details_from_the_admin(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->postJson('/api/users', $this->newUserFields())
            ->assertCreated()
            ->assertJsonPath('welcome_email_sent', true);

        Mail::assertSent(UserCreatedMail::class, function (UserCreatedMail $mail) {
            return $mail->hasTo('new.person@example.com')
                && $mail->hasFrom('admin@arbellafashion.test', 'Admin Person')
                && $mail->hasSubject('Your account is ready')
                && $mail->password === 'secret123'
                && $mail->createdBy->is($this->admin);
        });
        Mail::assertSentCount(1);
    }

    public function test_the_email_shows_the_login_and_password_exactly(): void
    {
        $user = User::factory()->create(['name' => 'New Person', 'email' => 'new.person@example.com']);
        $mail = new UserCreatedMail($user, 'p&ss<w*rd>_1', $this->admin);

        $mail->assertSeeInHtml('Hello New Person')
            ->assertSeeInHtml('Admin Person has created an account for you')
            ->assertSeeInHtml('new.person@example.com')
            ->assertSeeInHtml('p&ss<w*rd>_1')
            ->assertSeeInHtml(route('login'))
            ->assertSeeInText('Password: p&ss<w*rd>_1')
            ->assertSeeInText('Email: new.person@example.com');
    }

    public function test_a_failed_email_is_logged_and_the_user_is_still_created(): void
    {
        // A real SMTP connection to a port nothing listens on.
        $this->microsoft365Unreachable();
        Log::spy();

        $this->actingAs($this->admin)->postJson('/api/users', $this->newUserFields())
            ->assertCreated()
            ->assertJsonPath('welcome_email_sent', false);

        $this->assertDatabaseHas('users', ['email' => 'new.person@example.com']);

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            return str_starts_with($message, 'Welcome email to new.person@example.com could not be sent: ')
                && $context['user_email'] === 'new.person@example.com'
                && $context['created_by'] === $this->admin->id
                && $context['from'] === 'admin@arbellafashion.test'
                && $context['via'] === 'microsoft365'
                && $context['host'] === '127.0.0.1'
                && $context['port'] === 1
                && $context['exception'] instanceof TransportExceptionInterface
                // The password must never reach the log, stack trace included.
                && ! str_contains($message.json_encode(Arr::except($context, 'exception')), 'secret123')
                && ! str_contains($context['exception']->getTraceAsString(), 'secret123');
        });
    }

    public function test_any_other_mail_error_is_logged_too(): void
    {
        Mail::shouldReceive('purge');
        Mail::shouldReceive('mailer')->andThrow(new RuntimeException('Something else went wrong'));
        Log::spy();

        $this->actingAs($this->admin)->postJson('/api/users', $this->newUserFields())
            ->assertCreated()
            ->assertJsonPath('welcome_email_sent', false);

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message) => $message === 'Welcome email to new.person@example.com could not be sent: Microsoft 365 said: Something else went wrong'
        );
    }

    public function test_the_log_mailer_writes_emails_to_mail_log_not_the_main_log(): void
    {
        $appLog = tempnam(sys_get_temp_dir(), 'app-log');
        $mailLog = tempnam(sys_get_temp_dir(), 'mail-log');

        // The admin's mailbox writes to the log mailer instead.
        Mail::extend(Microsoft365::TRANSPORT, fn () => Mail::mailer('log')->getSymfonyTransport());
        config([
            'logging.default' => 'single',
            'logging.channels.single.path' => $appLog,
            'logging.channels.mail.path' => $mailLog,
        ]);
        Log::forgetChannel('single');
        Log::forgetChannel('mail');

        $this->actingAs($this->admin)->postJson('/api/users', $this->newUserFields())
            ->assertCreated()
            ->assertJsonPath('welcome_email_sent', true);

        $this->assertStringContainsString('Subject: Your account is ready', file_get_contents($mailLog));
        $this->assertStringNotContainsString('Your account is ready', file_get_contents($appLog));

        @unlink($appLog);
        @unlink($mailLog);
    }

    public function test_a_sent_email_logs_no_error(): void
    {
        Mail::fake();
        Log::spy();

        $this->actingAs($this->admin)->postJson('/api/users', $this->newUserFields())->assertCreated();

        Log::shouldNotHaveReceived('error');
    }

    public function test_no_email_is_sent_when_the_user_is_not_created(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->postJson('/api/users', $this->newUserFields(['c_password' => 'different']))
            ->assertUnprocessable();

        Mail::assertNothingSent();
    }

    public function test_updating_a_user_sends_no_email(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs($this->admin)->putJson("/api/users/{$user->id}", [
            'name' => 'Renamed',
            'company_name' => 'Arbella',
            'phone_number' => '01700000000',
            'email' => $user->email,
        ])->assertOk();

        Mail::assertNothingSent();
    }
}
