<?php

namespace App\Services\Scheduler;

use RuntimeException;

/** Why the scheduler could not be started or stopped, in words a Super Admin can act on. */
class SchedulerException extends RuntimeException {}
