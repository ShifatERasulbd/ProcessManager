<?php

use App\Models\Role;
use App\Models\User;
use App\Services\SourcingReminders\SourcingReminders;
use App\Services\SourcingReminders\SourcingReminderSchedule;
use App\Services\SupplierReplies\ReplyImporter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('user:assign-role {email} {role=super-admin} {--remove : Remove the role instead of adding it}', function (string $email, string $role): int {
    $user = User::query()->where('email', $email)->first();
    $roleModel = Role::query()->where('slug', $role)->orWhere('name', $role)->first();

    if (! $user) {
        $this->error("No user with email {$email}.");
        return self::FAILURE;
    }

    if (! $roleModel) {
        $this->error("No role \"{$role}\". Run \"php artisan db:seed --class=RolePermissionSeeder\" to create Super Admin.");
        return self::FAILURE;
    }

    if ($this->option('remove')) {
        $user->roles()->detach($roleModel->id);
        $this->info("Removed {$roleModel->name} from {$user->email}.");
    } else {
        $user->roles()->syncWithoutDetaching([$roleModel->id]);
        $this->info("Gave {$roleModel->name} to {$user->email}.");
    }

    return self::SUCCESS;
})->purpose('Add a role to a user (or remove it with --remove) from the command line');

Artisan::command('supplier-replies:fetch', function (ReplyImporter $importer): int {
    if (! $importer->isConfigured()) {
        $this->warn('No mailbox is set up to read replies from (MAIL_INBOX_* in .env).');

        return self::SUCCESS;
    }

    try {
        $saved = $importer->import();
    } catch (Throwable $exception) {
        $this->error('Could not read the mailbox: '.$exception->getMessage());

        return self::FAILURE;
    }

    if ($saved === null) {
        $this->info('Another check of the mailbox is running.');
    } else {
        $this->info("Saved {$saved} new ".Str::plural('reply', $saved).'.');
    }

    return self::SUCCESS;
})->purpose('Read replies to supplier emails from the company mailbox into the Inbox');

Artisan::command('sourcing:remind {--scheduled : Run by the scheduler at a time the Super Admin set; sends once for that minute}', function (SourcingReminders $reminders): int {
    $scheduled = (bool) $this->option('scheduled');

    // A second scheduler (a cron job as well as schedule:work) does not send the same minute's reminders again.
    $slot = now()->setTimezone(SourcingReminderSchedule::timezone())->format('Y-m-d H:i');
    if ($scheduled && ! Cache::add("sourcing-reminders:{$slot}", true, now()->addDay())) {
        $this->info("The reminders for {$slot} have already gone out.");

        return self::SUCCESS;
    }

    $run = $reminders->send(null, $scheduled ? SourcingReminders::TRIGGER_SCHEDULE : SourcingReminders::TRIGGER_MANUAL);

    if ($run['merchandisers'] === 0) {
        $this->info('Every order has its sourcing: no reminder to send.');
    } else {
        $this->info("Reminded {$run['sent']} of {$run['merchandisers']} ".Str::plural('merchandiser', $run['merchandisers'])
            ." about {$run['orders']} ".Str::plural('order', $run['orders']).'.');
    }

    if ($run['failed'] > 0) {
        $this->warn("{$run['failed']} could not be sent: see storage/logs/laravel.log.");
    }

    return $run['failed'] > 0 ? self::FAILURE : self::SUCCESS;
})->purpose('Email each merchandiser the orders whose sourcing (fabric mill, down and zipper suppliers and prices, FOB price) is not complete');

// Needs "php artisan schedule:work" running (or schedule:run every minute).
// The email page also checks for replies when it is opened.
Schedule::command('supplier-replies:fetch')->everyTwoMinutes()->withoutOverlapping();

// The sourcing reminders, at the days and times the Super Admin set on the
// Sourcing Reminders page (SourcingReminderSchedule): checked every minute,
// run only in a minute the schedule names.
Schedule::command('sourcing:remind --scheduled')
    ->everyMinute()
    ->when(fn () => app(SourcingReminderSchedule::class)->isDue())
    ->withoutOverlapping();
