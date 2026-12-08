<?php

namespace Milepost\Scheduling;

use Illuminate\Console\Scheduling\Event as SchedulingEvent;
use Milepost\Models\Run;

/**
 * Adds ->trackRun() to scheduled tasks:
 *
 *     $schedule->command('reports:build')->daily()->trackRun();
 *
 * A run is created when the task starts and ends with it. It works for tasks
 * that run in the foreground. A task that uses runInBackground() finishes in
 * another process, so its run is not ended.
 */
class TrackRunMacro
{
    public static function register(): void
    {
        SchedulingEvent::macro('trackRun', function (?string $name = null): SchedulingEvent {
            /** @var SchedulingEvent $this */
            $run = null;

            return $this
                ->before(function () use (&$run, $name): void {
                    $run = Run::start($name ?? $this->getSummaryForDisplay(), type: 'schedule');
                })
                ->onSuccess(function () use (&$run): void {
                    $run?->complete();
                })
                ->onFailure(function () use (&$run): void {
                    $run?->fail('The scheduled task failed.');
                });
        });
    }
}
