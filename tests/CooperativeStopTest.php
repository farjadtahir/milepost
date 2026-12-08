<?php

use Milepost\Exceptions\RunCancelledException;
use Milepost\Models\Run;

it('reports no stop for a healthy run', function () {
    $run = Run::start('Import');

    expect($run->shouldStop())->toBeFalse();
});

it('stops when another process requests a cancel', function () {
    $run = Run::start('Import');

    // A different copy of the model, as another request or process would use.
    Run::query()->find($run->id)->requestCancel();

    expect($run->shouldStop())->toBeTrue();
    expect(fn () => $run->throwIfCancelled())->toThrow(RunCancelledException::class);
});

it('stops when the run is paused but does not throw', function () {
    $run = Run::start('Import');

    Run::query()->find($run->id)->pause();

    expect($run->shouldStop())->toBeTrue();
    expect(fn () => $run->throwIfCancelled())->not->toThrow(RunCancelledException::class);
});

it('stops when the run was cancelled outright', function () {
    $run = Run::start('Import');

    Run::query()->find($run->id)->cancel();

    expect($run->shouldStop())->toBeTrue();
});

it('throttles database checks using the configured interval', function () {
    config(['milepost.stop_check_interval' => 60]);

    $run = Run::start('Import');

    expect($run->shouldStop())->toBeFalse();

    Run::query()->find($run->id)->requestCancel();

    // Still inside the interval, so the earlier answer is reused.
    expect($run->shouldStop())->toBeFalse();
});
