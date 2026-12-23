<?php

namespace App\Http\Controllers;

use App\Services\Scheduler\ScheduleWorker;
use App\Services\SourcingReminders\SourcingReminders;
use App\Services\SourcingReminders\SourcingReminderSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Super Admin's Sourcing Reminders page: when the merchandisers are
 * emailed the orders whose sourcing is not complete (SourcingReminderSchedule),
 * who would be reminded now, what was last sent, and "Send now". Every answer
 * is the page's status (see status()).
 */
class SourcingReminderController extends Controller
{
    public function __construct(
        private readonly SourcingReminderSchedule $schedule,
        private readonly SourcingReminders $reminders,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json($this->status());
    }

    /**
     * Saves the schedule: `enabled`, `times` (1 to MAX_TIMES "HH:MM", in the
     * local time zone) and `days` (0 Sunday to 6 Saturday, at least one).
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'enabled' => ['required', 'boolean'],
                'times' => ['required', 'array', 'min:1', 'max:'.SourcingReminderSchedule::MAX_TIMES],
                'times.*' => ['required', 'date_format:H:i', 'distinct'],
                'days' => ['required', 'array', 'min:1', 'max:7'],
                'days.*' => ['required', 'integer', 'between:0,6', 'distinct'],
            ],
            [
                'times.required' => 'Add at least one time.',
                'times.min' => 'Add at least one time.',
                'times.max' => 'Add at most '.SourcingReminderSchedule::MAX_TIMES.' times.',
                'times.*.required' => 'Enter the time, such as 10:00.',
                'times.*.date_format' => 'Enter the time as hours and minutes, such as 10:00.',
                'times.*.distinct' => 'This time is in the list twice.',
                'days.required' => 'Choose at least one day.',
                'days.min' => 'Choose at least one day.',
            ],
        );

        $this->schedule->save($validated, $request->user());

        return response()->json($this->status());
    }

    /** Sends the reminders now, from the Super Admin: { run, ...status }. */
    public function send(Request $request): JsonResponse
    {
        $run = $this->reminders->send($request->user(), SourcingReminders::TRIGGER_MANUAL);

        activity('Sourcing reminders')
            ->causedBy($request->user())
            ->withProperties(collect($run)->except('results')->all())
            ->log('Sourcing reminders sent');

        return response()->json(['run' => $run, ...$this->status()]);
    }

    /**
     * { schedule: { enabled, times, days }, timezone, max_times, saved_at,
     * saved_by, next_run_at, last_run, pending: [{ merchandiser, orders,
     * order_list }] (see SourcingReminders::preview()),
     * scheduler_running }. `scheduler_running`: whether the app's scheduled
     * tasks run at all (from the Scheduler page or a cron job); without them
     * no reminder goes out on its own.
     */
    private function status(): array
    {
        $record = $this->schedule->record();
        $worker = app(ScheduleWorker::class)->status();

        return [
            'schedule' => $this->schedule->get(),
            'timezone' => SourcingReminderSchedule::timezone(),
            'max_times' => SourcingReminderSchedule::MAX_TIMES,
            'saved_at' => $record?->updated_at,
            'saved_by' => $record?->editor?->only(['id', 'name']),
            'next_run_at' => $this->schedule->nextRunAt()?->toIso8601String(),
            'last_run' => $this->schedule->lastRun(),
            'pending' => $this->reminders->preview(),
            'scheduler_running' => (bool) ($worker['running'] || $worker['scheduler_active']),
        ];
    }
}
