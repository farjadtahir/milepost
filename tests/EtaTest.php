<?php

use Illuminate\Support\Carbon;
use Milepost\Models\Run;

afterEach(fn () => Carbon::setTestNow());

it('works out speed, time remaining and the finish time', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');

    $run = Run::start('Import', total: 100);
    $run->advance(by: 50);

    Carbon::setTestNow('2026-01-01 10:01:40');

    expect($run->itemsPerSecond())->toBe(0.5)
        ->and($run->estimatedSecondsRemaining())->toBe(100)
        ->and($run->estimatedFinishAt()->toDateTimeString())->toBe('2026-01-01 10:03:20');
});

it('has no estimate before anything is handled', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');

    $run = Run::start('Import', total: 100);

    Carbon::setTestNow('2026-01-01 10:01:00');

    expect($run->itemsPerSecond())->toBeNull()
        ->and($run->estimatedSecondsRemaining())->toBeNull()
        ->and($run->estimatedFinishAt())->toBeNull();
});

it('has speed but no time remaining when the total is unknown', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');

    $run = Run::start('Cursor backfill');
    $run->advance(by: 10);

    Carbon::setTestNow('2026-01-01 10:00:10');

    expect($run->itemsPerSecond())->toBe(1.0)
        ->and($run->estimatedSecondsRemaining())->toBeNull();
});

it('stops estimating once the run has ended and keeps its final speed', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');

    $run = Run::start('Import', total: 10);
    $run->advance(by: 10);

    Carbon::setTestNow('2026-01-01 10:00:05');
    $run->complete();

    Carbon::setTestNow('2026-01-01 10:10:00');

    expect($run->itemsPerSecond())->toBe(2.0)
        ->and($run->estimatedSecondsRemaining())->toBeNull();
});
