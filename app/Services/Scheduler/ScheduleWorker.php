<?php

namespace App\Services\Scheduler;

use App\Models\User;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Starts and stops `php artisan schedule:work` from the web, for hosting with
 * no terminal. The worker is started in the background, so it keeps running
 * after the request that started it; its process id is kept in
 * storage/app/schedule-worker.json so it can be checked and stopped later,
 * and its output goes to storage/logs/schedule-worker.log.
 *
 * Shared hosts may end long-running processes (or all of them on a restart).
 * The status then shows the worker stopped, and it can be started again. A
 * cron job running `schedule:run` every minute does the same job without it.
 */
class ScheduleWorker
{
    /** Scheduled tasks count as running when schedule:run started within this many seconds. */
    public const ACTIVE_SECONDS = 150;

    /** After starting, how long to wait before checking the worker did not fail at once. */
    public const START_CHECK_MILLISECONDS = 1500;

    /** Lines of output the status shows. */
    public const LOG_LINES = 40;

    /** @param  string  $os  PHP_OS_FAMILY; tests pass "Linux" to run the shared-hosting commands. */
    public function __construct(private readonly string $os = PHP_OS_FAMILY) {}

    /**
     * Everything the Scheduler page shows: whether the worker is running, who
     * started or stopped it and when, when schedule:run last started (from
     * this worker or anywhere else, like a cron job), and its recent output.
     */
    public function status(): array
    {
        $state = $this->state();
        $running = $state !== null && $this->isRunning((int) $state['pid']);
        $lastRun = $this->lastRunAt();
        $active = $lastRun !== null && $lastRun->greaterThan(now()->subSeconds(self::ACTIVE_SECONDS));

        // Recent runs that did not come from this worker: something else (a
        // cron job, a terminal) runs the scheduler.
        $stoppedAt = isset($state['stopped_at']) ? Carbon::parse($state['stopped_at']) : null;
        $elsewhere = ! $running && $active && ($stoppedAt === null || $lastRun->greaterThan($stoppedAt));

        return [
            'running' => $running,
            'worker' => $state,
            'last_run_at' => $lastRun?->toIso8601String(),
            'scheduler_active' => $active,
            'runs_elsewhere' => $elsewhere,
            'cannot_start' => $this->cannotStartReason(),
            'php_binary' => $this->phpBinary(),
            'command' => 'php artisan schedule:work',
            // The usual alternative, for the host's cron jobs page.
            'cron' => sprintf('* * * * * cd %s && %s artisan schedule:run >> /dev/null 2>&1', self::shQuote(base_path()), self::shQuote($this->phpBinary() ?? 'php')),
            'log' => $this->logTail(),
        ];
    }

    /** @throws SchedulerException */
    public function start(User $by): void
    {
        if ($reason = $this->cannotStartReason()) {
            throw new SchedulerException($reason);
        }

        $this->whileLocked(function () use ($by) {
            $state = $this->state();
            if ($state !== null && $this->isRunning((int) $state['pid'])) {
                throw new SchedulerException('The scheduler is already running.');
            }

            File::ensureDirectoryExists(dirname($this->logPath()));
            File::put($this->logPath(), '');

            $pid = $this->launch();

            // A wrong PHP path or version makes it stop straight away.
            Sleep::for(self::START_CHECK_MILLISECONDS)->milliseconds();
            if (! $this->isRunning($pid)) {
                $output = trim($this->logTail());

                throw new SchedulerException('The scheduler stopped right after it started.'
                    .($output !== '' ? ' It said: '.str($output)->limit(500) : ' Check the PHP path below.'));
            }

            $this->saveState([
                'pid' => $pid,
                'started_at' => now()->toIso8601String(),
                'started_by' => $by->only(['id', 'name']),
                'stopped_at' => null,
                'stopped_by' => null,
            ]);
        });
    }

    /** @throws SchedulerException */
    public function stop(User $by): void
    {
        $this->whileLocked(function () use ($by) {
            $state = $this->state();
            if ($state === null || isset($state['stopped_at'])) {
                throw new SchedulerException('The scheduler is not running.');
            }

            $pid = (int) $state['pid'];
            if ($this->isRunning($pid)) {
                $this->kill($pid);
            }

            if ($this->isRunning($pid)) {
                throw new SchedulerException("Could not stop the scheduler (process {$pid}). Try again, or ask your host to end that process.");
            }

            $this->saveState([
                ...$state,
                'stopped_at' => now()->toIso8601String(),
                'stopped_by' => $by->only(['id', 'name']),
            ]);
        });
    }

