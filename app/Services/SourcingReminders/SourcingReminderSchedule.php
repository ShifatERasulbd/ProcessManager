<?php

namespace App\Services\SourcingReminders;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * When the sourcing reminders go out, as the Super Admin set it on the
 * Sourcing Reminders page: whether they go out at all, the times of day
 * (HH:MM, in config app.local_timezone) and the days of the week (0 Sunday
 * to 6 Saturday). The scheduler checks every minute whether one is due (see
 * routes/console.php). Until it is saved they are off, at 10:00 from
 * Saturday to Thursday.
 */
class SourcingReminderSchedule
{
    public const KEY = 'sourcing_reminders';

    /** What was last sent: { at, trigger, by, merchandisers, orders, sent, failed }. */
    public const LAST_RUN_KEY = 'sourcing_reminders.last_run';

    /** The most times of day one schedule may have. */
    public const MAX_TIMES = 6;

    public const DEFAULTS = [
        'enabled' => false,
        'times' => ['10:00'],
        // Saturday to Thursday: Friday off.
        'days' => [6, 0, 1, 2, 3, 4],
    ];

    /** The schedule: { enabled, times (sorted), days }. */
    public function get(): array
    {
        $saved = Setting::read(self::KEY, []);

        return [
            'enabled' => (bool) ($saved['enabled'] ?? self::DEFAULTS['enabled']),
            'times' => self::sortedTimes($saved['times'] ?? self::DEFAULTS['times']),
            'days' => array_values(array_map('intval', $saved['days'] ?? self::DEFAULTS['days'])),
        ];
    }

    /** Saves the schedule (validated by the caller), as changed by $by. */
    public function save(array $schedule, User $by): array
    {
        Setting::write(self::KEY, [
            'enabled' => (bool) $schedule['enabled'],
            'times' => self::sortedTimes($schedule['times']),
            'days' => array_values(array_unique(array_map('intval', $schedule['days']))),
        ], $by);

        return $this->get();
    }

    /** The setting as saved, for who saved it last and when; null before the first save. */
    public function record(): ?Setting
    {
        return Setting::query()->where('key', self::KEY)->with('editor:id,name')->first();
    }

    /** The minute `$at` (now by default), as the schedule reads it: on one of its days, at one of its times. */
    public function isDue(?Carbon $at = null): bool
    {
        $schedule = $this->get();
        $local = ($at ?? now())->copy()->setTimezone(self::timezone());

        return $schedule['enabled']
            && in_array($local->dayOfWeek, $schedule['days'], true)
            && in_array($local->format('H:i'), $schedule['times'], true);
    }

    /** The next minute a reminder is due after `$after` (now by default); null when they are off. */
    public function nextRunAt(?Carbon $after = null): ?Carbon
    {
        $schedule = $this->get();
        if (! $schedule['enabled'] || $schedule['times'] === [] || $schedule['days'] === []) {
            return null;
        }

        $local = ($after ?? now())->copy()->setTimezone(self::timezone())->startOfMinute();

        // Today and the next seven days cover every day of the week.
        for ($day = 0; $day <= 7; $day++) {
            $date = $local->copy()->addDays($day);
            if (! in_array($date->dayOfWeek, $schedule['days'], true)) {
                continue;
            }

            foreach ($schedule['times'] as $time) {
                [$hour, $minute] = array_map('intval', explode(':', $time));
                $candidate = $date->copy()->setTime($hour, $minute);
                if ($candidate->greaterThan($local)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /** What was last sent (see LAST_RUN_KEY); null before the first time. */
    public function lastRun(): ?array
    {
        return Setting::read(self::LAST_RUN_KEY);
    }

    public function recordRun(array $summary): void
    {
        Setting::write(self::LAST_RUN_KEY, $summary);
    }

    /** The time zone the times are in. */
    public static function timezone(): string
    {
        return (string) config('app.local_timezone', config('app.timezone'));
    }

    /** "9:5" or "09:05:00" → "09:05", without repeats, earliest first. */
    private static function sortedTimes(array $times): array
    {
        $times = array_map(fn ($time) => Carbon::createFromFormat('H:i', substr((string) $time, 0, 5))->format('H:i'), $times);
        $times = array_values(array_unique($times));
        sort($times);

        return $times;
    }
}
