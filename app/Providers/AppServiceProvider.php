<?php

namespace App\Providers;

use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\EmailTemplates\EmailTemplates;
use App\Services\Scheduler\ScheduleWorker;
use App\Services\SupplierMail\Microsoft365;
use App\Services\SupplierReplies\ImapMailbox;
use App\Services\SupplierReplies\Mailbox;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One for the whole request, so the Email Templates page's preview can stand in for the saved text.
        $this->app->singleton(EmailTemplates::class);

        // The company mailbox supplier replies are read from.
        $this->app->bind(Mailbox::class, fn () => new ImapMailbox(config('mail.supplier_emails.inbox', [])));

        // Users' own Microsoft 365 mailboxes, as mailers (see Microsoft365::mailer()).
        $this->callAfterResolving('mail.manager', function (MailManager $manager) {
            $manager->extend(Microsoft365::TRANSPORT, fn (array $config) => $this->app->make(Microsoft365::class)->transport($config));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Permission slugs double as gate abilities, so $user->can('update-users')
        // and the "can:update-users" route middleware both check the user's roles.
        // Returning null (not false) lets any policies still decide other abilities.
        Gate::before(function ($user, string $ability) {
            if ($user instanceof User && $user->hasPermission($ability)) {
                return true;
            }

            return null;
        });

        // "Forgot password" sends the app's own email, in the Super Admin's words (see EmailTemplates).
        ResetPassword::toMailUsing(fn (User $user, string $token) => (new PasswordResetMail($user, $token))->to($user->getEmailForPasswordReset(), $user->name));

        // Pages only a Super Admin may use, such as the Scheduler ("can:super-admin").
        Gate::define('super-admin', fn (User $user) => $user->isSuperAdmin());

        // The Scheduler page shows when scheduled tasks last ran, however the
        // scheduler is run (its button, a cron job, a terminal).
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            if ($event->command === 'schedule:run') {
                app(ScheduleWorker::class)->recordRun();
            }
        });
    }
}
