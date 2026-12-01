<?php

namespace App\Support;

use App\Console\Commands\ScheduleCatchUp;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Hosting without cron and without a queue worker (Plesk with no scheduled task): after a page has been sent to the
 * browser, the same PHP process sends the waiting emails and runs the scheduled tasks that are due. Visitors never
 * wait for it. One process at a time (a lock); the scheduler is checked at most once a minute.
 * On with WORK_AFTER_RESPONSE=true, or by default where QUEUE_VIA_SCHEDULER=true (the Plesk template).
 */
final class WorkAfterResponse
{
    private const LOCK_SECONDS = 120;

    public static function register(Application $app): void
    {
        // A real cron run counts as a run, so the catch-up never repeats it.
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $e) => Cache::forever(ScheduleCatchUp::key($e->task), now()->getTimestamp()));

        if ($app->runningInConsole() || ! config('sld.work_after_response')) {
            return;
        }
        $app->terminating(static function (): void {
            $lock = Cache::lock('work-after-response', self::LOCK_SECONDS);
            if (! $lock->get()) {
                return;
            }
            try {
                @set_time_limit(self::LOCK_SECONDS);
                ignore_user_abort(true);
                // PHP-FPM / LiteSpeed have already handed the page to the visitor, so there is time for the whole
                // queue. Other PHP setups keep the visitor waiting until this ends: then only one email per visit.
                $detached = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
                if (Cache::add('schedule-catch-up-tick', 1, 60)) {
                    Artisan::call('schedule:catch-up');
                }
                if (Queue::size() > 0) {
                    Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--tries' => 3]
                        + ($detached ? ['--max-time' => 60] : ['--max-jobs' => 1, '--max-time' => 10]));
                }
            } catch (Throwable $e) {
                report($e);
            } finally {
                $lock->release();
            }
        });
    }
}
