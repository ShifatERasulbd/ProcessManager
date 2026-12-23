<?php

namespace App\Http\Controllers;

use App\Services\Scheduler\ScheduleWorker;
use App\Services\Scheduler\SchedulerException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Super Admin's Scheduler page: runs `php artisan schedule:work` in the
 * background (see ScheduleWorker), which runs the app's scheduled tasks, such
 * as reading supplier replies from the mailbox. Every answer is the status.
 */
class ScheduleWorkerController extends Controller
{
    public function show(ScheduleWorker $worker): JsonResponse
    {
        return response()->json($worker->status());
    }

    public function start(Request $request, ScheduleWorker $worker): JsonResponse
    {
        try {
            $worker->start($request->user());
        } catch (SchedulerException $exception) {
            return response()->json(['message' => $exception->getMessage(), ...$worker->status()], 409);
        }

        $status = $worker->status();
        activity('Scheduler')
            ->causedBy($request->user())
            ->withProperties(['pid' => $status['worker']['pid'] ?? null, 'php' => $status['php_binary']])
            ->log('Scheduler started');

        return response()->json($status);
    }

    public function stop(Request $request, ScheduleWorker $worker): JsonResponse
    {
        try {
            $worker->stop($request->user());
        } catch (SchedulerException $exception) {
            return response()->json(['message' => $exception->getMessage(), ...$worker->status()], 409);
        }

        $status = $worker->status();
        activity('Scheduler')
            ->causedBy($request->user())
            ->withProperties(['pid' => $status['worker']['pid'] ?? null])
            ->log('Scheduler stopped');

        return response()->json($status);
    }
}
