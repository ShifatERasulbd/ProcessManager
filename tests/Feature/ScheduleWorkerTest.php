<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Scheduler\ScheduleWorker;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/** The Super Admin's Scheduler page, as on a Linux shared host. */
class ScheduleWorkerTest extends TestCase
{
    use RefreshDatabase;

    private const RUNNING = 'php /home/site/artisan schedule:work --whisper';

    private User $admin;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->roles()->attach(Role::superAdmin());

        // The worker's files go to a scratch storage folder.
        $this->storage = sys_get_temp_dir().'/schedule-worker-test-'.uniqid();
        $this->app->useStoragePath($this->storage);

        config(['app.php_cli_binary' => '/usr/local/bin/php83']);
        $this->app->instance(ScheduleWorker::class, new ScheduleWorker('Linux'));
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    private function saveWorker(array $state): void
    {
        File::ensureDirectoryExists($this->storage.'/app');
        File::put($this->storage.'/app/schedule-worker.json', json_encode([
            'pid' => 4321,
            'started_at' => now()->subHour()->toIso8601String(),
            'started_by' => ['id' => $this->admin->id, 'name' => 'Boss'],
            'stopped_at' => null,
            'stopped_by' => null,
            ...$state,
        ]));
    }

    public function test_start_runs_schedule_work_in_the_background_with_the_configured_php(): void
    {
        Process::fake([
            'nohup *' => Process::result('4321'),
            'ps *' => Process::result(self::RUNNING),
        ]);

        $this->actingAs($this->admin)->postJson('/api/scheduler/start')
            ->assertOk()
            ->assertJsonPath('running', true)
            ->assertJsonPath('worker.pid', 4321)
            ->assertJsonPath('worker.started_by.name', 'Boss')
            ->assertJsonPath('php_binary', '/usr/local/bin/php83')
            ->assertJsonPath('cannot_start', null);

        Process::assertRan(fn (PendingProcess $process) => str_starts_with($process->command, "nohup '/usr/local/bin/php83' ")
            && str_contains($process->command, "artisan' schedule:work --whisper > ")
            && str_ends_with($process->command, ' 2>&1 < /dev/null & echo $!'));
        Process::assertRan('ps -o args= -p 4321');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'Scheduler', 'description' => 'Scheduler started', 'causer_id' => $this->admin->id]);

        // Only one at a time.
        $this->actingAs($this->admin)->postJson('/api/scheduler/start')
            ->assertConflict()
            ->assertJsonPath('message', 'The scheduler is already running.');
        Process::assertRanTimes(fn (PendingProcess $process) => str_starts_with($process->command, 'nohup'), 1);
    }

    public function test_a_worker_that_stops_at_once_is_reported_with_what_it_said(): void
    {
        Process::fake([
            'nohup *' => function () {
                file_put_contents(storage_path('logs/schedule-worker.log'), "Composer detected issues in your platform: Your Composer dependencies require a PHP version \">= 8.3.0\".\n");

                return Process::result('4321');
            },
            'ps *' => Process::result('', '', 1),
        ]);

        $this->actingAs($this->admin)->postJson('/api/scheduler/start')
            ->assertConflict()
            ->assertJsonPath('running', false)
            ->assertJsonPath('worker', null)
            ->assertJson(['message' => 'The scheduler stopped right after it started. It said: Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.3.0".'])
            ->assertJsonPath('log', 'Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.3.0".');
    }

    public function test_stop_ends_the_worker_and_says_who_stopped_it(): void
    {
        $this->saveWorker([]);
        Process::fake([
            // Running for the status and for stop's own look, then gone after kill.
            'ps *' => Process::sequence([Process::result(self::RUNNING), Process::result(self::RUNNING)])->whenEmpty(Process::result('', '', 1)),
            'kill *' => Process::result(),
        ]);

        $this->actingAs($this->admin)->getJson('/api/scheduler')
            ->assertOk()
            ->assertJsonPath('running', true);

        $this->actingAs($this->admin)->postJson('/api/scheduler/stop')
            ->assertOk()
            ->assertJsonPath('running', false)
            ->assertJsonPath('worker.pid', 4321)
            ->assertJsonPath('worker.stopped_by.name', 'Boss');

        Process::assertRan('kill 4321');
        Process::assertDidntRun('kill -9 4321');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'Scheduler', 'description' => 'Scheduler stopped']);

        $this->actingAs($this->admin)->postJson('/api/scheduler/stop')
            ->assertConflict()
            ->assertJsonPath('message', 'The scheduler is not running.');
    }

    public function test_a_worker_the_host_ended_shows_as_stopped_and_can_be_started_again(): void
    {
        $this->saveWorker([]);
        Process::fake([
            'ps -o args= -p 4321' => Process::result('', '', 1),
            'nohup *' => Process::result('5555'),
            'ps -o args= -p 5555' => Process::result(self::RUNNING),
        ]);

        $this->actingAs($this->admin)->getJson('/api/scheduler')
            ->assertOk()
            ->assertJsonPath('running', false)
            ->assertJsonPath('worker.pid', 4321)
            ->assertJsonPath('worker.stopped_at', null);

        $this->actingAs($this->admin)->postJson('/api/scheduler/start')
            ->assertOk()
            ->assertJsonPath('running', true)
            ->assertJsonPath('worker.pid', 5555);
    }

    public function test_the_status_tells_when_scheduled_tasks_last_ran_and_whether_something_else_runs_them(): void
    {
        Process::fake();

        $this->actingAs($this->admin)->getJson('/api/scheduler')
            ->assertOk()
            ->assertJsonPath('last_run_at', null)
            ->assertJsonPath('scheduler_active', false)
            ->assertJsonPath('runs_elsewhere', false);

        // A cron job runs schedule:run.
        event(new CommandStarting('schedule:run', new ArrayInput([]), new NullOutput));

        $this->actingAs($this->admin)->getJson('/api/scheduler')
            ->assertOk()
            ->assertJsonPath('scheduler_active', true)
            ->assertJsonPath('runs_elsewhere', true)
            ->assertJsonPath('running', false);
        Process::assertNothingRan();
    }

    public function test_only_a_super_admin_may_use_the_scheduler(): void
    {
        Process::fake();
        $merchandiser = User::factory()->create();
        $merchandiser->roles()->attach(Role::query()->whereKeyNot(Role::superAdmin()->id)->first() ?? []);

        $this->actingAs($merchandiser)->getJson('/api/scheduler')->assertForbidden();
        $this->actingAs($merchandiser)->postJson('/api/scheduler/start')->assertForbidden();
        $this->actingAs($merchandiser)->postJson('/api/scheduler/stop')->assertForbidden();
        Process::assertNothingRan();
    }
}