    /** Notes that schedule:run started (see AppServiceProvider), for "last run" on the page. */
    public function recordRun(): void
    {
        File::ensureDirectoryExists(dirname($this->heartbeatPath()));
        touch($this->heartbeatPath());
    }

    /** Why the worker cannot be started on this server, or null when it can. */
    public function cannotStartReason(): ?string
    {
        // Disabled functions do not exist, as far as function_exists is concerned.
        if (! function_exists('proc_open')) {
            return 'This server does not let PHP start other programs (proc_open is disabled), so the scheduler cannot be started from here. '
                .'Ask your host to allow proc_open, or add a cron job instead.';
        }

        if ($this->phpBinary() === null) {
            return 'Could not find the PHP command-line program. Set PHP_CLI_BINARY in .env to its full path.';
        }

        return null;
    }

    /**
     * The PHP command-line program the worker runs with. A web request runs
     * inside the web server, so PHP_BINARY is not it; on shared hosting the
     * default `php` may also be an older version, hence PHP_CLI_BINARY.
     */
    public function phpBinary(): ?string
    {
        return config('app.php_cli_binary') ?: ((new PhpExecutableFinder)->find(false) ?: null);
    }

    /** Starts schedule:work in the background and returns its process id. */
    private function launch(): int
    {
        $php = $this->phpBinary();
        $artisan = base_path('artisan');
        $log = $this->logPath();

        if ($this->isWindows()) {
            // cmd.exe redirects the output; Start-Process detaches it and gives its id.
            $inner = sprintf('""%s" "%s" schedule:work --whisper > "%s" 2>&1"', $php, $artisan, $log);
            $result = $this->powershell(sprintf(
                "\$p = Start-Process -FilePath %s -ArgumentList %s -WorkingDirectory %s -WindowStyle Hidden -PassThru; \$p.Id",
                self::psQuote($this->windowsProgram('cmd.exe')),
                self::psQuote('/d /c '.$inner),
                self::psQuote(base_path()),
            ));
        } else {
            // nohup keeps it running after this request ends; $! is its id.
            $result = Process::path(base_path())->timeout(30)->run(sprintf(
                'nohup %s %s schedule:work --whisper > %s 2>&1 < /dev/null & echo $!',
                self::shQuote($php),
                self::shQuote($artisan),
                self::shQuote($log),
            ));
        }

        $pid = (int) trim($result->output());

        if (! $result->successful() || $pid <= 0) {
            throw new SchedulerException('The scheduler could not be started: '
                .(trim($result->errorOutput()) ?: 'the server gave no process id.'));
        }

        return $pid;
    }

    /** Whether the process is alive and is a schedule:work (process ids are reused). */
    private function isRunning(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        $result = $this->isWindows()
            ? $this->powershell("\$p = Get-CimInstance Win32_Process -Filter 'ProcessId = {$pid}'; if (\$p) { \$p.CommandLine }")
            : Process::timeout(15)->run("ps -o args= -p {$pid}");

        return $result->successful() && str_contains($result->output(), 'schedule:work');
    }

    /** Ends the worker, waiting up to a few seconds for it to go. */
    private function kill(int $pid): void
    {
        if ($this->isWindows()) {
            // /T ends the schedule:run it may have started, too.
            $this->windowsProcess(15)->run(sprintf('"%s" /PID %d /T /F', $this->windowsProgram('taskkill.exe'), $pid));
        } else {
            Process::timeout(15)->run("kill {$pid}");
        }

        foreach (range(1, 12) as $attempt) {
            if (! $this->isRunning($pid)) {
                return;
            }

            if ($attempt === 8 && ! $this->isWindows()) {
                Process::timeout(15)->run("kill -9 {$pid}");
            }

            Sleep::for(250)->milliseconds();
        }
    }

