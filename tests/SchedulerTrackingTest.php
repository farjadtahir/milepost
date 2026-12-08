<?php

use Illuminate\Console\Scheduling\Schedule;
use Milepost\Enums\RunStatus;
use Milepost\Models\Run;

it('tracks a scheduled task that succeeds', function () {
    $event = app(Schedule::class)->call(fn () => null)->trackRun('Nightly sync');

    $event->run($this->app);

    $run = Run::query()->sole();

    expect($run->name)->toBe('Nightly sync')
        ->and($run->type)->toBe('schedule')
        ->and($run->status)->toBe(RunStatus::Completed);
});

it('fails the run when the scheduled task fails', function () {
    $event = app(Schedule::class)->call(fn () => false)->trackRun('Nightly sync');

    $event->run($this->app);

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->last_error)->toBe('The scheduled task failed.');
});

it('does not create a run for a task that was never run', function () {
    app(Schedule::class)->call(fn () => null)->trackRun('Never runs');

    expect(Run::query()->count())->toBe(0);
});

it('returns the event so more calls can be chained', function () {
    $event = app(Schedule::class)->call(fn () => null);

    expect($event->trackRun('Chained'))->toBe($event);
});
