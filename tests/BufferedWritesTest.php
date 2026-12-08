<?php

use Illuminate\Support\Facades\DB;
use Milepost\Models\Run;

it('holds increments in memory until the batch size is reached', function () {
    $run = Run::start('Import', total: 10)->buffered(every: 3, seconds: 3600);

    $run->advance();
    $run->advance();

    expect($run->processed_count)->toBe(2)
        ->and($run->fresh()->processed_count)->toBe(0);

    $run->advance();

    expect($run->fresh()->processed_count)->toBe(3);
});

it('writes far fewer queries than one per item', function () {
    $run = Run::start('Import', total: 100)->buffered(every: 50, seconds: 3600);

    DB::enableQueryLog();

    foreach (range(1, 100) as $ignored) {
        $run->advance();
    }

    $counterWrites = collect(DB::getQueryLog())
        ->filter(fn (array $query) => str_contains($query['query'], 'processed_count'))
        ->count();

    DB::disableQueryLog();

    expect($counterWrites)->toBe(2)
        ->and($run->fresh()->processed_count)->toBe(100);
});

it('also writes when the time limit has passed', function () {
    $run = Run::start('Import')->buffered(every: 1000, seconds: 0.0);

    $run->advance();

    expect($run->fresh()->processed_count)->toBe(1);
});

it('writes waiting counts before the run completes', function () {
    $run = Run::start('Import')->buffered(every: 100, seconds: 3600);

    $run->advance(by: 5);
    $run->complete();

    $fresh = $run->fresh();

    expect($fresh->processed_count)->toBe(5)
        ->and($fresh->total)->toBe(5);
});

it('writes waiting counts when a checkpoint is saved', function () {
    $run = Run::start('Import')->buffered(every: 100, seconds: 3600);

    $run->advance(by: 4);
    $run->saveCheckpoint(['cursor' => 4]);

    expect($run->fresh()->processed_count)->toBe(4);
});

it('writes waiting counts when the run is flushed by hand', function () {
    $run = Run::start('Import')->buffered(every: 100, seconds: 3600);

    $run->advance(by: 2);
    $run->flush();

    expect($run->fresh()->processed_count)->toBe(2);

    // Nothing is left to write a second time.
    $run->flush();

    expect($run->fresh()->processed_count)->toBe(2);
});

it('does not buffer keyed items', function () {
    $run = Run::start('Import')->buffered(every: 100, seconds: 3600);

    $run->advance('row-1');

    expect($run->fresh()->processed_count)->toBe(1)
        ->and($run->items()->count())->toBe(1);
});

it('drops waiting counts when the run restarts', function () {
    $run = Run::start('Import')->buffered(every: 100, seconds: 3600);

    $run->advance(by: 4);
    $run->restart();
    $run->begin();

    expect($run->fresh()->processed_count)->toBe(0);
});

it('goes back to writing every call after unbuffered', function () {
    $run = Run::start('Import')->buffered(every: 100, seconds: 3600);

    $run->advance();
    $run->unbuffered();

    expect($run->fresh()->processed_count)->toBe(1);

    $run->advance();

    expect($run->fresh()->processed_count)->toBe(2);
});