    /**
     * Runs a PowerShell script, encoded so no quoting can break it. Progress
     * bars are turned off: PowerShell writes them to the error output, where
     * they would bury a real error message.
     */
    private function powershell(string $script): ProcessResult
    {
        $script = "\$ProgressPreference = 'SilentlyContinue'; ".$script;
        $encoded = base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'));

        return $this->windowsProcess(30)->run(sprintf(
            '"%s" -NoProfile -NonInteractive -EncodedCommand %s',
            $this->powershellBinary(),
            $encoded,
        ));
    }

    /**
     * A process for the Windows commands, run in the project folder with this
     * PHP process's whole environment. Without it, under a web server (such as
     * `php artisan serve`) Symfony Process gives the child only the variables
     * it also finds in $_SERVER, which are mostly the .env ones: with no Path,
     * "powershell" is "not recognized", and with no SystemRoot, PowerShell
     * fails to load ("Loading managed Windows PowerShell failed with error
     * 8009001d").
     */
    private function windowsProcess(int $timeout): PendingProcess
    {
        return Process::path(base_path())->timeout($timeout)->env(getenv());
    }

    /**
     * The full path of PowerShell. The web server's PATH often lacks the
     * PowerShell folder (Apache started from the XAMPP control panel, or as a
     * service, gets a shorter PATH than a terminal), so "powershell" alone is
     * "not recognized". Windows PowerShell ships with Windows; PowerShell 7
     * (pwsh) is used only where it is missing. Falls back to the bare name.
     */
    private function powershellBinary(): string
    {
        $candidates = [
            $this->windowsProgram('WindowsPowerShell\\v1.0\\powershell.exe'),
            (getenv('ProgramFiles') ?: 'C:\\Program Files').'\\PowerShell\\7\\pwsh.exe',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return 'powershell.exe';
    }

    /**
     * The full path of a program in the Windows System32 folder, for the same
     * reason as powershellBinary(): the web server's PATH may not include it.
     */
    private function windowsProgram(string $relativePath): string
    {
        $windows = getenv('SystemRoot') ?: getenv('windir') ?: 'C:\\Windows';

        return rtrim($windows, '\\/').'\\System32\\'.$relativePath;
    }

    /** A POSIX shell single-quoted string (escapeshellarg quotes for the OS PHP runs on). */
    private static function shQuote(string $value): string
    {
        return "'".str_replace("'", "'\\''", $value)."'";
    }

    /** A PowerShell single-quoted string. */
    private static function psQuote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    /** One start or stop at a time. */
    private function whileLocked(callable $callback): void
    {
        $lock = Cache::lock('schedule-worker:control', 60);

        if (! $lock->get()) {
            throw new SchedulerException('The scheduler is being started or stopped already. Try again in a moment.');
        }

        try {
            $callback();
        } finally {
            $lock->release();
        }
    }

    private function lastRunAt(): ?Carbon
    {
        $path = $this->heartbeatPath();
        clearstatcache(true, $path);

        return is_file($path) ? Carbon::createFromTimestamp(filemtime($path), config('app.timezone')) : null;
    }

    /** The last lines of the worker's output. */
    private function logTail(): string
    {
        $path = $this->logPath();
        if (! is_file($path)) {
            return '';
        }

        // The end of the file is enough for the last lines.
        $size = filesize($path);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }
        fseek($handle, max(0, $size - 16384));
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        // Without the terminal colour codes the console may add.
        $text = preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', mb_scrub($text, 'UTF-8')) ?? $text;
        $lines = preg_split('/\r\n|\r|\n/', trim($text)) ?: [];

        return implode("\n", array_slice($lines, -self::LOG_LINES));
    }

    /** @return array{pid: int, started_at: string, started_by: ?array, stopped_at: ?string, stopped_by: ?array}|null */
    private function state(): ?array
    {
        $path = $this->statePath();
        $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($state) && isset($state['pid']) ? $state : null;
    }

    private function saveState(array $state): void
    {
        File::ensureDirectoryExists(dirname($this->statePath()));
        File::put($this->statePath(), json_encode($state, JSON_PRETTY_PRINT));
    }

    private function isWindows(): bool
    {
        return $this->os === 'Windows';
    }

    private function statePath(): string
    {
        return storage_path('app/schedule-worker.json');
    }

    private function logPath(): string
    {
        return storage_path('logs/schedule-worker.log');
    }

    private function heartbeatPath(): string
    {
        return storage_path('framework/schedule-heartbeat');
    }
}
