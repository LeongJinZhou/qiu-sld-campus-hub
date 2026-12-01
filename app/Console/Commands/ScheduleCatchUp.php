<?php

namespace App\Console\Commands;

use Cron\CronExpression;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The scheduler for hosting without cron: runs every scheduled task whose last due time has passed since it last
 * ran (a daily 02:00 task runs at the first visit after 02:00), in this PHP process, never through a shell. Called
 * after page responses (App\Support\WorkAfterResponse). A real cron (schedule:run) records its runs too, so a task
 * never runs twice for the same due time.
 */
#[Signature('schedule:catch-up')]
#[Description('Run every scheduled task that is due and has not run yet (for hosting without cron)')]
class ScheduleCatchUp extends Command
{
    /** Drained separately after each response. */
    private const SKIP = ['queue-via-scheduler'];

    public static function key(Event $event): string
    {
        return 'schedule-last-run:'.$event->mutexName();
    }

    public function handle(Schedule $schedule): int
    {
        foreach ($schedule->events() as $event) {
            if (in_array($event->description, self::SKIP, true) || ! $this->due($event) || ! $event->filtersPass($this->laravel)) {
                continue;
            }
            try {
                $this->runInProcess($event);
            } catch (Throwable $e) {
                report($e);
            }
            // Recorded even after a failure, so a broken task waits for its next due time instead of every visit.
            Cache::forever(self::key($event), now()->getTimestamp());
        }

        return self::SUCCESS;
    }

    /** Due when its latest due time (now or earlier) is after its last recorded run. */
    private function due(Event $event): bool
    {
        $timezone = $event->timezone ?: config('app.timezone');
        $previous = (new CronExpression($event->expression))->getPreviousRunDate(now($timezone), 0, true, $timezone);

        return (int) Cache::get(self::key($event), 0) < $previous->getTimestamp();
    }

    /** Closures run directly; artisan commands through Artisan::call, so no PHP binary or shell is needed. */
    private function runInProcess(Event $event): void
    {
        if ($event instanceof CallbackEvent) {
            $event->run($this->laravel);

            return;
        }
        $command = trim((string) preg_replace('/^.*?[\'"]?artisan[\'"]?\s+/', '', (string) $event->command));
        Artisan::call($command);
    }
}
